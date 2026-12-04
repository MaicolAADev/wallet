<?php

declare(strict_types=1);

namespace App\Stripe\Objects;

use App\Models\Money;
use App\Stripe\Payload;

/** Sesión de Stripe Checkout (cs_...): la página de pago hospedada por Stripe. */
final class CheckoutSession
{
    public const STATUS_OPEN = 'open';
    public const STATUS_COMPLETE = 'complete';
    public const STATUS_EXPIRED = 'expired';

    public const PAYMENT_STATUS_PAID = 'paid';
    public const PAYMENT_STATUS_NO_PAYMENT_REQUIRED = 'no_payment_required';

    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly string $paymentStatus,
        public readonly ?int $amountTotal,
        public readonly ?string $currency,
        /** URL de la página de pago; solo existe mientras la sesión está abierta. */
        public readonly ?string $url,
        /** ID del depósito local, de la metadata o de client_reference_id. */
        public readonly ?int $transactionId,
        public readonly ?string $paymentIntentId,
        /** Solo viene si se pidió expandir payment_intent. */
        public readonly ?PaymentIntent $paymentIntent,
        public readonly ?string $customerEmail,
        public readonly int $createdAt,
        public readonly int $expiresAt,
    ) {
    }

    public static function fromPayload(Payload $payload): self
    {
        $expandedIntent = $payload->optionalObject('payment_intent');

        return new self(
            id: $payload->string('id'),
            status: $payload->string('status'),
            paymentStatus: $payload->string('payment_status'),
            amountTotal: $payload->optionalInt('amount_total'),
            currency: $payload->optionalString('currency'),
            url: $payload->optionalString('url'),
            transactionId: $payload->optionalObject('metadata')?->optionalNumericId('transaction_id')
                ?? $payload->optionalNumericId('client_reference_id'),
            paymentIntentId: $payload->optionalId('payment_intent'),
            paymentIntent: $expandedIntent === null ? null : PaymentIntent::fromPayload($expandedIntent),
            customerEmail: $payload->optionalObject('customer_details')?->optionalString('email')
                ?? $payload->optionalString('customer_email'),
            createdAt: $payload->int('created'),
            expiresAt: $payload->int('expires_at'),
        );
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isComplete(): bool
    {
        return $this->status === self::STATUS_COMPLETE;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function isPaid(): bool
    {
        return in_array($this->paymentStatus, [self::PAYMENT_STATUS_PAID, self::PAYMENT_STATUS_NO_PAYMENT_REQUIRED], true);
    }

    public function totalAmount(): ?Money
    {
        return Money::tryFrom($this->amountTotal, $this->currency);
    }
}
