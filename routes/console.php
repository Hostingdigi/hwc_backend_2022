<?php

use App\Services\ScheduledTasks;
use App\Support\WebpImages;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lets app:preflight see that the cron entry is running
Artisan::command('app:heartbeat', function () {
    Cache::forever('scheduler:last_run', now()->timestamp);
})->purpose('Record that the scheduler ran');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| Shared cPanel hosting cannot run a long-lived queue worker, so the cron
| entry below runs the scheduler every minute and the scheduler drains the
| database queue (queued emails) on each run:
|
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
|
| With QUEUE_CONNECTION=sync (the default) the queue job simply finds nothing.
|
*/

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| Daily tasks (App\Services\ScheduledTasks::DAILY), each recorded in scheduled_task_runs:
|   coupons:expire                     coupons past their validity date: status 1 -> 2 (expired)
|   sanctum:prune-expired --hours=24   expired mobile API tokens
|   queue:prune-failed --hours=168     failed queue jobs are kept a week for investigation
| If the server is too busy to run one at its minute, schedule:catch-up runs it within the hour.
| Check with: php artisan schedule:status
*/
foreach (ScheduledTasks::DAILY as $task => $time) {
    Schedule::call(fn () => app(ScheduledTasks::class)->run($task, 'schedule'))
        ->name($task)
        ->description($task)
        ->dailyAt($time)
        ->withoutOverlapping(30);
}

// Missed or failed daily tasks, run again (also recorded)
Schedule::call(fn () => app(ScheduledTasks::class)->run('schedule:catch-up', 'schedule'))
    ->name('schedule:catch-up')
    ->description('schedule:catch-up')
    ->hourlyAt(30)
    ->withoutOverlapping(30);

// Smaller copies of new or replaced pictures; the pages use the originals until their copy exists
Artisan::command('images:webp {--limit=300} {--folder=}', function () {
    if (!function_exists('imagewebp')) {
        $this->warn('PHP on this server cannot write WebP (GD extension); the original pictures are used.');

        return;
    }
    $removed = WebpImages::prune($this->option('folder'));
    $done = WebpImages::generate((int) $this->option('limit'), $this->option('folder'));
    $this->info("WebP copies made: {$done['made']}, left as they are: {$done['skipped']}, removed (original gone): {$removed}");
})->purpose('Make WebP copies of uploaded pictures and remove those of deleted ones');

Schedule::command('images:webp')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground();

// Proof of life for app:preflight
Schedule::command('app:heartbeat')->everyMinute();
