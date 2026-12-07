<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Support\Sistemb\SistembEmails;
use Illuminate\Support\Facades\DB;

/*
 * Esqueci a senha do Academy: o mesmo e-mail da loja (contexto PASSWORD_RESET,
 * pela fila `emails` do sistemb-back), só para quem pode entrar, e a resposta é
 * sempre a mesma. A senha nova se cria na tela da loja.
 */

beforeEach(function (): void {
    createUsersTable();
    createEnrollmentsTable();
    createPasswordResetTokensTable();
    createJobsTable();
});

/** As mensagens que o academy-back pôs na fila de e-mails do sistemb. */
function queuedEmails(): array
{
    return DB::table('jobs')->where('queue', SistembEmails::QUEUE)->pluck('payload')
        ->map(fn (string $payload): array => json_decode($payload, true))
        ->all();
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
        ->and($emails[0]['data']['context'])->toBe('PASSWORD_RESET')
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
