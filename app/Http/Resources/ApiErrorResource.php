<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\ApiErrorCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O corpo de toda resposta de erro da API, menos a de validação
 * ({@see ValidationErrorResource}): `{code, message}`, sem o envelope `data`.
 * Quem monta é o render global (`bootstrap/app.php`).
 */
final class ApiErrorResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    public function __construct(
        private readonly ApiErrorCode $error,
        private readonly ?string $message = null,
    ) {
        parent::__construct($error);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->error->value,
            /** @var string */
            'message' => $this->message ?? $this->error->message(),
        ];
    }
}
