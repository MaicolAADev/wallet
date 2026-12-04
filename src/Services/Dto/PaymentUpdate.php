<?php

declare(strict_types=1);

namespace App\Services\Dto;

use App\Enums\TransactionStatus;
use App\Models\Money;

/** Lo que Stripe reporta sobre un pago, ya traducido al dominio. */
final class PaymentUpdate
{
    public function __construct(
        public readonly TransactionStatus $status,
        public readonly ?string $sessionId,
        public readonly ?string $paymentIntentId,
        /** Monto que Stripe cobró; se compara con el del depósito antes de abonar. */
        public readonly ?Money $chargedAmount,
        public readonly ?string $failureMessage,
    ) {
    }
}
