<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Currency;

/** Billetera de un usuario. La moneda de la billetera define la de sus depósitos. */
final class Wallet
{
    public function __construct(
        public readonly User $owner,
        public readonly Money $balance,
    ) {
    }

    public function currency(): Currency
    {
        return $this->balance->currency;
    }
}
