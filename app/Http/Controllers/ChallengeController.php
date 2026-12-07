<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ChallengeFile;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\DeletedResource;
use App\Http\Resources\LessonChallengesResource;
use App\Service\Challenge\ChallengeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Os desafios do aluno na aula (`/api/courses/{slug}/lessons/{lessonId}/challenges`). */
final class ChallengeController extends Controller
{
    public function __construct(private readonly ChallengeService $challenges) {}

    public function index(Request $request, string $slug, int $lessonId): LessonChallengesResource
    {
        return new LessonChallengesResource($this->challenges->listForLesson($request->user(), $slug, $lessonId));
    }

    /** Manda um desafio: o `.emb` (até 20 MB) e a observação. */
    public function store(Request $request, string $slug, int $lessonId): ChallengeResource
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'extensions:emb', 'max:20480'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ]);

        /** @status 201 */
        return new ChallengeResource($this->challenges->submit($request->user(), $slug, $lessonId, $request->file('file'), $data['notes'] ?? null));
    }

    /** Exclui o desafio, mesmo corrigido (o arquivo fica no storage). */
    public function destroy(Request $request, string $slug, int $lessonId, int $challengeId): DeletedResource
    {
        $this->challenges->delete($request->user(), $slug, $lessonId, $challengeId);

        return new DeletedResource;
    }

    /**
     * Um arquivo do desafio, lido do bucket privado: o enviado e o revisado
     * baixam com o nome; a prévia abre na tela (é a imagem do card).
     */
    public function downloadFile(Request $request, string $slug, int $lessonId, int $challengeId, string $kind): StreamedResponse
    {
        $file = $this->challenges->file($request->user(), $slug, $lessonId, $challengeId, ChallengeFile::from($kind));

        return $kind === ChallengeFile::Preview->value
            ? Storage::disk('academy')->response($file['path'])
            : Storage::disk('academy')->download($file['path'], $file['name']);
    }
}
