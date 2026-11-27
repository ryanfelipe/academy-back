<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * A senha do cliente, a mesma da loja (`store-back/app/Support/Auth/CustomerPassword.php`):
 * sem diferença de maiúsculas, porque o público é leigo e erra o case. A loja
 * grava e compara sempre esta forma, então o login e a senha nova daqui também.
 *
 * `mb_strtolower` (não `strtolower`) porque as senhas em português têm ç/á/ã.
 *
 * Sem a senha legada (`legacy_password`): todas as senhas dos clientes vão
 * estar migradas para bcrypt antes de o academy-back subir (Ryan, 2026-11-26).
 */
final class CustomerPassword
{
    public static function normalize(string $plain): string
    {
        return mb_strtolower($plain, 'UTF-8');
    }
}
