<?php

use App\Models\Admin;
use App\Models\ShippingMethods;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Shipping Methods (module 28): the delivery choices at checkout.

const SHM_URL = '/admin/shipping_methods';

function shmRow(array $attrs = []): ShippingMethods
{
    return ShippingMethods::find(Fixtures::insert('shipping_methods', $attrs + [
        'EnName' => 'Method ' . uniqid(), 'UniqueKey' => '', 'Price' => 0, 'FreeShipAvailable' => 0, 'FreeShipCost' => 0,
        'Status' => 1, 'DisplayOrder' => 1, 'shipping_type' => 0,
    ]));
}

function shmPayload(array $overrides = []): array
{
    return $overrides + [
        'EnName' => 'Courier', 'shipping_type' => '0', 'Price' => '7.50', 'FreeShipAvailable' => '0', 'FreeShipCost' => '',
        'DisplayOrder' => '', 'Status' => '1',
    ];
}

beforeEach(function () {
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');

    $this->collect = shmRow(['EnName' => 'Self Collection @ Pioneer', 'DisplayOrder' => 1]);
    $this->ninja = shmRow(['EnName' => 'Ninja Van Delivery (Up To 5 Days)', 'Price' => 7.5, 'DisplayOrder' => 3]);
    $this->free = shmRow(['EnName' => 'Seller Fleet (Free Delivery)', 'FreeShipAvailable' => 1, 'FreeShipCost' => 100, 'DisplayOrder' => 2]);
    $this->dhl = shmRow(['EnName' => 'DHL International', 'shipping_type' => 1, 'DisplayOrder' => 9]);
});

it('lists methods with S.NO, checkout role, order counts, search and filters', function () {
    shmRow(['EnName' => 'Gone Method', 'Status' => 2]);
    Fixtures::insert('order_master', ['ship_method' => $this->ninja->Id]);
    Fixtures::insert('order_master', ['ship_method' => $this->ninja->Id]);

    $this->get(SHM_URL)->assertOk()
        ->assertSee('S.NO')
        ->assertSeeInOrder(['Self Collection @ Pioneer', 'Seller Fleet (Free Delivery)', 'Ninja Van Delivery', 'DHL International'])
        ->assertSee('Paid delivery (Local Shipping rates by weight)')
        ->assertSee('shown only once the order reaches')
        ->assertSee('Free (e.g. self collection)')
        ->assertSee('Overseas addresses')
        ->assertSeeInOrder(['Ninja Van Delivery', '7.50', '-', '3', '2'])
        ->assertDontSee('Gone Method');

    $this->get(SHM_URL . '?search=ninja')->assertSee('Ninja Van')->assertDontSee('Pioneer');
    $this->get(SHM_URL . '?type=1')->assertSee('DHL International')->assertDontSee('Pioneer');
    $this->get(SHM_URL . '?status=0')->assertDontSee('Pioneer');
});

it('warns when a type has no active method', function () {
    $this->dhl->forceFill(['Status' => 0])->save();

    $this->get(SHM_URL)->assertSee('No international shipping method is active');
});

it('creates a method, placed last when no order is given', function () {
    $this->get(SHM_URL . '/create')->assertOk()->assertSee('value="10"', false);

    $this->post(SHM_URL, shmPayload())->assertRedirect(SHM_URL)->assertSessionHasNoErrors();

    $method = ShippingMethods::where('EnName', 'Courier')->firstOrFail();
    expect($method)->Price->toBe('7.50')->DisplayOrder->toBe(10)->FreeShipAvailable->toBe(0)->UniqueKey->toBe('');
});

it('validates the fields', function (array $payload, string $error) {
    $this->post(SHM_URL, shmPayload($payload))->assertSessionHasErrors($error);
})->with([
    'title required' => [['EnName' => '  '], 'EnName'],
    'title unique' => [['EnName' => 'DHL International'], 'EnName'],
    'bad type' => [['shipping_type' => '5'], 'shipping_type'],
    'negative price' => [['Price' => '-1'], 'Price'],
    'free needs amount' => [['FreeShipAvailable' => '1', 'FreeShipCost' => ''], 'FreeShipCost'],
    'bad order' => [['DisplayOrder' => 'abc'], 'DisplayOrder'],
    'bad status' => [['Status' => '2'], 'Status'],
]);

