<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * A aula (`/api/courses/{slug}/lessons/{id}`): o vídeo, onde o aluno parou, a
 * avaliação, a anotação, os materiais e os tópicos. O VdoCipher responde com as
 * respostas reais de `tests/fixtures/vdocipher`.
 */

beforeEach(function (): void {
    createCourseContentSchema();
    Http::preventStrayRequests();
    $this->student = makeCustomer();
    $this->course = makeCourse(['slug' => 'curso']);
    $this->module = addModule($this->course, ['name' => 'Módulo 1']);
    enroll($this->student, courseId: $this->course->id);
});

function vdoCipherFixture(string $name): string
{
    return (string) file_get_contents(base_path("tests/fixtures/vdocipher/{$name}.json"));
}

it('devolve a aula do Vimeo com onde parou, a nota, a anotação, os materiais e os tópicos', function (): void {
    $lesson = addLesson($this->module, ['name' => 'Aula 1', 'video_id' => '998877', 'description' => "Linha 1\nLinha 2"]);
    DB::table('academy_lesson_progress')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson, 'course_id' => $this->course->id, 'watched_buckets_count' => 40, 'last_position_seconds' => 125]);
    DB::table('academy_lesson_ratings')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson, 'rating' => 4]);
    DB::table('academy_lesson_notes')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson, 'content' => 'minha nota']);
    $file = DB::table('academy_lesson_materials')->insertGetId(['lesson_id' => $lesson, 'name' => 'ancora_JPG', 'file_url' => 'abc.jpg', 'position' => 1]);
    $link = DB::table('academy_lesson_materials')->insertGetId(['lesson_id' => $lesson, 'name' => 'Site', 'file_url' => 'https://exemplo.test/x', 'position' => 2]);
    DB::table('academy_lesson_materials')->insert(['lesson_id' => $lesson, 'name' => 'Apagado', 'file_url' => 'x.pdf', 'deleted_at' => now()]);
    DB::table('academy_lesson_topics')->insert([
        ['lesson_id' => $lesson, 'title' => 'Segundo', 'time_seconds' => 90, 'position' => 2],
        ['lesson_id' => $lesson, 'title' => 'Primeiro', 'time_seconds' => 30, 'position' => 1],
    ]);

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $lesson,
            'name' => 'Aula 1',
            'description' => "Linha 1\nLinha 2",
            'has_challenge' => false,
            'module' => ['id' => $this->module, 'name' => 'Módulo 1'],
            'watched_percent' => 40,
            'is_completed' => false,
            'resume_at_seconds' => 125,
            'rating' => 4,
            'note' => 'minha nota',
            'player' => ['platform' => 'vimeo', 'vimeo_video_id' => '998877', 'vdocipher_otp' => null, 'vdocipher_playback_info' => null],
            'materials' => [
                ['id' => $file, 'name' => 'ancora_JPG', 'is_link' => false, 'url' => "/api/courses/curso/lessons/{$lesson}/materials/{$file}"],
                ['id' => $link, 'name' => 'Site', 'is_link' => true, 'url' => 'https://exemplo.test/x'],
            ],
            'topics' => [
                ['title' => 'Primeiro', 'time_seconds' => 30],
                ['title' => 'Segundo', 'time_seconds' => 90],
            ],
        ]]);
});

it('aula nunca vista sai zerada, sem nota e sem anotação', function (): void {
    $lesson = addLesson($this->module);

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}")
        ->assertOk()
        ->assertJsonPath('data.watched_percent', 0)
        ->assertJsonPath('data.resume_at_seconds', 0)
        ->assertJsonPath('data.rating', null)
        ->assertJsonPath('data.note', '');
});

it('pede o código do VdoCipher com o segredo e o id do aluno na marca d\'água', function (): void {
    Http::fake(['dev.vdocipher.com/*' => Http::response(vdoCipherFixture('otp'))]);
    $lesson = addLesson($this->module, ['streaming_type' => 'VDO', 'video_id' => 'abc123']);

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}")
        ->assertOk()
        ->assertJsonPath('data.player.platform', 'vdocipher')
        ->assertJsonPath('data.player.vimeo_video_id', null)
        ->assertJsonPath('data.player.vdocipher_otp', json_decode(vdoCipherFixture('otp'), true)['otp'])
        ->assertJsonPath('data.player.vdocipher_playback_info', json_decode(vdoCipherFixture('otp'), true)['playbackInfo']);

    Http::assertSent(function (HttpRequest $request): bool {
        $annotate = json_decode($request['annotate'], true);

        return $request->url() === 'https://dev.vdocipher.com/api/videos/abc123/otp'
            && $request->method() === 'POST'
            && $request->header('Authorization') === ['Apisecret segredo-de-teste']
            && $request['ttl'] === 3000
            && $annotate[0]['type'] === 'rtext'
            && $annotate[0]['text'] === (string) $this->student->id;
    });
});

