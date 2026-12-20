<?php

use App\Models\Admin;
use App\Models\Subscriber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Subscribers (module 24): list, add, edit, delete, status toggle.

function subscriberAdmin(?string $rights = null)
{
    $priority = 0;
    if ($rights !== null) {
        $priority = Fixtures::insert('role_rights', ['rights' => $rights]);
    }

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function subscriberRow(array $overrides = [])
{
    return Subscriber::create($overrides + ['name' => 'Tan', 'email' => 'tan@example.test', 'ContactNo' => '81234567', 'status' => 1]);
}

beforeEach(function () {
    $this->actingAs(subscriberAdmin(), 'admin');
});

it('lists subscribers with their details', function () {
    subscriberRow();

    $this->get('/admin/subscriber')->assertOk()
        ->assertSee('tan@example.test')->assertSee('81234567')->assertSee('badge-success', false)
        ->assertSee('name="search"', false);
});

it('searches by email, name or contact number and filters by status', function () {
    subscriberRow();
    subscriberRow(['name' => 'Lim', 'email' => 'lim@example.test', 'ContactNo' => '90000000', 'status' => 0]);

    $this->get('/admin/subscriber?search=lim')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    $this->get('/admin/subscriber?search=8123')->assertOk()->assertSee('tan@example.test')->assertDontSee('lim@example.test');
    $this->get('/admin/subscriber?status=0')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
});

it('shows the add form posting to the right URL', function () {
    $this->get('/admin/subscriber/create')->assertOk()
        ->assertSee('action="' . url('/admin/subscriber') . '"', false)
        ->assertSee('name="ContactNo"', false);
});

it('adds a subscriber, including the contact number', function () {
    $this->post('/admin/subscriber', ['name' => 'Tan', 'email' => ' Tan@Example.test ', 'ContactNo' => '81234567', 'status' => '1'])
        ->assertRedirect('/admin/subscriber');

    $row = DB::table('subscriber')->first();
    expect($row->email)->toBe('tan@example.test')
        ->and($row->ContactNo)->toBe('81234567')
        ->and((int) $row->status)->toBe(1);
});

it('refuses a missing, invalid or duplicate email', function ($email) {
    subscriberRow();

    $this->from('/admin/subscriber/create')
        ->post('/admin/subscriber', ['email' => $email, 'status' => '1'])
        ->assertRedirect('/admin/subscriber/create')
        ->assertSessionHasErrors('email');

    expect(DB::table('subscriber')->count())->toBe(1);
})->with(['', 'not-an-email', 'tan@example.test']);

it('edits a subscriber and keeps its own email allowed', function () {
    $subscriber = subscriberRow();

    $this->get("/admin/subscriber/{$subscriber->id}/edit")->assertOk()->assertSee('tan@example.test');

    $this->put("/admin/subscriber/{$subscriber->id}", ['name' => 'Tan Ah Kow', 'email' => 'tan@example.test', 'ContactNo' => '', 'status' => '0'])
        ->assertRedirect('/admin/subscriber');

    $subscriber->refresh();
    expect($subscriber->name)->toBe('Tan Ah Kow')
        ->and($subscriber->ContactNo)->toBeNull()
        ->and((int) $subscriber->status)->toBe(0);
});

it('will not change an email to one another subscriber has', function () {
    $tan = subscriberRow();
    subscriberRow(['email' => 'lim@example.test']);

    $this->put("/admin/subscriber/{$tan->id}", ['email' => 'lim@example.test', 'status' => '1'])->assertSessionHasErrors('email');

    expect($tan->fresh()->email)->toBe('tan@example.test');
});

// (Checked as the exception: the site's 404 page itself needs CMS rows the test database doesn't have.)
it('gives "not found" for a subscriber that does not exist', function ($method, $uri) {
    $this->withoutExceptionHandling();

    expect(fn () => $this->call($method, $uri, ['email' => 'x@example.test', 'status' => '1']))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
})->with([
    ['GET', '/admin/subscriber/999/edit'],
    ['PUT', '/admin/subscriber/999'],
    ['POST', '/admin/subscriber/999/destroy'],
    ['POST', '/admin/subscriber/999/1/updatestatus'],
]);

it('deletes a subscriber', function () {
    $subscriber = subscriberRow();

    $this->post("/admin/subscriber/{$subscriber->id}/destroy")->assertRedirect('/admin/subscriber');

    expect(Subscriber::find($subscriber->id))->toBeNull();
});

it('toggles the stored status, whatever status the URL carries', function () {
    $subscriber = subscriberRow(['status' => 1]);

    $this->post("/admin/subscriber/{$subscriber->id}/0/updatestatus")->assertRedirect('/admin/subscriber');
    expect((int) $subscriber->fresh()->status)->toBe(0);

    $this->post("/admin/subscriber/{$subscriber->id}/0/updatestatus");
    expect((int) $subscriber->fresh()->status)->toBe(1);
});

it('checks the Add / Edit / Delete / Status rights on the server, not only in the menu', function () {
    $subscriber = subscriberRow();
    $this->actingAs(subscriberAdmin('24'), 'admin');

    $this->get('/admin/subscriber')->assertOk();
    $this->get('/admin/subscriber/create')->assertForbidden();
    $this->post('/admin/subscriber', ['email' => 'new@example.test', 'status' => '1'])->assertForbidden();
    $this->get("/admin/subscriber/{$subscriber->id}/edit")->assertForbidden();
    $this->post("/admin/subscriber/{$subscriber->id}/destroy")->assertForbidden();
    $this->post("/admin/subscriber/{$subscriber->id}/1/updatestatus")->assertForbidden();

    expect(DB::table('subscriber')->count())->toBe(1);
});

it('lets a role with the Delete right delete', function () {
    $subscriber = subscriberRow();
    $this->actingAs(subscriberAdmin('24,24_Delete'), 'admin');

    $this->post("/admin/subscriber/{$subscriber->id}/destroy")->assertRedirect('/admin/subscriber');

    expect(Subscriber::find($subscriber->id))->toBeNull();
});

it('lets the website newsletter form save a subscriber (used to throw MassAssignmentException)', function () {
    Fixtures::insert('settings', ['id' => 1, 'company_name' => 'HardwareCity', 'admin_email' => 'admin@example.test']);

    $this->postJson('/newslettersubscribe', ['email' => 'reader@example.test']);

    expect(DB::table('subscriber')->where('email', 'reader@example.test')->exists())->toBeTrue();
});
