<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LessonController;
use Illuminate\Support\Facades\Route;

/*
 * A API do aluno. O prefixo `/api` e o grupo `web` (cookie, sessão e CSRF) vêm
 * do bootstrap/app.php. `auth.session` derruba a sessão quando a senha da
 * conta muda (aqui ou na loja); `not-blocked` derruba a da conta que a equipe
 * bloqueou (CLA-08).
 */

Route::controller(AuthController::class)->prefix('auth')->group(function (): void {
    Route::post('/login', 'login')->middleware('throttle:6,1');
    // O link de login da administração: troca o código de uso único pela sessão.
    Route::post('/login-link', 'loginWithLink')->middleware('throttle:6,1');
    Route::post('/forgot-password', 'forgotPassword')->middleware('throttle:6,1');

    Route::middleware(['auth', 'auth.session', 'not-blocked'])->group(function (): void {
        Route::post('/logout', 'logout');
        Route::get('/me', 'me');
    });
});

Route::controller(CertificateController::class)->prefix('certificates')->group(function (): void {
    // A verificação pública do certificado (o QR do PDF leva a ela): sem login, com limite de tentativas.
    Route::get('/{code}', 'show')->middleware('throttle:20,1');

    Route::middleware(['auth', 'auth.session', 'not-blocked'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{code}/pdf', 'downloadPdf');
    });
});

Route::middleware(['auth', 'auth.session', 'not-blocked'])->group(function (): void {
    Route::controller(HomeController::class)->prefix('home')->group(function (): void {
        Route::get('/', 'show');
    });

    Route::controller(CourseController::class)->prefix('courses')->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{slug}', 'show');
    });

    Route::controller(LessonController::class)->prefix('courses/{slug}/lessons/{lessonId}')->whereNumber('lessonId')->group(function (): void {
        Route::get('/', 'show');
        Route::put('/progress', 'saveProgress');
        Route::put('/rating', 'rate');
        Route::put('/note', 'saveNote');
        Route::get('/materials/{materialId}', 'downloadMaterial')->whereNumber('materialId');
    });

    // Os desafios do aluno na aula com desafio
    Route::controller(ChallengeController::class)->prefix('courses/{slug}/lessons/{lessonId}/challenges')->whereNumber('lessonId')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::delete('/{challengeId}', 'destroy')->whereNumber('challengeId');
        Route::get('/{challengeId}/files/{kind}', 'downloadFile')->whereNumber('challengeId')->whereIn('kind', ['submission', 'preview', 'response']);
    });

    Route::controller(AccountController::class)->prefix('account')->group(function (): void {
        Route::get('/', 'show');
        Route::put('/', 'update');
        Route::post('/avatar', 'updateAvatar');
        Route::delete('/avatar', 'removeAvatar');
    });

    // O Pedir Suporte da aula e o Fale Conosco
    Route::controller(HelpController::class)->group(function (): void {
        Route::post('/courses/{slug}/lessons/{lessonId}/support', 'requestSupport')->whereNumber('lessonId');
        Route::post('/contact', 'contact');
    });
});
