<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use Exception;
use Throwable;

/**
 * O único jeito de um erro de negócio sair da API: `throw new
 * ApiException(ApiErrorCode::X)`. Status e mensagem vêm do enum; a mensagem
 * pode ser especializada quando o detalhe ajuda
 * e `$previous` guarda a causa técnica pro log sem ela chegar ao cliente.
 */
final class ApiException extends Exception
{
    public function __construct(
        public readonly ApiErrorCode $error,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message ?? $error->message(), 0, $previous);
    }
}