it('VdoCipher falhou: a aula abre sem o código do vídeo', function (): void {
    Http::fake(['dev.vdocipher.com/*' => Http::response(vdoCipherFixture('otp-invalid-video'), 400)]);
    $lesson = addLesson($this->module, ['streaming_type' => 'VDO', 'video_id' => 'naoexiste']);

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}")
        ->assertOk()
        ->assertJsonPath('data.player.platform', 'vdocipher')
        ->assertJsonPath('data.player.vdocipher_otp', null);
});

it('aula de outro curso ou apagada é 404', function (): void {
    $otherCourse = makeCourse(['slug' => 'outro']);
    $otherLesson = addLesson(addModule($otherCourse));
    $deleted = addLesson($this->module, ['deleted_at' => now()]);

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$otherLesson}")->assertNotFound();
    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$deleted}")->assertNotFound();
    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$otherLesson}/rating", ['rating' => 5])->assertNotFound();
});

it('aula de módulo travado é 403 LESSON_LOCKED', function (): void {
    $this->course->forceFill(['sequential_release' => true, 'min_module_progress' => 100])->save();
    addLesson($this->module, ['position' => 1]);
    $locked = addLesson(addModule($this->course, ['position' => 2]));

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$locked}")
        ->assertForbidden()
        ->assertJsonPath('code', 'LESSON_LOCKED');
});

it('grava a nota por cima e valida de 1 a 5', function (): void {
    $lesson = addLesson($this->module);

    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/rating", ['rating' => 3])->assertOk()->assertExactJson(['data' => ['done' => true]]);
    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/rating", ['rating' => 5])->assertOk();
    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/rating", ['rating' => 6])->assertUnprocessable();

    expect(DB::table('academy_lesson_ratings')->where('user_id', $this->student->id)->pluck('rating')->all())->toBe([5]);
});

it('grava a anotação por cima; vazia guarda o texto vazio', function (): void {
    $lesson = addLesson($this->module);

    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/note", ['content' => 'primeira'])->assertOk();
    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/note", ['content' => 'segunda'])->assertOk();
    expect(DB::table('academy_lesson_notes')->where('user_id', $this->student->id)->pluck('content')->all())->toBe(['segunda']);

    $this->actingAs($this->student)->putJson("/api/courses/curso/lessons/{$lesson}/note", ['content' => null])->assertOk();
    expect(DB::table('academy_lesson_notes')->where('user_id', $this->student->id)->value('content'))->toBe('');
});

it('baixa o material pela API, com o nome e a extensão', function (): void {
    Storage::fake('academy');
    Storage::disk('academy')->put('materials/abc.jpg', 'conteúdo');
    $lesson = addLesson($this->module);
    $material = DB::table('academy_lesson_materials')->insertGetId(['lesson_id' => $lesson, 'name' => 'ancora_JPG', 'file_url' => 'abc.jpg']);

    $response = $this->actingAs($this->student)->get("/api/courses/curso/lessons/{$lesson}/materials/{$material}");

    $response->assertOk();
    expect($response->streamedContent())->toBe('conteúdo')
        ->and($response->headers->get('content-disposition'))->toContain('ancora_JPG.jpg');
});

it('material que é link, sem arquivo no storage ou de outra aula é 404', function (): void {
    Storage::fake('academy');
    $lesson = addLesson($this->module);
    $other = addLesson($this->module);
    $link = DB::table('academy_lesson_materials')->insertGetId(['lesson_id' => $lesson, 'name' => 'Site', 'file_url' => 'https://exemplo.test']);
    $missing = DB::table('academy_lesson_materials')->insertGetId(['lesson_id' => $lesson, 'name' => 'Sumiu', 'file_url' => 'sumiu.pdf']);
    Storage::disk('academy')->put('materials/outro.pdf', 'x');
    $ofOther = DB::table('academy_lesson_materials')->insertGetId(['lesson_id' => $other, 'name' => 'Outro', 'file_url' => 'outro.pdf']);

    foreach ([$link, $missing] as $material) {
        $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}/materials/{$material}")->assertNotFound();
    }
    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}/materials/{$ofOther}")->assertNotFound();
});

it('matrícula vencida não abre a aula nem baixa o material', function (): void {
    $lesson = addLesson($this->module);
    DB::table('academy_enrollments')->update(['expires_at' => now()->subDay()]);

    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}")->assertForbidden()->assertJsonPath('code', 'ENROLLMENT_EXPIRED');
    $this->actingAs($this->student)->getJson("/api/courses/curso/lessons/{$lesson}/materials/1")->assertForbidden();
});
