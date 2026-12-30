<?php

namespace App\Enums;

/** When a renter gets a reminder about an unpaid invoice. */
enum ReminderKind: string
{
    case Before = 'before';
    case Late = 'late';
    case Last = 'last';

    /** Days after the due date. */
    public function days(): int
    {
        return match ($this) {
            self::Before => -1,
            self::Late => 3,
            self::Last => 10,
        };
    }
}
