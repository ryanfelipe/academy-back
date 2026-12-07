<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um tópico da aula, o capítulo do vídeo (`academy_lesson_topics`). A tabela é
 * do sistemb-back; aqui só se lê.
 *
 * @property int $id
 * @property int $lesson_id
 * @property string $title
 * @property int|null $time_seconds onde o capítulo começa no vídeo
 */
class LessonTopic extends Model
{
    protected $table = 'academy_lesson_topics';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'time_seconds' => 'integer',
        ];
    }
}
