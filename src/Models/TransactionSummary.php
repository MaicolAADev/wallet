<?php

declare(strict_types=1);

namespace App\Models;

/** Transacción con el nombre de su usuario, para los listados. */
final class TransactionSummary
{
    public function __construct(
        public readonly Transaction $transaction,
        public readonly string $userName,
    ) {
    }
}
