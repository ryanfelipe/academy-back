<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * O progresso do aluno na aula (`academy_lesson_progress`, um por aluno e
 * aula). O aluno grava: os trechos assistidos (1 a 100, cada um 1% do vídeo),
 * a posição onde parou e quando viu por último. A aula completa com 75 trechos.
 *
 * @property int $id
 * @property int $user_id
 * @property int $lesson_id
 * @property int $course_id
 * @property list<int>|null $watched_buckets
 * @property int $watched_buckets_count
 * @property bool $is_completed
 * @property int $last_position_seconds
 * @property Carbon|null $last_viewed_at
 */
class LessonProgress extends Model
{
    protected $table = 'academy_lesson_progress';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'watched_buckets' => 'array',
            'watched_buckets_count' => 'integer',
            'is_completed' => 'boolean',
            'last_position_seconds' => 'integer',
            'last_viewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
