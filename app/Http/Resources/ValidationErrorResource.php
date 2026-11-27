<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\ApiErrorCode;
use App\Enums\ValidationErrorCode;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O corpo da resposta 422: `{code, message, errors}`, sem o envelope `data`.
 * `errors` traz, por campo, um item `{rule, message}` por regra que falhou.
 * Quem monta é o render global (`bootstrap/app.php`).
 */
final class ValidationErrorResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    public function __construct(private readonly Validator $validator)
    {
        parent::__construct($validator);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => ApiErrorCode::ValidationFailed->value,
            /** @var string */
            'message' => ApiErrorCode::ValidationFailed->message(),
            /** @var array<string, list<array{rule: string, message: string}>> */
            'errors' => $this->errorsByField(),
        ];
    }

    /**
     * Casa `$validator->failed()` (as regras, na ordem em que rodaram) com as
     * mensagens do mesmo campo pelo índice — o Validator grava as duas listas na
     * mesma passada. Mensagem sem regra (ex.: `withMessages`) cai em `invalid`.
     *
     * @return array<string, list<array{rule: string, message: string}>>
     */
    private function errorsByField(): array
    {
        $failed = $this->validator->failed();
        $errors = [];

        foreach ($this->validator->errors()->toArray() as $field => $messages) {
            $rules = array_keys($failed[$field] ?? []);

            foreach (array_values($messages) as $index => $message) {
                $errors[$field][] = [
                    'rule' => ValidationErrorCode::fromRule((string) ($rules[$index] ?? ''))->value,
                    'message' => $message,
                ];
            }
        }

        return $errors;
    }
}
