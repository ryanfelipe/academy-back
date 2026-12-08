<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * O "Pedir Suporte" da aula (`academy_support_requests`, decisão 9 do
 * `docs/academy-aluno-back.md`): a equipe atende pela administração
 * (sistemb-back). O módulo sai da aula. `attachment` é o nome do arquivo em
 * `support/`, no bucket `academy`; `null` sem anexo.
 *
 * @property int $id
 * @property int $user_id
 * @property int $course_id
 * @property int $lesson_id
 * @property string $message
 * @property string|null $attachment
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['user_id', 'course_id', 'lesson_id', 'message', 'attachment'])]
class SupportRequest extends Model
{
    protected $table = 'academy_support_requests';
}
