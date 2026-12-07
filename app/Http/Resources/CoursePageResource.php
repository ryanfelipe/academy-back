<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A página do curso: o cabeçalho e os módulos com as aulas.
 *
 * @property array{
 *     enrollment: Enrollment,
 *     course: Course,
 *     completed_lesson_ids: list<int>,
 *     locked_module_ids: list<int>,
 *     progress_percent: int,
 *     last_lesson_id: int|null,
 * } $resource
 */
final class CoursePageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $course = $this->resource['course'];
        $lessons = $course->modules->flatMap(fn (Module $module) => $module->lessons);
        $completed = $this->resource['completed_lesson_ids'];
        $locked = $this->resource['locked_module_ids'];

        return [
            'slug' => $course->slug,
            'name' => $course->name,
            /** @var string|null O professor; vazio, o front não mostra a linha. */
            'instructor_name' => $course->instructor_name,
            /** @var int */
            'lessons_count' => $lessons->count(),
            /** @var int */
            'modules_count' => $course->modules->count(),
            /** @var int A soma da duração das aulas, em horas inteiras. */
            'hours' => (int) round($lessons->sum('duration_seconds') / 3600),
            /** @var int As aulas com desafio. */
            'challenges_count' => $lessons->where('has_challenge', true)->count(),
            /** @var int Os dias até o fim do acesso. */
            'days_left' => max(0, (int) now()->diffInDays($this->resource['enrollment']->expires_at)),
            /** @var int De 0 a 100. */
            'progress_percent' => $this->resource['progress_percent'],
            /** @var int|null A aula que abre sem aula na URL: a última vista, ou a primeira. Curso sem aula, `null`. */
            'last_lesson_id' => $this->resource['last_lesson_id'],
            'modules' => $course->modules->map(fn (Module $module): array => [
                'id' => $module->id,
                'name' => $module->name,
                /** @var bool Travado até o aluno completar o módulo anterior (liberar em ordem). */
                'is_locked' => in_array($module->id, $locked, true),
                'lessons' => $module->lessons->map(fn (Lesson $lesson): array => [
                    'id' => $lesson->id,
                    'name' => $lesson->name,
                    /** @var int */
                    'duration_seconds' => $lesson->duration_seconds,
                    /** @var bool */
                    'is_completed' => in_array($lesson->id, $completed, true),
                ])->all(),
            ])->all(),
        ];
    }
}
