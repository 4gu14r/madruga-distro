<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_decimal_values_are_converted_to_integer_cents(): void
    {
        $this->assertSame(10, Money::toCents('0.10'));
        $this->assertSame(20, Money::toCents('0.20'));
        $this->assertSame(123456, Money::toCents('1234.56'));
        $this->assertSame(-125, Money::toCents('-1.25'));
    }

    public function test_integer_cents_are_formatted_as_canonical_decimal_strings(): void
    {
        $this->assertSame('0.10', Money::fromCents(10));
        $this->assertSame('0.30', Money::fromCents(30));
        $this->assertSame('1234.56', Money::fromCents(123456));
        $this->assertSame('-1.25', Money::fromCents(-125));
    }

    public function test_normalization_does_not_use_float_arithmetic(): void
    {
        $this->assertSame('0.10', Money::normalize('0.1'));
        $this->assertSame('0.20', Money::normalize('0.20'));
        $this->assertSame('0.30', Money::fromCents(
            Money::toCents('0.10') + Money::toCents('0.20')
        ));
    }

    public function test_values_with_more_than_two_fraction_digits_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::toCents('1.235');
    }
}
