<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// Run once daily at 8:00 AM — checks for due follow-ups and sends reminders
Schedule::command('reminders:send-followups')
    ->dailyAt('10:00')
    ->withoutOverlapping();

