<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('permissions:evaluate-due')
    ->dailyAt('00:05')
    ->withoutOverlapping();

Schedule::command('permission-letters:generate')->dailyAt('06:00');