<?php

declare(strict_types=1);

namespace App\Stripe\Objects;

use App\Models\Money;
use App\Stripe\Payload;

/** Cargo de Stripe (ch_...). Se usa para mostrar la tarjeta y para los reembolsos. */
final class Charge
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $paymentIntentId,
        public readonly int $amount,
        public readonly int $amountRefunded,
        public readonly string $currency,
        public readonly ?CardDetails $card,
        public readonly ?string $billingEmail,
    ) {
    }

    public static function fromPayload(Payload $payload): self
    {
        $card = $payload->optionalObject('payment_method_details')?->optionalObject('card');

        return new self(
            id: $payload->string('id'),
            paymentIntentId: $payload->optionalId('payment_intent'),
            amount: $payload->int('amount'),
            amountRefunded: $payload->int('amount_refunded'),
            currency: $payload->string('currency'),
            card: $card === null ? null : CardDetails::fromPayload($card),
            billingEmail: $payload->optionalObject('billing_details')?->optionalString('email'),
        );
    }

    /** Total reembolsado hasta ahora (Stripe lo envía acumulado). */
    public function refundedAmount(): ?Money
    {
        return Money::tryFrom($this->amountRefunded, $this->currency);
    }
}
