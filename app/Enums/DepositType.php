<?php

namespace App\Enums;

/** A deposit is not income. Only a deducted part becomes income. */
enum DepositType: string
{
    case Received = 'received';
    case Deducted = 'deducted';
    case Refunded = 'refunded';

    public function sign(): int
    {
        return $this === self::Received ? 1 : -1;
    }
}
