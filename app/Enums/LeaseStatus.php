<?php

namespace App\Enums;

enum LeaseStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Ended = 'ended';
}
