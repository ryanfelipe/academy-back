<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\Auth\CustomerPassword;
use App\Support\Sistemb\SistembEmails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Esqueci a senha do Academy, por link no e-mail (Ryan, 2026-11-26). É o
 * mecanismo padrão do Laravel, como na loja: o broker guarda o token em hash na
 * `password_reset_tokens` (a mesma tabela da loja, uma linha por e-mail). Só o
 * envio muda: o link vai pela fila de e-mails do sistemb
 * (`ACADEMY_PASSWORD_RESET`) e abre a tela do academy-front.
 *
 *   - o link vale 5 minutos e há um pedido por e-mail a cada 60 s
 *     (`auth.passwords.users`), como na loja;
 *   - só recebe o link quem pode entrar (matrícula `active`); a resposta é a
 *     mesma para todos, com conta, sem conta, sem matrícula ou esperando os 60 s;
 *   - a senha nova é a da conta da loja também (a conta é uma), vai em
 *     minúsculas como no login e derruba os logins abertos: os da loja aqui, os
 *     do Academy pelo `auth.session` das rotas (a senha mudou).
 */
final class PasswordResetService
{
    /** A classe do cliente no store-back, como o Sanctum de lá grava nos tokens. */
    private const STORE_USER_CLASS = 'App\Models\User';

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
            $this->emails->academyPasswordReset($user, $token);
        });
    }

    /** Link inválido, já usado, vencido ou de e-mail sem conta: 410, tudo igual. */
    public function reset(string $email, string $token, string $password): void
    {
        $status = Password::broker()->reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            fn (User $user, string $password) => $this->changePassword($user, $password),
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException(ApiErrorCode::PasswordResetLinkInvalid);
        }
    }

    private function changePassword(User $user, string $password): void
    {
        $user->forceFill([
            'password' => CustomerPassword::normalize($password),
            'legacy_password' => null,
            'remember_token' => Str::random(60),
        ])->save();

        // Os logins abertos na loja caem também, como quando a senha muda lá
        // (store-back, ProfileService::changePassword). Os tokens são do Sanctum
        // da loja, que este projeto não tem: sem model aqui, por isso o DB::table.
        DB::table('personal_access_tokens')
            ->where('tokenable_type', self::STORE_USER_CLASS)
            ->where('tokenable_id', $user->id)
            ->delete();
    }
}
