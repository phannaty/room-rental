<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Khqr = 'khqr'; // KHQR or any bank transfer, checked by hand
    case Deposit = 'deposit'; // taken from the deposit the landlord holds
    case Advance = 'advance'; // paid earlier, used by App\Support\Advances
}
