<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\DoneResource;
use App\Http\Resources\LessonProgressResource;
use App\Http\Resources\LessonResource;
use App\Service\Lesson\LessonProgressService;
use App\Service\Lesson\LessonService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A aula do curso (`/api/courses/{slug}/lessons/{lessonId}`). */
final class LessonController extends Controller
{
    public function __construct(
        private readonly LessonService $lessons,
        private readonly LessonProgressService $progress,
    ) {}

    /** A aula: o vídeo, onde o aluno parou, a avaliação, a anotação, os materiais e os tópicos. */
    public function show(Request $request, string $slug, int $lessonId): LessonResource
    {
        return new LessonResource($this->lessons->show($request->user(), $slug, $lessonId));
    }

    /**
     * O progresso do vídeo, que o player manda a cada 12 s e ao fim: os trechos
     * assistidos desde o último envio (1 a 100, cada um 1% do vídeo) e a posição.
     */
    public function saveProgress(Request $request, string $slug, int $lessonId): LessonProgressResource
    {
        $data = $request->validate([
            'watched_buckets' => ['present', 'array', 'max:100'],
            'watched_buckets.*' => ['integer', 'between:1,100'],
            'position_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
        ]);

        return new LessonProgressResource($this->progress->save(
            $request->user(),
            $slug,
            $lessonId,
            array_map(intval(...), $data['watched_buckets']),
            (int) $data['position_seconds'],
        ));
    }

    /** A nota do aluno para a aula (1 a 5), gravada por cima. */
    public function rate(Request $request, string $slug, int $lessonId): DoneResource
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
        ]);

        $this->lessons->rate($request->user(), $slug, $lessonId, (int) $data['rating']);

        return new DoneResource;
    }

    /** A anotação do aluno na aula, gravada por cima (vazia apaga o texto). */
    public function saveNote(Request $request, string $slug, int $lessonId): DoneResource
    {
        $data = $request->validate([
            'content' => ['present', 'nullable', 'string', 'max:20000'],
        ]);

        $this->lessons->saveNote($request->user(), $slug, $lessonId, (string) ($data['content'] ?? ''));

        return new DoneResource;
    }

    /**
     * O arquivo do material, lido do bucket privado e entregue pela API (em
     * produção o storage não é visto de fora). Responde o arquivo, não JSON.
     */
    public function downloadMaterial(Request $request, string $slug, int $lessonId, int $materialId): StreamedResponse
    {
        $file = $this->lessons->materialFile($request->user(), $slug, $lessonId, $materialId);

        return Storage::disk('academy')->download($file['path'], $file['name']);
    }
}
