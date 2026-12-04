<?php

declare(strict_types=1);

namespace App\Enums;

/** Tipos de movimiento del libro de la billetera (wallet_movements). */
enum WalletMovementType: string
{
    case DEPOSIT = 'deposit';
    case REFUND = 'refund';
    case DISPUTE_OPENED = 'dispute_opened';
    case DISPUTE_WON = 'dispute_won';

    /** 1 suma al saldo, -1 resta. */
    public function sign(): int
    {
        return match ($this) {
            self::DEPOSIT, self::DISPUTE_WON => 1,
            self::REFUND, self::DISPUTE_OPENED => -1,
        };
    }
}
