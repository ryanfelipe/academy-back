<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Os certificados do aluno (as matrículas com o código dado pela equipe).
 *
 * @property Collection<int, Enrollment> $resource
 */
final class StudentCertificatesResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var list<CertificateResource> */
            'certificates' => CertificateResource::collection($this->resource)->values(),
        ];
    }
}
