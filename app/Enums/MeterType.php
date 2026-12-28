<?php

namespace App\Enums;

enum MeterType: string
{
    case Electricity = 'electricity'; // kWh
    case Water = 'water'; // cubic metres
}
