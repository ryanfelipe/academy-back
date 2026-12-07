<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use Illuminate\Support\Facades\DB;

/*
 * A página do curso (`GET /api/courses/{slug}`). Abre para quem tem matrícula
 * ativa e no prazo, mesmo com o curso fora da vitrine ou inativo (como no
 * academy de hoje); vencida é 403; sem matrícula ativa, 404.
 */

beforeEach(function (): void {
    createCourseContentSchema();
});

it('pede login', function (): void {
    $this->getJson('/api/courses/qualquer')->assertUnauthorized();
});

it('devolve o cabeçalho e os módulos com as aulas em ordem, sem os apagados', function (): void {
    $this->travelTo('2026-12-07 10:00:00');
    $student = makeCustomer();
    $course = makeCourse(['slug' => 'wilcom', 'name' => 'Curso Wilcom', 'instructor_name' => 'Gickson']);
    $second = addModule($course, ['name' => 'Segundo', 'position' => 2]);
    $first = addModule($course, ['name' => 'Primeiro', 'position' => 1]);
    addModule($course, ['name' => 'Apagado', 'position' => 0, 'deleted_at' => now()]);
    $b = addLesson($first, ['name' => 'B', 'position' => 2, 'duration_seconds' => 3600, 'has_challenge' => true]);
    $a = addLesson($first, ['name' => 'A', 'position' => 1, 'duration_seconds' => 1800]);
    addLesson($first, ['name' => 'Apagada', 'position' => 0, 'deleted_at' => now()]);
    $c = addLesson($second, ['name' => 'C', 'duration_seconds' => 1800]);
    DB::table('academy_course_progress')->insert(['user_id' => $student->id, 'course_id' => $course->id, 'progress_percent' => 33]);
    DB::table('academy_lesson_progress')->insert(['user_id' => $student->id, 'lesson_id' => $b, 'course_id' => $course->id, 'is_completed' => true]);
    enroll($student, expiresAt: '2027-01-06 10:00:00', courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses/wilcom')
        ->assertOk()
        ->assertExactJson(['data' => [
            'slug' => 'wilcom',
            'name' => 'Curso Wilcom',
            'instructor_name' => 'Gickson',
            'lessons_count' => 3,
            'modules_count' => 2,
            'hours' => 2,
            'challenges_count' => 1,
            'days_left' => 30,
            'progress_percent' => 33,
            'last_lesson_id' => $a,
            'modules' => [
                ['id' => $first, 'name' => 'Primeiro', 'is_locked' => false, 'lessons' => [
                    ['id' => $a, 'name' => 'A', 'duration_seconds' => 1800, 'is_completed' => false],
                    ['id' => $b, 'name' => 'B', 'duration_seconds' => 3600, 'is_completed' => true],
                ]],
                ['id' => $second, 'name' => 'Segundo', 'is_locked' => false, 'lessons' => [
                    ['id' => $c, 'name' => 'C', 'duration_seconds' => 1800, 'is_completed' => false],
                ]],
            ],
        ]]);
});

it('a última aula vista é a de visita mais recente com posição gravada', function (): void {
    $student = makeCustomer();
    $other = makeCustomer();
    $course = makeCourse(['slug' => 'curso']);
    $module = addModule($course);
    $first = addLesson($module, ['position' => 1]);
    $watched = addLesson($module, ['position' => 2]);
    $openedOnly = addLesson($module, ['position' => 3]);
    DB::table('academy_lesson_progress')->insert([
        ['user_id' => $student->id, 'lesson_id' => $watched, 'course_id' => $course->id, 'last_position_seconds' => 120, 'last_viewed_at' => '2026-12-01 10:00:00'],
        ['user_id' => $student->id, 'lesson_id' => $openedOnly, 'course_id' => $course->id, 'last_position_seconds' => 0, 'last_viewed_at' => '2026-12-05 10:00:00'],
        ['user_id' => $other->id, 'lesson_id' => $first, 'course_id' => $course->id, 'last_position_seconds' => 50, 'last_viewed_at' => '2026-12-06 10:00:00'],
    ]);
    enroll($student, courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses/curso')->assertOk()->assertJsonPath('data.last_lesson_id', $watched);
});

it('curso fora da vitrine ou inativo abre para o aluno pelo link', function (array $attributes): void {
    $student = makeCustomer();
    $course = makeCourse(['slug' => 'escondido', ...$attributes]);
    enroll($student, courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses/escondido')->assertOk()->assertJsonPath('data.slug', 'escondido');
})->with([
    'fora da vitrine' => [['show_in_showcase' => false]],
    'inativo' => [['is_active' => false]],
]);

it('sem matrícula ativa ou com o curso apagado, o curso não existe: 404', function (?EnrollmentStatus $status, array $attributes): void {
    $student = makeCustomer();
    $course = makeCourse(['slug' => 'curso', ...$attributes]);
    if ($status !== null) {
        enroll($student, $status, courseId: $course->id);
    }

    $this->actingAs($student)->getJson('/api/courses/curso')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
})->with([
    'sem matrícula' => [null, []],
    'cancelada' => [EnrollmentStatus::Canceled, []],
    'interrompida' => [EnrollmentStatus::Interrupted, []],
    'curso apagado' => [EnrollmentStatus::Active, ['deleted_at' => now()]],
]);

it('a matrícula de outro aluno não abre o curso', function (): void {
    $course = makeCourse(['slug' => 'curso']);
    enroll(makeCustomer(), courseId: $course->id);

    $this->actingAs(makeCustomer())->getJson('/api/courses/curso')->assertNotFound();
});

it('matrícula vencida é 403 ENROLLMENT_EXPIRED', function (): void {
    $student = makeCustomer();
    $course = makeCourse(['slug' => 'curso']);
    enroll($student, expiresAt: now()->subMinute()->toDateTimeString(), courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses/curso')->assertForbidden()->assertJsonPath('code', 'ENROLLMENT_EXPIRED');
});

it('liberar em ordem: o módulo trava até o anterior ter o progresso mínimo, e trava os seguintes', function (): void {
    $student = makeCustomer();
    $course = makeCourse(['slug' => 'curso', 'sequential_release' => true, 'min_module_progress' => 50]);
    $m1 = addModule($course, ['position' => 1]);
    $m2 = addModule($course, ['position' => 2]);
    $m3 = addModule($course, ['position' => 3]);
    $done = addLesson($m1, ['position' => 1]);
    addLesson($m1, ['position' => 2]);
    addLesson($m2);
    addLesson($m3);
    enroll($student, courseId: $course->id);

    $this->actingAs($student)->getJson('/api/courses/curso')
        ->assertJsonPath('data.modules.0.is_locked', false)
        ->assertJsonPath('data.modules.1.is_locked', true)
        ->assertJsonPath('data.modules.2.is_locked', true);

    DB::table('academy_lesson_progress')->insert(['user_id' => $student->id, 'lesson_id' => $done, 'course_id' => $course->id, 'is_completed' => true]);

    $this->actingAs($student)->getJson('/api/courses/curso')
        ->assertJsonPath('data.modules.1.is_locked', false)
        ->assertJsonPath('data.modules.2.is_locked', true);
});
