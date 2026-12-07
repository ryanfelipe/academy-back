<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A anotação do aluno na aula (`academy_lesson_notes`, uma por aluno e aula):
 * texto, gravado por cima.
 *
 * @property int $id
 * @property int $user_id
 * @property int $lesson_id
 * @property string $content
 */
#[Fillable(['user_id', 'lesson_id', 'content'])]
class LessonNote extends Model
{
    protected $table = 'academy_lesson_notes';
}
