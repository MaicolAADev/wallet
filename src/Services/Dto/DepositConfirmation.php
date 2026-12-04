<?php

declare(strict_types=1);

namespace App\Services\Dto;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\StatusMapper;

/** Resultado al volver de Stripe Checkout. */
final class DepositConfirmation
{
    public function __construct(
        public readonly CheckoutSession $session,
        public readonly ?Transaction $transaction,
    ) {
    }

    public function isPaid(): bool
    {
        return StatusMapper::fromCheckoutSession($this->session) === TransactionStatus::SUCCEEDED;
    }
}
