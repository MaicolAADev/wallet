<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Transaction;
use RuntimeException;

/** El formulario de depósito ya se había enviado y ese depósito ya avanzó. */
final class DuplicateDepositException extends RuntimeException
{
    public function __construct(public readonly Transaction $transaction)
    {
        parent::__construct("El depósito #{$transaction->id} ya fue procesado.");
    }
}
