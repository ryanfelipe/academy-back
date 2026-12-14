<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;

/*
 * Login do aluno (`/api/auth/*`). A conta é a da loja, mas só entra quem tem
 * matrícula `active` (no prazo ou vencida). A sessão é a do Laravel (cookie);
 * nos testes o CSRF não é conferido, e a app não reinicia entre as requisições
 * do mesmo teste (o guard diz se a sessão acabou).
 */

beforeEach(function (): void {
    createUsersTable();
    createEnrollmentsTable();
});

it('entra com matrícula ativa e devolve o aluno', function (): void {
    $student = makeCustomer(['name' => 'Maria Bordadeira', 'avatar_path' => 'avatars/7/foto.jpg']);
    enroll($student);

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $student->id,
            'name' => 'Maria Bordadeira',
            'email' => $student->email,
            'avatar_url' => 'https://images.test/avatars/7/foto.jpg',
        ]]);

    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.id', $student->id);
});

it('sem foto, avatar_url é null', function (): void {
    $student = makeCustomer();
    enroll($student);

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])
        ->assertOk()
        ->assertJsonPath('data.avatar_url', null);
});

it('a senha não diferencia maiúsculas, como na loja', function (): void {
    $student = makeCustomer(password: 'Abacaxi123');
    enroll($student);

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'ABACAXI123'])->assertOk();
});

it('a matrícula ativa vencida entra (para ver o aviso de renovação)', function (): void {
    $student = makeCustomer();
    enroll($student, expiresAt: now()->subMonth()->toDateTimeString());

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])->assertOk();
});

it('basta uma matrícula ativa entre outras canceladas', function (): void {
    $student = makeCustomer();
    enroll($student, EnrollmentStatus::Canceled, courseId: 1);
    enroll($student, EnrollmentStatus::Active, courseId: 2);

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])->assertOk();
});

it('sem matrícula ativa é 403 NO_ACTIVE_ENROLLMENT e não fica logado', function (EnrollmentStatus ...$statuses): void {
    $customer = makeCustomer();

    foreach ($statuses as $index => $status) {
        enroll($customer, $status, courseId: $index + 1);
    }

    $this->postJson('/api/auth/login', ['email' => $customer->email, 'password' => 'segredo123'])
        ->assertForbidden()
        ->assertExactJson(['code' => 'NO_ACTIVE_ENROLLMENT', 'message' => 'Only students with an active enrollment can sign in.']);

    $this->assertGuest('web');
})->with([
    'sem matrícula' => [],
    'só cancelada' => [EnrollmentStatus::Canceled],
    'só interrompida' => [EnrollmentStatus::Interrupted],
    'cancelada e interrompida' => [EnrollmentStatus::Canceled, EnrollmentStatus::Interrupted],
]);

it('conta bloqueada é 403 ACCOUNT_BLOCKED, sem o motivo, e não fica logado (CLA-08)', function (): void {
    $student = makeCustomer(['is_blocked' => true, 'blocked_reason' => 'Chargeback']);
    enroll($student);

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])
        ->assertForbidden()
        ->assertExactJson(['code' => 'ACCOUNT_BLOCKED', 'message' => 'This account is blocked.']);
    $this->assertGuest('web');

    // Senha errada segue 401: não revela o bloqueio.
    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'outra-senha'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

it('bloqueado com a sessão aberta: a próxima chamada dá 403 ACCOUNT_BLOCKED e a sessão cai (CLA-08)', function (): void {
    $student = makeCustomer();
    enroll($student);
    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])->assertOk();

    // A equipe bloqueia no sistemb. O guard da próxima requisição relê o aluno do banco.
    $student->forceFill(['is_blocked' => true])->save();
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/auth/me')->assertForbidden()->assertJsonPath('code', 'ACCOUNT_BLOCKED');
    $this->assertGuest('web');
});

it('senha errada é 401 INVALID_CREDENTIALS', function (): void {
    $student = makeCustomer();
    enroll($student);

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'outra-senha'])
        ->assertUnauthorized()
        ->assertExactJson(['code' => 'INVALID_CREDENTIALS', 'message' => 'Invalid email or password.']);

    $this->assertGuest('web');
});

it('senha errada não revela se a pessoa tem matrícula: 401 antes do 403', function (): void {
    $customer = makeCustomer();

    $this->postJson('/api/auth/login', ['email' => $customer->email, 'password' => 'outra-senha'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

it('e-mail sem conta e conta sem senha são 401 INVALID_CREDENTIALS', function (): void {
    $withoutPassword = makeCustomer();
    $withoutPassword->forceFill(['password' => null])->save();
    enroll($withoutPassword);

    $this->postJson('/api/auth/login', ['email' => 'ninguem@example.com', 'password' => 'segredo123'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');

    $this->postJson('/api/auth/login', ['email' => $withoutPassword->email, 'password' => 'segredo123'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

it('valida e-mail e senha', function (): void {
    $this->postJson('/api/auth/login', ['email' => 'nao-e-email'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('errors.email.0.rule', 'email')
        ->assertJsonPath('errors.password.0.rule', 'required');
});

it('sem login, /me é 401 UNAUTHENTICATED', function (): void {
    $this->getJson('/api/auth/me')
        ->assertUnauthorized()
        ->assertExactJson(['code' => 'UNAUTHENTICATED', 'message' => 'Unauthenticated.']);
});

it('sair encerra a sessão', function (): void {
    $student = makeCustomer();
    enroll($student);
    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])->assertOk();

    $this->postJson('/api/auth/logout')->assertOk()->assertExactJson(['data' => ['done' => true]]);

    $this->assertGuest('web');
});

it('a sessão cai quando a senha da conta muda (aqui ou na loja)', function (): void {
    $student = makeCustomer();
    enroll($student);
    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])->assertOk();
    $this->getJson('/api/auth/me')->assertOk();

    // A loja troca a senha. O guard da próxima requisição relê o aluno do banco.
    $student->forceFill(['password' => 'senha-nova-na-loja'])->save();
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('trava o login depois de 6 tentativas por minuto: 429 TOO_MANY_REQUESTS', function (): void {
    $student = makeCustomer();
    enroll($student);

    foreach (range(1, 6) as $attempt) {
        $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'errada'])->assertUnauthorized();
    }

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'segredo123'])
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
});

it('a resposta sem login já traz o XSRF-TOKEN para o front gravar depois', function (): void {
    $this->getJson('/api/auth/me')->assertUnauthorized()->assertCookie('XSRF-TOKEN');
});
