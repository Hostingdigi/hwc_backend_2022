<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAdminIsLoggedIn;
use App\Models\Admin;
use App\Models\OrderMaster;
use App\Models\ShippingMethods;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;

class AdminController extends Controller
{
    /** Login form (admins already logged in go to the dashboard). */
    public function index()
    {
        if (Auth::guard('admin')->check()) {
            return redirect('/admin/dashboard');
        }

        return view('admin.login');
    }

    /** Sales totals and recent orders, for super admins and roles with the order "View" right. */
    public function dashboard()
    {
        $admin = Auth::guard('admin')->user();
        $canViewOrders = $admin->isSuperAdmin() || in_array('21_View', $admin->moduleRights(), true);

        // Nothing is queried for a role that cannot see it
        if (!$canViewOrders) {
            return view('admin.dashboard_main', compact('canViewOrders'));
        }

        $sales = $this->salesTotals();
        $overall = $sales['overall'];
        $percentage = fn ($amount) => $overall['total'] > 0 ? number_format($amount / $overall['total'] * 100, 2) : 0;

        $recentOrders = OrderMaster::latest('order_id')->limit(10)->get([
            'order_id', 'date_entered', 'bill_fname', 'bill_lname', 'payable_amount',
            'order_type', 'order_status', 'ship_method', 'delivery_times',
        ]);

        return view('admin.dashboard_main', [
            'canViewOrders' => true,
            'sales' => $sales,
            'paidPercentage' => $percentage($overall['paid']),
            'pendingPercentage' => $percentage($overall['pending']),
            'recentOrders' => $recentOrders,
            'shippingNames' => ShippingMethods::whereIn('Id', $recentOrders->pluck('ship_method')->filter()->unique())->pluck('EnName', 'Id'),
        ]);
    }

    public function verifylogin(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // 5 failed attempts per username + IP, then a 1 minute wait
        $throttleKey = 'admin-login|' . strtolower((string) $request->username) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return redirect()->back()->withInput($request->only('username', 'remember'))
                ->with('message', 'Too many login attempts. Please try again in ' . $seconds . ' seconds.');
        }

        $admin = Admin::where('username', '=', (string) $request->username)->first();

        if (!$admin || !Hash::check((string) $request->password, $admin->password)) {
            RateLimiter::hit($throttleKey, 60);
            return redirect()->back()->withInput($request->only('username', 'remember'))->with('message', 'Invalid Login Credentials!');
        }

        RateLimiter::clear($throttleKey);

        // Logs in on the "admin" guard and regenerates the session id (no session fixation).
        // "Remember me" sets a long-lived cookie backed by admins.remember_token.
        Auth::guard('admin')->login($admin, $request->boolean('remember'));

        EnsureAdminIsLoggedIn::storeSessionKeys($admin);

        return redirect()->intended('admin/dashboard');
    }

    public function logout()
    {
        // Also clears the remember-me cookie and rotates admins.remember_token
        Auth::guard('admin')->logout();
        Session::forget(['admin_id', 'priority', 'accessrights', 'ninja_authkey']);
        Session::regenerateToken();
        return redirect('/admin/');
    }

    /**
     * Online order totals (quotations excluded), added up by the database in one query.
     * Pending = payment pending (order_status 0); every other status counts as paid.
     *
     * @return array<string, array{total: float, paid: float, pending: float}> keyed overall, this_month, last_month
     */
    private function salesTotals(): array
    {
        $thisMonth = now()->startOfMonth();
        $lastMonth = $thisMonth->copy()->subMonth();
        $nextMonth = $thisMonth->copy()->addMonth();

        // Up to, not including, the first of the next month: date_entered has a time, so the last day counts in full
        $periods = [
            'overall' => ['1 = 1', []],
            'this_month' => ['date_entered >= ? AND date_entered < ?', [$thisMonth, $nextMonth]],
            'last_month' => ['date_entered >= ? AND date_entered < ?', [$lastMonth, $thisMonth]],
        ];

        $query = OrderMaster::where('order_type', OrderMaster::TYPE_ORDER)->toBase();
        foreach ($periods as $period => [$condition, $dates]) {
            $query->selectRaw("SUM(CASE WHEN $condition THEN payable_amount ELSE 0 END) AS {$period}_total", $dates)
                ->selectRaw("SUM(CASE WHEN $condition AND COALESCE(order_status, 0) = 0 THEN payable_amount ELSE 0 END) AS {$period}_pending", $dates);
        }
        $row = $query->first();

        $sales = [];
        foreach (array_keys($periods) as $period) {
            $total = (float) $row->{$period . '_total'};
            $pending = (float) $row->{$period . '_pending'};
            $sales[$period] = ['total' => $total, 'paid' => $total - $pending, 'pending' => $pending];
        }

        return $sales;
    }
}
