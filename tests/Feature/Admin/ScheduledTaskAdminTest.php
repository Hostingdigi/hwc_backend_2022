<?php

use App\Models\Admin;
use App\Models\ScheduledTaskRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Settings > Scheduled Tasks: today's state, run history, "Run now". Super admins and admins with Manage Admin (module 33).

function scheduledTaskAdmin(?string $rights = null)
{
    $priority = 0;
    if ($rights !== null) {
        $priority = Fixtures::insert('role_rights', ['rights' => $rights]);
    }

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function scheduledRun(string $task, string $status, string $startedAt, array $extra = []): ScheduledTaskRun
{
    return ScheduledTaskRun::create($extra + [
        'task' => $task, 'trigger' => 'schedule', 'status' => $status,
        'started_at' => $startedAt, 'finished_at' => $startedAt, 'duration_ms' => 120,
        'exit_code' => $status === ScheduledTaskRun::FAILED ? 1 : 0,
    ]);
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
    $this->actingAs(scheduledTaskAdmin(), 'admin');
});

afterEach(function () {
    Carbon::setTestNow();
});

it('shows today\'s state of each daily task', function () {
    scheduledRun('coupons:expire', ScheduledTaskRun::SUCCESS, '2026-12-18 00:05:01');
    scheduledRun('sanctum:prune-expired --hours=24', ScheduledTaskRun::FAILED, '2026-12-18 00:10:01', ['output' => 'SQLSTATE connection refused']);

    $this->get('/admin/scheduled-tasks')->assertOk()
        ->assertSeeInOrder(['coupons:expire', 'OK', 'sanctum:prune-expired --hours=24', 'FAILED', 'SQLSTATE connection refused', 'queue:prune-failed --hours=168', 'MISSED'])
        ->assertSee('Run now');
});

it('lists the run history and filters it by task and status', function () {
    scheduledRun('coupons:expire', ScheduledTaskRun::SUCCESS, '2026-12-17 00:05:01', ['output' => 'coupon-output-marker']);
    scheduledRun('queue:prune-failed --hours=168', ScheduledTaskRun::FAILED, '2026-12-17 00:15:01', ['output' => 'queue-output-marker']);

    $this->get('/admin/scheduled-tasks')->assertOk()->assertSee('coupon-output-marker')->assertSee('queue-output-marker');
    $this->get('/admin/scheduled-tasks?task=coupons:expire')->assertOk()->assertSee('coupon-output-marker')->assertDontSee('queue-output-marker');
    $this->get('/admin/scheduled-tasks?status=failed')->assertOk()->assertSee('queue-output-marker')->assertDontSee('coupon-output-marker');
});

it('runs a task now and records it as manual', function () {
    $this->post('/admin/scheduled-tasks/run', ['task' => 'coupons:expire'])
        ->assertRedirect('/admin/scheduled-tasks')
        ->assertSessionHas('success');

    $run = ScheduledTaskRun::where('task', 'coupons:expire')->sole();
    expect($run->trigger)->toBe('manual')->and($run->status)->toBe(ScheduledTaskRun::SUCCESS);
});

it('refuses a task that is not a daily task', function () {
    Artisan::shouldReceive('call')->never();

    $this->from('/admin/scheduled-tasks')
        ->post('/admin/scheduled-tasks/run', ['task' => 'migrate:fresh'])
        ->assertRedirect('/admin/scheduled-tasks')
        ->assertSessionHasErrors('task');

    expect(ScheduledTaskRun::count())->toBe(0);
});

it('does not start a task that is already running', function () {
    scheduledRun('coupons:expire', ScheduledTaskRun::RUNNING, '2026-12-18 09:50:00', ['finished_at' => null]);

    $this->post('/admin/scheduled-tasks/run', ['task' => 'coupons:expire'])
        ->assertRedirect('/admin/scheduled-tasks')
        ->assertSessionHas('error');

    expect(ScheduledTaskRun::count())->toBe(1);
});

it('is open to admins with the Manage Admin right', function () {
    $this->actingAs(scheduledTaskAdmin('7,8,24,33'), 'admin');

    $this->get('/admin/scheduled-tasks')->assertOk()->assertSee('Run now');
    $this->post('/admin/scheduled-tasks/run', ['task' => 'coupons:expire'])->assertRedirect('/admin/scheduled-tasks');
    expect(ScheduledTaskRun::count())->toBe(1);
});

it('is closed to admins without the Manage Admin right', function () {
    $this->actingAs(scheduledTaskAdmin('7,8,24,32'), 'admin');

    $this->get('/admin/scheduled-tasks')->assertForbidden();
    $this->post('/admin/scheduled-tasks/run', ['task' => 'coupons:expire'])->assertForbidden();
    expect(ScheduledTaskRun::count())->toBe(0);
});

it('needs an admin login', function () {
    auth('admin')->logout();

    $this->get('/admin/scheduled-tasks')->assertRedirect();
});
