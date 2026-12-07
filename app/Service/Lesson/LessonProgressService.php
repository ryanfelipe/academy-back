<?php

declare(strict_types=1);

namespace App\Service\Lesson;

use App\Models\CourseProgress;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Service\Course\CourseAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O progresso que o player manda a cada 12 s e ao fim do vídeo. A regra é a do
 * academy de hoje (`app/Jobs/ProcessProgress.php`), na própria requisição em vez
 * da fila (Ryan, 2026-12-07; medido no banco de dev: ~3 ms, ~10 ms no pior caso):
 *
 *   - o vídeo é dividido em 100 trechos (1 a 100); os trechos assistidos se
 *     juntam aos que já estavam gravados;
 *   - a aula completa com 75 trechos e não volta a ficar incompleta;
 *   - a posição do vídeo fica gravada, para o aluno continuar de onde parou;
 *   - quando a aula acaba de completar, o progresso do curso é recalculado:
 *     aulas completas ÷ aulas do curso (módulo e aula apagados não contam).
 *
 * Grava com a linha da aula travada (`lockForUpdate`): dois envios ao mesmo
 * tempo não perdem trechos.
 */
final class LessonProgressService
{
    private const BUCKETS_TO_COMPLETE = 75;

    public function __construct(
        private readonly CourseAccessService $access,
    ) {}

    /**
     * @param  list<int>  $watchedBuckets
     * @return array{progress: LessonProgress, course_progress_percent: int}
     */
    public function save(User $student, string $courseSlug, int $lessonId, array $watchedBuckets, int $positionSeconds): array
    {
        $course = $this->access->activeEnrollment($student, $courseSlug)->course;
        $lesson = $this->access->lessonInCourse($course, $lessonId);

        return DB::transaction(function () use ($student, $course, $lesson, $watchedBuckets, $positionSeconds): array {
            LessonProgress::query()->insertOrIgnore([
                'user_id' => $student->id,
                'lesson_id' => $lesson->id,
                'course_id' => $course->id,
                'watched_buckets' => '[]',
                'watched_buckets_count' => 0,
                'is_completed' => false,
                'last_position_seconds' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $progress = LessonProgress::query()
                ->where('user_id', $student->id)
                ->where('lesson_id', $lesson->id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasCompleted = $progress->is_completed;
            $buckets = array_values(array_unique([...($progress->watched_buckets ?? []), ...$watchedBuckets]));
            sort($buckets);

            $progress->forceFill([
                'watched_buckets' => $buckets,
                'watched_buckets_count' => count($buckets),
                'is_completed' => $wasCompleted || count($buckets) >= self::BUCKETS_TO_COMPLETE,
                'last_position_seconds' => $positionSeconds,
                'last_viewed_at' => now(),
            ])->save();

            $coursePercent = ! $wasCompleted && $progress->is_completed
                ? $this->recalculateCourse($student, $course->id)
                : (int) (CourseProgress::query()->where('user_id', $student->id)->where('course_id', $course->id)->value('progress_percent') ?? 0);

            return ['progress' => $progress, 'course_progress_percent' => $coursePercent];
        });
    }

    private function recalculateCourse(User $student, int $courseId): int
    {
        $inCourse = fn (Builder $lessons): Builder => $lessons->whereHas('module', fn (Builder $module): Builder => $module->where('course_id', $courseId));

        $total = $inCourse(Lesson::query())->count();
        $completed = LessonProgress::query()
            ->where('user_id', $student->id)
            ->where('is_completed', true)
            ->whereHas('lesson', $inCourse)
            ->count();
        $percent = $total > 0 ? (int) round($completed / $total * 100) : 0;

        CourseProgress::query()->updateOrCreate(
            ['user_id' => $student->id, 'course_id' => $courseId],
            ['progress_percent' => $percent],
        );

        return $percent;
    }
}
