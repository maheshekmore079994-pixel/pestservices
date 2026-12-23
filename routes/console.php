<?php

use App\Domain\Tracking\Actions\ManageDutySessions;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tracking:prune', function (ManageDutySessions $sessions) {
    $days = (int) config('naturepest.tracking.retention_days', 90);
    $deleted = $sessions->prune($days);
    $this->info("Deleted {$deleted} location pings older than {$days} days.");
})->purpose('Delete location pings older than the configured retention period');

Schedule::command('tracking:prune')->dailyAt('03:30');
