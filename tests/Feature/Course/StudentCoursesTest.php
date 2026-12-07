<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use Illuminate\Support\Facades\DB;

/*
 * Os cursos da página inicial e de Meus Cursos (`GET /api/courses`), como no
 * academy de hoje: só curso ativo e na vitrine; matriculado = matrícula
 * `active`, da mais nova para a mais antiga; o resto da vitrine é disponível.
 */

beforeEach(function (): void {
    createUsersTable();
    createEnrollmentsTable();
    createCoursesTable();
    createModulesAndLessonsTables();
    createCourseProgressTable();
});

it('pede login', function (): void {
    $this->getJson('/api/courses')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('devolve o curso matriculado com horas, aulas, progresso e o curso disponível', function (): void {
    $student = makeCustomer();
    $enrolled = makeCourse(['slug' => 'wilcom', 'name' => 'Curso Wilcom']);
    $available = makeCourse(['slug' => 'brother', 'name' => 'Dominando Brother']);
    addModuleWithLessons($enrolled, [3600, 1800, 1500]);
    addModuleWithLessons($enrolled, [7200], moduleDeleted: true);
    DB::table('academy_course_progress')->insert(['user_id' => $student->id, 'course_id' => $enrolled->id, 'progress_percent' => 42]);
    enroll($student, courseId: $enrolled->id);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertExactJson(['data' => [
            'enrolled' => [[
                'slug' => 'wilcom',
                'name' => 'Curso Wilcom',
                'card_image_url' => 'https://academy-public.test/courses/wilcom.png',
                'hours' => 2,
                'lessons_count' => 3,
                'progress_percent' => 42,
                'is_expired' => false,
                'renewal_url' => 'https://loja.test/renovar/wilcom',
            ]],
            'available' => [[
                'slug' => 'brother',
                'name' => 'Dominando Brother',
                'card_image_url' => 'https://academy-public.test/courses/brother.png',
                'enrollment_url' => 'https://loja.test/venda/brother',
            ]],
        ]]);
});

it('aula apagada não conta, e o curso sem aula nem progresso sai zerado', function (): void {
    $student = makeCustomer();
    $course = makeCourse();
    $moduleId = addModuleWithLessons($course, [600]);
    DB::table('academy_lessons')->where('module_id', $moduleId)->update(['deleted_at' => now()]);
    enroll($student, courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertJsonPath('data.enrolled.0.hours', 0)
        ->assertJsonPath('data.enrolled.0.lessons_count', 0)
        ->assertJsonPath('data.enrolled.0.progress_percent', 0);
});

it('a matrícula ativa vencida vem marcada', function (): void {
    $student = makeCustomer();
    $course = makeCourse();
    enroll($student, expiresAt: now()->subDay()->toDateTimeString(), courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertJsonPath('data.enrolled.0.is_expired', true);
});

it('os matriculados vêm da matrícula mais nova para a mais antiga', function (): void {
    $student = makeCustomer();
    $older = makeCourse(['slug' => 'antigo']);
    $newer = makeCourse(['slug' => 'novo']);
    enroll($student, courseId: $older->id);
    enroll($student, courseId: $newer->id);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertJsonPath('data.enrolled.0.slug', 'novo')
        ->assertJsonPath('data.enrolled.1.slug', 'antigo');
});

it('matrícula cancelada ou interrompida não é matriculado: o curso fica nos disponíveis', function (EnrollmentStatus $status): void {
    $student = makeCustomer();
    $active = makeCourse();
    $course = makeCourse(['slug' => 'parado']);
    enroll($student, courseId: $active->id);
    enroll($student, $status, courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertJsonCount(1, 'data.enrolled')
        ->assertJsonPath('data.available.0.slug', 'parado');
})->with([
    'cancelada' => [EnrollmentStatus::Canceled],
    'interrompida' => [EnrollmentStatus::Interrupted],
]);

it('curso fora da vitrine, inativo ou apagado não aparece em lista nenhuma, nem para quem é aluno', function (array $attributes): void {
    $student = makeCustomer();
    $listed = makeCourse();
    $hidden = makeCourse($attributes);
    enroll($student, courseId: $listed->id);
    enroll($student, courseId: $hidden->id);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertJsonCount(1, 'data.enrolled')
        ->assertJsonPath('data.enrolled.0.slug', $listed->slug)
        ->assertJsonCount(0, 'data.available');
})->with([
    'fora da vitrine' => [['show_in_showcase' => false]],
    'inativo' => [['is_active' => false]],
    'apagado' => [['deleted_at' => now()]],
]);

it('não mostra a matrícula nem o progresso de outro aluno', function (): void {
    $student = makeCustomer();
    $other = makeCustomer();
    $mine = makeCourse(['slug' => 'meu']);
    $theirs = makeCourse(['slug' => 'dele']);
    enroll($student, courseId: $mine->id);
    enroll($other, courseId: $theirs->id);
    enroll($other, courseId: $mine->id);
    DB::table('academy_course_progress')->insert(['user_id' => $other->id, 'course_id' => $mine->id, 'progress_percent' => 90]);

    $this->actingAs($student)->getJson('/api/courses')
        ->assertOk()
        ->assertJsonCount(1, 'data.enrolled')
        ->assertJsonPath('data.enrolled.0.slug', 'meu')
        ->assertJsonPath('data.enrolled.0.progress_percent', 0)
        ->assertJsonPath('data.available.0.slug', 'dele');
});

it('sem imagem ou sem o endereço do storage, a imagem é null', function (): void {
    $student = makeCustomer();
    $course = makeCourse(['card_image' => null]);
    makeCourse(['slug' => 'outro']);
    enroll($student, courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses')->assertJsonPath('data.enrolled.0.card_image_url', null);

    config(['services.academy_public.url' => null]);
    $this->actingAs($student)->getJson('/api/courses')->assertJsonPath('data.available.0.card_image_url', null);
});
