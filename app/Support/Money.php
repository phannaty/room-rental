<?php

namespace App\Support;

use App\Enums\Currency;

/** Money is a whole number: riel for KHR, cents for USD. Never a float. */
class Money
{
    public static function clean(mixed $value): string
    {
        return is_scalar($value) ? preg_replace('/[\s,]+/', '', Digits::latin((string) $value)) : '';
    }

    public static function pattern(?Currency $currency): string
    {
        return $currency === Currency::USD ? '/^\d{1,8}(\.\d{1,2})?$/' : '/^\d{1,10}$/';
    }

    /** "50.5" USD becomes 5050. The value must already match pattern(). */
    public static function toMinor(string $value, Currency $currency): int
    {
        [$whole, $part] = array_pad(explode('.', $value, 2), 2, '');

        return (int) ($whole.str_pad($part, $currency->decimals(), '0'));
    }

    /** For messages: "$1,250.50" or "200,000 ៛". */
    public static function display(int $minor, Currency $currency): string
    {
        return $currency === Currency::USD ? '$'.number_format($minor / 100, $minor % 100 ? 2 : 0) : number_format($minor).' ៛';
    }

    /** Whole-number division that rounds half up. */
    public static function divide(int $amount, int $by): int
    {
        return intdiv(2 * $amount + $by, 2 * $by);
    }

    /** 5050 USD becomes "50.50". */
    public static function toInput(int $minor, Currency $currency): string
    {
        if ($currency->decimals() === 0) {
            return (string) $minor;
        }

        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
