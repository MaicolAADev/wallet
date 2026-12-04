<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** No se pudo mover saldo (la billetera no existe o es de otra moneda). */
final class WalletException extends RuntimeException
{
}
