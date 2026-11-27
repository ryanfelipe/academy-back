<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resposta de todo DELETE: `{"data": {"deleted": true}}`, a mesma em toda a
 * API. Não devolve o que foi apagado nem a lista que sobrou; quem precisa do
 * estado novo pede de novo.
 */
final class DeletedResource extends JsonResource
{
    public function __construct()
    {
        parent::__construct(null);
    }

    /**
     * @return array<string, bool>
     */
    public function toArray(Request $request): array
    {
        return [
            'deleted' => true,
        ];
    }
}
