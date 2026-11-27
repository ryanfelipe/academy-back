<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Models\User;
use App\Support\Sistemb\SistembEmails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * Esqueci a senha do Academy: o link vai pela fila `emails` do sistemb-back
 * (contexto ACADEMY_PASSWORD_RESET), só para quem pode entrar, e a resposta é
 * sempre a mesma. A senha nova é a da conta da loja.
 */

beforeEach(function (): void {
    createUsersTable();
    createEnrollmentsTable();
    createPasswordResetTokensTable();
    createJobsTable();
    createPersonalAccessTokensTable();
});

/** As mensagens que o academy-back pôs na fila de e-mails do sistemb. */
function queuedEmails(): array
{
    return DB::table('jobs')->where('queue', SistembEmails::QUEUE)->pluck('payload')
        ->map(fn (string $payload): array => json_decode($payload, true))
        ->all();
}

function requestResetToken(User $student): string
{
    test()->postJson('/api/auth/forgot-password', ['email' => $student->email])->assertOk();

    return queuedEmails()[0]['data']['params']['token'];
}

it('põe o link do aluno na fila de e-mails do sistemb', function (): void {
    $student = makeCustomer();
    enroll($student);

    $this->postJson('/api/auth/forgot-password', ['email' => $student->email])
        ->assertOk()
        ->assertExactJson(['data' => ['done' => true]]);

    $emails = queuedEmails();
    expect($emails)->toHaveCount(1)
        ->and($emails[0]['job'])->toBe('App\Jobs\SendTransactionalEmail@handle')
        ->and($emails[0]['data']['context'])->toBe('ACADEMY_PASSWORD_RESET')
        ->and($emails[0]['data']['reference_id'])->toBe($student->id)
        ->and($emails[0]['data']['params']['expires_in_minutes'])->toBe(5)
        ->and($emails[0]['data']['params']['token'])->toBeString()->not->toBeEmpty();
});

it('responde igual e não manda nada para quem não pode entrar', function (?EnrollmentStatus $status): void {
    $customer = makeCustomer();

    if ($status !== null) {
        enroll($customer, $status);
    }

    $this->postJson('/api/auth/forgot-password', ['email' => $customer->email])
        ->assertOk()
        ->assertExactJson(['data' => ['done' => true]]);

    $this->postJson('/api/auth/forgot-password', ['email' => 'ninguem@example.com'])
        ->assertOk()
        ->assertExactJson(['data' => ['done' => true]]);

    expect(queuedEmails())->toBe([]);
})->with([
    'sem matrícula' => [null],
    'só cancelada' => [EnrollmentStatus::Canceled],
    'só interrompida' => [EnrollmentStatus::Interrupted],
]);

it('um pedido por e-mail a cada 60 s, com a mesma resposta', function (): void {
    $student = makeCustomer();
    enroll($student);

    $this->postJson('/api/auth/forgot-password', ['email' => $student->email])->assertOk();
    $this->postJson('/api/auth/forgot-password', ['email' => $student->email])
        ->assertOk()
        ->assertExactJson(['data' => ['done' => true]]);

    expect(queuedEmails())->toHaveCount(1);
});

it('a senha nova vale para o login, em minúsculas, e o link não vale de novo', function (): void {
    $student = makeCustomer(['legacy_password' => 'senha-antiga']);
    enroll($student);
    $token = requestResetToken($student);

    $this->postJson('/api/auth/reset-password', [
        'token' => $token,
        'email' => $student->email,
        'password' => 'Nova-Senha-1',
        'password_confirmation' => 'Nova-Senha-1',
    ])->assertOk()->assertExactJson(['data' => ['done' => true]]);

    $student->refresh();
    expect(Hash::check('nova-senha-1', $student->password))->toBeTrue()
        ->and($student->legacy_password)->toBeNull();

    $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => 'NOVA-SENHA-1'])->assertOk();

    $this->postJson('/api/auth/reset-password', [
        'token' => $token,
        'email' => $student->email,
        'password' => 'outra-senha',
        'password_confirmation' => 'outra-senha',
    ])->assertStatus(410)->assertJsonPath('code', 'PASSWORD_RESET_LINK_INVALID');
});

it('a senha nova derruba os logins abertos na loja, só os dessa conta', function (): void {
    $student = makeCustomer();
    enroll($student);
    $other = makeCustomer();
    $storeLogin = fn (User $user, string $token): array => [
        'tokenable_type' => 'App\Models\User',
        'tokenable_id' => $user->id,
        'name' => 'store',
        'token' => $token,
    ];
    DB::table('personal_access_tokens')->insert([$storeLogin($student, 'a'), $storeLogin($student, 'b'), $storeLogin($other, 'c')]);

    $this->postJson('/api/auth/reset-password', [
        'token' => requestResetToken($student),
        'email' => $student->email,
        'password' => 'nova-senha',
        'password_confirmation' => 'nova-senha',
    ])->assertOk();

    expect(DB::table('personal_access_tokens')->pluck('tokenable_id')->all())->toBe([$other->id]);
});

it('link inválido, vencido ou de outro e-mail é 410 PASSWORD_RESET_LINK_INVALID', function (): void {
    $student = makeCustomer();
    enroll($student);
    $other = makeCustomer();
    enroll($other);
    $token = requestResetToken($student);
    $newPassword = ['password' => 'nova-senha', 'password_confirmation' => 'nova-senha'];

    $this->postJson('/api/auth/reset-password', ['token' => 'inventado', 'email' => $student->email, ...$newPassword])
        ->assertStatus(410)
        ->assertExactJson(['code' => 'PASSWORD_RESET_LINK_INVALID', 'message' => 'This password reset link is invalid or has expired.']);

    $this->postJson('/api/auth/reset-password', ['token' => $token, 'email' => $other->email, ...$newPassword])
        ->assertStatus(410);

    $this->travel(6)->minutes();

    $this->postJson('/api/auth/reset-password', ['token' => $token, 'email' => $student->email, ...$newPassword])
        ->assertStatus(410);

    expect(Hash::check('segredo123', $student->refresh()->password))->toBeTrue();
});

it('valida a senha nova: confirmação e pelo menos 6 caracteres', function (): void {
    $this->postJson('/api/auth/reset-password', [
        'token' => 'x',
        'email' => 'aluna@example.com',
        'password' => '123',
        'password_confirmation' => '456',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.password.0.rule', 'min')
        ->assertJsonPath('errors.password.1.rule', 'invalid'); // a confirmação (o kit não tem regra própria, igual na loja)
});
