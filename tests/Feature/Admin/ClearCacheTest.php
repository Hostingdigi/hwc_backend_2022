<?php

use App\Models\Admin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// /admin/clear/{type}: artisan clear commands from the browser. Super admins and admins with Manage Admin (module 33).

function clearCacheAdmin(?string $rights = null): Admin
{
    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'),
        'priority' => $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]),
    ]));
}

it('runs the matching clear command', function (string $type, string $command) {
    Artisan::shouldReceive('call')->once()->with($command)->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('cleared');

    $this->actingAs(clearCacheAdmin(), 'admin')->get("/admin/clear/{$type}")
        ->assertOk()->assertSee("Done: {$command}");
})->with([
    ['cache', 'cache:clear'], ['route', 'route:clear'], ['config', 'config:clear'],
    ['view', 'view:clear'], ['all', 'optimize:clear'],
]);

it('really runs, here for the config cache', function () {
    $this->actingAs(clearCacheAdmin('33'), 'admin')->get('/admin/clear/config')
        ->assertOk()->assertSee('cleared successfully');
});

it('reports a failed command', function () {
    Artisan::shouldReceive('call')->once()->andReturn(1);
    Artisan::shouldReceive('output')->andReturn('no permission');

    $this->actingAs(clearCacheAdmin(), 'admin')->get('/admin/clear/cache')->assertStatus(500)->assertSee('Failed: cache:clear');
});

it('runs nothing for guests, admins without Manage Admin, or other commands', function () {
    Artisan::shouldReceive('call')->never();

    $this->get('/admin/clear/all')->assertRedirect('/admin');
    $this->actingAs(clearCacheAdmin('7,8'), 'admin')->get('/admin/clear/all')->assertForbidden();

    Fixtures::insert('static_pages', ['EnTitle' => 'Page not found', 'UniqueKey' => 'page-not-found', 'page_link' => 'page-not-found', 'ChContent' => 'Sorry', 'display_status' => 1]); // the 404 page reads it
    $this->actingAs(clearCacheAdmin(), 'admin')->get('/admin/clear/migrate')->assertNotFound();
});
