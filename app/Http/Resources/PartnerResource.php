<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Partner;
use App\Support\Storage\AcademyPublicUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Um parceiro da página inicial.
 *
 * @mixin Partner
 */
final class PartnerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            /** @var string|null A foto; sem a variável do storage, `null`. */
            'image_url' => AcademyPublicUrl::of('partners', $this->image_path),
        ];
    }
}
