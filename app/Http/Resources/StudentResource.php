<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Storage\StoreImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O aluno logado: a conta da loja.
 *
 * @mixin User
 */
final class StudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            /** @var string|null A foto da conta, a mesma da loja; sem foto, `null` (o front mostra a padrão). */
            'avatar_url' => StoreImageUrl::of($this->avatar_path),
        ];
    }
}
