<?php

namespace App\Enums;

enum Currency: string
{
    case KHR = 'KHR';
    case USD = 'USD';

    /** Digits after the decimal point: riel has none, dollars have cents. */
    public function decimals(): int
    {
        return $this === self::USD ? 2 : 0;
    }
}
