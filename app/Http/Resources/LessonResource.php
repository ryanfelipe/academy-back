<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Lesson;
use App\Models\LessonMaterial;
use App\Models\LessonProgress;
use App\Models\LessonTopic;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A aula aberta: o vídeo, onde o aluno parou e o conteúdo das abas.
 *
 * @property array{
 *     course_slug: string,
 *     lesson: Lesson,
 *     module: Module,
 *     progress: LessonProgress|null,
 *     rating: int|null,
 *     note: string,
 *     vdocipher: array{otp: string, playback_info: string}|null,
 * } $resource
 */
final class LessonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $lesson = $this->resource['lesson'];
        $progress = $this->resource['progress'];
        $isVdoCipher = $lesson->streaming_type === 'VDO';

        return [
            'id' => $lesson->id,
            'name' => $lesson->name,
            /** @var string|null Texto simples, com quebra de linha. */
            'description' => $lesson->description,
            /** @var bool A aula tem desafio (a aba Desafios). */
            'has_challenge' => $lesson->has_challenge,
            'module' => [
                'id' => $this->resource['module']->id,
                'name' => $this->resource['module']->name,
            ],
            /** @var int Os trechos do vídeo já assistidos, de 0 a 100. */
            'watched_percent' => min(100, $progress->watched_buckets_count ?? 0),
            /** @var bool */
            'is_completed' => $progress->is_completed ?? false,
            /** @var int Onde o vídeo continua (segundos). */
            'resume_at_seconds' => $progress->last_position_seconds ?? 0,
            /** @var int|null A nota do aluno (1 a 5); sem nota, `null`. */
            'rating' => $this->resource['rating'] === null ? null : (int) $this->resource['rating'],
            'note' => $this->resource['note'],
            'player' => [
                /** @var 'vdocipher'|'vimeo' */
                'platform' => $isVdoCipher ? 'vdocipher' : 'vimeo',
                /** @var string|null O id do vídeo no Vimeo. */
                'vimeo_video_id' => $isVdoCipher ? null : $lesson->video_id,
                /** @var string|null O código de acesso do VdoCipher; `null` se a plataforma falhou (o vídeo não abre). */
                'vdocipher_otp' => $this->resource['vdocipher']['otp'] ?? null,
                /** @var string|null */
                'vdocipher_playback_info' => $this->resource['vdocipher']['playback_info'] ?? null,
            ],
            'materials' => $lesson->materials->map(fn (LessonMaterial $material): array => [
                'id' => $material->id,
                'name' => $material->name,
                /** @var bool Link externo (abre noutra aba); senão, arquivo para baixar. */
                'is_link' => $material->isLink(),
                /** O link, ou o endereço do download na API (`/api/...`). */
                'url' => $material->isLink()
                    ? $material->file_url
                    : "/api/courses/{$this->resource['course_slug']}/lessons/{$lesson->id}/materials/{$material->id}",
            ])->all(),
            'topics' => $lesson->topics->map(fn (LessonTopic $topic): array => [
                'title' => $topic->title,
                /** @var int|null Onde o tópico começa no vídeo (segundos). */
                'time_seconds' => $topic->time_seconds,
            ])->all(),
        ];
    }
}
