<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily early-warning assessment for the current academic year.
Schedule::command('students:assess-risks')
    ->dailyAt('02:00')
    ->withoutOverlapping();