it('allows the title of a deleted method again', function () {
    shmRow(['EnName' => 'Old Courier', 'Status' => 2]);

    $this->post(SHM_URL, shmPayload(['EnName' => 'Old Courier']))->assertSessionHasNoErrors();
});

it('updates a method and keeps its display order when left empty', function () {
    $this->put(SHM_URL . '/' . $this->free->Id, shmPayload(['EnName' => 'Seller Fleet (Free Delivery)', 'FreeShipAvailable' => '1', 'FreeShipCost' => '120']))
        ->assertRedirect(SHM_URL)->assertSessionHasNoErrors()->assertSessionMissing('warning');

    expect($this->free->fresh())->FreeShipCost->toBe('120.00')->FreeShipAvailable->toBe(1)->DisplayOrder->toBe(2);
});

it('saves unticked free shipping', function () {
    $this->put(SHM_URL . '/' . $this->free->Id, shmPayload(['EnName' => 'Seller Fleet (Free Delivery)']))->assertSessionHasNoErrors();

    expect($this->free->fresh()->FreeShipAvailable)->toBe(0);
});

it('warns when a rename changes how checkout treats the method', function () {
    $this->put(SHM_URL . '/' . $this->ninja->Id, shmPayload(['EnName' => 'Ninja Van (5 days)']))
        ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Free (e.g. self collection)'));
});

it('keeps an active method for each address type', function () {
    // DHL is the only international method
    $this->post(SHM_URL . '/' . $this->dhl->Id . '/1/updatestatus')->assertSessionHas('error');
    $this->post(SHM_URL . '/' . $this->dhl->Id . '/destroy')->assertSessionHas('error');
    $this->put(SHM_URL . '/' . $this->dhl->Id, shmPayload(['EnName' => 'DHL International', 'Status' => '0']))->assertSessionHasErrors('Status');
    $this->put(SHM_URL . '/' . $this->dhl->Id, shmPayload(['EnName' => 'DHL International', 'shipping_type' => '0']))->assertSessionHasErrors('shipping_type');

    expect($this->dhl->fresh())->Status->toBe(1)->shipping_type->toBe(1);

    // other local methods are still active
    $this->post(SHM_URL . '/' . $this->collect->Id . '/1/updatestatus')->assertSessionHas('success');
    expect($this->collect->fresh()->Status)->toBe(0);
});

it('deletes by setting status 2 and logs it', function () {
    Log::spy();

    $this->post(SHM_URL . '/' . $this->collect->Id . '/destroy')->assertRedirect(SHM_URL)->assertSessionHas('success');

    expect($this->collect->fresh()->Status)->toBe(2);
    Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => $message === 'Shipping method deleted' && $context['id'] === $this->collect->Id);
});

it('gives 404 for a deleted method', function () {
    $gone = shmRow(['Status' => 2]);
    $this->withoutExceptionHandling();
    $this->get(SHM_URL . '/' . $gone->Id . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('flips the stored status, whatever the link says', function () {
    $this->post(SHM_URL . '/' . $this->collect->Id . '/0/updatestatus');
    expect($this->collect->fresh()->Status)->toBe(0);

    $this->post(SHM_URL . '/' . $this->collect->Id . '/0/updatestatus');
    expect($this->collect->fresh()->Status)->toBe(1);
});

it('checks the Add / Edit / Delete / Status rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '28']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');

    $this->get(SHM_URL)->assertOk()->assertDontSee('/edit"', false)->assertDontSee('shipping_methods/create', false)->assertDontSee('onclick="chkdelete(', false)->assertDontSee('onclick="chkupdatestatus(', false);
    $this->get(SHM_URL . '/create')->assertForbidden();
    $this->post(SHM_URL, shmPayload())->assertForbidden();
    $this->put(SHM_URL . '/' . $this->collect->Id, shmPayload())->assertForbidden();
    $this->post(SHM_URL . '/' . $this->collect->Id . '/destroy')->assertForbidden();
    $this->post(SHM_URL . '/' . $this->collect->Id . '/1/updatestatus')->assertForbidden();
});
