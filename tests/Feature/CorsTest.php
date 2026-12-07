<?php

declare(strict_types=1);

/*
 * Sem CORS (Ryan, 2026-12-05): o academy-front chama a API no `/api` do próprio
 * endereço, então nenhuma resposta libera outra origem.
 */

it('não libera CORS para nenhuma origem', function (string $method): void {
    $response = $this->withHeaders([
        'Origin' => 'https://outro-site.example',
        'Access-Control-Request-Method' => 'POST',
    ])->json($method, '/api/auth/me');

    expect($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse()
        ->and($response->headers->has('Access-Control-Allow-Credentials'))->toBeFalse();
})->with(['GET', 'OPTIONS']);
