<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Exact decimal money operations backed by integer cents.
 *
 * Floating-point inputs are normalized once at the HTTP boundary. All
 * multiplication, addition, and subtotal calculations use integer cents.
 */
final class Money
{
    public static function toCents(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        if (is_float($amount)) {
            if (! is_finite($amount)) {
                throw new InvalidArgumentException('Money amount must be finite.');
            }

            $amount = number_format($amount, 2, '.', '');
        }

        $value = trim((string) $amount);

        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d{1,2}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException('Money amount must use a decimal value with up to two fraction digits.');
        }

        $whole = (int) $matches[2];
        $fraction = (int) str_pad($matches[3] ?? '', 2, '0');

        $cents = ($whole * 100) + $fraction;

        return ($matches[1] ?? '') === '-' ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $negative = $cents < 0;
        $absolute = abs($cents);
        $whole = intdiv($absolute, 100);
        $fraction = $absolute % 100;

        return ($negative ? '-' : '').$whole.'.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
    }

    public static function normalize(string|int|float|null $amount): string
    {
        return self::fromCents(self::toCents($amount));
    }
}
