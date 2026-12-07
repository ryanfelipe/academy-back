<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LessonProgress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O progresso da aula depois de gravado, para o front atualizar a aula e o curso.
 *
 * @property array{progress: LessonProgress, course_progress_percent: int} $resource
 */
final class LessonProgressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var int De 0 a 100. */
            'watched_percent' => min(100, $this->resource['progress']->watched_buckets_count),
            /** @var bool */
            'is_completed' => $this->resource['progress']->is_completed,
            /** @var int De 0 a 100. */
            'course_progress_percent' => $this->resource['course_progress_percent'],
        ];
    }
}
