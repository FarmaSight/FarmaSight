<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('farmasight:run-predictions')->dailyAt('02:00');
Schedule::command('farmasight:run-associations')->weeklyOn(1, '03:00');
Schedule::command('farmasight:fetch-bmkg')->everyThreeHours();