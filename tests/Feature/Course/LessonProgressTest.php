<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * O progresso da aula (`PUT /api/courses/{slug}/lessons/{id}/progress`), com a
 * regra do academy de hoje (`ProcessProgress`): trechos de 1 a 100 que se
 * juntam, aula completa com 75, posição gravada, e o progresso do curso
 * recalculado quando a aula acaba de completar.
 */

beforeEach(function (): void {
    createCourseContentSchema();
    $this->travelTo('2026-12-07 10:00:00');
    $this->student = makeCustomer();
    $this->course = makeCourse(['slug' => 'curso']);
    $this->module = addModule($this->course);
    enroll($this->student, courseId: $this->course->id);
});

function sendProgress(object $test, int $lessonId, array $buckets, int $position = 60): TestResponse
{
    return $test->actingAs($test->student)->putJson("/api/courses/curso/lessons/{$lessonId}/progress", [
        'watched_buckets' => $buckets,
        'position_seconds' => $position,
    ]);
}

it('junta os trechos, grava a posição e a visita', function (): void {
    $lesson = addLesson($this->module);

    sendProgress($this, $lesson, [1, 2, 3])->assertOk()->assertExactJson(['data' => [
        'watched_percent' => 3,
        'is_completed' => false,
        'course_progress_percent' => 0,
    ]]);
    sendProgress($this, $lesson, [3, 4, 5], 90)->assertOk()->assertJsonPath('data.watched_percent', 5);

    $row = DB::table('academy_lesson_progress')->where('user_id', $this->student->id)->where('lesson_id', $lesson)->first();
    expect(json_decode($row->watched_buckets, true))->toBe([1, 2, 3, 4, 5])
        ->and($row->watched_buckets_count)->toBe(5)
        ->and($row->last_position_seconds)->toBe(90)
        ->and($row->course_id)->toBe($this->course->id)
        ->and($row->last_viewed_at)->toBe('2026-12-07 10:00:00');
});

it('aula completa com 75 trechos, recalcula o curso sem as aulas apagadas e não volta atrás', function (): void {
    $lesson = addLesson($this->module);
    addLesson($this->module);
    addLesson($this->module, ['deleted_at' => now()]);

    sendProgress($this, $lesson, range(1, 74))->assertJsonPath('data.is_completed', false);
    sendProgress($this, $lesson, [75])->assertOk()->assertJsonPath('data.is_completed', true)->assertJsonPath('data.course_progress_percent', 50);

    expect(DB::table('academy_course_progress')->where('user_id', $this->student->id)->value('progress_percent'))->toBe(50);

    sendProgress($this, $lesson, [])->assertJsonPath('data.is_completed', true);
});

it('aula já completa (mesmo sem trechos, como as migradas) continua completa e não recalcula o curso', function (): void {
    $lesson = addLesson($this->module);
    DB::table('academy_lesson_progress')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson, 'course_id' => $this->course->id, 'watched_buckets' => '[]', 'is_completed' => true]);
    DB::table('academy_course_progress')->insert(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'progress_percent' => 12]);

    sendProgress($this, $lesson, [1])
        ->assertJsonPath('data.is_completed', true)
        ->assertJsonPath('data.course_progress_percent', 12);
});

it('o progresso de um aluno não mexe no de outro', function (): void {
    $other = makeCustomer();
    enroll($other, courseId: $this->course->id);
    $lesson = addLesson($this->module);
    DB::table('academy_lesson_progress')->insert(['user_id' => $other->id, 'lesson_id' => $lesson, 'course_id' => $this->course->id, 'watched_buckets' => '[9]', 'watched_buckets_count' => 1]);

    sendProgress($this, $lesson, [1]);

    expect(DB::table('academy_lesson_progress')->where('user_id', $other->id)->value('watched_buckets'))->toBe('[9]');
});

it('valida os trechos e a posição', function (array $body): void {
    $lesson = addLesson($this->module);

    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/progress", $body)->assertUnprocessable();
})->with([
    'trecho 0' => [['watched_buckets' => [0], 'position_seconds' => 1]],
    'trecho 101' => [['watched_buckets' => [101], 'position_seconds' => 1]],
    'sem trechos' => [['position_seconds' => 1]],
    'posição negativa' => [['watched_buckets' => [], 'position_seconds' => -1]],
]);

it('matrícula vencida não grava', function (): void {
    $lesson = addLesson($this->module);
    DB::table('academy_enrollments')->update(['expires_at' => now()->subDay()]);

    sendProgress($this, $lesson, [1])->assertForbidden();
    expect(DB::table('academy_lesson_progress')->count())->toBe(0);
});
