<?php

namespace App\Support;

/** Today's date in Cambodia. The server clock is UTC, which is 7 hours behind. */
class Today
{
    public static function date(): string
    {
        return now('Asia/Phnom_Penh')->toDateString();
    }
}
