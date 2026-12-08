<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SupportRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O pedido de suporte gravado.
 *
 * @mixin SupportRequest
 */
final class SupportRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lesson_id' => $this->lesson_id,
            /** @var bool O aluno mandou um anexo */
            'has_attachment' => $this->attachment !== null,
            'sent_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
