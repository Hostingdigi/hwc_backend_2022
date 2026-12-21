<?php

use App\Models\Admin;
use App\Models\InternationalShipping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > International Shipping Methods (module 31): overseas zones, their countries and rates.

const ISM_URL = '/admin/international_shipping_methods';

function ismCountry(string $name, string $code, int $status = 1): int
{
    return Fixtures::insert('country', ['countryname' => $name, 'countrycode' => $code, 'country_status' => $status]);
}

function ismZone(array $attrs = []): InternationalShipping
{
    return InternationalShipping::find(Fixtures::insert('international_shipping_methods', $attrs + [
        'Zone' => 'Zone ' . uniqid(), 'CountriesList' => '', 'ShipCost' => '0.5:10,30:50', 'Status' => 1, 'FreeShippingCost' => 0,
    ]));
}

function ismPayload(array $overrides = []): array
{
    return $overrides + [
        'Zone' => 'Asia', 'ShipCost' => "0.5:10.66, 1:11.13\n30:77.4", 'PriceRange70' => '16.32', 'PriceRange300' => '16.52',
        'PriceRange99999' => '16.85', 'FreeShippingCost' => '', 'Status' => '1',
    ];
}

beforeEach(function () {
    $this->sg = ismCountry('Singapore', 'SG');
    $this->my = ismCountry('Malaysia', 'MY');
    $this->au = ismCountry('Australia', 'AU');
    $this->fr = ismCountry('France', 'FR');
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists zones with S.NO, country names, search and the countries no zone covers', function () {
    ismZone(['Zone' => 'Near', 'CountriesList' => $this->my . ',' . $this->au]);
    ismZone(['Zone' => 'Gone', 'CountriesList' => (string) $this->fr, 'Status' => 2]);

    $this->get(ISM_URL)->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['Near', 'Australia, Malaysia'])
        ->assertDontSee('Gone')
        ->assertSee('1 active countries are in no active zone', false)->assertSee('France'); // SG is local

    $this->get(ISM_URL . '?search=austr')->assertSee('Near');
    $this->get(ISM_URL . '?search=france')->assertDontSee('Near');
    $this->get(ISM_URL . '?status=0')->assertDontSee('Near');
});

it('creates a zone, tidying the bands and country list', function () {
    $this->post(ISM_URL, ismPayload(['CountryIds' => [(string) $this->au, (string) $this->my, (string) $this->my]]))
        ->assertRedirect(ISM_URL)->assertSessionHasNoErrors();

    $zone = InternationalShipping::where('Zone', 'Asia')->firstOrFail();
    expect($zone->ShipCost)->toBe('0.5:10.66,1:11.13,30:77.40')
        ->and($zone->CountriesList)->toBe($this->au . ',' . $this->my)
        ->and((float) $zone->FreeShippingCost)->toBe(0.0)
        ->and((float) $zone->PriceRange70)->toBe(16.32);
});

it('refuses invalid input', function (array $overrides, string $field) {
    ismZone(['Zone' => 'Taken']);

    $this->post(ISM_URL, ismPayload($overrides + ['CountryIds' => [(string) $this->my]]))->assertSessionHasErrors($field);
})->with([
    'no zone' => [['Zone' => ' '], 'Zone'],
    'zone taken' => [['Zone' => 'Taken'], 'Zone'],
    'bad band' => [['ShipCost' => '0.5:10,abc'], 'ShipCost'],
    'weights not going up' => [['ShipCost' => '1:10,0.5:8,30:50'], 'ShipCost'],
    'bands stop before 30 kg' => [['ShipCost' => '0.5:10,20:40'], 'ShipCost'],
    'active without bands' => [['ShipCost' => ''], 'ShipCost'],
    'negative rate' => [['PriceRange70' => '-1'], 'PriceRange70'],
    'unknown country' => [['CountryIds' => ['999999']], 'CountryIds.0'],
    'active without countries' => [['CountryIds' => []], 'CountryIds'],
]);

