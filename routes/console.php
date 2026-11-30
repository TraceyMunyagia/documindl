<?php

use App\Models\InsightQuestion;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
/*
| DocuMind's scheduled work. Times are Nairobi time (every business uses Africa/Nairobi for now).
| Locally: php artisan schedule:work. In production: one cron entry runs schedule:run every minute (Week 18).
*/

// Just after midnight, so "overdue" is correct from the start of the day.
Schedule::command('documind:sync-overdue')
    ->dailyAt('00:05')
    ->timezone(config('documind.display_timezone'))
    ->withoutOverlapping();

// Morning reminders, before most people start paying bills.
Schedule::command('documind:send-reminders')
    ->dailyAt('07:30')
    ->timezone(config('documind.display_timezone'))
    ->withoutOverlapping();

// Safety net for documents left behind if a worker died mid-job.
Schedule::command('documind:process-pending --stuck')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Read notifications older than 90 days aren't worth keeping.
Schedule::call(fn () => DB::table('notifications')
    ->whereNotNull('read_at')
    ->where('created_at', '<', now()->subDays(90))
    ->delete())
    ->name('prune-read-notifications')
    ->weekly();
Schedule::command('model:prune', ['--model' => [InsightQuestion::class]])
    ->dailyAt('02:15')
    ->timezone(config('documind.display_timezone'))
    ->withoutOverlapping();
Schedule::command('documind:contracts')
    ->dailyAt('07:35')
    ->timezone(config('documind.display_timezone'))
    ->withoutOverlapping();
