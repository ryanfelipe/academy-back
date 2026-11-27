<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A situação da matrícula, igual à do sistemb-back. "Vencida" não é situação:
 * é a `active` com o vencimento no passado.
 */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Interrupted = 'interrupted';
    case Canceled = 'canceled';
}
