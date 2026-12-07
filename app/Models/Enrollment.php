<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A matrícula do aluno num curso (`academy_enrollments`, uma por aluno e
 * curso). A tabela é do sistemb-back: quem cria e muda a matrícula é o admin e
 * a compra; o aluno só lê (exceto a primeira impressão do certificado).
 *
 * Acesso ao curso = `active` com `expires_at` no futuro. `active` vencida
 * ainda entra no Academy, para ver o aviso de renovação.
 *
 * @property int $id
 * @property int $user_id
 * @property int $course_id
 * @property EnrollmentStatus $status
 * @property Carbon $expires_at
 * @property string|null $certificate_code o código do certificado, dado pela equipe na administração
 * @property Carbon|null $certificate_issued_at
 * @property Carbon|null $certificate_printed_at a primeira impressão: a data que sai no certificado
 * @property-read Course $course
 * @property-read User $user
 */
class Enrollment extends Model
{
    protected $table = 'academy_enrollments';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'enrolled_at' => 'datetime',
            'last_enrolled_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_certificate_analyzed' => 'boolean',
            'certificate_issued_at' => 'datetime',
            'certificate_printed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
