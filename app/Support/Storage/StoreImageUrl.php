<?php

declare(strict_types=1);

namespace App\Support\Storage;

/**
 * O endereço de um arquivo do bucket das imagens da loja (`STORAGE_IMAGES_URL`
 * + o caminho), como a foto da conta (`users.avatar_path`). Sem a variável ou
 * sem arquivo, `null`.
 */
final class StoreImageUrl
{
    public static function of(?string $path): ?string
    {
        $baseUrl = config('services.store_images.url');

        if ($path === null || $path === '' || ! is_string($baseUrl) || $baseUrl === '') {
            return null;
        }

        return rtrim($baseUrl, '/').'/'.$path;
    }
}
