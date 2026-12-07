<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * O progresso do aluno no curso (`academy_course_progress`, um por aluno e
 * curso): o percentual calculado das aulas, que o admin também lê.
 *
 * @property int $id
 * @property int $user_id
 * @property int $course_id
 * @property int $progress_percent
 */
#[Fillable(['user_id', 'course_id', 'progress_percent'])]
class CourseProgress extends Model
{
    protected $table = 'academy_course_progress';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'progress_percent' => 'integer',
        ];
    }
}
