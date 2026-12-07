<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\CoursePageResource;
use App\Http\Resources\StudentCoursesResource;
use App\Service\Course\CoursePageService;
use App\Service\Course\CourseService;
use Illuminate\Http\Request;

/** Os cursos do aluno (`/api/courses`). */
final class CourseController extends Controller
{
    public function __construct(
        private readonly CourseService $courses,
        private readonly CoursePageService $coursePage,
    ) {}

    /** Os cursos da página inicial e de Meus Cursos: os matriculados e os disponíveis na vitrine. */
    public function index(Request $request): StudentCoursesResource
    {
        return new StudentCoursesResource($this->courses->listForStudent($request->user()));
    }

    /**
     * A página do curso: o cabeçalho e os módulos com as aulas. Abre para quem
     * tem matrícula ativa e no prazo; vencida é 403 `ENROLLMENT_EXPIRED`.
     */
    public function show(Request $request, string $slug): CoursePageResource
    {
        return new CoursePageResource($this->coursePage->show($request->user(), $slug));
    }
}
