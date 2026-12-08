<?php

declare(strict_types=1);

namespace App\Service\Help;

use App\Models\SupportRequest;
use App\Models\User;
use App\Service\Course\CourseAccessService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * O "Pedir Suporte" da aula (decisão 9 do `docs/academy-aluno-back.md`): grava
 * o pedido com o curso e a aula para a equipe atender na administração. O
 * anexo vai para `support/` no bucket `academy`, com um nome aleatório e a
 * extensão do arquivo (no legado, `uniqid()` + extensão).
 */
final class SupportService
{
    private const DISK = 'academy';

    public function __construct(private readonly CourseAccessService $access) {}

    public function request(User $student, string $courseSlug, int $lessonId, string $message, ?UploadedFile $attachment): SupportRequest
    {
        $course = $this->access->activeEnrollment($student, $courseSlug)->course;
        $lesson = $this->access->lessonInCourse($course, $lessonId);

        return SupportRequest::query()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'lesson_id' => $lesson->id,
            'message' => $message,
            'attachment' => $attachment === null ? null : $this->storeAttachment($attachment),
        ]);
    }

    private function storeAttachment(UploadedFile $attachment): string
    {
        $extension = strtolower($attachment->getClientOriginalExtension());
        $name = bin2hex(random_bytes(16)).($extension !== '' ? '.'.$extension : '');

        if (Storage::disk(self::DISK)->putFileAs('support', $attachment, $name) === false) {
            throw new RuntimeException('O anexo do suporte não foi gravado no storage.');
        }

        return $name;
    }
}
