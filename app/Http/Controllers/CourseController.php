<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\StudentCoursesResource;
use App\Service\Course\CourseService;
use Illuminate\Http\Request;

/** Os cursos do aluno (`/api/courses`). */
final class CourseController extends Controller
{
    public function __construct(
        private readonly CourseService $courses,
    ) {}

    /** Os cursos da página inicial e de Meus Cursos: os matriculados e os disponíveis na vitrine. */
    public function index(Request $request): StudentCoursesResource
    {
        return new StudentCoursesResource($this->courses->listForStudent($request->user()));
    }
}
