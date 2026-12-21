<?php

use App\Models\Admin;
use App\Models\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Settings > Site Configuration (module 25): the single settings row.

function settingsAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function settingsPayload(array $overrides = []): array
{
    return $overrides + [
        'company_name' => 'HardwareCity Pte Ltd', 'company_address' => '1 Industrial Road', 'company_phone' => '62345678',
        'company_fax' => '', 'GST_res_no' => 'M2-1234567-8', 'admin_email' => ' admin@example.test ', 'cc_email' => '',
        'price1' => '', 'prod_weight' => '1.5', 'site_title' => 'HWC',
    ];
}

beforeEach(function () {
    Fixtures::insert('settings', [
        'id' => 1, 'company_name' => 'Old Name', 'name' => 'Old Name', 'admin_email' => 'old@example.test', 'cc_email' => 'cc@example.test',
        'company_address' => 'Old address', 'database_password' => 'secret-db-pw', 'price1' => 7,
    ]);
    $this->actingAs(settingsAdmin(), 'admin');
});

it('shows the used settings first and never shows the database password', function () {
    $this->get('/admin/subadmin_settings')->assertOk()
        ->assertSeeInOrder(['Company details', 'Old Name', 'Emails', 'old@example.test'])
        ->assertDontSee('Not used by the site')       // section hidden (commented out in the view)
        ->assertDontSee('name="price1"', false)
        ->assertDontSee('secret-db-pw')
        ->assertDontSee('name="database_password"', false);
});

it('saves the settings, trims emails and keeps the name column in step', function () {
    $this->put('/admin/subadmin_settings/1', settingsPayload())
        ->assertRedirect('/admin/subadmin_settings')->assertSessionHasNoErrors()->assertSessionHas('success');

    $row = DB::table('settings')->where('id', 1)->first();
    expect($row->company_name)->toBe('HardwareCity Pte Ltd')
        ->and($row->name)->toBe('HardwareCity Pte Ltd')
        ->and($row->admin_email)->toBe('admin@example.test')
        ->and($row->cc_email)->toBe('')               // blank CC: no copy
        ->and($row->company_fax)->toBe('')
        ->and((int) $row->price1)->toBe(0)            // emptied number: 0, the column is NOT NULL
        ->and((float) $row->prod_weight)->toBe(1.5)
        ->and($row->database_password)->toBe('secret-db-pw'); // not touched by the form
});

it('keeps the hidden unused settings when the form is saved without them', function () {
    $payload = array_diff_key(settingsPayload(), array_flip(['price1', 'prod_weight', 'site_title']));
    $this->put('/admin/subadmin_settings/1', $payload)->assertSessionHasNoErrors();

    expect((int) DB::table('settings')->where('id', 1)->value('price1'))->toBe(7);
});

it('ignores a database password posted to the form', function () {
    $this->put('/admin/subadmin_settings/1', settingsPayload(['database_password' => 'hacked']))->assertSessionHasNoErrors();

    expect(DB::table('settings')->where('id', 1)->value('database_password'))->toBe('secret-db-pw');
});

it('always updates row 1, whatever id is in the URL', function () {
    $this->put('/admin/subadmin_settings/99', settingsPayload())->assertRedirect('/admin/subadmin_settings');

    expect(Settings::find(1)->company_name)->toBe('HardwareCity Pte Ltd');
});

it('refuses invalid input', function (array $input, string $field) {
    $this->from('/admin/subadmin_settings')->put('/admin/subadmin_settings/1', settingsPayload($input))
        ->assertRedirect('/admin/subadmin_settings')
        ->assertSessionHasErrors($field);

    expect(Settings::find(1)->company_name)->toBe('Old Name');
})->with([
    'no company name' => [['company_name' => ''], 'company_name'],
    'bad admin email' => [['admin_email' => 'not-an-email'], 'admin_email'],
    'no admin email' => [['admin_email' => ''], 'admin_email'],
    'bad cc email' => [['cc_email' => 'x@'], 'cc_email'],
    'phone too long' => [['company_phone' => str_repeat('1', 21)], 'company_phone'],
    'text in a number column' => [['price2' => 'abc'], 'price2'],
]);

it('is limited to admins with Site Configuration', function () {
    $this->actingAs(settingsAdmin('24'), 'admin');

    $this->get('/admin/subadmin_settings')->assertForbidden();
    $this->put('/admin/subadmin_settings/1', settingsPayload())->assertForbidden();
});
