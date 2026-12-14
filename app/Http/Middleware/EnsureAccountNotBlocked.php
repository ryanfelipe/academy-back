<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cliente bloqueado pela equipe sai na hora (Ryan, 2026-12-13, CLA-08): a conta
 * bloqueada no sistemb perde a sessão na próxima chamada logada, com 403
 * `ACCOUNT_BLOCKED`. Conferido a cada chamada porque a sessão do academy fica na
 * tabela `sessions`, a mesma do painel do seller: o sistemb não pode apagá-la pelo
 * `user_id` sem tirar o seller do painel dele.
 */
final class EnsureAccountNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_blocked) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new ApiException(ApiErrorCode::AccountBlocked);
        }

        return $next($request);
    }
}
