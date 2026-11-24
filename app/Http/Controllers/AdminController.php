<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAdminIsLoggedIn;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;

class AdminController extends Controller
{
    public function login()
    {
        return view("admin.login");
    }

    public function index()
    {
        if (Auth::guard('admin')->check()) {
            return redirect('/admin/dashboard');
        }

        return view("admin.login");
    }

    public function dashboard()
    {
        $adminrole = 0;
        $moduleaccess = [];
        if (Session::has('accessrights')) {
            $moduleaccess = Session::get('accessrights');
        }

        if (Session::has('priority')) {
            $adminrole = Session::get('priority');
        }

        return view("admin.dashboard_main", compact('moduleaccess', 'adminrole'));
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
}
