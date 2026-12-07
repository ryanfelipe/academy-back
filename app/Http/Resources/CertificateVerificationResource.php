<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A página pública de verificação do certificado (o QR do PDF leva a ela): o
 * aluno, o curso e a data que sai no certificado.
 *
 * @property Enrollment $resource
 */
final class CertificateVerificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $enrollment = $this->resource;

        return [
            'code' => $enrollment->certificate_code,
            'student_name' => $enrollment->user->name,
            'course_name' => $enrollment->course->name,
            /** @var string|null A data do certificado (a primeira impressão; antes dela, a emissão pela equipe), `AAAA-MM-DD` */
            'issued_on' => ($enrollment->certificate_printed_at ?? $enrollment->certificate_issued_at)?->toDateString(),
        ];
    }
}
