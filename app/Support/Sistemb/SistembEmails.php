<?php

declare(strict_types=1);

namespace App\Support\Sistemb;

use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * E-mails transacionais: quem monta e manda é o sistemb-back, como para a
 * loja (`store-back/app/Support/Sistemb/SistembEmails.php`). Aqui só se põe na
 * fila `emails` do banco compartilhado (tabela `jobs`) o contexto, o id da
 * referência e os parâmetros, pelo NOME do handler do sistemb — a classe não
 * existe aqui. O worker da fila `emails` do sistemb executa.
 *
 * A conexão é sempre a `database`: é ela que liga as duas aplicações (com
 * `sync` o academy-back tentaria executar o handler).
 */
final class SistembEmails
{
    /** Quem atende a fila no sistemb-back — o contrato entre as duas aplicações. */
    public const HANDLER = 'App\Jobs\SendTransactionalEmail@handle';

    public const QUEUE = 'emails';

    private const CONNECTION = 'database';

    /**
     * Link do esqueci a senha: o mesmo e-mail da loja (`PASSWORD_RESET`, Ryan,
     * 2026-12-07). O sistemb monta o link com o endereço do front da loja da
     * conta, e a senha nova se cria lá.
     */
    public function passwordReset(User $user, string $token): void
    {
        $this->queue('PASSWORD_RESET', $user->id, [
            'token' => $token,
            'expires_in_minutes' => (int) config('auth.passwords.users.expire'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function queue(string $context, int $referenceId, array $params = []): void
    {
        Queue::connection(self::CONNECTION)->pushOn(self::QUEUE, self::HANDLER, [
            'context' => $context,
            'reference_id' => $referenceId,
            'params' => $params,
        ]);
    }
}
