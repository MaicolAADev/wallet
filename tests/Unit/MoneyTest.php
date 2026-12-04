<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\Currency;
use App\Models\Money;
use InvalidArgumentException;
use Tests\TestCase;

final class MoneyTest extends TestCase
{
    public function testParsesDecimalAmountsWithoutFloats(): void
    {
        $this->assertSame(1250, Money::parse('12.5', Currency::USD)->amount);
        $this->assertSame(1250, Money::parse('12,50', Currency::USD)->amount);
        $this->assertSame(50, Money::parse('0.50', Currency::USD)->amount);
        $this->assertSame(2500, Money::parse(' 25 ', Currency::USD)->amount);
        $this->assertSame(1, Money::parse('0.01', Currency::USD)->amount);
    }

    public function testParsesZeroDecimalCurrencies(): void
    {
        $this->assertSame(5000, Money::parse('5000', Currency::JPY)->amount);
        $this->assertThrows(InvalidArgumentException::class, fn () => Money::parse('50.5', Currency::JPY));
    }

    public function testRejectsInvalidInput(): void
    {
        foreach (['', 'abc', '1.234', '1,000.00', '-5', '1e3', '12.'] as $input) {
            $this->assertThrows(InvalidArgumentException::class, fn () => Money::parse($input, Currency::USD));
        }
    }

    public function testFormatsWithThousandsSeparatorAndCurrency(): void
    {
        $this->assertSame('$1,234.56 USD', Money::ofMinor(123456, Currency::USD)->format());
        $this->assertSame('$0.05 USD', Money::ofMinor(5, Currency::USD)->format());
        $this->assertSame('¥5,000 JPY', Money::ofMinor(5000, Currency::JPY)->format());
        $this->assertSame('-€10.00 EUR', Money::ofMinor(-1000, Currency::EUR)->format());
    }

    public function testOfMajorUsesCurrencyDecimals(): void
    {
        $this->assertSame(1_000_000, Money::ofMajor(10_000, Currency::USD)->amount);
        $this->assertSame(10_000, Money::ofMajor(10_000, Currency::JPY)->amount);
    }

    public function testTryFromRejectsUnknownCurrencies(): void
    {
        $this->assertSame(null, Money::tryFrom(100, 'cop'));
        $this->assertSame(null, Money::tryFrom(null, 'usd'));
        $this->assertTrue(Money::tryFrom(100, 'USD')?->equals(Money::ofMinor(100, Currency::USD)) ?? false);
    }

    public function testEqualityConsidersCurrency(): void
    {
        $this->assertFalse(Money::ofMinor(100, Currency::USD)->equals(Money::ofMinor(100, Currency::EUR)));
        $this->assertThrows(
            InvalidArgumentException::class,
            fn () => Money::ofMinor(100, Currency::USD)->isLessThan(Money::ofMinor(100, Currency::EUR))
        );
    }
}
