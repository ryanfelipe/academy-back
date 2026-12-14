<?php

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Http\Middleware\EnsureAccountNotBlocked;
use App\Http\Resources\ApiErrorResource;
use App\Http\Resources\ValidationErrorResource;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // A API do aluno, pela sessão do Laravel em cookie, sem Sanctum, como
            // os painéis do sistemb-back (Ryan, 2026-11-26): o grupo `web` traz o
            // cookie, a sessão e o CSRF (que grava o `XSRF-TOKEN` em toda resposta).
            Route::middleware('web')
                ->prefix('api')
                ->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Em produção a API só recebe tráfego pelo proxy: confia nele pra ler o
        // IP real do `X-Forwarded-For` (o limite de tentativas do login é por IP).
        $middleware->trustProxies(at: '*');

        // API sem página de login: rota com `auth` sem login dá 401, não 500
        // "Route [login] not defined".
        $middleware->redirectGuestsTo(fn (): ?string => null);

        // Conta bloqueada pela equipe perde a sessão na próxima chamada (CLA-08).
        $middleware->alias(['not-blocked' => EnsureAccountNotBlocked::class]);

        // Sem CORS (Ryan, 2026-12-05): o academy-front chama a API no `/api` do
        // próprio endereço, então nenhum navegador chama de outra origem. Sem o
        // HandleCors, a resposta não sai com `Access-Control-Allow-*`.
        $middleware->remove(HandleCors::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API pura: toda exceção renderiza JSON, mesmo com Accept: text/html.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);

        // Erro de negócio não é falha da aplicação: fica fora do log.
        $exceptions->dontReport(ApiException::class);

        // Toda resposta não-2xx das rotas api/* é {code, message} (ApiErrorResource),
        // mais `errors` na validação (ValidationErrorResource). Nunca stack trace,
        // SQL, model ou mensagem de exceção interna. Fora de api/* devolve null e o
        // padrão do framework segue.
        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $error = fn (ApiErrorCode $code, ?string $message = null, ?int $status = null): JsonResponse => (new ApiErrorResource($code, $message))
                ->response($request)
                ->setStatusCode($status ?? $code->status());

            if ($e instanceof ValidationException) {
                return (new ValidationErrorResource($e->validator))->response($request)->setStatusCode($e->status);
            }

            if ($e instanceof ApiException) {
                return $error($e->error, $e->getMessage());
            }

            if ($e instanceof AuthenticationException) {
                return $error(ApiErrorCode::Unauthenticated);
            }

            // ModelNotFound, AuthorizationException e TokenMismatch já chegam aqui
            // convertidas em HttpException (404, 403, 419) pelo handler do framework.
            if ($e instanceof HttpExceptionInterface) {
                return $error(ApiErrorCode::fromHttpStatus($e->getStatusCode()), status: $e->getStatusCode());
            }

            return $error(ApiErrorCode::InternalError);
        });
    })->create();
