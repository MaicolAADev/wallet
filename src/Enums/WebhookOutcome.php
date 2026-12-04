<?php

declare(strict_types=1);

namespace App\Enums;

enum WebhookOutcome: string
{
    /** Se aplicó a una transacción (o no correspondía a ninguna de la app). */
    case PROCESSED = 'processed';
    /** El tipo de evento no le interesa a la app. */
    case IGNORED = 'ignored';
    /** El evento ya se había procesado antes. */
    case DUPLICATE = 'duplicate';
    /** Los datos no coinciden con el depósito; quedó registrado para revisión. */
    case REJECTED = 'rejected';
}
