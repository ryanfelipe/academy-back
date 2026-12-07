<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Enrollment;
use App\Support\Storage\AcademyPublicUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Um curso em que o aluno está matriculado.
 *
 * @mixin Enrollment
 */
final class EnrolledCourseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $course = $this->course;

        return [
            'slug' => $course->slug,
            'name' => $course->name,
            /** @var string|null A imagem do cartão; sem imagem, `null`. */
            'card_image_url' => AcademyPublicUrl::of('courses', $course->card_image),
            /** @var int A soma da duração das aulas, em horas inteiras. */
            'hours' => (int) round(((int) $course->lessons_sum_duration_seconds) / 3600),
            /** @var int */
            'lessons_count' => (int) $course->lessons_count,
            /** @var int De 0 a 100. */
            'progress_percent' => $course->studentProgress->first()->progress_percent ?? 0,
            /** @var bool O prazo de acesso passou: o curso não abre, o front mostra o aviso de renovação. */
            'is_expired' => $this->expires_at->isPast(),
            /** @var string|null A página de renovação. */
            'renewal_url' => $course->renewal_url,
        ];
    }
}
