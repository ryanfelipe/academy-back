<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Todo erro que a API devolve, num lugar só. O `value` é o `code` da resposta
 * — o contrato com o front, que traduz por ele; `message()` é o fallback, em
 * inglês. Os `match` não têm `default` de propósito: case novo sem status ou
 * mensagem quebra no teste que percorre todos.
 *
 * Política de status: 422 só validação de campo; 409 estado que não permite a
 * operação; 404 não existe (inclusive recurso de outro cliente); 401 sem login
 * ou credencial inválida; 503 serviço externo sem resposta.
 */
enum ApiErrorCode: string
{
    // Genéricos — quem emite é o render do bootstrap/app.php.
    case ValidationFailed = 'VALIDATION_FAILED';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case CsrfTokenMismatch = 'CSRF_TOKEN_MISMATCH';
    case TooManyRequests = 'TOO_MANY_REQUESTS';
    case HttpError = 'HTTP_ERROR';
    case InternalError = 'INTERNAL_ERROR';

    // De negócio — lançados como `ApiException`. Acrescente os do projeto aqui,
    // com o status e a mensagem nos dois `match`.
    case InvalidCredentials = 'INVALID_CREDENTIALS';
    case LoginLinkInvalid = 'LOGIN_LINK_INVALID';
    case NoActiveEnrollment = 'NO_ACTIVE_ENROLLMENT';
    case AccountBlocked = 'ACCOUNT_BLOCKED';
    case EnrollmentExpired = 'ENROLLMENT_EXPIRED';
    case LessonLocked = 'LESSON_LOCKED';
    case ContactUnavailable = 'CONTACT_UNAVAILABLE';

    public function status(): int
    {
        return match ($this) {
            self::HttpError => 400,
            self::Unauthenticated, self::InvalidCredentials, self::LoginLinkInvalid => 401,
            self::Forbidden, self::NoActiveEnrollment, self::AccountBlocked, self::EnrollmentExpired, self::LessonLocked => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::CsrfTokenMismatch => 419,
            self::ValidationFailed => 422,
            self::TooManyRequests => 429,
            self::InternalError => 500,
            self::ContactUnavailable => 503,
        };
    }

    /**
     * O código de um erro HTTP que o framework lançou (`abort(404)`, model não
     * encontrado, throttle…). O status da resposta continua o original.
     */
    public static function fromHttpStatus(int $status): self
    {
        return match ($status) {
            401 => self::Unauthenticated,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            419 => self::CsrfTokenMismatch,
            429 => self::TooManyRequests,
            default => self::HttpError,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::ValidationFailed => 'Invalid data.',
            self::Unauthenticated => 'Unauthenticated.',
            self::Forbidden => 'Forbidden.',
            self::NotFound => 'Resource not found.',
            self::MethodNotAllowed => 'Method not allowed.',
            self::CsrfTokenMismatch => 'CSRF token mismatch.',
            self::TooManyRequests => 'Too many requests. Try again in a moment.',
            self::HttpError => 'Request error.',
            self::InternalError => 'Internal error. Try again.',
            self::InvalidCredentials => 'Invalid email or password.',
            self::LoginLinkInvalid => 'This login link is invalid, expired or already used.',
            self::NoActiveEnrollment => 'Only students with an active enrollment can sign in.',
            self::AccountBlocked => 'This account is blocked.',
            self::EnrollmentExpired => 'Your access to this course has expired.',
            self::LessonLocked => 'This lesson unlocks after you finish the previous module.',
            self::ContactUnavailable => 'Contact service unavailable. Try again.',
        };
    }
}
