<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * O desafio que o aluno manda na aula (`academy_challenges`), corrigido pela
 * equipe na administração (sistemb-back). Os arquivos ficam no bucket
 * `academy` (`docs/storage.md`): o enviado em `challenges/requests/{file_path}.{extension}`,
 * a prévia em `preview_path` e o revisado em `challenges/responses/{response_file}`.
 * `staff_notes` é anotação interna da equipe: o aluno não vê.
 *
 * @property int $id
 * @property int $lesson_id
 * @property int $user_id
 * @property string $original_name
 * @property string $file_path
 * @property string|null $preview_path
 * @property string $extension
 * @property string|null $submission_notes
 * @property string $status
 * @property int|null $grade
 * @property string|null $response_file
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['lesson_id', 'user_id', 'original_name', 'file_path', 'extension', 'submission_notes'])]
class Challenge extends Model
{
    protected $table = 'academy_challenges';

    protected function casts(): array
    {
        return [
            'grade' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isReviewed(): bool
    {
        return $this->status === 'reviewed';
    }
}
