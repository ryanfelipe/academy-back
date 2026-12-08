<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Storage\StoreImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Minha Conta: os dados da conta da loja que o aluno vê e edita.
 *
 * @mixin User
 */
final class AccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            /** @var string O e-mail da conta; não muda pelo Academy */
            'email' => $this->email,
            'cpf' => $this->cpf,
            'phone' => $this->phone,
            /** @var string|null A foto da conta, a mesma da loja; sem foto, `null` */
            'avatar_url' => StoreImageUrl::of($this->avatar_path),
        ];
    }
}
