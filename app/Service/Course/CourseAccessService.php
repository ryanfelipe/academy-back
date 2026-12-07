<?php

declare(strict_types=1);

namespace App\Service\Course;

use App\Enums\ApiErrorCode;
use App\Enums\EnrollmentStatus;
use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quem abre o curso e a aula. Como no academy de hoje, o curso abre pelo link
 * para quem é aluno dele, mesmo fora da vitrine ou inativo (Ryan, 2026-12-07);
 * curso apagado não abre. A matrícula precisa estar `active` e no prazo
 * (`docs/academy-aluno-back.md`): vencida é 403 `ENROLLMENT_EXPIRED`, e o
 * front mostra o aviso de renovação. Sem matrícula ativa (nenhuma, cancelada
 * ou interrompida), o curso não existe para o aluno: 404.
 */
final class CourseAccessService
{
    public function activeEnrollment(User $student, string $courseSlug): Enrollment
    {
        $enrollment = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->whereHas('course', fn (Builder $course): Builder => $course->where('slug', $courseSlug))
            ->with('course')
            ->firstOrFail();

        if ($enrollment->expires_at->isPast()) {
            throw new ApiException(ApiErrorCode::EnrollmentExpired);
        }

        return $enrollment;
    }

    /** A aula, se for deste curso (módulo e aula apagados não contam); senão, 404. */
    public function lessonInCourse(Course $course, int $lessonId): Lesson
    {
        return Lesson::query()
            ->whereHas('module', fn (Builder $module): Builder => $module->where('course_id', $course->id))
            ->findOrFail($lessonId);
    }
}
