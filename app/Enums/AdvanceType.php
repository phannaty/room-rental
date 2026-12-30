<?php

namespace App\Enums;

/** Money paid before the invoice exists. */
enum AdvanceType: string
{
    case Received = 'received';
    case Used = 'used'; // paid an invoice
    case Refunded = 'refunded';

    public function sign(): int
    {
        return $this === self::Received ? 1 : -1;
    }
}
