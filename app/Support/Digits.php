<?php

namespace App\Support;

class Digits
{
    /** Turn Khmer digits (០-៩) into 0-9, so either keyboard works. */
    public static function latin(string $value): string
    {
        return strtr($value, [
            '០' => '0', '១' => '1', '២' => '2', '៣' => '3', '៤' => '4',
            '៥' => '5', '៦' => '6', '៧' => '7', '៨' => '8', '៩' => '9',
        ]);
    }
}
