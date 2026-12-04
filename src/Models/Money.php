<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Currency;
use InvalidArgumentException;

/**
 * Monto en la unidad menor de su moneda (centavos para USD), como lo maneja
 * Stripe. Nunca se usan floats, así no hay errores de redondeo.
 */
final class Money
{
    private function __construct(
        public readonly int $amount,
        public readonly Currency $currency,
    ) {
    }

    public static function ofMinor(int $amount, Currency $currency): self
    {
        return new self($amount, $currency);
    }

    public static function ofMajor(int $amount, Currency $currency): self
    {
        return new self($amount * $currency->minorUnitsPerMajor(), $currency);
    }

    /**
     * Monto que viene de Stripe (entero + código de moneda). Devuelve null si
     * falta alguno de los dos o la moneda no es una de las que maneja la app.
     */
    public static function tryFrom(?int $amount, ?string $currencyCode): ?self
    {
        $currency = $currencyCode === null ? null : Currency::tryFrom(strtolower($currencyCode));
        return $amount === null || $currency === null ? null : new self($amount, $currency);
    }

    /**
     * Convierte lo que escribe el usuario ("12.5", "12,50") a unidad menor
     * trabajando con el texto, sin pasar por float.
     *
     * @throws InvalidArgumentException si el texto no es un monto válido.
     */
    public static function parse(string $input, Currency $currency): self
    {
        $decimals = $currency->decimals();
        $pattern = $decimals === 0
            ? '/^(\d{1,9})$/'
            : '/^(\d{1,9})(?:[.,](\d{1,' . $decimals . '}))?$/';

        if (preg_match($pattern, trim($input), $matches) !== 1) {
            throw new InvalidArgumentException($decimals === 0
                ? 'Ingresa un monto entero, sin decimales ni separador de miles.'
                : "Ingresa un monto válido (por ejemplo 25.00), con máximo {$decimals} decimales y sin separador de miles.");
        }

        $fraction = str_pad($matches[2] ?? '', $decimals, '0');
        return new self((int) $matches[1] * $currency->minorUnitsPerMajor() + (int) $fraction, $currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount === $other->amount;
    }

    public function isLessThan(self $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->amount < $other->amount;
    }

    public function isGreaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->amount > $other->amount;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    /** "$1,234.56 USD". Se formatea con aritmética entera, sin floats. */
    public function format(): string
    {
        $decimals = $this->currency->decimals();
        $absolute = abs($this->amount);
        $major = intdiv($absolute, $this->currency->minorUnitsPerMajor());
        $minor = $absolute % $this->currency->minorUnitsPerMajor();

        $text = number_format($major, 0, '.', ',');
        if ($decimals > 0) {
            $text .= '.' . str_pad((string) $minor, $decimals, '0', STR_PAD_LEFT);
        }

        return ($this->amount < 0 ? '-' : '') . $this->currency->symbol() . $text . ' ' . $this->currency->code();
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "No se pueden comparar montos en {$this->currency->code()} y {$other->currency->code()}."
            );
        }
    }
}
