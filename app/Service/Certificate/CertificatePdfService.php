<?php

declare(strict_types=1);

namespace App\Service\Certificate;

use Carbon\CarbonInterface;
use chillerlan\QRCode\Output\QRGdImageJPEG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use GdImage;
use RuntimeException;

/**
 * O desenho do certificado, igual ao do academy de hoje
 * (`CertificadoController@gerar`): a imagem `base.png` (2000×1414) com o nome
 * do aluno centrado, a data da primeira impressão por extenso, o código e o
 * QR, nas mesmas fontes e posições, numa folha A4 deitada. Os arquivos vieram
 * do legado (`public/certificado/`) para `resources/certificate/`. O QR aponta
 * para a página de verificação do academy-front.
 *
 * Não é `final`: o teste troca o desenho para conferir o que vai no certificado.
 */
class CertificatePdfService
{
    /** O nome fica centrado nesta faixa da imagem, como no legado */
    private const NAME_AREA_START = 340;

    private const NAME_AREA_WIDTH = 1310;

    private const NAME_SIZE = 50;

    public function render(string $studentName, CarbonInterface $printedAt, string $code, string $verificationUrl): string
    {
        $image = imagecreatefrompng($this->asset('base.png'));
        if ($image === false) {
            throw new RuntimeException('A imagem base do certificado não abriu.');
        }

        $black = (int) imagecolorallocate($image, 0, 0, 0);
        $gray = (int) imagecolorallocate($image, 51, 49, 48);
        $nameFont = $this->asset('kingred.otf');

        imagettftext($image, self::NAME_SIZE, 0, $this->nameStart($studentName, $nameFont), 550, $black, $nameFont, $studentName);
        imagettftext($image, 30, 0, 994, 820, $gray, $this->asset('forum-regular.ttf'), $this->longDate($printedAt));
        imagettftext($image, 17, 0, 1697, 360, $gray, $this->asset('arial.ttf'), $code);

        $qrCode = $this->qrCode($verificationUrl);
        imagecopymerge($image, $qrCode, 1660, 120, 3, 3, 223, 223, 100);

        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        return $this->pdf($jpeg);
    }

    /** "7 de dezembro de 2026", como o legado (`isoFormat('D [de] MMMM [de] YYYY')`) */
    private function longDate(CarbonInterface $date): string
    {
        return $date->locale('pt_BR')->isoFormat('D [de] MMMM [de] YYYY');
    }

    private function nameStart(string $name, string $font): int
    {
        $box = imagettfbbox(self::NAME_SIZE, 0, $font, $name);
        $width = $box === false ? 0 : abs($box[4] - $box[0]);

        return (int) ((self::NAME_AREA_WIDTH - $width) / 2 + self::NAME_AREA_START);
    }

    /** O QR do legado: versão 8, 4 pixels por módulo, em JPEG */
    private function qrCode(string $url): GdImage
    {
        $options = new QROptions([
            'version' => 8,
            'scale' => 4,
            'outputInterface' => QRGdImageJPEG::class,
            'outputBase64' => false,
            'gdImageUseUpscale' => false,
        ]);

        $image = imagecreatefromstring((new QRCode($options))->render($url));
        if ($image === false) {
            throw new RuntimeException('O QR do certificado não foi gerado.');
        }

        return $image;
    }

    /** A imagem ocupando a folha A4 deitada, sem margem */
    private function pdf(string $jpeg): string
    {
        $dompdf = new Dompdf;
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->loadHtml(
            '<html><head><style>@page { margin: 0 } body { margin: 0 } img { display: block; width: 297mm; height: 209.9mm }</style></head>'
            .'<body><img src="data:image/jpeg;base64,'.base64_encode($jpeg).'"></body></html>'
        );
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function asset(string $file): string
    {
        return resource_path('certificate/'.$file);
    }
}
