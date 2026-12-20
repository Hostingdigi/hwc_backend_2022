<?php

use App\Models\ScheduledTaskRun;
use App\Services\ScheduledTasks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Daily tasks are recorded in scheduled_task_runs, and schedule:catch-up runs any that were
// missed (server busy at their minute) or failed today.

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function taskRun(string $task, string $status, string $startedAt, string $trigger = 'schedule')
{
    return ScheduledTaskRun::create(['task' => $task, 'trigger' => $trigger, 'status' => $status, 'started_at' => $startedAt]);
}

it('records a successful run with its output', function () {
    $run = app(ScheduledTasks::class)->run('coupons:expire', 'manual');

    expect($run->fresh())
        ->status->toBe('success')
        ->trigger->toBe('manual')
        ->exit_code->toBe(0)
        ->output->toBe('No coupons to expire.')
        ->and($run->finished_at)->not->toBeNull();
});

it('records a failing command and a crashing one, without throwing', function () {
    Artisan::command('test:fails', fn () => 1);
    Artisan::command('test:crashes', fn () => throw new RuntimeException('database is down'));

    $tasks = app(ScheduledTasks::class);

    expect($tasks->run('test:fails')->status)->toBe('failed')
        ->and($tasks->run('test:crashes'))->status->toBe('failed')->output->toContain('database is down');
});

it('registers every daily task and the hourly catch-up with the scheduler', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->keyBy(fn ($event) => $event->description);

    foreach (ScheduledTasks::DAILY as $task => $time) {
        [$hour, $minute] = explode(':', $time);
        expect($events[$task]->expression)->toBe((int) $minute . ' ' . (int) $hour . ' * * *');
    }
    expect($events['schedule:catch-up']->expression)->toBe('30 * * * *');
});

it('a scheduled daily task records its run', function () {
    Carbon::setTestNow('2026-12-18 00:05:00');
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->firstWhere('description', 'coupons:expire');

    $event->run(app());

    expect(ScheduledTaskRun::where(['task' => 'coupons:expire', 'trigger' => 'schedule', 'status' => 'success'])->count())->toBe(1);
});

it('catch-up runs a task that was missed today', function () {
    // queue:prune-failed and sanctum:prune-expired ran; coupons:expire did not (server busy at 00:05)
    taskRun('sanctum:prune-expired --hours=24', 'success', '2026-12-18 00:10:00');
    taskRun('queue:prune-failed --hours=168', 'success', '2026-12-18 00:15:00');
    taskRun('coupons:expire', 'success', '2026-12-17 00:05:00'); // yesterday's run does not count

    $this->artisan('schedule:catch-up')->expectsOutputToContain('coupons:expire: missed today, running now...')->assertSuccessful();

    expect(ScheduledTaskRun::where(['task' => 'coupons:expire', 'trigger' => 'catch-up', 'status' => 'success'])->count())->toBe(1)
        ->and(ScheduledTaskRun::where('trigger', 'catch-up')->count())->toBe(1);

    // Next hour: nothing left to do
    $this->artisan('schedule:catch-up')->assertSuccessful();
    expect(ScheduledTaskRun::where('trigger', 'catch-up')->count())->toBe(1);
});

it('catch-up does not run a task before its time today', function () {
    Carbon::setTestNow('2026-12-18 00:02:00');

    $this->artisan('schedule:catch-up')->expectsOutputToContain('coupons:expire: not-due')->assertSuccessful();

    expect(ScheduledTaskRun::count())->toBe(0);
});

it('catch-up retries a failed task, at most 3 times a day', function () {
    foreach (array_keys(ScheduledTasks::DAILY) as $task) {
        taskRun($task, 'success', '2026-12-18 00:20:00');
    }
    ScheduledTaskRun::where('task', 'coupons:expire')->update(['status' => 'failed']);

    $this->artisan('schedule:catch-up')->expectsOutputToContain('coupons:expire: failed today (attempt 2 of 3), running now...');
    expect(ScheduledTaskRun::where('task', 'coupons:expire')->latest('id')->first()->status)->toBe('success');

    // Two failures plus a failing retry = 3: no more today
    ScheduledTaskRun::where('task', 'coupons:expire')->update(['status' => 'failed']);
    taskRun('coupons:expire', 'failed', '2026-12-18 02:30:00', 'catch-up');
    $this->artisan('schedule:catch-up')->expectsOutputToContain('coupons:expire: failed 3 times today: giving up until tomorrow');
    expect(ScheduledTaskRun::where('task', 'coupons:expire')->count())->toBe(3);
});

it('catch-up leaves a task alone while it is still running, and closes runs that died', function () {
    foreach (array_keys(ScheduledTasks::DAILY) as $task) {
        taskRun($task, 'success', '2026-12-18 00:20:00');
    }
    ScheduledTaskRun::where('task', 'coupons:expire')->delete();
    taskRun('coupons:expire', 'running', '2026-12-18 09:45:00');          // started 15 minutes ago
    $dead = taskRun('queue:prune-failed --hours=168', 'running', '2026-12-17 23:00:00'); // yesterday, never finished

    $this->artisan('schedule:catch-up')->expectsOutputToContain('coupons:expire: running')->expectsOutputToContain('1 run(s) never finished');

    expect($dead->fresh()->status)->toBe('failed')
        ->and(ScheduledTaskRun::where('task', 'coupons:expire')->count())->toBe(1);
});

it('catch-up deletes history older than 90 days', function () {
    taskRun('coupons:expire', 'success', '2026-08-01 00:05:00');
    $recent = taskRun('coupons:expire', 'success', '2026-12-01 00:05:00');

    $this->artisan('schedule:catch-up --dry-run'); // a dry run changes nothing
    expect(ScheduledTaskRun::count())->toBe(2);

    $this->artisan('schedule:catch-up');
    expect(ScheduledTaskRun::where('started_at', '<', '2026-12-01')->count())->toBe(0)
        ->and($recent->fresh())->not->toBeNull();
});

it('schedule:status shows each task and fails when one was missed', function () {
    taskRun('coupons:expire', 'success', '2026-12-18 02:30:00', 'catch-up');
    taskRun('sanctum:prune-expired --hours=24', 'success', '2026-12-18 00:10:00');

    $this->artisan('schedule:status')
        ->expectsOutputToContain('Times are UTC')
        ->assertFailed(); // queue:prune-failed missed

    taskRun('queue:prune-failed --hours=168', 'success', '2026-12-18 00:15:00');
    $this->artisan('schedule:status --recent=5')->assertSuccessful();
});

it('app:preflight warns when a daily task has not succeeded for over 26 hours', function () {
    foreach (array_keys(ScheduledTasks::DAILY) as $task) {
        taskRun($task, 'success', '2026-12-18 00:20:00');
    }
    ScheduledTaskRun::where('task', 'coupons:expire')->update(['started_at' => '2026-12-16 00:05:00']);

    Artisan::call('app:preflight');
    $output = Artisan::output();

    expect($output)->toMatch('/WARN.*Daily task coupons:expire.*schedule:status/')
        ->and($output)->toMatch('/OK.*Daily task queue:prune-failed/');
});
