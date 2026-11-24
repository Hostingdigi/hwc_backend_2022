<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class EnsureAdminIsLoggedIn
{
    /**
     * Every admin route except the login form, login post and logout needs an
     * admin logged in on the "admin" guard (AdminController@verifylogin), either
     * by session or by the "remember me" cookie.
     */
    public function handle(Request $request, Closure $next)
    {
        $guard = Auth::guard('admin');

        if (!$guard->check()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            return redirect('/admin/');
        }

        // Logged back in from the remember-me cookie after the session expired:
        // the legacy keys the views read are gone, so put them back.
        if ((int) Session::get('admin_id') !== (int) $guard->id()) {
            self::storeSessionKeys($guard->user());
        }

        return $next($request);
    }

    /**
     * Legacy session keys still read by the admin views and controllers.
     */
    public static function storeSessionKeys(Admin $admin): void
    {
        Session::put('admin_id', $admin->id);
        Session::put('priority', $admin->priority);
        Session::forget('accessrights');
        if (!$admin->isSuperAdmin()) {
            Session::put('accessrights', $admin->moduleRights());
        }
    }
}
