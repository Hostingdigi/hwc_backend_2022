<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * /admin/clear/{type}: runs an artisan clear command from the browser, for hosting without a terminal.
 * Only the commands listed here can be run. Open to admins with Manage Admin (module 33, see
 * AuthorizeAdminModule) and super admins.
 */
class ClearCacheController extends Controller
{
    /** {type} in the URL => artisan command */
    public const COMMANDS = [
        'cache' => 'cache:clear',
        'route' => 'route:clear',
        'config' => 'config:clear',
        'view' => 'view:clear',
        'all' => 'optimize:clear',
    ];

    public function __invoke(string $type)
    {
        $command = self::COMMANDS[$type];
        $exitCode = Artisan::call($command);
        $output = trim(Artisan::output());

        Log::info('Cache cleared from admin', ['command' => $command, 'exit_code' => $exitCode, 'admin_id' => Auth::guard('admin')->id()]);

        return response(($exitCode === 0 ? 'Done: ' : 'Failed: ') . $command . "\n\n" . $output, $exitCode === 0 ? 200 : 500)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'no-store');
    }
}
