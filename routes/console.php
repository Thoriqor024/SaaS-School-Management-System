<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('library:expire-memberships')->dailyAt('00:05');
Schedule::command('assets:mark-overdue')->dailyAt('00:10');
Schedule::command('alerts:generate')->dailyAt('00:15');
Schedule::command('activity:prune')->dailyAt('00:20');
Schedule::command('backup:create')->dailyAt('00:30');
