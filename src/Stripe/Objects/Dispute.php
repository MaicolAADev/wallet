<?php

declare(strict_types=1);

namespace App\Stripe\Objects;

use App\Models\Money;
use App\Stripe\Payload;

/** Disputa o contracargo de un pago (dp_...). */
final class Dispute
{
    private const STATUS_WON = 'won';
    /** Las consultas previas ("inquiries") empiezan así y no retiran fondos. */
    private const INQUIRY_STATUS_PREFIX = 'warning_';

    public function __construct(
        public readonly string $id,
        public readonly ?string $paymentIntentId,
        public readonly int $amount,
        public readonly string $currency,
        public readonly string $status,
    ) {
    }

    public static function fromPayload(Payload $payload): self
    {
        return new self(
            id: $payload->string('id'),
            paymentIntentId: $payload->optionalId('payment_intent'),
            amount: $payload->int('amount'),
            currency: $payload->string('currency'),
            status: $payload->string('status'),
        );
    }

    public function isInquiry(): bool
    {
        return str_starts_with($this->status, self::INQUIRY_STATUS_PREFIX);
    }

    public function isWon(): bool
    {
        return $this->status === self::STATUS_WON;
    }

    public function disputedAmount(): ?Money
    {
        return Money::tryFrom($this->amount, $this->currency);
    }
}
