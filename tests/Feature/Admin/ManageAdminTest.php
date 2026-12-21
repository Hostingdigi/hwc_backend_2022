<?php

use App\Models\Admin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Manage Admin (module 33): back-office logins and their roles.

function roleRow(string $name, string $rights): int
{
    return Fixtures::insert('role_rights', ['role_name' => $name, 'rights' => $rights]);
}

function adminRow(int $priority, array $overrides = []): Admin
{
    return Admin::find(Fixtures::insert('admins', $overrides + [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => '', 'password' => Hash::make('old-password'), 'priority' => $priority,
    ]));
}

beforeEach(function () {
    $this->fullRole = roleRow('Admin Head', '7,7_Add,8,33,33_Add,33_Edit,33_Delete');
    $this->smallRole = roleRow('Editor', '7,7_Add');
    $this->bigRole = roleRow('Owner', '7,7_Add,8,20,20_Edit,33,33_Add,33_Edit,33_Delete');
    $this->super = adminRow(0, ['username' => 'root']);
    $this->actingAs($this->super, 'admin');
});

function adminPayload(array $overrides = []): array
{
    return $overrides + ['username' => 'newstaff', 'name' => 'New Staff', 'designation' => 'Sales', 'password' => 'secret-123', 'password_confirmation' => 'secret-123'];
}

it('lists the admins with their role, S.NO and no super admins', function () {
    adminRow($this->smallRole, ['username' => 'editor1', 'designation' => 'Writer']);

    $this->get('/admin/manageadmin')->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['editor1', 'Writer', 'Editor'])
        ->assertDontSee('>root', false);

    $this->get('/admin/manageadmin?search=writer')->assertSee('editor1');
    $this->get('/admin/manageadmin?role=' . $this->bigRole)->assertDontSee('editor1');
});

it('creates an admin with a hashed password and a designation (used to fail: NOT NULL)', function () {
    $this->post('/admin/manageadmin', adminPayload(['priority' => (string) $this->smallRole]))
        ->assertRedirect('/admin/manageadmin')->assertSessionHasNoErrors();

    $admin = Admin::where('username', 'newstaff')->firstOrFail();
    expect(Hash::check('secret-123', $admin->password))->toBeTrue()
        ->and($admin->designation)->toBe('Sales')
        ->and($admin->name)->toBe('New Staff')
        ->and((int) $admin->priority)->toBe($this->smallRole);
});

it('refuses invalid input', function (array $overrides, string $field) {
    adminRow($this->smallRole, ['username' => 'taken']);

    $this->post('/admin/manageadmin', adminPayload($overrides + ['priority' => (string) $this->smallRole]))->assertSessionHasErrors($field);
})->with([
    'no username' => [['username' => ''], 'username'],
    'username taken' => [['username' => 'taken'], 'username'],
    'username with a space' => [['username' => 'new staff'], 'username'],
    'no password' => [['password' => '', 'password_confirmation' => ''], 'password'],
    'short password' => [['password' => 'abc', 'password_confirmation' => 'abc'], 'password'],
    'passwords differ' => [['password_confirmation' => 'other-123'], 'password'],
    'super admin role (0)' => [['priority' => '0'], 'priority'],
    'unknown role' => [['priority' => '999'], 'priority'],
]);

it('keeps the password when it is left empty and changes it when given', function () {
    $admin = adminRow($this->smallRole, ['username' => 'editor1']);
    $token = $admin->remember_token;

    $this->put("/admin/manageadmin/{$admin->id}", adminPayload(['username' => 'editor1', 'password' => '', 'password_confirmation' => '', 'priority' => (string) $this->smallRole]))
        ->assertSessionHasNoErrors();
    expect(Hash::check('old-password', $admin->fresh()->password))->toBeTrue();

    $this->put("/admin/manageadmin/{$admin->id}", adminPayload(['username' => 'editor1', 'priority' => (string) $this->smallRole]))->assertSessionHasNoErrors();
    expect(Hash::check('secret-123', $admin->fresh()->password))->toBeTrue()
        ->and($admin->fresh()->remember_token)->not->toBe($token);
});

it('never edits or deletes a super admin', function () {
    $other = adminRow(0, ['username' => 'root2']);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get("/admin/manageadmin/{$other->id}/edit"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $this->put("/admin/manageadmin/{$other->id}", adminPayload(['priority' => (string) $this->smallRole])))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $this->post("/admin/manageadmin/{$other->id}/destroy"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect((int) $other->fresh()->priority)->toBe(0);
});

it('does not let an admin give or change roles with more rights than their own', function () {
    $me = adminRow($this->fullRole, ['username' => 'head']);
    $owner = adminRow($this->bigRole, ['username' => 'owner1']);
    $editor = adminRow($this->smallRole, ['username' => 'editor1']);
    $this->actingAs($me, 'admin');

    $this->get('/admin/manageadmin/create')->assertOk()->assertSee('Editor')->assertDontSee('Owner');
    $this->post('/admin/manageadmin', adminPayload(['priority' => (string) $this->bigRole]))->assertSessionHasErrors('priority');
    $this->put("/admin/manageadmin/{$editor->id}", adminPayload(['username' => 'editor1', 'priority' => (string) $this->bigRole]))->assertSessionHasErrors('priority');
    $this->get("/admin/manageadmin/{$owner->id}/edit")->assertForbidden();
    $this->post("/admin/manageadmin/{$owner->id}/destroy")->assertForbidden();

    $this->post('/admin/manageadmin', adminPayload(['priority' => (string) $this->smallRole]))->assertSessionHasNoErrors();
});

it('does not let an admin change their own role or delete their own login', function () {
    $me = adminRow($this->fullRole, ['username' => 'head']);
    $this->actingAs($me, 'admin');

    $this->put("/admin/manageadmin/{$me->id}", adminPayload(['username' => 'head', 'password' => '', 'password_confirmation' => '', 'priority' => (string) $this->smallRole]))
        ->assertSessionHasErrors('priority');
    $this->put("/admin/manageadmin/{$me->id}", adminPayload(['username' => 'head', 'name' => 'Me', 'password' => '', 'password_confirmation' => '', 'priority' => (string) $this->fullRole]))
        ->assertSessionHasNoErrors();
    $this->post("/admin/manageadmin/{$me->id}/destroy")->assertSessionHas('error');

    expect($me->fresh())->not->toBeNull()->and($me->fresh()->name)->toBe('Me');
});

it('deletes an admin and logs it', function () {
    Log::spy();
    $admin = adminRow($this->smallRole);

    $this->post("/admin/manageadmin/{$admin->id}/destroy")->assertSessionHas('success');

    expect(Admin::find($admin->id))->toBeNull();
    Log::shouldHaveReceived('info')->withArgs(fn ($message) => $message === 'Admin login deleted')->once();
});

it('checks the add, edit and delete rights', function () {
    $admin = adminRow($this->smallRole);
    $viewer = adminRow(roleRow('Viewer', '33'));
    $this->actingAs($viewer, 'admin');

    $this->get('/admin/manageadmin')->assertOk()->assertDontSee('/admin/manageadmin/create', false);
    $this->get('/admin/manageadmin/create')->assertForbidden();
    $this->post('/admin/manageadmin', adminPayload(['priority' => (string) $this->smallRole]))->assertForbidden();
    $this->get("/admin/manageadmin/{$admin->id}/edit")->assertForbidden();
    $this->post("/admin/manageadmin/{$admin->id}/destroy")->assertForbidden();
});
