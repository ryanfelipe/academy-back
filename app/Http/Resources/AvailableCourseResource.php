<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Course;
use App\Support\Storage\AcademyPublicUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Um curso da vitrine que o aluno ainda não tem.
 *
 * @mixin Course
 */
final class AvailableCourseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            /** @var string|null A imagem do cartão; sem imagem, `null`. */
            'card_image_url' => AcademyPublicUrl::of('courses', $this->card_image),
            /** @var string|null A página de venda. */
            'enrollment_url' => $this->enrollment_url,
        ];
    }
}
