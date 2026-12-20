<?php

namespace App\Console\Commands;

use App\Models\ScheduledTaskRun;
use App\Services\ScheduledTasks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * php artisan schedule:status [--recent=20]
 *
 * Did today's daily tasks run? One line per task (ScheduledTasks::DAILY), plus when the scheduler
 * itself and the hourly catch-up last ran. --recent lists the latest runs from scheduled_task_runs.
 * Exits 1 when a task failed or was missed today, so it can be used in a monitoring check.
 */
class ScheduleStatus extends Command
{
    protected $signature = 'schedule:status {--recent= : Also list the latest N runs}';

    protected $description = 'Show whether the daily scheduled tasks ran today';

    public function handle(ScheduledTasks $tasks): int
    {
        $this->line('Times are ' . config('app.timezone') . '. Now: ' . now()->format('Y-m-d H:i'));

        $problems = 0;
        $rows = [];
        foreach (array_keys(ScheduledTasks::DAILY) as $task) {
            $today = $tasks->stateToday($task);
            $last = $today['last'];

            $state = match ($today['state']) {
                'success' => '<info>OK</info> ' . $last->started_at->format('H:i') . ($last->trigger === 'schedule' ? '' : ' (' . $last->trigger . ')'),
                'running' => '<comment>RUNNING</comment> since ' . $last->started_at->format('H:i'),
                'failed' => '<error>FAILED</error> ' . $today['attempts'] . 'x',
                'missing' => '<error>MISSED</error>',
                default => 'not due yet',
            };
            $problems += in_array($today['state'], ['failed', 'missing'], true) ? 1 : 0;

            $rows[] = [
                $task,
                ScheduledTasks::DAILY[$task],
                $state,
                $today['lastSuccess'] ? $today['lastSuccess']->started_at->format('Y-m-d H:i') : 'never',
                $today['state'] === 'failed' ? mb_strimwidth((string) $last->output, 0, 60, '...') : '',
            ];
        }
        $this->table(['Task', 'Due', 'Today', 'Last success', 'Error'], $rows);

        $heartbeat = Cache::get('scheduler:last_run');
        $this->line('Scheduler (cron): ' . ($heartbeat ? 'last ran ' . now()->diffForHumans(\Illuminate\Support\Carbon::createFromTimestamp($heartbeat), true) . ' ago' : 'no record'));
        $catchUp = ScheduledTaskRun::where('task', 'schedule:catch-up')->orderByDesc('id')->first();
        $this->line('Catch-up (hourly): ' . ($catchUp ? 'last ran ' . $catchUp->started_at->format('Y-m-d H:i') . ' (' . $catchUp->status . ')' : 'no record'));

        if ($limit = (int) $this->option('recent')) {
            $recent = ScheduledTaskRun::orderByDesc('id')->limit($limit)->get();
            $this->table(['Started', 'Task', 'Trigger', 'Status', 'ms', 'Output'], $recent->map(fn ($run) => [
                $run->started_at->format('Y-m-d H:i:s'), $run->task, $run->trigger, $run->status, $run->duration_ms,
                mb_strimwidth(str_replace(["\r", "\n"], ' ', (string) $run->output), 0, 60, '...'),
            ]));
        }

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
