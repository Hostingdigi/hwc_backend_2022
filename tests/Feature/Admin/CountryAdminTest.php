<?php

use App\Models\Admin;
use App\Models\Country;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Shipping Countries (module 29): countries, their tax and phone code.

const CTY_URL = '/admin/country';

function ctyRow(array $attrs = []): Country
{
    return Country::find(Fixtures::insert('country', $attrs + [
        'countryname' => 'Land ' . uniqid(), 'countrycode' => 'Q' . chr(65 + random_int(0, 25)), 'taxtitle' => 'VAT',
        'taxpercentage' => 5, 'country_status' => 1, 'phonecode' => 99,
    ]));
}

function ctyPayload(array $overrides = []): array
{
    return $overrides + ['countryname' => 'Japan', 'countrycode' => ' jp ', 'phonecode' => '+81', 'taxtitle' => 'Consumption Tax', 'taxpercentage' => '10', 'country_status' => '1'];
}

beforeEach(function () {
    $this->sg = ctyRow(['countryname' => 'Singapore', 'countrycode' => 'SG', 'taxtitle' => 'GST', 'taxpercentage' => 9, 'phonecode' => 65]);
    $this->my = ctyRow(['countryname' => 'Malaysia', 'countrycode' => 'MY', 'taxtitle' => null, 'taxpercentage' => 0, 'phonecode' => 60]);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists countries with S.NO, tax, zone, search and duplicate codes', function () {
    Fixtures::insert('international_shipping_methods', ['Zone' => 'Zone 2', 'CountriesList' => (string) $this->my->countryid, 'Status' => 1]);
    ctyRow(['countryname' => 'Spain', 'countrycode' => 'ES']);
    ctyRow(['countryname' => 'Saint Eustatius', 'countrycode' => 'ES']);
    ctyRow(['countryname' => 'Gone Land', 'country_status' => 2]);

    $this->get(CTY_URL)->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['Malaysia', 'MY', '+60', 'Tax - 0.00%', 'Zone 2'])
        ->assertSeeInOrder(['Singapore', 'GST - 9.00%', 'Local shipping'])
        ->assertSee('used by more than one country', false)->assertDontSee('Gone Land');

    $this->get(CTY_URL . '?search=my')->assertSee('Malaysia')->assertDontSee('Singapore');
    $this->get(CTY_URL . '?search=gst')->assertSee('Singapore')->assertDontSee('Malaysia');
    $this->get(CTY_URL . '?status=0')->assertDontSee('Malaysia');
});

it('creates a country, tidying code and phone code', function () {
    $this->get(CTY_URL . '/create')->assertOk();
    $this->post(CTY_URL, ctyPayload())->assertRedirect(CTY_URL)->assertSessionHasNoErrors();

    $country = Country::where('countryname', 'Japan')->firstOrFail();
    expect($country->countrycode)->toBe('JP')
        ->and((int) $country->phonecode)->toBe(81)
        ->and((float) $country->taxpercentage)->toBe(10.0);
});

it('refuses invalid input', function (array $overrides, string $field) {
    ctyRow(['countryname' => 'Deleted Land', 'countrycode' => 'DL', 'country_status' => 2]);

    $this->post(CTY_URL, ctyPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no name' => [['countryname' => ' '], 'countryname'],
    'name taken' => [['countryname' => 'Malaysia'], 'countryname'],
    'code taken' => [['countrycode' => 'my'], 'countrycode'],
    'code of a deleted country' => [['countrycode' => 'DL'], 'countrycode'],
    'code not 2 letters' => [['countrycode' => 'JPN'], 'countrycode'],
    'tax over 100' => [['taxpercentage' => '101'], 'taxpercentage'],
    'no tax' => [['taxpercentage' => ''], 'taxpercentage'],
    'phone code not a number' => [['phonecode' => 'abc'], 'phonecode'],
]);

it('lets a deleted country name be used again', function () {
    ctyRow(['countryname' => 'Japan', 'countrycode' => 'XJ', 'country_status' => 2]);

    $this->post(CTY_URL, ctyPayload())->assertSessionHasNoErrors();
});

it('updates a country, and keeps the code once orders use it', function () {
    $this->put(CTY_URL . '/' . $this->my->countryid, ctyPayload(['countryname' => 'Malaysia', 'countrycode' => 'ML', 'taxpercentage' => '6']))
        ->assertSessionHasNoErrors();
    expect($this->my->fresh()->countrycode)->toBe('ML');

    Fixtures::insert('order_master', ['ship_country' => 'ML', 'bill_country' => 'ML']);
    $this->get(CTY_URL . '/' . $this->my->countryid . '/edit')->assertOk()->assertSee('orders use this code');
    $this->put(CTY_URL . '/' . $this->my->countryid, ctyPayload(['countryname' => 'Malaysia', 'countrycode' => 'MX', 'taxpercentage' => '8']))
        ->assertSessionHasNoErrors();

    $fresh = $this->my->fresh();
    expect($fresh->countrycode)->toBe('ML')->and((float) $fresh->taxpercentage)->toBe(8.0);
});

it('protects Singapore', function () {
    $this->put(CTY_URL . '/' . $this->sg->countryid, ctyPayload(['countryname' => 'Singapore', 'countrycode' => 'XX', 'country_status' => '0']))
        ->assertSessionHasErrors('country_status');
    $this->put(CTY_URL . '/' . $this->sg->countryid, ctyPayload(['countryname' => 'Singapore', 'countrycode' => 'XX', 'taxpercentage' => '9']))
        ->assertSessionHasNoErrors();
    $this->post(CTY_URL . '/' . $this->sg->countryid . '/1/updatestatus')->assertSessionHas('error');
    $this->post(CTY_URL . '/' . $this->sg->countryid . '/destroy')->assertSessionHas('error');

    $fresh = $this->sg->fresh();
    expect($fresh->countrycode)->toBe('SG')->and((int) $fresh->country_status)->toBe(1);
});

it('deletes by setting status 2, hidden from registration', function () {
    $this->post(CTY_URL . '/' . $this->my->countryid . '/destroy')->assertRedirect(CTY_URL);

    expect((int) $this->my->fresh()->country_status)->toBe(2);
    auth('admin')->logout();
    $this->app['auth']->forgetGuards();
    $this->get('/register')->assertOk()->assertSee('SG - 65')->assertDontSee('MY - 60');
});

it('flips the stored status, whatever the link says', function () {
    $this->post(CTY_URL . '/' . $this->my->countryid . '/0/updatestatus')->assertSessionHas('success');
    expect((int) $this->my->fresh()->country_status)->toBe(0);
});

it('checks the Add / Edit / Delete / Status rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '29']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');

    $this->get(CTY_URL)->assertOk()->assertDontSee('/edit"', false);
    $this->get(CTY_URL . '/create')->assertForbidden();
    $this->put(CTY_URL . '/' . $this->my->countryid, ctyPayload())->assertForbidden();
    $this->post(CTY_URL . '/' . $this->my->countryid . '/destroy')->assertForbidden();
    $this->post(CTY_URL . '/' . $this->my->countryid . '/1/updatestatus')->assertForbidden();
});

it('gives 404 for a deleted country', function () {
    $country = ctyRow(['country_status' => 2]);
    $this->withoutExceptionHandling();
    $this->get(CTY_URL . '/' . $country->countryid . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);
