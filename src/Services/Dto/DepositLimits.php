<?php

declare(strict_types=1);

namespace App\Services\Dto;

use App\Enums\Currency;
use App\Models\Money;

/** Monto mínimo y máximo de un depósito en una moneda. */
final class DepositLimits
{
    public function __construct(
        public readonly Currency $currency,
        public readonly Money $minimum,
        public readonly Money $maximum,
    ) {
    }

    public function allows(Money $amount): bool
    {
        return !$amount->isLessThan($this->minimum) && !$amount->isGreaterThan($this->maximum);
    }
}
