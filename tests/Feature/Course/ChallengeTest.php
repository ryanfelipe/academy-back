<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Os desafios do aluno na aula (`/api/courses/{slug}/lessons/{id}/challenges`),
 * como no academy de hoje: mandar o `.emb` com a observação, ver os que mandou,
 * excluir (mesmo corrigido) e baixar o enviado, a prévia e o revisado.
 */

beforeEach(function (): void {
    createCourseContentSchema();
    Storage::fake('academy');
    $this->travelTo('2026-12-07 10:00:00');
    $this->student = makeCustomer();
    $this->course = makeCourse(['slug' => 'curso']);
    $this->module = addModule($this->course);
    $this->lesson = addLesson($this->module, ['has_challenge' => true]);
    enroll($this->student, courseId: $this->course->id);
});

function addChallenge(int $lessonId, int $userId, array $attributes = []): int
{
    return DB::table('academy_challenges')->insertGetId([
        'lesson_id' => $lessonId,
        'user_id' => $userId,
        'original_name' => 'meu bordado',
        'file_path' => 'abc123',
        'extension' => 'emb',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
        ...$attributes,
    ]);
}

function challengesUrl(int $lessonId): string
{
    return "/api/courses/curso/lessons/{$lessonId}/challenges";
}

it('lista os desafios do aluno nesta aula, do mais antigo ao mais novo', function (): void {
    $reviewed = addChallenge($this->lesson, $this->student->id, [
        'status' => 'reviewed', 'grade' => 4, 'submission_notes' => 'minha dúvida',
        'preview_path' => 'challenges/requests/abc123.png', 'response_file' => 'corrigido.emb', 'staff_notes' => 'interno',
    ]);
    $pending = addChallenge($this->lesson, $this->student->id, ['file_path' => 'def456', 'original_name' => 'segundo']);
    addChallenge($this->lesson, makeCustomer()->id);
    addChallenge(addLesson($this->module, ['has_challenge' => true]), $this->student->id);

    $files = fn (int $id): string => challengesUrl($this->lesson)."/{$id}/files";

    $this->actingAs($this->student)->getJson(challengesUrl($this->lesson))
        ->assertOk()
        ->assertExactJson(['data' => ['challenges' => [
            [
                'id' => $reviewed,
                'file_name' => 'meu bordado.emb',
                'notes' => 'minha dúvida',
                'is_reviewed' => true,
                'grade' => 4,
                'sent_at' => '2026-12-07T10:00:00+00:00',
                'file_url' => $files($reviewed).'/submission',
                'preview_url' => $files($reviewed).'/preview',
                'response_file_url' => $files($reviewed).'/response',
            ],
            [
                'id' => $pending,
                'file_name' => 'segundo.emb',
                'notes' => null,
                'is_reviewed' => false,
                'grade' => null,
                'sent_at' => '2026-12-07T10:00:00+00:00',
                'file_url' => $files($pending).'/submission',
                'preview_url' => null,
                'response_file_url' => null,
            ],
        ]]]);
});

