<?php

declare(strict_types=1);

namespace App\Support\Storage;

/**
 * O endereço de um arquivo do bucket público do Academy (`academy-public`):
 * `STORAGE_ACADEMY_PUBLIC_URL` + o caminho. As pastas estão no
 * `docs/storage.md` da raiz. Sem a variável ou sem arquivo, `null`.
 */
final class AcademyPublicUrl
{
    public static function of(string $folder, ?string $fileName): ?string
    {
        $baseUrl = config('services.academy_public.url');

        if ($fileName === null || $fileName === '' || ! is_string($baseUrl) || $baseUrl === '') {
            return null;
        }

        return rtrim($baseUrl, '/').'/'.$folder.'/'.$fileName;
    }
}
