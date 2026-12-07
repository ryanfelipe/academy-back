<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\DoneResource;
use App\Http\Resources\StudentResource;
use App\Service\Auth\PasswordResetService;
use App\Service\Auth\StudentAuthService;
use Illuminate\Http\Request;

/**
 * Login do aluno (`/api/auth/*`), pela sessão do Laravel (cookie). O
 * `XSRF-TOKEN` vem em toda resposta: o front já o tem desde o primeiro `/auth/me`.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly StudentAuthService $auth,
        private readonly PasswordResetService $passwordReset,
    ) {}

    public function login(Request $request): StudentResource
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $student = $this->auth->login($data['email'], $data['password']);
        $request->session()->regenerate();

        return new StudentResource($student);
    }

    /**
     * Login pelo link de login da administração: troca o código de uso único pela
     * sessão do aluno, como o login. Link que não vale: 401 `LOGIN_LINK_INVALID`.
     */
    public function loginWithLink(Request $request): StudentResource
    {
        $data = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $student = $this->auth->loginWithLink($data['code']);
        $request->session()->regenerate();

        return new StudentResource($student);
    }

    public function logout(Request $request): DoneResource
    {
        $this->auth->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return new DoneResource;
    }

    public function me(Request $request): StudentResource
    {
        return new StudentResource($this->auth->profile($request->user()));
    }

    /** Manda o link da senha nova. A resposta é sempre a mesma: não diz quem tem conta. */
    public function forgotPassword(Request $request): DoneResource
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $this->passwordReset->sendLink($data['email']);

        return new DoneResource;
    }

    /** Senha nova pelo link do e-mail (token + e-mail). Link que não vale: 410. */
    public function resetPassword(Request $request): DoneResource
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $this->passwordReset->reset($data['email'], $data['token'], $data['password']);

        return new DoneResource;
    }
}
