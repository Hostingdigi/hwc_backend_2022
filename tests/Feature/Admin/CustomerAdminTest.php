<?php

use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Customers (module 16): list with search, filters and sort, add, edit, delete (status 2), status.

function customerAdmin(?string $rights = null)
{
    $priority = 0;
    if ($rights !== null) {
        $priority = Fixtures::insert('role_rights', ['rights' => $rights]);
    }

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function adminCustomer(array $overrides = []): int
{
    return Fixtures::insert('customer_master', $overrides + [
        'cust_firstname' => 'Tan', 'cust_lastname' => 'Ah Kow', 'cust_email' => 'tan@example.test', 'cust_username' => 'tan@example.test',
        'cust_phone' => '81234567', 'cust_type' => 1, 'cust_status' => 1, 'group_admin' => 0, 'cust_password' => Hash::make('old-password'),
        'cust_address1' => '1 Road', 'cust_city' => 'Singapore', 'cust_country' => '189', 'cust_zip' => '123456',
    ]);
}

function customerPayload(array $overrides = []): array
{
    return $overrides + [
        'cust_firstname' => 'Lim', 'cust_lastname' => 'Mei Ling', 'cust_email' => 'lim@example.test', 'cust_username' => '',
        'cust_password' => 'secret123', 'cust_password_confirmation' => 'secret123', 'cust_type' => '1',
        'cust_address1' => '2 Street', 'cust_city' => 'Singapore', 'cust_country' => '189', 'cust_zip' => '654321',
        'cust_phone' => '91234567', 'cust_status' => '1',
    ];
}

beforeEach(function () {
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'country_status' => 1]);
    Fixtures::insert('groups', ['Id' => 1, 'GroupTitle' => 'General Members', 'type' => 1, 'DiscountValue' => 0, 'DiscountType' => 1, 'Status' => 1]);
    Fixtures::insert('groups', ['Id' => 4, 'GroupTitle' => 'Shopback', 'type' => 1, 'DiscountValue' => 5, 'DiscountType' => 2, 'Status' => 1]);
    $this->actingAs(customerAdmin(), 'admin');
});

it('lists customers with S.NO, group name and status, without deleted ones', function () {
    adminCustomer();
    adminCustomer(['cust_firstname' => 'Gone', 'cust_email' => 'gone@example.test', 'cust_username' => 'gone', 'cust_status' => Customer::DELETED]);

    $this->get('/admin/customer')->assertOk()
        ->assertSee('S.NO')->assertSee('Tan Ah Kow')->assertSee('General Members')->assertSee('badge-success', false)
        ->assertDontSee('gone@example.test')
        ->assertSee('1 customer(s)');
});

it('looks up all group names with one query, not one per row', function () {
    foreach (range(1, 15) as $i) {
        adminCustomer(['cust_email' => "c{$i}@example.test", 'cust_type' => $i % 2 ? 1 : 4]);
    }

    DB::enableQueryLog();
    $this->get('/admin/customer')->assertOk()->assertSee('Shopback');
    $groupQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '`groups`'))->count();

    expect($groupQueries)->toBe(2); // the names, and the filter's group list
});

it('searches name, email, username, mobile and id, word by word', function () {
    $tan = adminCustomer();
    adminCustomer(['cust_firstname' => 'Lim', 'cust_lastname' => 'Mei Ling', 'cust_email' => 'lim@example.test', 'cust_username' => 'corp-lim', 'cust_phone' => '99998888']);

    $this->get('/admin/customer?search=mei+lim')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    $this->get('/admin/customer?search=corp-lim')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    $this->get('/admin/customer?search=9999')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    $this->get('/admin/customer?search=' . $tan)->assertOk()->assertSee('tan@example.test');
    $this->get('/admin/customer?search=%25')->assertOk()->assertSee('No Records Found');
});

it('filters by group, status and group admin, keeping the filters combined with the search', function () {
    adminCustomer();
    adminCustomer(['cust_firstname' => 'Lim', 'cust_email' => 'lim@example.test', 'cust_username' => 'lim', 'cust_type' => 4, 'cust_status' => 0, 'group_admin' => 1]);

    $this->get('/admin/customer?group=4')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    $this->get('/admin/customer?status=0')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    $this->get('/admin/customer?group_admin=1')->assertOk()->assertSee('lim@example.test')->assertDontSee('tan@example.test');
    // A numeric search also matches the id, but the other filters still apply
    $this->get('/admin/customer?status=1&search=1')->assertOk()->assertDontSee('lim@example.test');
});

