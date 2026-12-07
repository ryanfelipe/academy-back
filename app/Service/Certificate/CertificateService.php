<?php

declare(strict_types=1);

namespace App\Service\Certificate;

use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Os certificados do aluno, como no academy de hoje (`CertificadoController`):
 * a matrícula tem certificado quando a equipe deu o código na administração
 * (`certificate_code`). Vale o certificado já emitido mesmo com a matrícula
 * cancelada ou vencida, e mesmo com o curso apagado. A página de verificação
 * é pública: quem tem o código (o QR do PDF) vê o aluno, o curso e a data.
 */
final class CertificateService
{
    public function __construct(private readonly CertificatePdfService $pdf) {}

    /** @return Collection<int, Enrollment> */
    public function listForStudent(User $student): Collection
    {
        return $this->withCertificate()
            ->where('user_id', $student->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * O PDF do certificado do aluno. Na primeira impressão grava
     * `certificate_printed_at`: é a data que sai no certificado, e não muda mais.
     *
     * @return array{code: string, pdf: string}
     */
    public function pdfForStudent(User $student, string $code): array
    {
        $enrollment = $this->withCertificate()
            ->where('user_id', $student->id)
            ->where('certificate_code', $code)
            ->firstOrFail();

        if ($enrollment->certificate_printed_at === null) {
            $enrollment->forceFill(['certificate_printed_at' => now()])->save();
        }

        return [
            'code' => $enrollment->certificate_code,
            'pdf' => $this->pdf->render(
                $student->name,
                $enrollment->certificate_printed_at,
                $enrollment->certificate_code,
                $this->verificationUrl($enrollment->certificate_code),
            ),
        ];
    }

    /** O certificado pelo código, para a página pública; código que não existe é 404. */
    public function verify(string $code): Enrollment
    {
        return $this->withCertificate()
            ->with('user:id,name')
            ->where('certificate_code', $code)
            ->firstOrFail();
    }

    /** O endereço da página de verificação no academy-front (vai no QR) */
    public function verificationUrl(string $code): string
    {
        return rtrim((string) config('services.academy_url'), '/').'/certificado/'.rawurlencode($code);
    }

    /** @return Builder<Enrollment> */
    private function withCertificate(): Builder
    {
        return Enrollment::query()
            ->whereNotNull('certificate_code')
            ->where('certificate_code', '!=', '')
            ->with(['course' => fn ($course) => $course->withTrashed()]);
    }
}
