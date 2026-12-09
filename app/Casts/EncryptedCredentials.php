<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Credenciais de serviço externo criptografadas no banco: no PHP é um array
 * (`['url' => ..., 'api_token' => ...]`), na coluna é um texto criptografado
 * (AES-256-CBC, o `Encrypter` do Laravel).
 *
 * Usa a chave própria `CREDENTIALS_ENCRYPTION_KEY` (config
 * `services.credentials_encryption.key`), e não a APP_KEY: quem grava é o
 * sistemb-back (admin, módulo Integrações), e cada API tem a sua APP_KEY. Cópia
 * do cast do store-back e do sistemb-back; aqui só se lê.
 *
 * @implements CastsAttributes<array<string, string>, array<string, string>>
 */
final class EncryptedCredentials implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $decoded = json_decode(self::encrypter()->decryptString((string) $value), true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, string>|null  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === []) {
            return null;
        }

        return self::encrypter()->encryptString(json_encode($value, JSON_THROW_ON_ERROR));
    }

    private static function encrypter(): Encrypter
    {
        $key = (string) config('services.credentials_encryption.key');

        if ($key === '') {
            throw new RuntimeException('CREDENTIALS_ENCRYPTION_KEY não configurada: as credenciais das integrações não podem ser lidas.');
        }

        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }

        return new Encrypter($key, 'AES-256-CBC');
    }
}
