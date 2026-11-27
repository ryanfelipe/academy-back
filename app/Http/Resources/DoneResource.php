<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resposta de toda ação sem retorno (registrar uma visita, sair, esqueci a
 * senha…): `{"data": {"done": true}}`, a mesma em toda a API — irmão do
 * {@see DeletedResource}. Quem precisa do estado novo pede de novo.
 */
final class DoneResource extends JsonResource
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
            'done' => true,
        ];
    }
}
