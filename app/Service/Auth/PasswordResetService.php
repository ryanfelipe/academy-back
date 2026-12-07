<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Models\User;
use App\Support\Sistemb\SistembEmails;
use Illuminate\Support\Facades\Password;

/**
 * Esqueci a senha do Academy: o mesmo da loja (Ryan, 2026-12-07). O broker do
 * Laravel guarda o token em hash na `password_reset_tokens` (a mesma tabela da
 * loja, uma linha por e-mail), e o link vai pela fila de e-mails do sistemb com
 * o contexto da loja (`PASSWORD_RESET`): mesmo e-mail, e a senha nova se cria
 * na tela da loja. A conta é uma, então a senha vale aqui também, e os logins
 * abertos no Academy caem pelo `auth.session` das rotas (a senha mudou).
 *
 *   - o link vale 5 minutos e há um pedido por e-mail a cada 60 s
 *     (`auth.passwords.users`), como na loja;
 *   - só recebe o link quem pode entrar (matrícula `active`); a resposta é a
 *     mesma para todos, com conta, sem conta, sem matrícula ou esperando os 60 s.
 */
final class PasswordResetService
{
    public function __construct(
        private readonly SistembEmails $emails,
        private readonly StudentAuthService $auth,
    ) {}

    public function sendLink(string $email): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! $this->auth->canSignIn($user)) {
            return;
        }

        Password::broker()->sendResetLink(['email' => $email], function (User $user, string $token): void {
            $this->emails->passwordReset($user, $token);
        });
    }
}
