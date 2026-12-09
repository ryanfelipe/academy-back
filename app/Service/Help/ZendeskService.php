<?php

declare(strict_types=1);

namespace App\Service\Help;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Models\SiteIntegration;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Os chamados do Academy no Zendesk, como no academy antigo
 * (`MinhaContaController::submitFaleConosco` e `LessonController::support`),
 * com a conta do Zendesk que o admin cadastrou para a loja E-Bordados
 * (Admin › Integrações › Zendesk, a mesma do Fale Conosco da loja). Decisão
 * do Ryan, 2026-12-09 (P-035 e P-036).
 *
 * Fonte: especificação oficial (developer.zendesk.com/zendesk/oas.yaml,
 * baixada em 2026-12-09, sha256 bcb1eebe…45c4):
 *   - `POST /api/v2/tickets` (`CreateTicket`) → 201; `requester` com nome e
 *     e-mail cria ou acha o usuário; `custom_fields` é lista de `{id, value}`;
 *     `comment.uploads` é a lista de tokens dos anexos;
 *   - `POST /api/v2/uploads?filename=` (`UploadFiles`) → 201 com
 *     `upload.token`; o corpo é o arquivo, e o `Content-Type` tem de ser o do
 *     arquivo;
 *   - autenticação Basic `{email}/token:{api_token}`.
 */
final class ZendeskService
{
    /** A loja cujo Zendesk o Academy usa: a E-Bordados (`sites.id`). */
    private const SITE_ID = 1;

    /** Campo do chamado com o código do cliente — o mesmo do legado e da loja. */
    private const CUSTOMER_FIELD = 'customer_field_id';

    private const TIMEOUT_SECONDS = 15;

    /**
     * Abre o chamado em nome do aluno, com o anexo quando vier. Zendesk não
     * cadastrado, fora do ar ou recusando → 503 `CONTACT_UNAVAILABLE`.
     */
    public function openTicket(User $student, string $subject, string $body, ?UploadedFile $attachment = null): void
    {
        $zendesk = $this->zendesk();
        $uploads = $attachment === null ? [] : [$this->upload($zendesk, $attachment)];

        $comment = ['body' => $body];

        if ($uploads !== []) {
            $comment['uploads'] = $uploads;
        }

        $ticket = [
            'subject' => $subject,
            'comment' => $comment,
            'requester' => ['name' => $student->name, 'email' => $student->email],
        ];

        $customerField = $zendesk->field(self::CUSTOMER_FIELD);

        if ($customerField !== '') {
            $ticket['custom_fields'] = [['id' => (int) $customerField, 'value' => $student->id]];
        }

        $this->send($zendesk, fn (PendingRequest $http) => $http->post('/api/v2/tickets', ['ticket' => $ticket]), 'ticket');
    }

    /** Sobe o arquivo e devolve o token que o chamado leva em `comment.uploads`. */
    private function upload(SiteIntegration $zendesk, UploadedFile $file): string
    {
        $response = $this->send(
            $zendesk,
            fn (PendingRequest $http) => $http
                ->withBody((string) $file->getContent(), (string) ($file->getMimeType() ?: 'application/octet-stream'))
                ->post('/api/v2/uploads?'.http_build_query(['filename' => $file->getClientOriginalName() ?: 'anexo'], encoding_type: PHP_QUERY_RFC3986)),
            'upload',
        );

        $token = $response->json('upload.token');

        if (! is_string($token) || $token === '') {
            report(new RuntimeException('Zendesk upload: response without upload.token.'));

            throw new ApiException(ApiErrorCode::ContactUnavailable);
        }

        return $token;
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(SiteIntegration $zendesk, callable $call, string $step): Response
    {
        $http = Http::baseUrl(rtrim($zendesk->field('url'), '/'))
            ->withBasicAuth($zendesk->field('email').'/token', $zendesk->field('api_token'))
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);

        try {
            $response = $call($http);
        } catch (ConnectionException $e) {
            report($e);

            throw new ApiException(ApiErrorCode::ContactUnavailable, previous: $e);
        }

        if ($response->status() !== 201) {
            report(new RuntimeException("Zendesk {$step} {$response->status()}: ".mb_substr($response->body(), 0, 500)));

            throw new ApiException(ApiErrorCode::ContactUnavailable);
        }

        return $response;
    }

    /** O Zendesk da loja E-Bordados; sem endereço, e-mail ou token → 503. */
    private function zendesk(): SiteIntegration
    {
        $zendesk = SiteIntegration::query()
            ->where('site_id', self::SITE_ID)
            ->where('integration', 'zendesk')
            ->first();

        foreach (['url', 'email', 'api_token'] as $field) {
            if ($zendesk === null || $zendesk->field($field) === '') {
                report(new RuntimeException('Zendesk da loja E-Bordados não cadastrado no admin (Integrações).'));

                throw new ApiException(ApiErrorCode::ContactUnavailable);
            }
        }

        return $zendesk;
    }
}
