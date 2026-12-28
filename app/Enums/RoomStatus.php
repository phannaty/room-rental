<?php

namespace App\Enums;

/** Occupied or vacant is not stored here: it is worked out from active leases. */
enum RoomStatus: string
{
    case Active = 'active';
    case Repair = 'repair';
    case Retired = 'retired';
}
