<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A avaliação do aluno na aula (`academy_lesson_ratings`, uma por aluno e
 * aula): nota de 1 a 5, gravada por cima.
 *
 * @property int $id
 * @property int $user_id
 * @property int $lesson_id
 * @property int $rating
 */
#[Fillable(['user_id', 'lesson_id', 'rating'])]
class LessonRating extends Model
{
    protected $table = 'academy_lesson_ratings';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }
}
