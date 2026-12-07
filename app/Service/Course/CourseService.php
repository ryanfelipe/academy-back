<?php

declare(strict_types=1);

namespace App\Service\Course;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Os cursos da página inicial e de Meus Cursos, como no academy de hoje
 * (`VitrineCursoService`, Ryan, 2026-12-07): as listas só têm curso ativo e na
 * vitrine. Curso fora da vitrine some das listas até para quem é aluno dele (a
 * página do curso abre pelo link).
 *
 *   - matriculados: matrícula `active` (no prazo ou vencida), da mais nova
 *     para a mais antiga;
 *   - disponíveis: os outros cursos da vitrine, inclusive os da matrícula
 *     cancelada ou interrompida.
 */
final class CourseService
{
    /**
     * @return array{enrolled: Collection<int, Enrollment>, available: Collection<int, Course>}
     */
    public function listForStudent(User $student): array
    {
        $enrolled = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->whereHas('course', fn (Builder $course): Builder => $this->listed($course))
            ->with([
                'course' => fn ($course) => $course->withCount('lessons')->withSum('lessons', 'duration_seconds'),
                'course.studentProgress' => fn ($progress) => $progress->where('user_id', $student->id),
            ])
            ->orderByDesc('id')
            ->get();

        $available = $this->listed(Course::query())
            ->whereNotIn('id', $enrolled->pluck('course_id'))
            ->orderBy('id')
            ->get();

        return ['enrolled' => $enrolled, 'available' => $available];
    }

    /**
     * @param  Builder<Course>  $courses
     * @return Builder<Course>
     */
    private function listed(Builder $courses): Builder
    {
        return $courses->where('is_active', true)->where('show_in_showcase', true);
    }
}
