<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Challenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Um desafio do aluno na aula. Os arquivos saem por endereços da própria API
 * (`.../challenges/{id}/files/{submission|preview|response}`), lidos do bucket
 * privado; `null` quando o desafio não tem aquele arquivo.
 *
 * @property array{course_slug: string, challenge: Challenge} $resource
 */
final class ChallengeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $challenge = $this->resource['challenge'];
        $files = sprintf(
            '/api/courses/%s/lessons/%d/challenges/%d/files',
            rawurlencode($this->resource['course_slug']),
            $challenge->lesson_id,
            $challenge->id,
        );

        return [
            'id' => $challenge->id,
            /** @var string O nome do arquivo que o aluno mandou, com a extensão */
            'file_name' => $challenge->original_name.'.'.$challenge->extension,
            /** @var string|null A observação do aluno */
            'notes' => $challenge->submission_notes,
            /** @var bool Corrigido pela equipe (senão, aguardando a correção) */
            'is_reviewed' => $challenge->isReviewed(),
            /** @var int|null A nota, de 1 a 5 */
            'grade' => $challenge->grade,
            'sent_at' => $challenge->created_at?->toIso8601String(),
            'file_url' => "{$files}/submission",
            /** @var string|null A prévia do bordado (só os desafios do legado têm) */
            'preview_url' => $challenge->preview_path === null ? null : "{$files}/preview",
            /** @var string|null O arquivo revisado que a equipe anexou */
            'response_file_url' => $challenge->response_file === null ? null : "{$files}/response",
        ];
    }

    /** O desafio acabado de mandar sai com 201 (o Laravel só faz isso sozinho com o model direto). */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        if ($this->resource['challenge']->wasRecentlyCreated) {
            $response->setStatusCode(201);
        }
    }
}
