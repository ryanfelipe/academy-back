<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * O código do link de login. Em texto ele só existe no link: no banco
 * (`login_links.code_hash`) fica o hash, e é pelo hash que se procura. A mesma
 * conta do sistemb-back, que é quem cria o código.
 */
final class LoginLinkCode
{
    public static function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
