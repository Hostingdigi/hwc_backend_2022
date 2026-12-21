<?php

use App\Models\Admin;
use App\Models\RoleRights;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Role & Rights (module 32): roles and the modules / actions they give.

function rrRole(string $name, string $rights): int
{
    return Fixtures::insert('role_rights', ['role_name' => $name, 'rights' => $rights]);
}

function rrAdmin(int $priority): Admin
{
    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => '', 'password' => Hash::make('secret-123'), 'priority' => $priority,
    ]));
}

beforeEach(function () {
    $this->manager = rrRole('Role Manager', '7,7_Add,7_Edit,32,32_Add,32_Edit,32_Delete');
    $this->editor = rrRole('Editor', '7,7_Add');
    $this->owner = rrRole('Owner', '7,7_Add,20,20_Edit,32');
    $this->actingAs(rrAdmin(0), 'admin');
});

it('lists the roles with S.NO, module count, admin count and search', function () {
    rrAdmin($this->editor);
    rrAdmin($this->editor);

    $this->get('/admin/roleandrights')->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['Editor', '<td>1</td>', '<td>2</td>'], false);

    $this->get('/admin/roleandrights?search=own')->assertSee('Owner')->assertDontSee('Role Manager');
});

it('shows the module list on the form', function () {
    $this->get('/admin/roleandrights/create')->assertOk()
        ->assertSee('Content &amp; Masthead', false)->assertSee('value="20_Quantity Update"', false);

    $this->get('/admin/roleandrights/' . $this->owner . '/edit')->assertOk()
        ->assertSee('value="20_Edit" class="action-box" checked', false);
});

it('lists the modules and actions from the modules table', function () {
    Illuminate\Support\Facades\DB::table('modules')->where('id', 22)->update(['module_name' => 'Quotes Renamed', 'rights' => 'View,Delete,Print']);

    $this->get('/admin/roleandrights/create')->assertOk()
        ->assertSeeInOrder(['Sales Order', 'Quotes Renamed', 'value="22_Print"', 'Pending Orders / Quotation', 'value="35_Export CSV"'], false);

    $this->post('/admin/roleandrights', ['role_name' => 'Quotes', 'rights' => ['22_Print']])->assertSessionHasNoErrors();
    expect(RoleRights::where('role_name', 'Quotes')->value('rights'))->toBe('22,22_Print');
});

it('creates a role, adding the module of each ticked action, in menu order', function () {
    $this->post('/admin/roleandrights', ['role_name' => ' Sales ', 'rights' => ['21_View', '7', '20_Edit']])
        ->assertRedirect('/admin/roleandrights')->assertSessionHasNoErrors();

    expect(RoleRights::where('role_name', 'Sales')->value('rights'))->toBe('7,20,20_Edit,21,21_View');
});

it('refuses invalid input', function (array $payload, string $field) {
    $this->post('/admin/roleandrights', $payload)->assertSessionHasErrors($field);
})->with([
    'no name' => [['role_name' => '  '], 'role_name'],
    'name taken' => [['role_name' => 'Editor'], 'role_name'],
    'unknown right' => [['role_name' => 'X', 'rights' => ['99_Add']], 'rights.0'],
]);

it('updates a role and keeps rights that are not in the module list', function () {
    $id = rrRole('Old', '7,99,99_View');

    $this->put('/admin/roleandrights/' . $id, ['role_name' => 'Old', 'rights' => ['8', '8_Edit']])
        ->assertRedirect('/admin/roleandrights');

    expect(RoleRights::find($id)->rights)->toBe('8,8_Edit,99,99_View');
});

it('lets a role lose every right', function () {
    $this->put('/admin/roleandrights/' . $this->editor, ['role_name' => 'Editor'])->assertSessionHasNoErrors();

    expect(RoleRights::find($this->editor)->rights)->toBe('');
});

it('deletes an unused role and logs it, but not one given to admins', function () {
    Log::spy();
    rrAdmin($this->editor);

    $this->post('/admin/roleandrights/' . $this->editor . '/destroy')->assertSessionHas('error');
    expect(RoleRights::find($this->editor))->not->toBeNull();

    $this->post('/admin/roleandrights/' . $this->owner . '/destroy')->assertSessionHas('success');
    expect(RoleRights::find($this->owner))->toBeNull();
    Log::shouldHaveReceived('info')->with('Role deleted', Mockery::on(fn ($c) => $c['rights'] === '7,7_Add,20,20_Edit,32'));
});

it('checks the Add / Edit / Delete rights', function () {
    $this->actingAs(rrAdmin($this->owner), 'admin'); // module 32, no actions

    $this->get('/admin/roleandrights')->assertOk();
    $this->get('/admin/roleandrights/create')->assertForbidden();
    $this->post('/admin/roleandrights', ['role_name' => 'X'])->assertForbidden();
    $this->get('/admin/roleandrights/' . $this->editor . '/edit')->assertForbidden();
    $this->post('/admin/roleandrights/' . $this->editor . '/destroy')->assertForbidden();
});

it('does not let an admin give rights they do not have', function () {
    $this->actingAs(rrAdmin($this->manager), 'admin');

    $this->post('/admin/roleandrights', ['role_name' => 'Sneaky', 'rights' => ['7', '20_Delete']])->assertSessionHasErrors('rights.1');
    $this->post('/admin/roleandrights', ['role_name' => 'Fine', 'rights' => ['7_Edit']])->assertSessionHasNoErrors();
    expect(RoleRights::where('role_name', 'Fine')->value('rights'))->toBe('7,7_Edit');

    // Roles with rights they lack, and their own role, cannot be changed
    $this->get('/admin/roleandrights/' . $this->owner . '/edit')->assertForbidden();
    $this->put('/admin/roleandrights/' . $this->manager, ['role_name' => 'Me', 'rights' => ['7']])->assertForbidden();
    $this->get('/admin/roleandrights/' . $this->editor . '/edit')->assertOk()
        ->assertSee('value="20_Edit" class="action-box"  disabled', false);
});

it('gives 404 for a missing role', function () {
    $this->withoutExceptionHandling();
    $this->get('/admin/roleandrights/999999/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);