it('manda o .emb com a observação: o arquivo vai para challenges/requests com um código aleatório', function (): void {
    $response = $this->actingAs($this->student)->post(challengesUrl($this->lesson), [
        'file' => UploadedFile::fake()->create('Rosa Final.EMB', 300),
        'notes' => 'primeira tentativa',
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.file_name', 'Rosa Final.emb')
        ->assertJsonPath('data.notes', 'primeira tentativa')
        ->assertJsonPath('data.is_reviewed', false)
        ->assertJsonPath('data.preview_url', null);

    $row = DB::table('academy_challenges')->where('id', $response->json('data.id'))->first();
    expect($row->user_id)->toBe($this->student->id)
        ->and($row->lesson_id)->toBe($this->lesson)
        ->and($row->original_name)->toBe('Rosa Final')
        ->and($row->file_path)->toMatch('/^[0-9a-f]{32}$/')
        ->and($row->status)->toBe('pending');
    Storage::disk('academy')->assertExists("challenges/requests/{$row->file_path}.emb");
});

it('só aceita .emb de até 20 MB', function (UploadedFile $file): void {
    $this->actingAs($this->student)->post(challengesUrl($this->lesson), ['file' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(DB::table('academy_challenges')->count())->toBe(0);
})->with([
    'pdf' => fn (): UploadedFile => UploadedFile::fake()->create('bordado.pdf', 10),
    'maior que 20 MB' => fn (): UploadedFile => UploadedFile::fake()->create('bordado.emb', 20481),
]);

it('aula sem desafio, de outro curso ou matrícula vencida não recebe desafio', function (): void {
    $withoutChallenge = addLesson($this->module);
    $file = fn (): UploadedFile => UploadedFile::fake()->create('a.emb', 1);

    $this->actingAs($this->student)->getJson(challengesUrl($withoutChallenge))->assertNotFound();
    $this->actingAs($this->student)->post(challengesUrl($withoutChallenge), ['file' => $file()], ['Accept' => 'application/json'])->assertNotFound();
    $this->actingAs($this->student)->getJson(challengesUrl(addLesson(addModule(makeCourse()), ['has_challenge' => true])))->assertNotFound();

    DB::table('academy_enrollments')->update(['expires_at' => now()->subDay()]);
    $this->actingAs($this->student)->post(challengesUrl($this->lesson), ['file' => $file()], ['Accept' => 'application/json'])->assertForbidden();

    expect(DB::table('academy_challenges')->count())->toBe(0);
});

it('exclui o próprio desafio, mesmo corrigido; o arquivo fica no storage', function (): void {
    Storage::disk('academy')->put('challenges/requests/abc123.emb', 'x');
    $challenge = addChallenge($this->lesson, $this->student->id, ['status' => 'reviewed', 'grade' => 5]);

    $this->actingAs($this->student)->deleteJson(challengesUrl($this->lesson)."/{$challenge}")
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => true]]);

    expect(DB::table('academy_challenges')->count())->toBe(0);
    Storage::disk('academy')->assertExists('challenges/requests/abc123.emb');
});

it('desafio de outro aluno ou de outra aula é 404', function (): void {
    $ofOther = addChallenge($this->lesson, makeCustomer()->id);
    $otherLesson = addLesson($this->module, ['has_challenge' => true]);
    $inOtherLesson = addChallenge($otherLesson, $this->student->id);
    Storage::disk('academy')->put('challenges/requests/abc123.emb', 'x');

    $this->actingAs($this->student)->deleteJson(challengesUrl($this->lesson)."/{$ofOther}")->assertNotFound();
    $this->actingAs($this->student)->deleteJson(challengesUrl($this->lesson)."/{$inOtherLesson}")->assertNotFound();
    $this->actingAs($this->student)->getJson(challengesUrl($this->lesson)."/{$ofOther}/files/submission")->assertNotFound();

    expect(DB::table('academy_challenges')->count())->toBe(2);
});

it('baixa o enviado e o revisado com o nome, e mostra a prévia', function (): void {
    Storage::disk('academy')->put('challenges/requests/abc123.emb', 'enviado');
    Storage::disk('academy')->put('challenges/requests/abc123.png', 'imagem');
    Storage::disk('academy')->put('challenges/responses/corrigido.emb', 'revisado');
    $challenge = addChallenge($this->lesson, $this->student->id, [
        'preview_path' => 'challenges/requests/abc123.png', 'response_file' => 'corrigido.emb',
    ]);
    $files = challengesUrl($this->lesson)."/{$challenge}/files";

    $submission = $this->actingAs($this->student)->get("{$files}/submission")->assertOk();
    expect($submission->streamedContent())->toBe('enviado')
        ->and($submission->headers->get('content-disposition'))->toContain('attachment')->toContain('meu bordado.emb');

    $preview = $this->actingAs($this->student)->get("{$files}/preview")->assertOk();
    expect($preview->streamedContent())->toBe('imagem')
        ->and($preview->headers->get('content-disposition'))->toContain('inline');

    $response = $this->actingAs($this->student)->get("{$files}/response")->assertOk();
    expect($response->streamedContent())->toBe('revisado')
        ->and($response->headers->get('content-disposition'))->toContain('corrigido.emb');
});

it('arquivo que o desafio não tem, ou que não está no storage, é 404', function (): void {
    $challenge = addChallenge($this->lesson, $this->student->id);
    $files = challengesUrl($this->lesson)."/{$challenge}/files";

    foreach (['submission', 'preview', 'response'] as $kind) {
        $this->actingAs($this->student)->getJson("{$files}/{$kind}")->assertNotFound();
    }
    $this->actingAs($this->student)->getJson("{$files}/outro")->assertNotFound();
});
