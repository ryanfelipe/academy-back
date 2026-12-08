<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/*
 * Os pedidos de ajuda do aluno: o Pedir Suporte da aula grava na
 * `academy_support_requests` (anexo em `support/` no bucket `academy`), e o
 * Fale Conosco, ainda sem destino, só vai para o log.
 */

beforeEach(function (): void {
    createCourseContentSchema();
    createSupportRequestsTable();
    Storage::fake('academy');
    $this->student = makeCustomer();
    $this->course = makeCourse(['slug' => 'curso']);
    $this->lesson = addLesson(addModule($this->course));
    enroll($this->student, courseId: $this->course->id);
});

function supportUrl(int $lessonId, string $slug = 'curso'): string
{
    return "/api/courses/{$slug}/lessons/{$lessonId}/support";
}

it('grava o pedido de suporte com o curso e a aula, sem anexo', function (): void {
    $this->actingAs($this->student)->postJson(supportUrl($this->lesson), ['message' => 'Não consigo abrir o arquivo'])
        ->assertCreated()
        ->assertJsonPath('data.lesson_id', $this->lesson)
        ->assertJsonPath('data.has_attachment', false);

    $row = DB::table('academy_support_requests')->sole();
    expect($row->user_id)->toBe($this->student->id)
        ->and($row->course_id)->toBe($this->course->id)
        ->and($row->lesson_id)->toBe($this->lesson)
        ->and($row->message)->toBe('Não consigo abrir o arquivo')
        ->and($row->attachment)->toBeNull();
});

it('o anexo vai para support/ com nome aleatório e a extensão', function (): void {
    $this->actingAs($this->student)->post(supportUrl($this->lesson), [
        'message' => 'Segue o print',
        'attachment' => UploadedFile::fake()->image('Print da Tela.PNG'),
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.has_attachment', true);

    $name = DB::table('academy_support_requests')->value('attachment');
    expect($name)->toMatch('/^[0-9a-f]{32}\.png$/');
    Storage::disk('academy')->assertExists("support/{$name}");
});

it('pede mensagem; o anexo é imagem JPG, PNG ou GIF de até 20 MB', function (array $body, string $field): void {
    $this->actingAs($this->student)->post(supportUrl($this->lesson), $body, ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(DB::table('academy_support_requests')->count())->toBe(0);
})->with([
    'sem mensagem' => fn (): array => [['message' => ''], 'message'],
    'anexo grande' => fn (): array => [['message' => 'oi', 'attachment' => UploadedFile::fake()->image('a.jpg')->size(20481)], 'attachment'],
    'anexo que não é imagem' => fn (): array => [['message' => 'oi', 'attachment' => UploadedFile::fake()->create('a.zip', 10, 'application/zip')], 'attachment'],
]);

it('aula de outro curso é 404 e matrícula vencida é 403', function (): void {
    $otherLesson = addLesson(addModule(makeCourse()));
    $this->actingAs($this->student)->postJson(supportUrl($otherLesson), ['message' => 'oi'])->assertNotFound();
    $this->actingAs($this->student)->postJson(supportUrl($this->lesson, 'outro'), ['message' => 'oi'])->assertNotFound();

    DB::table('academy_enrollments')->update(['expires_at' => now()->subDay()]);
    $this->actingAs($this->student)->postJson(supportUrl($this->lesson), ['message' => 'oi'])->assertForbidden();

    expect(DB::table('academy_support_requests')->count())->toBe(0);
});

it('Fale Conosco: pede a mensagem e, sem destino ainda, registra no log quem mandou', function (): void {
    Log::spy();

    $this->actingAs($this->student)->postJson('/api/contact', ['message' => ''])->assertUnprocessable();
    $this->actingAs($this->student)->postJson('/api/contact', ['message' => 'Quero saber das turmas'])
        ->assertOk()
        ->assertExactJson(['data' => ['done' => true]]);

    Log::shouldHaveReceived('info')->once()->withArgs(
        fn (string $text, array $context): bool => $context['user_id'] === $this->student->id && $context['message'] === 'Quero saber das turmas'
    );
});

it('sem login é 401', function (): void {
    $this->postJson(supportUrl($this->lesson), ['message' => 'oi'])->assertUnauthorized();
    $this->postJson('/api/contact', ['message' => 'oi'])->assertUnauthorized();
});
