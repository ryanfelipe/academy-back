<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * A base de toda lista paginada (Ryan, 2026-11-14, no store-back): a paginação é só o `meta`
 * com os quatro números. Sem os `links` do Laravel (fora e dentro do `meta`),
 * `path`, `from` e `to`: as URLs dele perdem a query (`language`, `currency`,
 * filtros) e apontam pro host da API, e o front monta a navegação com os
 * números.
 */
abstract class PaginatedCollection extends ResourceCollection
{
    /**
     * @param  array<string, mixed>  $paginated  o `toArray()` do paginador
     * @param  array<string, mixed>  $default  a paginação do Laravel (descartada)
     * @return array{meta: array{current_page: int, last_page: int, per_page: int, total: int}}
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [
            'meta' => [
                /** A página desta resposta (começa em 1). */
                'current_page' => (int) $paginated['current_page'],
                /** A última página (1 quando a lista está vazia). */
                'last_page' => (int) $paginated['last_page'],
                /** Itens por página. */
                'per_page' => (int) $paginated['per_page'],
                /** Itens da lista inteira. */
                'total' => (int) $paginated['total'],
            ],
        ];
    }
}
