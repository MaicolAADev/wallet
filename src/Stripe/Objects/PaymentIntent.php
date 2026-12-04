<?php

declare(strict_types=1);

namespace App\Stripe\Objects;

use App\Models\Money;
use App\Stripe\Payload;

/** PaymentIntent de Stripe (pi_...): el intento de cobro detrás de una sesión de Checkout. */
final class PaymentIntent
{
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REQUIRES_PAYMENT_METHOD = 'requires_payment_method';

    private const DEFAULT_ERROR_MESSAGE = 'El pago fue rechazado.';

    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly int $amount,
        public readonly int $amountReceived,
        public readonly string $currency,
        /** ID del depósito local, enviado en la metadata al crear la sesión. */
        public readonly ?int $transactionId,
        /** Mensaje del último intento rechazado, si lo hubo. */
        public readonly ?string $lastPaymentError,
        /** Solo viene si se pidió expandir latest_charge. */
        public readonly ?Charge $latestCharge,
        public readonly int $createdAt,
    ) {
    }

    public static function fromPayload(Payload $payload): self
    {
        $error = $payload->optionalObject('last_payment_error');
        $charge = $payload->optionalObject('latest_charge');

        return new self(
            id: $payload->string('id'),
            status: $payload->string('status'),
            amount: $payload->int('amount'),
            amountReceived: $payload->int('amount_received'),
            currency: $payload->string('currency'),
            transactionId: $payload->optionalObject('metadata')?->optionalNumericId('transaction_id'),
            lastPaymentError: $error === null ? null : ($error->optionalString('message') ?? self::DEFAULT_ERROR_MESSAGE),
            latestCharge: $charge === null ? null : Charge::fromPayload($charge),
            createdAt: $payload->int('created'),
        );
    }

    public function totalAmount(): ?Money
    {
        return Money::tryFrom($this->amount, $this->currency);
    }

    public function receivedAmount(): ?Money
    {
        return Money::tryFrom($this->amountReceived, $this->currency);
    }
}
