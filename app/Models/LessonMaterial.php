<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Um material da aula (`academy_lesson_materials`). A tabela é do sistemb-back;
 * aqui só se lê. `file_url` que começa com `http` é um link; o resto é o nome
 * do arquivo no bucket privado `academy`, em `materials/`.
 *
 * @property int $id
 * @property int $lesson_id
 * @property string $name
 * @property string $file_url
 */
class LessonMaterial extends Model
{
    use SoftDeletes;

    protected $table = 'academy_lesson_materials';

    public function isLink(): bool
    {
        return str_starts_with($this->file_url, 'http');
    }
}
