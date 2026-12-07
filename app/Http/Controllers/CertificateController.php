<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\CertificateVerificationResource;
use App\Http\Resources\StudentCertificatesResource;
use App\Service\Certificate\CertificateService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Os certificados do aluno (`/api/certificates`) e a verificação pública. */
final class CertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function index(Request $request): StudentCertificatesResource
    {
        return new StudentCertificatesResource($this->certificates->listForStudent($request->user()));
    }

    /** A verificação pública do certificado pelo código (sem login). */
    public function show(string $code): CertificateVerificationResource
    {
        return new CertificateVerificationResource($this->certificates->verify($code));
    }

    /**
     * O PDF do certificado, gerado na hora (abre no navegador). É arquivo, não
     * JSON, como os downloads (`StreamedResponse`): exceção aprovada no teste de
     * arquitetura.
     */
    public function downloadPdf(Request $request, string $code): Response
    {
        $certificate = $this->certificates->pdfForStudent($request->user(), $code);

        return new Response($certificate['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificado-'.$certificate['code'].'.pdf"',
        ]);
    }
}
