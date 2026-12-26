<?php

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

function dashboardAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['role_name' => 'Staff', 'rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Boss', 'username' => 'dash-' . uniqid(), 'designation' => 'Owner', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function dashboardOrder(string $date, float $amount, int $status = 1, array $more = [])
{
    return Fixtures::insert('order_master', $more + [
        'date_entered' => $date, 'payable_amount' => $amount, 'order_status' => $status, 'order_type' => 1,
    ]);
}

it('adds up online orders per period, including the last day of the month', function () {
    $this->travelTo('2026-03-31 12:00:00'); // "last month" from the 31st must be February

    dashboardOrder('2026-03-31 10:00:00', 100);
    dashboardOrder('2026-03-01 00:00:00', 50, 0);
    dashboardOrder('2026-02-28 23:59:59', 20);
    dashboardOrder('2026-01-31 23:59:59', 30);
    dashboardOrder('2026-03-10 10:00:00', 999, 1, ['order_type' => 2]); // quotation

    $this->actingAs(dashboardAdmin(), 'admin')->get('/admin/dashboard')->assertOk()
        ->assertSee('Last Month (Feb 2026) Sales')
        ->assertViewHas('sales', [
            'overall' => ['total' => 200.0, 'paid' => 150.0, 'pending' => 50.0],
            'this_month' => ['total' => 150.0, 'paid' => 100.0, 'pending' => 50.0],
            'last_month' => ['total' => 20.0, 'paid' => 20.0, 'pending' => 0.0],
        ])
        ->assertViewHas('paidPercentage', '75.00');
});

it('lists recent orders without a query per order', function () {
    $method = Fixtures::insert('shipping_methods', ['EnName' => 'Self Collection (Store)', 'Status' => 1]);
    foreach (range(1, 10) as $i) {
        dashboardOrder('2026-03-01 10:00:00', $i, 1, ['ship_method' => $method]);
    }
    $this->actingAs(dashboardAdmin(), 'admin');

    DB::enableQueryLog();
    $this->get('/admin/dashboard')->assertOk()->assertSee('Self Collection')->assertSee('Paid, Shipping Pending');
    $queries = collect(DB::getQueryLog())->pluck('query');

    expect($queries->filter(fn ($q) => str_contains($q, 'order_master'))->count())->toBe(2)
        ->and($queries->filter(fn ($q) => str_contains($q, 'shipping_methods'))->count())->toBe(1);
});

it('works with no orders', function () {
    $this->actingAs(dashboardAdmin(), 'admin')->get('/admin/dashboard')->assertOk()->assertSee('No Records Found');
});

it('shows sales only to roles with the order View right', function () {
    $this->actingAs(dashboardAdmin('21,21_View'), 'admin')->get('/admin/dashboard')->assertOk()->assertSee('Overall Sales');
    $this->actingAs(dashboardAdmin('20'), 'admin')->get('/admin/dashboard')->assertOk()
        ->assertDontSee('Overall Sales')->assertDontSee('goal-overview-chart');
});