it('saves an inactive zone without bands or countries', function () {
    $this->post(ISM_URL, ismPayload(['ShipCost' => '', 'Status' => '0']))->assertSessionHasNoErrors();

    expect(InternationalShipping::where('Zone', 'Asia')->value('Status'))->toBe(0);
});

it('keeps a country in one zone only', function () {
    ismZone(['Zone' => 'Near', 'CountriesList' => (string) $this->my]);

    $this->get(ISM_URL . '/create')->assertOk()->assertSee('value="' . $this->my . '" disabled>Malaysia (Near)', false);

    $this->post(ISM_URL, ismPayload(['CountryIds' => [(string) $this->my, (string) $this->au]]))
        ->assertSessionHasErrors(['CountryIds' => 'Already in another zone, remove them there first: Malaysia (Near)']);
});

it('updates a zone and shows its countries on the form', function () {
    $zone = ismZone(['Zone' => 'Near', 'CountriesList' => (string) $this->my]);

    $this->get(ISM_URL . '/' . $zone->Id . '/edit')->assertOk()
        ->assertSee('value="' . $this->my . '">Malaysia</option>', false);

    $this->put(ISM_URL . '/' . $zone->Id, ismPayload(['Zone' => 'Near', 'CountryIds' => [(string) $this->my, (string) $this->fr]]))
        ->assertSessionHasNoErrors();

    expect($zone->fresh()->CountriesList)->toBe($this->my . ',' . $this->fr);
});

it('deletes by setting status 2, which checkout ignores', function () {
    $zone = ismZone(['CountriesList' => (string) $this->my]);

    $this->post(ISM_URL . '/' . $zone->Id . '/destroy')->assertRedirect(ISM_URL);

    expect((int) $zone->fresh()->Status)->toBe(2)
        ->and(App\Services\ShippingZones::forCountryId($this->my))->toBeNull();
    $this->get(ISM_URL)->assertDontSee($zone->Zone);
});

it('gives 404 for a deleted zone', function () {
    $zone = ismZone(['Status' => 2]);
    $this->withoutExceptionHandling();
    $this->get(ISM_URL . '/' . $zone->Id . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('flips the stored status, whatever the link says, and will not activate an incomplete zone', function () {
    $zone = ismZone(['CountriesList' => (string) $this->my]);

    $this->post(ISM_URL . '/' . $zone->Id . '/0/updatestatus');
    expect((int) $zone->fresh()->Status)->toBe(0);

    $this->post(ISM_URL . '/' . $zone->Id . '/0/updatestatus');
    expect((int) $zone->fresh()->Status)->toBe(1);

    $empty = ismZone(['ShipCost' => '', 'Status' => 0, 'CountriesList' => (string) $this->au]);
    $this->post(ISM_URL . '/' . $empty->Id . '/0/updatestatus')->assertSessionHas('error');
    expect((int) $empty->fresh()->Status)->toBe(0);
});

it('checks the Add / Edit / Delete / Status rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '31']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');
    $zone = ismZone();

    $this->get(ISM_URL)->assertOk()->assertDontSee('/edit"', false);
    $this->get(ISM_URL . '/create')->assertForbidden();
    $this->put(ISM_URL . '/' . $zone->Id, ismPayload())->assertForbidden();
    $this->post(ISM_URL . '/' . $zone->Id . '/destroy')->assertForbidden();
    $this->post(ISM_URL . '/' . $zone->Id . '/1/updatestatus')->assertForbidden();
});

it('prices mobile checkout with the exact country zone (1 is not 150)', function () {
    DB::table('country')->whereIn('countryid', [1, 150])->delete();
    $andorra = Fixtures::insert('country', ['countryid' => 1, 'countryname' => 'Andorra', 'countrycode' => 'AD']);
    Fixtures::insert('country', ['countryid' => 150, 'countryname' => 'Malaysia 150', 'countrycode' => 'M1']);
    ismZone(['Zone' => 'Z1', 'CountriesList' => '150', 'ShipCost' => '30:100']);

    // Andorra has no zone: the old LIKE '%,1%,' picked Zone 1 (country 150)
    expect((new App\Services\CartServices())->getShippingCost('AD', 2, '', 1, 50, 0, 3))->toEqual(0);
});
