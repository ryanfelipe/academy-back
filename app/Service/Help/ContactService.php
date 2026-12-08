<?php

declare(strict_types=1);

namespace App\Service\Help;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * O Fale Conosco do aluno. No legado virava chamado no Zendesk; aqui o destino
 * ainda não foi escolhido (Ryan, 2026-12-08: "depois eu falo com vc onde vamos
 * plugar", `docs/perguntas.md`). Até lá a mensagem fica só no log, com quem
 * mandou.
 */
final class ContactService
{
    public function send(User $student, string $message): void
    {
        Log::info('Fale Conosco do Academy (destino ainda não definido).', [
            'user_id' => $student->id,
            'email' => $student->email,
            'message' => $message,
        ]);
    }
}
