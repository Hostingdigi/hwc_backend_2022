<?php

namespace App\Services;

use App\Models\ScheduledTaskRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * The daily tasks the site depends on, and a record of every run (table scheduled_task_runs).
 *
 * On shared hosting the cron entry runs schedule:run once a minute. If the server is busy during
 * the one minute a daily task is due, Laravel skips it until the next day. So each task here is
 * run through run() (which records it), and schedule:catch-up (hourly) runs any task that has not
 * succeeded since it was due today, retrying a failing one at most MAX_ATTEMPTS times a day.
 * Every task here must be safe to run twice.
 *
 * Times are in the app timezone (config app.timezone).
 */
class ScheduledTasks
{
    /** Artisan command => time it is due each day */
    public const DAILY = [
        'coupons:expire' => '00:05',
        'sanctum:prune-expired --hours=24' => '00:10',
        'queue:prune-failed --hours=168' => '00:15',
    ];

    /** Runs (scheduled + catch-up) a failing task gets per day before catch-up gives up */
    public const MAX_ATTEMPTS = 3;

    /** A run still "running" after this long died without finishing (server killed it) */
    public const STALE_AFTER_MINUTES = 60;

    /** History kept */
    public const KEEP_DAYS = 90;

    private const OUTPUT_LIMIT = 2000;

    /** Runs an artisan command and records the run. Never throws: a failure is recorded instead. */
    public function run(string $task, string $trigger = 'schedule'): ScheduledTaskRun
    {
        $started = microtime(true);
        $run = ScheduledTaskRun::create([
            'task' => $task,
            'trigger' => $trigger,
            'status' => ScheduledTaskRun::RUNNING,
            'started_at' => now(),
            'host' => substr((string) gethostname(), 0, 100),
        ]);

        // Its own buffer: Artisan::output() only holds the latest call, and catch-up nests calls
        $buffer = new BufferedOutput();
        try {
            $exitCode = Artisan::call($task, [], $buffer);
            $output = $buffer->fetch();
        } catch (Throwable $e) {
            report($e);
            $exitCode = 1;
            $output = get_class($e) . ': ' . $e->getMessage();
        }

        $run->update([
            'status' => $exitCode === 0 ? ScheduledTaskRun::SUCCESS : ScheduledTaskRun::FAILED,
            'finished_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'exit_code' => $exitCode,
            'output' => self::trimOutput($output),
        ]);

        return $run;
    }

    /** When the task is due on the given day (today by default). */
    public static function dueAt(string $task, ?Carbon $day = null): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', self::DAILY[$task]));

        return ($day ?? now())->copy()->setTime($hour, $minute);
    }

    /**
     * Today's state of a daily task:
     *  - not-due: before its time today
     *  - success: succeeded since it was due today
     *  - running: a run started within STALE_AFTER_MINUTES has not finished
     *  - failed: every attempt today failed (attempts = how many)
     *  - missing: due, but no run since
     *
     * @return array{state: string, attempts: int, last: ?ScheduledTaskRun, lastSuccess: ?ScheduledTaskRun}
     */
    public function stateToday(string $task): array
    {
        $due = self::dueAt($task);
        $runs = ScheduledTaskRun::where('task', $task)->where('started_at', '>=', $due)->orderByDesc('id')->get();
        $lastSuccess = ScheduledTaskRun::where('task', $task)->where('status', ScheduledTaskRun::SUCCESS)->orderByDesc('id')->first();

        $state = match (true) {
            now()->lt($due) => 'not-due',
            $runs->contains('status', ScheduledTaskRun::SUCCESS) => 'success',
            $runs->contains(fn ($run) => $run->status === ScheduledTaskRun::RUNNING && $run->started_at->gt(now()->subMinutes(self::STALE_AFTER_MINUTES))) => 'running',
            $runs->isNotEmpty() => 'failed',
            default => 'missing',
        };

        return ['state' => $state, 'attempts' => $runs->count(), 'last' => $runs->first(), 'lastSuccess' => $lastSuccess];
    }

    /** Runs that never finished (the process was killed) are marked failed. Returns how many. */
    public function closeStaleRuns(): int
    {
        return ScheduledTaskRun::where('status', ScheduledTaskRun::RUNNING)
            ->where('started_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->update([
                'status' => ScheduledTaskRun::FAILED,
                'finished_at' => now(),
                'output' => 'Did not finish (the process stopped before the task ended).',
            ]);
    }

    /** Deletes history older than KEEP_DAYS. Returns how many rows. */
    public function prune(): int
    {
        return ScheduledTaskRun::where('started_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    private static function trimOutput(string $output): ?string
    {
        $output = trim($output);
        if ($output === '') {
            return null;
        }

        return mb_strlen($output) > self::OUTPUT_LIMIT ? '...' . mb_substr($output, -self::OUTPUT_LIMIT) : $output;
    }
}
