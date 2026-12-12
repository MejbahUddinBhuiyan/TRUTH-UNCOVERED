<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Anonymous Reporting and Verified Citizen Badge (Member-3):
// erase NID images after their retention period. Needs `php artisan schedule:work` (local) or a cron entry.
Schedule::command('verification:purge-documents')->dailyAt('03:15')->withoutOverlapping();
