<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('accounts:purge-deactivated')->daily();
Schedule::command('elevations:expire')->everyFiveMinutes();

Schedule::command('cashbooks:reconcile-balances')->dailyAt('02:30');

Schedule::command('reports:purge-expired')->dailyAt('03:15');
Schedule::command('fx:refresh')->dailyAt('04:00')->withoutOverlapping();
Schedule::command('insights:run')->dailyAt('02:45')->withoutOverlapping();
Schedule::command('summaries:send-daily')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('recurring:run')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('imports:purge-stale')->dailyAt('03:30');
Schedule::command('bank-feeds:sync')->hourly()->withoutOverlapping();
Schedule::command('zimra:run')->everyFiveMinutes()->withoutOverlapping();
