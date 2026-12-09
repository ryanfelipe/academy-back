<?php

declare(strict_types=1);

namespace App\Service\Help;

use App\Models\User;

/**
 * O Fale Conosco do aluno: abre um chamado no Zendesk em nome dele, como no
 * academy antigo (`MinhaContaController::submitFaleConosco`), com o mesmo
 * assunto (Ryan, 2026-12-09: o Zendesk continua; P-035 respondida).
 */
final class ContactService
{
    private const SUBJECT = 'FALE CONOSCO ACADEMY';

    public function __construct(private readonly ZendeskService $zendesk) {}

    public function send(User $student, string $message): void
    {
        $this->zendesk->openTicket($student, self::SUBJECT, $message);
    }
}