it('sorts by name', function () {
    adminCustomer(['cust_firstname' => 'Zed', 'cust_email' => 'zed@example.test', 'cust_username' => 'zed']);
    adminCustomer(['cust_firstname' => 'Abe', 'cust_email' => 'abe@example.test', 'cust_username' => 'abe']);

    $this->get('/admin/customer?sort=first_asc')->assertOk()->assertSeeInOrder(['abe@example.test', 'zed@example.test']);
    $this->get('/admin/customer?sort=first_desc')->assertOk()->assertSeeInOrder(['zed@example.test', 'abe@example.test']);
    $this->get('/admin/customer?sort=bogus')->assertOk(); // unknown sort: newest first
});

it('adds a customer with a hashed password', function () {
    $this->post('/admin/customer', customerPayload(['cust_newsletter' => '1', 'group_admin' => '1', 'cust_type' => '4']))
        ->assertRedirect('/admin/customer')->assertSessionHasNoErrors();

    $customer = Customer::where('cust_email', 'lim@example.test')->sole();
    expect(Hash::check('secret123', $customer->cust_password))->toBeTrue()
        ->and((int) $customer->cust_type)->toBe(4)
        ->and((int) $customer->group_admin)->toBe(1)
        ->and((int) $customer->cust_newsletter)->toBe(1)
        ->and($customer->cust_username)->toBeNull();
});

it('refuses invalid input', function (array $input, string $field) {
    adminCustomer();

    $this->from('/admin/customer/create')->post('/admin/customer', customerPayload($input))
        ->assertRedirect('/admin/customer/create')
        ->assertSessionHasErrors($field);
})->with([
    'no email or username' => [['cust_email' => '', 'cust_username' => ''], 'cust_email'],
    'bad email' => [['cust_email' => 'not-an-email'], 'cust_email'],
    'email taken' => [['cust_email' => 'tan@example.test'], 'cust_email'],
    'username taken' => [['cust_username' => 'tan@example.test'], 'cust_username'],
    'no password' => [['cust_password' => '', 'cust_password_confirmation' => ''], 'cust_password'],
    'passwords differ' => [['cust_password_confirmation' => 'other'], 'cust_password'],
    'unknown group' => [['cust_type' => '99'], 'cust_type'],
    'unknown country' => [['cust_country' => '999'], 'cust_country'],
    'no mobile' => [['cust_phone' => ''], 'cust_phone'],
    'mobile with letters' => [['cust_phone' => '9123abcd'], 'cust_phone'],
    'mobile too short' => [['cust_phone' => '12345'], 'cust_phone'],
    'mobile too long' => [['cust_phone' => '1234567890123456'], 'cust_phone'],
    'no zip' => [['cust_zip' => ''], 'cust_zip'],
    'zip with letters' => [['cust_zip' => 'S357920'], 'cust_zip'],
    'zip too short' => [['cust_zip' => '12'], 'cust_zip'],
    'unknown status' => [['cust_status' => '2'], 'cust_status'],
]);

it('saves the mobile and zip as digits, dropping spaces, dashes and +', function () {
    $this->post('/admin/customer', customerPayload(['cust_phone' => '+65 9173-4095', 'cust_zip' => ' 520 237 ']))
        ->assertSessionHasNoErrors();

    $customer = Customer::where('cust_email', 'lim@example.test')->sole();
    expect($customer->cust_phone)->toBe('6591734095')
        ->and($customer->cust_zip)->toBe('520237');
});

it('allows the email of a deleted customer', function () {
    adminCustomer(['cust_status' => Customer::DELETED]);

    $this->post('/admin/customer', customerPayload(['cust_email' => 'tan@example.test']))->assertSessionHasNoErrors();
});

