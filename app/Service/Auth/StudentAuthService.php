<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Enums\ApiErrorCode;
use App\Enums\EnrollmentStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\Auth\CustomerPassword;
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
