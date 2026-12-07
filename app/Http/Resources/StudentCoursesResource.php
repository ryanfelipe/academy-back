<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Os cursos do aluno: os matriculados e os disponíveis na vitrine.
 *
 * @property array{enrolled: Collection<int, Enrollment>, available: Collection<int, Course>} $resource
 */
final class StudentCoursesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** Os cursos com matrícula ativa, da mais nova para a mais antiga. */
            'enrolled' => EnrolledCourseResource::collection($this->resource['enrolled']),
            /** Os outros cursos da vitrine (o aluno ainda não tem ou a matrícula não está ativa). */
            'available' => AvailableCourseResource::collection($this->resource['available']),
        ];
    }
}
