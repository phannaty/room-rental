<?php

namespace App\Enums;

enum ExpenseType: string
{
    case Repair = 'repair';
    case Electricity = 'electricity';
    case Water = 'water';
    case Salary = 'salary';
    case Internet = 'internet';
    case Rubbish = 'rubbish';
    case Tax = 'tax';
    case Other = 'other';
}
