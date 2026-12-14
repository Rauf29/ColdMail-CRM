<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Hostinger Cron Automation Schedules (2-Minute Ceiling Safe)
|--------------------------------------------------------------------------
*/

// Dispatch scheduled campaign outreach emails (Priority: Due Follow-ups first)
Schedule::command('campaign:dispatch')
    ->everyMinute()
    ->withoutOverlapping(2);

// Sync replies from Gmail & cancel future follow-ups if human replied (90s time-box)
Schedule::command('mailboxes:sync --time-box=90')
    ->everyTwoMinutes()
    ->withoutOverlapping(3);

// Daily check to auto ramp-up mailbox sending caps up to 30/day
Schedule::command('ramp:advance')
    ->dailyAt('00:05');

// Daily encrypted database snapshot backup
Schedule::command('db:backup')
    ->dailyAt('02:00');
