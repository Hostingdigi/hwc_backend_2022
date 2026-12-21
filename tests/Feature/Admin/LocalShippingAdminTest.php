<?php

use App\Models\Admin;
use App\Models\LocalShipping;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Local Shipping Methods (module 30): Singapore delivery rates.

const LSM_URL = '/admin/local_shipping_methods';

function lsmMethod(array $attrs = []): LocalShipping
{
    return LocalShipping::find(Fixtures::insert('local_shipping_methods', $attrs + [
        'EnName' => 'Method ' . uniqid(), 'WeightFrom' => 0, 'PriceRange5' => 12, 'PriceRange15' => 18, 'PriceRange30' => 25,
        'PriceRangeAbove30' => 35, 'FreeShipAvailable' => 1, 'FreeShipCost' => 150, 'Status' => 1, 'DisplayOrder' => 1,
    ]));
}

function lsmPayload(array $overrides = []): array
{
    return $overrides + [
        'EnName' => 'Courier', 'Hint' => ' 3 - 5 days ', 'PriceRange5' => '12', 'PriceRange15' => '18', 'PriceRange30' => '25',
        'PriceRangeAbove30' => '35', 'FreeShipAvailable' => '1', 'FreeShipCost' => '150', 'DisplayOrder' => '', 'Status' => '1',
    ];
}

beforeEach(function () {
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists methods with S.NO, search, and marks the one checkout uses', function () {
    lsmMethod(['EnName' => 'Second', 'DisplayOrder' => 5]);
    lsmMethod(['EnName' => 'First', 'DisplayOrder' => 2, 'Hint' => 'fast']);
    lsmMethod(['EnName' => 'Gone', 'DisplayOrder' => 1, 'Status' => 2]);

    $this->get(LSM_URL)->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['First', 'Used at checkout', 'Second'])
        ->assertDontSee('Gone');

    $this->get(LSM_URL . '?search=fast')->assertSee('First')->assertDontSee('Second');
    $this->get(LSM_URL . '?status=0')->assertDontSee('First');
    expect(LocalShipping::forCheckout()->EnName)->toBe('First');
});

it('warns when no method is active', function () {
    lsmMethod(['Status' => 0]);

    $this->get(LSM_URL)->assertSee('No local shipping method is active');
});

it('creates a method, placed last when no order is given', function () {
    lsmMethod(['DisplayOrder' => 4]);

    $this->get(LSM_URL . '/create')->assertOk()->assertSee('value="5"', false);
    $this->post(LSM_URL, lsmPayload())->assertRedirect(LSM_URL)->assertSessionHasNoErrors();

    $method = LocalShipping::where('EnName', 'Courier')->firstOrFail();
    expect($method->Hint)->toBe('3 - 5 days')
        ->and((int) $method->DisplayOrder)->toBe(5)
        ->and((float) $method->PriceRange15)->toBe(18.0)
        ->and((int) $method->FreeShipAvailable)->toBe(1);
});

it('refuses invalid input', function (array $overrides, string $field) {
    lsmMethod(['EnName' => 'Taken']);

    $this->post(LSM_URL, lsmPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no name' => [['EnName' => ' '], 'EnName'],
    'name taken' => [['EnName' => 'Taken'], 'EnName'],
    'negative price' => [['PriceRange5' => '-1'], 'PriceRange5'],
    'price not a number' => [['PriceRange30' => 'abc'], 'PriceRange30'],
    'active with free shipping from 0' => [['FreeShipCost' => '0'], 'FreeShipCost'],
    'bad status' => [['Status' => '2'], 'Status'],
]);

it('saves an inactive method with free shipping from 0', function () {
    $this->post(LSM_URL, lsmPayload(['FreeShipCost' => '', 'Status' => '0']))->assertSessionHasNoErrors();
});

it('updates a method, including unticking free shipping (was never saved)', function () {
    lsmMethod(['EnName' => 'Backup']);
    $method = lsmMethod(['EnName' => 'Old', 'DisplayOrder' => 3]);

    $this->get(LSM_URL . '/' . $method->Id . '/edit')->assertOk()->assertSee('value="Old"', false);
    $this->put(LSM_URL . '/' . $method->Id, lsmPayload(['FreeShipAvailable' => '0', 'Status' => '0']))->assertSessionHasNoErrors();

    $method->refresh();
    expect($method->EnName)->toBe('Courier')
        ->and((int) $method->FreeShipAvailable)->toBe(0)
        ->and((int) $method->Status)->toBe(0)
        ->and((int) $method->DisplayOrder)->toBe(3); // empty order: unchanged
});

it('never leaves checkout without an active method', function () {
    $only = lsmMethod();

    $this->put(LSM_URL . '/' . $only->Id, lsmPayload(['Status' => '0']))->assertSessionHasErrors('Status');
    $this->post(LSM_URL . '/' . $only->Id . '/1/updatestatus')->assertSessionHas('error');
    $this->post(LSM_URL . '/' . $only->Id . '/destroy')->assertSessionHas('error');
    expect((int) $only->fresh()->Status)->toBe(1);

    lsmMethod(['DisplayOrder' => 9]);
    $this->post(LSM_URL . '/' . $only->Id . '/destroy')->assertSessionHas('success');
    expect((int) $only->fresh()->Status)->toBe(2);
});

it('flips the stored status, whatever the link says', function () {
    lsmMethod();
    $method = lsmMethod(['Status' => 0]);

    $this->post(LSM_URL . '/' . $method->Id . '/1/updatestatus')->assertSessionHas('success');
    expect((int) $method->fresh()->Status)->toBe(1);
});

it('checks the Add / Edit / Delete / Status rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '30']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');
    $method = lsmMethod();

    $this->get(LSM_URL)->assertOk()->assertDontSee('/edit"', false);
    $this->get(LSM_URL . '/create')->assertForbidden();
    $this->put(LSM_URL . '/' . $method->Id, lsmPayload())->assertForbidden();
    $this->post(LSM_URL . '/' . $method->Id . '/destroy')->assertForbidden();
    $this->post(LSM_URL . '/' . $method->Id . '/0/updatestatus')->assertForbidden();
});

it('gives 404 for a deleted method', function () {
    $method = lsmMethod(['Status' => 2]);
    $this->withoutExceptionHandling();
    $this->get(LSM_URL . '/' . $method->Id . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('no longer routes the old duplicate page', function () {
    $uris = collect(app('router')->getRoutes()->getRoutes())->map->uri();

    expect($uris->filter(fn ($uri) => preg_match('#^admin/local_shipping_method(/|$)#', $uri)))->toBeEmpty()
        ->and($uris)->toContain('admin/local_shipping_methods');
});
