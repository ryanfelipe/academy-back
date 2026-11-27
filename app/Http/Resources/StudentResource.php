<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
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
            'avatar_url' => $this->avatarUrl(),
        ];
    }

    private function avatarUrl(): ?string
    {
        $baseUrl = config('services.store_images.url');

        if ($this->avatar_path === null || ! is_string($baseUrl) || $baseUrl === '') {
            return null;
        }

        return rtrim($baseUrl, '/').'/'.$this->avatar_path;
    }
}
