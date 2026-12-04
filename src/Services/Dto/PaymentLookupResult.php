<?php

declare(strict_types=1);

namespace App\Services\Dto;

use App\Models\Transaction;

/** Resultado de buscar un pago en Stripe y en la base de datos local. */
final class PaymentLookupResult
{
    private function __construct(
        public readonly string $query,
        public readonly ?StripePaymentDetails $payment,
        public readonly ?Transaction $transaction,
        public readonly ?string $error,
    ) {
    }

    public static function empty(): self
    {
        return new self('', null, null, null);
    }

    public static function found(string $query, StripePaymentDetails $payment, ?Transaction $transaction): self
    {
        return new self($query, $payment, $transaction, null);
    }

    public static function failed(string $query, string $error, ?Transaction $transaction = null): self
    {
        return new self($query, null, $transaction, $error);
    }

    /**
     * Se ofrece sincronizar si Stripe reporta otro estado y la máquina de
     * estados permite el cambio (por ejemplo, porque el webhook no llegó).
     */
    public function canSync(): bool
    {
        return $this->payment !== null
            && $this->transaction !== null
            && $this->payment->mappedStatus !== $this->transaction->status
            && $this->transaction->status->canTransitionTo($this->payment->mappedStatus);
    }
}
