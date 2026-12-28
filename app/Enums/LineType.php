<?php

namespace App\Enums;

enum LineType: string
{
    case Rent = 'rent';
    case Electricity = 'electricity';
    case Water = 'water';
    case Charge = 'charge';
}
