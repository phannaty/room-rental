<?php

namespace App\Support;

class Phone
{
    /**
     * Turn any usual way of writing a phone number into +85512345678 form.
     * Returns null when it is not a usable number.
     */
    public static function normalize(?string $value): ?string
    {
        $value = preg_replace('/[\s().\-]+/u', '', Digits::latin((string) $value));

        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        } elseif (str_starts_with($value, '0')) {
            $value = '+855'.substr($value, 1);
        } elseif (str_starts_with($value, '855')) {
            $value = '+'.$value;
        }

        // People often keep the 0 after the country code: +855 012...
        $value = preg_replace('/^\+8550/', '+855', $value);

        $pattern = str_starts_with($value, '+855') ? '/^\+855[1-9]\d{7,8}$/' : '/^\+[1-9]\d{7,14}$/';

        return preg_match($pattern, $value) ? $value : null;
    }

    /** +85512000001 becomes 012 000 001. */
    public static function display(?string $phone): ?string
    {
        if ($phone === null || ! str_starts_with($phone, '+855')) {
            return $phone;
        }

        $local = '0'.substr($phone, 4);

        return trim(substr($local, 0, 3).' '.substr($local, 3, 3).' '.substr($local, 6));
    }
}
