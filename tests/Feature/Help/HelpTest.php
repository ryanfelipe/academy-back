<?php

declare(strict_types=1);

use App\Models\SiteIntegration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Os pedidos de ajuda do aluno viram chamado no Zendesk da loja E-Bordados
 * (Admin › Integrações), como no academy antigo: o Fale Conosco com o assunto
 * "FALE CONOSCO ACADEMY"; o Pedir Suporte com curso, aula, módulo e aluno, o
 * anexo dentro do chamado (`POST /api/v2/uploads` + `comment.uploads`) e a
 * cópia na `academy_support_requests` (anexo em `support/` no bucket
 * `academy`) para a consulta no admin. As respostas do Zendesk vêm de
 * `tests/fixtures/zendesk/` (exemplos da especificação oficial).
 */

const ZENDESK_URL = 'https://ebordados.zendesk.test';

beforeEach(function (): void {
    createCourseContentSchema();
    createSupportRequestsTable();
    createSiteIntegrationsTable();
    Storage::fake('academy');
    $this->student = makeCustomer(['name' => 'Maria Aluna', 'email' => 'maria@example.com']);
    $this->course = makeCourse(['slug' => 'curso', 'name' => 'Bordado Livre']);
    $this->lesson = addLesson(addModule($this->course, ['name' => 'Primeiros pontos']), ['name' => 'Ponto atrás']);
    enroll($this->student, courseId: $this->course->id);
    SiteIntegration::query()->forceCreate([
        'site_id' => 1,
        'integration' => 'zendesk',
        'credentials' => ['url' => ZENDESK_URL.'/', 'email' => 'agente@example.com', 'api_token' => 'token-de-teste', 'customer_field_id' => '80380547'],
    ]);
});

function supportUrl(int $lessonId, string $slug = 'curso'): string
{
    return "/api/courses/{$slug}/lessons/{$lessonId}/support";
}

/** O corpo de um fixture do Zendesk (`tests/fixtures/zendesk/{nome}.json`). */
function zendeskFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path("tests/fixtures/zendesk/{$name}.json")), true)['body'];
}

function fakeZendesk(): void
{
    Http::fake([
        ZENDESK_URL.'/api/v2/uploads*' => Http::response(zendeskFixture('upload__201'), 201),
        ZENDESK_URL.'/api/v2/tickets' => Http::response(zendeskFixture('create_ticket__201'), 201),
    ]);
}

/** O chamado que foi para o Zendesk (o corpo do `POST /api/v2/tickets`). */
function sentTicket(): array
{
    $requests = Http::recorded(fn (Request $request): bool => $request->url() === ZENDESK_URL.'/api/v2/tickets');
    expect($requests)->toHaveCount(1);

    return $requests->first()[0]->data()['ticket'];
}

it('Pedir Suporte sem anexo: abre o chamado como o legado e grava o pedido', function (): void {
    fakeZendesk();

    $this->actingAs($this->student)->postJson(supportUrl($this->lesson), ['message' => 'Não consigo abrir o arquivo'])
        ->assertCreated()
        ->assertJsonPath('data.lesson_id', $this->lesson)
        ->assertJsonPath('data.has_attachment', false);

    expect(sentTicket())->toBe([
        'subject' => 'Dúvida Aluno  Curso: [Bordado Livre] Aula: [Ponto atrás] Modulo: [Primeiros pontos] Aluno: [Maria Aluna]',
        'comment' => ['body' => "Curso: Bordado Livre\nAluno: Maria Aluna\nEmail: maria@example.com\nAula: Ponto atrás\n\n\nNão consigo abrir o arquivo"],
        'requester' => ['name' => 'Maria Aluna', 'email' => 'maria@example.com'],
        'custom_fields' => [['id' => 80380547, 'value' => $this->student->id]],
    ]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('agente@example.com/token:token-de-teste')));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/uploads'));

    $row = DB::table('academy_support_requests')->sole();
    expect($row->user_id)->toBe($this->student->id)
        ->and($row->course_id)->toBe($this->course->id)
        ->and($row->lesson_id)->toBe($this->lesson)
        ->and($row->message)->toBe('Não consigo abrir o arquivo')
        ->and($row->attachment)->toBeNull();
});

