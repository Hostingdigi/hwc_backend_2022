<?php

namespace App\Console\Commands;

use App\Services\ScheduledTasks;
use Illuminate\Console\Command;

/**
 * php artisan schedule:catch-up [--dry-run]
 *
 * Runs hourly. For each daily task (ScheduledTasks::DAILY): if it is past its time today and it has
 * not succeeded since, run it now (a missed run when the server was busy, or a failed one, up to
 * ScheduledTasks::MAX_ATTEMPTS a day). Also closes runs that never finished and deletes history
 * older than ScheduledTasks::KEEP_DAYS.
 */
class ScheduleCatchUp extends Command
{
    protected $signature = 'schedule:catch-up {--dry-run : Show what would run, without running it}';

    protected $description = 'Run daily scheduled tasks that were missed or failed today';

    public function handle(ScheduledTasks $tasks): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (!$dryRun && ($stale = $tasks->closeStaleRuns())) {
            $this->warn("$stale run(s) never finished: marked failed.");
        }

        $failed = 0;
        foreach (array_keys(ScheduledTasks::DAILY) as $task) {
            $today = $tasks->stateToday($task);

            $reason = match ($today['state']) {
                'missing' => 'missed today',
                'failed' => $today['attempts'] < ScheduledTasks::MAX_ATTEMPTS ? 'failed today (attempt ' . ($today['attempts'] + 1) . ' of ' . ScheduledTasks::MAX_ATTEMPTS . ')' : null,
                default => null,
            };

            if ($reason === null) {
                $detail = $today['state'] === 'failed' ? 'failed ' . $today['attempts'] . ' times today: giving up until tomorrow' : $today['state'];
                $this->line("$task: $detail");
                continue;
            }

            if ($dryRun) {
                $this->line("$task: $reason, would run now");
                continue;
            }

            $this->line("$task: $reason, running now...");
            $run = $tasks->run($task, 'catch-up');
            $run->status === 'success' ? $this->info("  done in {$run->duration_ms} ms") : $this->error('  failed: ' . $run->output);
            $failed += $run->status === 'success' ? 0 : 1;
        }

        if (!$dryRun && ($pruned = $tasks->prune())) {
            $this->line("Deleted $pruned run(s) older than " . ScheduledTasks::KEEP_DAYS . ' days.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
