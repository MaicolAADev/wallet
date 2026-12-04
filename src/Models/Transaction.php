<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransactionStatus;
use DateTimeImmutable;

/** Depósito a una billetera pagado con Stripe Checkout. */
final class Transaction
{
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly Money $amount,
        public readonly TransactionStatus $status,
        public readonly string $idempotencyKey,
        public readonly ?string $stripeSessionId,
        public readonly ?string $stripePaymentIntentId,
        public readonly ?string $failureMessage,
        public readonly Money $refundedAmount,
        public readonly ?DateTimeImmutable $creditedAt,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $updatedAt,
    ) {
    }

    public function isCredited(): bool
    {
        return $this->creditedAt !== null;
    }

    public function isPartiallyRefunded(): bool
    {
        return !$this->refundedAmount->isZero() && $this->status !== TransactionStatus::REFUNDED;
    }

    /** ID de Stripe más útil para consultarla: el PaymentIntent si ya existe, si no la sesión. */
    public function stripeReference(): ?string
    {
        return $this->stripePaymentIntentId ?? $this->stripeSessionId;
    }

    /**
     * Comprueba que los IDs que trae Stripe sean los que ya tiene guardados
     * la transacción. Un ID que todavía no se ha guardado no se compara.
     */
    public function matchesStripeIds(?string $sessionId, ?string $paymentIntentId): bool
    {
        $sessionMatches = $sessionId === null
            || $this->stripeSessionId === null
            || $this->stripeSessionId === $sessionId;

        $paymentIntentMatches = $paymentIntentId === null
            || $this->stripePaymentIntentId === null
            || $this->stripePaymentIntentId === $paymentIntentId;

        return $sessionMatches && $paymentIntentMatches;
    }
}
