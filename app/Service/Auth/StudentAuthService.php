<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Enums\ApiErrorCode;
use App\Enums\EnrollmentStatus;
use App\Exceptions\ApiException;
use App\Models\LoginLink;
use App\Models\User;
use App\Support\Auth\CustomerPassword;
use App\Support\Auth\LoginLinkCode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Entrar e sair da área do aluno, pela sessão do Laravel (guard `web`).
 *
 * A conta é a da loja (Ryan, 2026-11-26), mas só entra quem tem pelo menos uma
 * matrícula `active`, no prazo ou vencida: a vencida entra para ver o aviso de
 * renovação; a cancelada e a interrompida não abrem a porta.
 */
final class StudentAuthService
{
    /** O destino dos links de login que são do Academy (`login_links.destination`). */
    private const LOGIN_LINK_DESTINATION = 'academy';

    public function login(string $email, string $password): User
    {
        $user = User::query()->where('email', $email)->first();

        // A senha antes da matrícula: senha errada não revela quem é aluno.
        if ($user === null || $user->password === null || ! Hash::check(CustomerPassword::normalize($password), $user->password)) {
            throw new ApiException(ApiErrorCode::InvalidCredentials);
        }

        if (! $this->canSignIn($user)) {
            throw new ApiException(ApiErrorCode::NoActiveEnrollment);
        }

        Auth::guard('web')->login($user);

        return $user;
    }

    /**
     * Entra pelo link de login (Ryan, 2026-12-07): o código de uso único que a
     * administração gera, no sistemb, pra entrar na conta de um aluno sem a senha
     * dele. O acesso é o de um login comum.
     *
     * Marca o código como usado numa escrita só (de dois cliques ao mesmo tempo, um
     * entra). Usado, vencido, desconhecido ou de outro destino é 401
     * `LOGIN_LINK_INVALID`. A porta é a do login: sem matrícula ativa, 403
     * `NO_ACTIVE_ENROLLMENT`, e o código fica gasto.
     */
    public function loginWithLink(string $code): User
    {
        $codeHash = LoginLinkCode::hash($code);

        $claimed = LoginLink::query()
            ->where('code_hash', $codeHash)
            ->where('destination', self::LOGIN_LINK_DESTINATION)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->update(['used_at' => now()]);

        if ($claimed !== 1) {
            throw new ApiException(ApiErrorCode::LoginLinkInvalid);
        }

        $link = LoginLink::query()->where('code_hash', $codeHash)->firstOrFail();
        $user = User::query()->findOrFail($link->user_id);

        if (! $this->canSignIn($user)) {
            throw new ApiException(ApiErrorCode::NoActiveEnrollment);
        }

        Auth::guard('web')->login($user);

        return $user;
    }

    public function logout(): void
    {
        Auth::guard('web')->logout();
    }

    /** Quem está logado (o `/me`). */
    public function profile(User $user): User
    {
        return $user;
    }

    /** Pode entrar no Academy: tem pelo menos uma matrícula `active`, no prazo ou vencida. */
    public function canSignIn(User $user): bool
    {
        return $user->enrollments()->where('status', EnrollmentStatus::Active)->exists();
    }
}