it('edits a customer, keeping the password when none is typed', function () {
    $id = adminCustomer();

    $this->get("/admin/customer/{$id}/edit")->assertOk()->assertSee('value="tan@example.test"', false);

    $this->put("/admin/customer/{$id}", customerPayload(['cust_email' => 'tan@example.test', 'cust_password' => '', 'cust_password_confirmation' => '']))
        ->assertRedirect('/admin/customer')->assertSessionHasNoErrors();

    $customer = Customer::where('cust_id', $id)->sole();
    expect($customer->cust_firstname)->toBe('Lim')
        ->and(Hash::check('old-password', $customer->cust_password))->toBeTrue();

    $this->put("/admin/customer/{$id}", customerPayload(['cust_email' => 'tan@example.test', 'cust_password' => 'newpass1', 'cust_password_confirmation' => 'newpass1']));
    expect(Hash::check('newpass1', Customer::where('cust_id', $id)->value('cust_password')))->toBeTrue();
});

it('lets a customer with an existing duplicate email be edited', function () {
    $id = adminCustomer();
    adminCustomer(); // same email already in the data

    $this->put("/admin/customer/{$id}", customerPayload(['cust_email' => 'tan@example.test', 'cust_password' => '', 'cust_password_confirmation' => '']))
        ->assertSessionHasNoErrors();
});

it('keeps an in-active group on edit instead of moving the customer', function () {
    Fixtures::insert('groups', ['Id' => 7, 'GroupTitle' => 'Old Contract', 'type' => 1, 'DiscountValue' => 0, 'DiscountType' => 1, 'Status' => 0]);
    $id = adminCustomer(['cust_type' => 7]);

    $this->get("/admin/customer/{$id}/edit")->assertOk()->assertSee('Old Contract (in-active)');
    $this->put("/admin/customer/{$id}", customerPayload(['cust_email' => 'tan@example.test', 'cust_type' => '7', 'cust_password' => '', 'cust_password_confirmation' => '']))
        ->assertSessionHasNoErrors();
    expect((int) Customer::where('cust_id', $id)->value('cust_type'))->toBe(7);

    // ...but a new customer cannot be put in it
    $this->post('/admin/customer', customerPayload(['cust_type' => '7']))->assertSessionHasErrors('cust_type');
});

it('deletes by setting status 2, logs it and ends the customer\'s sessions', function () {
    $id = adminCustomer();
    Fixtures::insert('user_logged_devices', ['user_id' => $id, 'session_id' => 'abc', 'is_log_off' => 0]);
    Log::spy();

    $this->post("/admin/customer/{$id}/destroy")->assertRedirect('/admin/customer')->assertSessionHas('success');

    expect((int) DB::table('customer_master')->where('cust_id', $id)->value('cust_status'))->toBe(Customer::DELETED)
        ->and((int) DB::table('user_logged_devices')->where('user_id', $id)->value('is_log_off'))->toBe(1);
    Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => str_contains($message, 'Customer deleted') && $context['cust_id'] === $id);

    // Gone from the admin
    $this->withoutExceptionHandling();
    expect(fn () => $this->get("/admin/customer/{$id}/edit"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('toggles the status from the saved value and logs the customer out when deactivated', function () {
    $id = adminCustomer();
    Fixtures::insert('user_logged_devices', ['user_id' => $id, 'session_id' => 'abc', 'is_log_off' => 0]);

    $this->post("/admin/customer/{$id}/0/updatestatus")->assertRedirect();
    expect((int) Customer::where('cust_id', $id)->value('cust_status'))->toBe(0)
        ->and((int) DB::table('user_logged_devices')->where('user_id', $id)->value('is_log_off'))->toBe(1);

    $this->post("/admin/customer/{$id}/0/updatestatus");
    expect((int) Customer::where('cust_id', $id)->value('cust_status'))->toBe(1);
});

it('checks the add, edit, delete and status rights', function () {
    $id = adminCustomer();
    $this->actingAs(customerAdmin('16'), 'admin');

    $this->get('/admin/customer')->assertOk()->assertDontSee('/admin/customer/create', false);
    $this->get('/admin/customer/create')->assertForbidden();
    $this->post('/admin/customer', customerPayload())->assertForbidden();
    $this->get("/admin/customer/{$id}/edit")->assertForbidden();
    $this->put("/admin/customer/{$id}", customerPayload())->assertForbidden();
    $this->post("/admin/customer/{$id}/1/updatestatus")->assertForbidden();
    $this->post("/admin/customer/{$id}/destroy")->assertForbidden();

    expect((int) Customer::where('cust_id', $id)->value('cust_status'))->toBe(1);
});
