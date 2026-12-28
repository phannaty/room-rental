<?php

namespace App\Enums;

/** What a monthly charge is counted by. */
enum ChargeBasis: string
{
    case Room = 'room';
    case Person = 'person';
    case Vehicle = 'vehicle';
}
