<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\EncryptedCredentials;
use Illuminate\Database\Eloquent\Model;

/**
 * Um serviço externo de uma loja (Zendesk, reCAPTCHA…), com os campos
 * criptografados. Quem grava é o admin (sistemb-back, módulo Integrações); o
 * academy-back só lê o Zendesk da loja E-Bordados. Os campos nunca saem pela
 * serialização (`$hidden`).
 *
 * @property int $site_id
 * @property string $integration `zendesk`, `recaptcha`, `resend`
 * @property array<string, string> $credentials
 */
final class SiteIntegration extends Model
{
    /** @var list<string> */
    protected $hidden = ['credentials'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credentials' => EncryptedCredentials::class,
        ];
    }

    /** Um campo cadastrado; vazio quando não tem. */
    public function field(string $name): string
    {
        return trim((string) ($this->credentials[$name] ?? ''));
    }
}
