<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Uma aula do módulo (`academy_lessons`, em ordem por `position`). A tabela é
 * do sistemb-back; aqui só se lê.
 *
 * @property int $id
 * @property int $module_id
 * @property string $name
 * @property int $position
 * @property int $duration_seconds a duração do vídeo, que o admin busca na plataforma
 */
class Lesson extends Model
{
    use SoftDeletes;

    protected $table = 'academy_lessons';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'has_challenge' => 'boolean',
        ];
    }
}
