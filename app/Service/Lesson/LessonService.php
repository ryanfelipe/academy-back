<?php

declare(strict_types=1);

namespace App\Service\Lesson;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Models\Lesson;
use App\Models\LessonMaterial;
use App\Models\LessonNote;
use App\Models\LessonProgress;
use App\Models\LessonRating;
use App\Models\Module;
use App\Models\User;
use App\Service\Course\CourseAccessService;
use App\Service\Course\CoursePageService;
use App\Support\VideoPlatform\VdoCipher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

/**
 * A aula aberta: o vídeo, onde o aluno parou, a avaliação, a anotação, os
 * materiais e os tópicos. Abre para quem abre o curso (`CourseAccessService`);
 * aula de módulo travado é 403 `LESSON_LOCKED`. A avaliação e a anotação são uma
 * por aluno e aula, gravadas por cima, como no academy de hoje.
 */
final class LessonService
{
    public function __construct(
        private readonly CoursePageService $coursePage,
        private readonly CourseAccessService $access,
        private readonly VdoCipher $vdoCipher,
    ) {}

    /**
     * @return array{
     *     course_slug: string,
     *     lesson: Lesson,
     *     module: Module,
     *     progress: LessonProgress|null,
     *     rating: int|null,
     *     note: string,
     *     vdocipher: array{otp: string, playback_info: string}|null,
     * }
     */
    public function show(User $student, string $courseSlug, int $lessonId): array
    {
        $page = $this->coursePage->show($student, $courseSlug);
        $module = $page['course']->modules->first(fn (Module $module): bool => $module->lessons->contains('id', $lessonId))
            ?? throw (new ModelNotFoundException)->setModel(Lesson::class, [$lessonId]);

        if (in_array($module->id, $page['locked_module_ids'], true)) {
            throw new ApiException(ApiErrorCode::LessonLocked);
        }

        $lesson = Lesson::query()->with(['materials', 'topics'])->findOrFail($lessonId);

        return [
            'course_slug' => $courseSlug,
            'lesson' => $lesson,
            'module' => $module,
            'progress' => LessonProgress::query()->where('user_id', $student->id)->where('lesson_id', $lessonId)->first(),
            'rating' => LessonRating::query()->where('user_id', $student->id)->where('lesson_id', $lessonId)->value('rating'),
            'note' => (string) LessonNote::query()->where('user_id', $student->id)->where('lesson_id', $lessonId)->value('content'),
            'vdocipher' => $lesson->streaming_type === 'VDO' ? $this->vdoCipher->otp($lesson->video_id, $student->id) : null,
        ];
    }

    public function rate(User $student, string $courseSlug, int $lessonId, int $rating): void
    {
        $lesson = $this->lessonFor($student, $courseSlug, $lessonId);

        LessonRating::query()->updateOrCreate(
            ['user_id' => $student->id, 'lesson_id' => $lesson->id],
            ['rating' => $rating],
        );
    }

    public function saveNote(User $student, string $courseSlug, int $lessonId, string $content): void
    {
        $lesson = $this->lessonFor($student, $courseSlug, $lessonId);

        LessonNote::query()->updateOrCreate(
            ['user_id' => $student->id, 'lesson_id' => $lesson->id],
            ['content' => $content],
        );
    }

    /**
     * O arquivo de um material da aula, no bucket privado `academy`
     * (`materials/{nome}`). Arquivo que não está no storage é 404, e o material
     * que é link também (não há arquivo; o front abre o link).
     *
     * @return array{path: string, name: string}
     */
    public function materialFile(User $student, string $courseSlug, int $lessonId, int $materialId): array
    {
        $lesson = $this->lessonFor($student, $courseSlug, $lessonId);
        $material = LessonMaterial::query()->where('lesson_id', $lesson->id)->findOrFail($materialId);
        $path = 'materials/'.$material->file_url;

        if (! Storage::disk('academy')->exists($path)) {
            throw (new ModelNotFoundException)->setModel(LessonMaterial::class, [$materialId]);
        }

        return ['path' => $path, 'name' => $this->downloadName($material)];
    }

    private function lessonFor(User $student, string $courseSlug, int $lessonId): Lesson
    {
        return $this->access->lessonInCourse($this->access->activeEnrollment($student, $courseSlug)->course, $lessonId);
    }

    /** O nome do material com a extensão do arquivo (os nomes do legado vêm sem ela). */
    private function downloadName(LessonMaterial $material): string
    {
        $extension = pathinfo($material->file_url, PATHINFO_EXTENSION);
        $name = trim($material->name) !== '' ? trim($material->name) : pathinfo($material->file_url, PATHINFO_FILENAME);

        return $extension === '' || str_ends_with(mb_strtolower($name), '.'.mb_strtolower($extension)) ? $name : $name.'.'.$extension;
    }
}
