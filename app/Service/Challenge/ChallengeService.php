<?php

declare(strict_types=1);

namespace App\Service\Challenge;

use App\Enums\ChallengeFile;
use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\User;
use App\Service\Course\CourseAccessService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Os desafios do aluno na aula, como no academy de hoje (`uploadDesafio` e
 * `DesafioController`): manda um `.emb` com uma observação, vê os que mandou
 * naquela aula e exclui (mesmo corrigido; o arquivo fica no storage, como na
 * exclusão pela administração; Ryan, 2026-12-07). O desafio novo não passa
 * pela Wilcom e fica sem prévia (Ryan, 2026-11-27). Só em aula com desafio.
 */
final class ChallengeService
{
    private const DISK = 'academy';

    public function __construct(private readonly CourseAccessService $access) {}

    /**
     * @return array{course_slug: string, lesson_id: int, challenges: Collection<int, Challenge>}
     */
    public function listForLesson(User $student, string $courseSlug, int $lessonId): array
    {
        $lesson = $this->challengeLesson($student, $courseSlug, $lessonId);

        return [
            'course_slug' => $courseSlug,
            'lesson_id' => $lesson->id,
            'challenges' => Challenge::query()
                ->where('lesson_id', $lesson->id)
                ->where('user_id', $student->id)
                ->orderBy('id')
                ->get(),
        ];
    }

    /**
     * Grava o arquivo com um código aleatório de 32 letras (como o legado) e o
     * desafio aguardando a correção.
     *
     * @return array{course_slug: string, challenge: Challenge}
     */
    public function submit(User $student, string $courseSlug, int $lessonId, UploadedFile $file, ?string $notes): array
    {
        $lesson = $this->challengeLesson($student, $courseSlug, $lessonId);
        $code = bin2hex(random_bytes(16));

        if (Storage::disk(self::DISK)->putFileAs('challenges/requests', $file, $code.'.emb') === false) {
            throw new RuntimeException('O arquivo do desafio não foi gravado no storage.');
        }

        $name = trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));

        $challenge = Challenge::query()->create([
            'lesson_id' => $lesson->id,
            'user_id' => $student->id,
            'original_name' => $name !== '' ? Str::limit($name, 200, '') : 'desafio',
            'file_path' => $code,
            'extension' => 'emb',
            'submission_notes' => $notes !== null && trim($notes) !== '' ? $notes : null,
        ]);

        return ['course_slug' => $courseSlug, 'challenge' => $challenge->refresh()];
    }

    public function delete(User $student, string $courseSlug, int $lessonId, int $challengeId): void
    {
        $this->ownChallenge($student, $courseSlug, $lessonId, $challengeId)->delete();
    }

    /**
     * O arquivo do desafio no bucket: o enviado, a prévia ou o revisado. O que
     * o desafio não tem, ou que não está no storage, é 404.
     *
     * @return array{path: string, name: string}
     */
    public function file(User $student, string $courseSlug, int $lessonId, int $challengeId, ChallengeFile $kind): array
    {
        $challenge = $this->ownChallenge($student, $courseSlug, $lessonId, $challengeId);

        $file = match ($kind) {
            ChallengeFile::Submission => [
                'path' => "challenges/requests/{$challenge->file_path}.{$challenge->extension}",
                'name' => $challenge->original_name.'.'.$challenge->extension,
            ],
            ChallengeFile::Preview => $challenge->preview_path === null ? null : [
                'path' => $challenge->preview_path,
                'name' => basename($challenge->preview_path),
            ],
            ChallengeFile::Response => $challenge->response_file === null ? null : [
                'path' => "challenges/responses/{$challenge->response_file}",
                'name' => $challenge->response_file,
            ],
        };

        if ($file === null || ! Storage::disk(self::DISK)->exists($file['path'])) {
            throw (new ModelNotFoundException)->setModel(Challenge::class, [$challengeId]);
        }

        return $file;
    }

    /** O desafio do aluno nesta aula; de outro aluno ou de outra aula, 404. */
    private function ownChallenge(User $student, string $courseSlug, int $lessonId, int $challengeId): Challenge
    {
        $lesson = $this->challengeLesson($student, $courseSlug, $lessonId);

        return Challenge::query()
            ->where('lesson_id', $lesson->id)
            ->where('user_id', $student->id)
            ->findOrFail($challengeId);
    }

    /** A aula do curso do aluno, se ela tem desafio; senão, 404. */
    private function challengeLesson(User $student, string $courseSlug, int $lessonId): Lesson
    {
        $lesson = $this->access->lessonInCourse($this->access->activeEnrollment($student, $courseSlug)->course, $lessonId);

        if (! $lesson->has_challenge) {
            throw (new ModelNotFoundException)->setModel(Lesson::class, [$lessonId]);
        }

        return $lesson;
    }
}
