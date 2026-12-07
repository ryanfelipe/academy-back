<?php

declare(strict_types=1);

namespace App\Service\Course;

use App\Models\Course;
use App\Models\CourseProgress;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\User;

/**
 * A página do curso: o cabeçalho, os módulos com as aulas e o que o aluno já
 * completou. Sem aula na URL, o front abre a última aula vista (a de
 * `last_viewed_at` mais recente com posição gravada, como no academy de hoje);
 * nunca viu nenhuma, a primeira.
 *
 * Liberar módulos em ordem (`sequential_release` + `min_module_progress`,
 * decisão 11): o módulo só abre quando o anterior tem esse percentual de aulas
 * completas; um módulo travado trava os seguintes. Desligado em todos os cursos
 * hoje.
 */
final class CoursePageService
{
    public function __construct(
        private readonly CourseAccessService $access,
    ) {}

    /**
     * @return array{
     *     enrollment: Enrollment,
     *     course: Course,
     *     completed_lesson_ids: list<int>,
     *     locked_module_ids: list<int>,
     *     progress_percent: int,
     *     last_lesson_id: int|null,
     * }
     */
    public function show(User $student, string $courseSlug): array
    {
        $enrollment = $this->access->activeEnrollment($student, $courseSlug);
        $course = $enrollment->course;
        $course->load(['modules.lessons' => fn ($lessons) => $lessons->select(['id', 'module_id', 'name', 'position', 'duration_seconds', 'has_challenge'])]);

        $lessonIds = $course->modules->flatMap(fn (Module $module) => $module->lessons->pluck('id'))->all();
        $completedLessonIds = LessonProgress::query()
            ->where('user_id', $student->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('is_completed', true)
            ->pluck('lesson_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return [
            'enrollment' => $enrollment,
            'course' => $course,
            'completed_lesson_ids' => $completedLessonIds,
            'locked_module_ids' => $this->lockedModuleIds($course, $completedLessonIds),
            'progress_percent' => (int) (CourseProgress::query()
                ->where('user_id', $student->id)
                ->where('course_id', $course->id)
                ->value('progress_percent') ?? 0),
            'last_lesson_id' => $this->lastLessonId($student, $lessonIds) ?? ($lessonIds[0] ?? null),
        ];
    }

    /**
     * @param  list<int>  $completedLessonIds
     * @return list<int>
     */
    private function lockedModuleIds(Course $course, array $completedLessonIds): array
    {
        if (! $course->sequential_release) {
            return [];
        }

        $minimum = $course->min_module_progress ?? 100;
        $locked = [];
        $previousReleased = true;

        foreach ($course->modules as $index => $module) {
            if ($index > 0 && ! $previousReleased) {
                $locked[] = $module->id;

                continue;
            }

            $total = $module->lessons->count();
            $done = $module->lessons->whereIn('id', $completedLessonIds)->count();
            $previousReleased = $total === 0 || ($done / $total * 100) >= $minimum;
        }

        return $locked;
    }

    /** @param  list<int>  $lessonIds */
    private function lastLessonId(User $student, array $lessonIds): ?int
    {
        $lessonId = LessonProgress::query()
            ->where('user_id', $student->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('last_position_seconds', '>', 0)
            ->orderByDesc('last_viewed_at')
            ->orderByDesc('id')
            ->value('lesson_id');

        return $lessonId === null ? null : (int) $lessonId;
    }
}