it('Pedir Suporte com anexo: o arquivo vai dentro do chamado e para support/', function (): void {
    fakeZendesk();
    $image = UploadedFile::fake()->image('Print da Tela.PNG');

    $this->actingAs($this->student)->post(supportUrl($this->lesson), ['message' => 'Segue o print', 'attachment' => $image], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.has_attachment', true);

    Http::assertSent(fn (Request $request): bool => $request->url() === ZENDESK_URL.'/api/v2/uploads?filename=Print%20da%20Tela.PNG'
        && $request->hasHeader('Content-Type', 'image/png')
        && $request->body() === $image->getContent());
    expect(sentTicket()['comment']['uploads'])->toBe(['LXJdriewLBP8JrtzzkN7Ne4k6']);

    $name = DB::table('academy_support_requests')->value('attachment');
    expect($name)->toMatch('/^[0-9a-f]{32}\.png$/');
    Storage::disk('academy')->assertExists("support/{$name}");
});

it('Zendesk fora do ar, recusando ou sem cadastro: 503 e nada gravado', function (Closure $arrange): void {
    $arrange();
    $image = UploadedFile::fake()->image('print.png');

    $this->actingAs($this->student)->post(supportUrl($this->lesson), ['message' => 'oi', 'attachment' => $image], ['Accept' => 'application/json'])
        ->assertStatus(503)
        ->assertJsonPath('code', 'CONTACT_UNAVAILABLE');
    $this->actingAs($this->student)->postJson('/api/contact', ['message' => 'oi'])
        ->assertStatus(503)
        ->assertJsonPath('code', 'CONTACT_UNAVAILABLE');

    expect(DB::table('academy_support_requests')->count())->toBe(0)
        ->and(Storage::disk('academy')->allFiles())->toBe([]);
})->with([
    'chamado recusado' => fn (): Closure => fn () => Http::fake([
        ZENDESK_URL.'/api/v2/uploads*' => Http::response(zendeskFixture('upload__201'), 201),
        ZENDESK_URL.'/api/v2/tickets' => Http::response(['error' => 'RecordInvalid'], 422),
    ]),
    'anexo recusado' => fn (): Closure => fn () => Http::fake([
        ZENDESK_URL.'/*' => Http::response(['error' => 'Unauthorized'], 401),
    ]),
    'sem resposta' => fn (): Closure => fn () => Http::fake(fn () => throw new ConnectionException('timeout')),
    'sem cadastro no admin' => fn (): Closure => function (): void {
        Http::fake();
        DB::table('site_integrations')->delete();
    },
    'cadastro sem token' => fn (): Closure => function (): void {
        Http::fake();
        SiteIntegration::query()->where('integration', 'zendesk')->sole()->forceFill(['credentials' => ['url' => ZENDESK_URL, 'email' => 'agente@example.com']])->save();
    },
]);

it('pede mensagem; o anexo é imagem JPG, PNG ou GIF de até 20 MB', function (array $body, string $field): void {
    fakeZendesk();

    $this->actingAs($this->student)->post(supportUrl($this->lesson), $body, ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(DB::table('academy_support_requests')->count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'sem mensagem' => fn (): array => [['message' => ''], 'message'],
    'anexo grande' => fn (): array => [['message' => 'oi', 'attachment' => UploadedFile::fake()->image('a.jpg')->size(20481)], 'attachment'],
    'anexo que não é imagem' => fn (): array => [['message' => 'oi', 'attachment' => UploadedFile::fake()->create('a.zip', 10, 'application/zip')], 'attachment'],
]);

it('aula de outro curso é 404 e matrícula vencida é 403, sem chamado', function (): void {
    fakeZendesk();
    $otherLesson = addLesson(addModule(makeCourse()));
    $this->actingAs($this->student)->postJson(supportUrl($otherLesson), ['message' => 'oi'])->assertNotFound();
    $this->actingAs($this->student)->postJson(supportUrl($this->lesson, 'outro'), ['message' => 'oi'])->assertNotFound();

    DB::table('academy_enrollments')->update(['expires_at' => now()->subDay()]);
    $this->actingAs($this->student)->postJson(supportUrl($this->lesson), ['message' => 'oi'])->assertForbidden();

    expect(DB::table('academy_support_requests')->count())->toBe(0);
    Http::assertNothingSent();
});

it('Fale Conosco: abre o chamado como o legado', function (): void {
    fakeZendesk();

    $this->actingAs($this->student)->postJson('/api/contact', ['message' => ''])->assertUnprocessable();
    $this->actingAs($this->student)->postJson('/api/contact', ['message' => 'Quero saber das turmas'])
        ->assertOk()
        ->assertExactJson(['data' => ['done' => true]]);

    expect(sentTicket())->toBe([
        'subject' => 'FALE CONOSCO ACADEMY',
        'comment' => ['body' => 'Quero saber das turmas'],
        'requester' => ['name' => 'Maria Aluna', 'email' => 'maria@example.com'],
        'custom_fields' => [['id' => 80380547, 'value' => $this->student->id]],
    ]);
});

it('sem login é 401', function (): void {
    fakeZendesk();

    $this->postJson(supportUrl($this->lesson), ['message' => 'oi'])->assertUnauthorized();
    $this->postJson('/api/contact', ['message' => 'oi'])->assertUnauthorized();
    Http::assertNothingSent();
});
