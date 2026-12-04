<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Monedas que acepta la app. Stripe maneja los montos en la unidad menor
 * (centavos), así que cada moneda define cuántos decimales tiene.
 */
enum Currency: string
{
    case USD = 'usd';
    case EUR = 'eur';
    case JPY = 'jpy';

    public function decimals(): int
    {
        return match ($this) {
            self::USD, self::EUR => 2,
            self::JPY => 0,
        };
    }

    /** Unidades menores que tiene una unidad mayor: 100 centavos = 1 USD. */
    public function minorUnitsPerMajor(): int
    {
        return 10 ** $this->decimals();
    }

    /**
     * Cobro mínimo que acepta Stripe, en unidad menor.
     *
     * @see https://docs.stripe.com/currencies#minimum-and-maximum-charge-amounts
     */
    public function stripeMinimumAmount(): int
    {
        return match ($this) {
            self::USD, self::EUR, self::JPY => 50,
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::USD => '$',
            self::EUR => '€',
            self::JPY => '¥',
        };
    }

    public function code(): string
    {
        return strtoupper($this->value);
    }
}
