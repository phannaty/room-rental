<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('landlords:morning')->dailyAt('08:00')->timezone('Asia/Phnom_Penh')->withoutOverlapping();
Schedule::command('invoices:remind')->dailyAt('09:00')->timezone('Asia/Phnom_Penh')->withoutOverlapping();
