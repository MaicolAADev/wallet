<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Lo que reporta Stripe no corresponde con el depósito registrado
 * (otro monto, otra moneda u otro ID). Nunca se abona en ese caso.
 */
final class PaymentMismatchException extends RuntimeException
{
}
