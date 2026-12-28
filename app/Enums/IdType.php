<?php

namespace App\Enums;

enum IdType: string
{
    case NationalId = 'national_id';
    case Passport = 'passport';
    case Other = 'other';
}
