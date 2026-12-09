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
 * O "Pedir Suporte" da aula (decisão 9 do `docs/academy-aluno-back.md`): abre
 * um chamado no Zendesk em nome do aluno, como no academy antigo
 * (`LessonController::support`, mesmo assunto e corpo), com o anexo dentro do
 * chamado (Ryan, 2026-12-09: o Zendesk continua; P-036 respondida, opção (a)
 * do anexo). A equipe responde pelo Zendesk.
 *
 * Depois grava o pedido para a consulta no admin (Academy › Suporte), com o
 * anexo em `support/` no bucket `academy`, nome aleatório e a extensão do
 * arquivo. O chamado vem primeiro: se o Zendesk falha, nada é gravado e o
 * aluno manda de novo, sem pedido repetido.
 */
final class SupportService
{
    private const DISK = 'academy';

    public function __construct(
        private readonly CourseAccessService $access,
        private readonly ZendeskService $zendesk,
    ) {}

    public function request(User $student, string $courseSlug, int $lessonId, string $message, ?UploadedFile $attachment): SupportRequest
    {
        $course = $this->access->activeEnrollment($student, $courseSlug)->course;
        $lesson = $this->access->lessonInCourse($course, $lessonId);
        $moduleName = (string) $lesson->module()->value('name');

        $this->zendesk->openTicket(
            $student,
            "Dúvida Aluno  Curso: [{$course->name}] Aula: [{$lesson->name}] Modulo: [{$moduleName}] Aluno: [{$student->name}]",
            "Curso: {$course->name}\nAluno: {$student->name}\nEmail: {$student->email}\nAula: {$lesson->name}\n\n\n{$message}",
            $attachment,
        );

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
