<?php

declare(strict_types=1);

/*
 * Só o academy-front chama do navegador, com o cookie da sessão: as origens
 * vêm do `.env` (`CORS_ALLOWED_ORIGINS`, separadas por vírgula; padrões em
 * `CORS_ALLOWED_ORIGIN_PATTERNS`, regex entre aspas simples no dotenv).
 */
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_filter(
        array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))
    ),
    'allowed_origins_patterns' => array_filter(
        array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGIN_PATTERNS', '')))
    ),
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
