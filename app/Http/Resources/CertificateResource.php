<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Enrollment;
use App\Support\Storage\AcademyPublicUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Um certificado do aluno na tela Certificados: o curso e o PDF, gerado na
 * hora pela API (`/api/certificates/{código}/pdf`).
 *
 * @property Enrollment $resource
 */
final class CertificateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $enrollment = $this->resource;

        return [
            'code' => $enrollment->certificate_code,
            'course_name' => $enrollment->course->name,
            /** @var string|null A imagem do cartão do curso; sem imagem, `null`. */
            'card_image_url' => AcademyPublicUrl::of('courses', $enrollment->course->card_image),
            'pdf_url' => '/api/certificates/'.rawurlencode((string) $enrollment->certificate_code).'/pdf',
        ];
    }
}
