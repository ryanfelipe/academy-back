<?php

declare(strict_types=1);

namespace App\Support\VideoPlatform;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * O código de acesso (OTP) de um vídeo do VdoCipher, como no academy de hoje
 * (`app/Services/VdoService.php`): um por vez que o aluno abre a aula, com o id
 * do aluno escrito por cima do vídeo (marca d'água).
 *
 * Doc oficial (2026-12-07):
 * - `POST https://dev.vdocipher.com/api/videos/{videoID}/otp`, com
 *   `Authorization: Apisecret {segredo}`
 *   (https://www.vdocipher.com/docs/server/playbackauth/otp e /docs/server/authorization);
 * - `ttl` em segundos (padrão 6 horas; /docs/server/playbackauth/ttl);
 * - `annotate` é uma lista JSON dentro do JSON (/docs/server/playbackauth/anno);
 * - a resposta traz `otp` e `playbackInfo`, que o player usa em
 *   `https://player.vdocipher.com/v2/?otp=…&playbackInfo=…` (/docs/player/v2/).
 *
 * Os valores da marca d'água e o `ttl` são os do academy de hoje. Falhou: `null`
 * (a aula abre sem o vídeo, com o aviso no front) e o erro vai para o log.
 */
final class VdoCipher
{
    private const OTP_URL = 'https://dev.vdocipher.com/api/videos/%s/otp';

    private const TTL_SECONDS = 3000;

    /** @return array{otp: string, playback_info: string}|null */
    public function otp(string $videoId, int $studentId): ?array
    {
        $secret = config('services.vdocipher.api_secret');

        if (! is_string($secret) || $secret === '') {
            Log::warning('VdoCipher sem VDOCIPHER_API_SECRET: a aula abre sem o vídeo.');

            return null;
        }

        try {
            $response = Http::withHeaders(['Authorization' => 'Apisecret '.$secret])
                ->acceptJson()
                ->asJson()
                ->timeout(10)
                ->post(sprintf(self::OTP_URL, rawurlencode($videoId)), [
                    'ttl' => self::TTL_SECONDS,
                    'annotate' => json_encode([[
                        'type' => 'rtext',
                        'text' => (string) $studentId,
                        'alpha' => '0.50',
                        'color' => '#f5f7fa',
                        'size' => '14',
                        'interval' => '5000',
                    ]]),
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('VdoCipher fora do ar ao pedir o código do vídeo.', ['video_id' => $videoId, 'error' => $exception->getMessage()]);

            return null;
        }

        $otp = $response->json('otp');
        $playbackInfo = $response->json('playbackInfo');

        if ($response->failed() || ! is_string($otp) || ! is_string($playbackInfo)) {
            Log::warning('VdoCipher não devolveu o código do vídeo.', ['video_id' => $videoId, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

            return null;
        }

        return ['otp' => $otp, 'playback_info' => $playbackInfo];
    }
}
