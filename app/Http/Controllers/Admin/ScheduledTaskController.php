<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTaskRun;
use App\Services\ScheduledTasks;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Settings > Scheduled Tasks: today's state of each daily task (ScheduledTasks::DAILY),
 * the run history (scheduled_task_runs), and a "Run now" button for when a task was missed.
 * No role-rights module of its own: open to admins with Manage Admin (module 33) and super admins.
 */
class ScheduledTaskController extends Controller
{
    private const PER_PAGE = 25;

    /** Manage Admin: AuthorizeAdminModule maps /admin/scheduled-tasks to it as well */
    private const MODULE = 33;

    public function index(Request $request, ScheduledTasks $tasks)
    {
        $this->authorizeAccess();

        $taskFilter = (string) $request->query('task', '');
        $statusFilter = (string) $request->query('status', '');

        $summary = collect(array_keys(ScheduledTasks::DAILY))->map(fn ($task) => ['task' => $task, 'due' => ScheduledTasks::DAILY[$task]] + $tasks->stateToday($task));

        $runs = ScheduledTaskRun::query()
            ->when($taskFilter !== '', fn ($query) => $query->where('task', $taskFilter))
            ->when(in_array($statusFilter, $this->statuses(), true), fn ($query) => $query->where('status', $statusFilter))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $heartbeat = Cache::get('scheduler:last_run');
        $schedulerLastRun = $heartbeat ? Carbon::createFromTimestamp($heartbeat, config('app.timezone')) : null;
        $catchUpLastRun = ScheduledTaskRun::where('task', 'schedule:catch-up')->orderByDesc('id')->first();

        return view('admin.scheduledtasks.index', [
            'summary' => $summary,
            'runs' => $runs,
            'taskNames' => array_merge(array_keys(ScheduledTasks::DAILY), ['schedule:catch-up']),
            'statuses' => $this->statuses(),
            'taskFilter' => $taskFilter,
            'statusFilter' => $statusFilter,
            'schedulerLastRun' => $schedulerLastRun,
            'catchUpLastRun' => $catchUpLastRun,
        ]);
    }

    /** Runs one daily task now (recorded with trigger "manual"). Every daily task is safe to run twice. */
    public function run(Request $request, ScheduledTasks $tasks)
    {
        $this->authorizeAccess();

        $task = $request->validate(['task' => ['required', Rule::in(array_keys(ScheduledTasks::DAILY))]])['task'];

        if ($tasks->stateToday($task)['state'] === 'running') {
            return redirect('/admin/scheduled-tasks')->with('error', "{$task} is already running. Wait for it to finish.");
        }

        Log::info('Scheduled task run from admin', ['task' => $task, 'admin_id' => Auth::guard('admin')->id()]);
        $run = $tasks->run($task, 'manual');

        return $run->status === ScheduledTaskRun::SUCCESS
            ? redirect('/admin/scheduled-tasks')->with('success', "{$task} ran successfully.")
            : redirect('/admin/scheduled-tasks')->with('error', "{$task} failed: " . mb_strimwidth((string) $run->output, 0, 200, '...'));
    }

    private function statuses(): array
    {
        return [ScheduledTaskRun::SUCCESS, ScheduledTaskRun::FAILED, ScheduledTaskRun::RUNNING];
    }

    private function authorizeAccess(): void
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        abort_unless($admin && $admin->canAccessModule(self::MODULE), 403, 'You do not have access to this section.');
    }
}
