<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use Illuminate\Support\Facades\DB;

/*
 * Login pelo link de login (`POST /api/auth/login-link`): a administração gera,
 * no sistemb, um código de uso único pra entrar na conta de um aluno sem a senha
 * dele. Aqui o código é trocado pela sessão. A porta é a do login: só entra quem
 * tem matrícula `active`.
 */

beforeEach(function (): void {
    createUsersTable();
    createEnrollmentsTable();
    createLoginLinksTable();
});

it('troca o código pela sessão do aluno e marca o link como usado', function (): void {
    $student = makeCustomer(['name' => 'Maria Bordadeira']);
    enroll($student);
    $code = insertLoginLink($student);

    $this->postJson('/api/auth/login-link', ['code' => $code])
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $student->id,
            'name' => 'Maria Bordadeira',
            'email' => $student->email,
            'avatar_url' => null,
        ]]);

    expect(DB::table('login_links')->value('used_at'))->not->toBeNull();
    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.id', $student->id);
});

it('entra na conta sem senha (a migrada do legado), que o login recusa', function (): void {
    $student = makeCustomer();
    $student->forceFill(['password' => null])->save();
    enroll($student);

    $this->postJson('/api/auth/login-link', ['code' => insertLoginLink($student)])->assertOk();
    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.id', $student->id);
});

it('o código vale uma vez só', function (): void {
    $student = makeCustomer();
    enroll($student);
    $code = insertLoginLink($student);

    $this->postJson('/api/auth/login-link', ['code' => $code])->assertOk();
    $this->postJson('/api/auth/logout')->assertOk();

    $this->postJson('/api/auth/login-link', ['code' => $code])
        ->assertUnauthorized()
        ->assertExactJson(['code' => 'LOGIN_LINK_INVALID', 'message' => 'This login link is invalid, expired or already used.']);
    $this->assertGuest('web');
});

it('vencido, desconhecido ou de outro destino é 401 LOGIN_LINK_INVALID e não fica logado', function (): void {
    $student = makeCustomer();
    enroll($student);
    $codes = [
        'vencido' => insertLoginLink($student, ['expires_at' => now()->subSecond()]),
        'do seller' => insertLoginLink($student, ['destination' => 'seller']),
        'da loja' => insertLoginLink($student, ['destination' => 'store', 'site_id' => 1]),
        'desconhecido' => 'codigo-que-nao-existe',
    ];

    foreach ($codes as $code) {
        $this->postJson('/api/auth/login-link', ['code' => $code])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'LOGIN_LINK_INVALID');
    }

    $this->assertGuest('web');
    expect(DB::table('login_links')->whereNotNull('used_at')->count())->toBe(0);
});

it('sem matrícula ativa é 403 NO_ACTIVE_ENROLLMENT, como no login, e o código fica gasto', function (EnrollmentStatus ...$statuses): void {
    $customer = makeCustomer();

    foreach ($statuses as $index => $status) {
        enroll($customer, $status, courseId: $index + 1);
    }

    $this->postJson('/api/auth/login-link', ['code' => insertLoginLink($customer)])
        ->assertForbidden()
        ->assertJsonPath('code', 'NO_ACTIVE_ENROLLMENT');

    $this->assertGuest('web');
    expect(DB::table('login_links')->value('used_at'))->not->toBeNull();
})->with([
    'sem matrícula' => [],
    'só cancelada' => [EnrollmentStatus::Canceled],
    'só interrompida' => [EnrollmentStatus::Interrupted],
]);

it('conta bloqueada é 403 ACCOUNT_BLOCKED, como no login, e não fica logado (CLA-08)', function (): void {
    $student = makeCustomer(['is_blocked' => true]);
    enroll($student);

    $this->postJson('/api/auth/login-link', ['code' => insertLoginLink($student)])
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_BLOCKED');

    $this->assertGuest('web');
});

it('a matrícula ativa vencida entra, como no login', function (): void {
    $student = makeCustomer();
    enroll($student, expiresAt: now()->subMonth()->toDateTimeString());

    $this->postJson('/api/auth/login-link', ['code' => insertLoginLink($student)])->assertOk();
});

it('pede o código', function (): void {
    $this->postJson('/api/auth/login-link', [])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0.rule', 'required');
});
