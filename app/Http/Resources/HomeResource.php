<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Partner;
use App\Support\Storage\AcademyPublicUrl;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O que a página inicial mostra além dos cursos: o vídeo do topo e os parceiros.
 *
 * @property Collection<int, Partner> $resource
 */
final class HomeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var string|null O vídeo do topo (um arquivo fixo no bucket público). */
            'hero_video_url' => AcademyPublicUrl::of('home', 'video_academy.mp4'),
            /** Os parceiros ativos, na ordem do admin. */
            'partners' => PartnerResource::collection($this->resource),
        ];
    }
}
