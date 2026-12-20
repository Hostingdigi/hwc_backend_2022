<?php

use App\Models\Admin;
use App\Models\CustomerGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Customer Groups (module 15): list with search and filters, add, edit, delete, status.

function groupAdmin(?string $rights = null)
{
    $priority = 0;
    if ($rights !== null) {
        $priority = Fixtures::insert('role_rights', ['rights' => $rights]);
    }

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function groupRow(array $overrides = []): int
{
    return Fixtures::insert('groups', $overrides + [
        'GroupTitle' => 'Contractors', 'type' => 2, 'DiscountValue' => 10, 'DiscountType' => 2, 'Status' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function groupPayload(array $overrides = []): array
{
    return $overrides + ['GroupTitle' => 'Contractors', 'DiscountValue' => '10', 'type' => '2', 'DiscountType' => '2', 'Status' => '1'];
}

beforeEach(function () {
    $this->actingAs(groupAdmin(), 'admin');
});

it('lists groups with their adjustment, customer count and status', function () {
    $id = groupRow();
    Fixtures::insert('customer_master', ['cust_type' => $id]);
    Fixtures::insert('customer_master', ['cust_type' => $id]);

    $this->get('/admin/customergroup')->assertOk()
        ->assertSee('Contractors')->assertSee('Discount 10 %')
        ->assertSeeInOrder(['Contractors', 'Discount 10 %', '2', 'Active'])
        ->assertSee('name="search"', false);
});

it('searches by name and filters by status, type and unit', function () {
    groupRow();
    groupRow(['GroupTitle' => 'Staff Price', 'type' => 1, 'DiscountValue' => 5, 'DiscountType' => 1, 'Status' => 0]);

    $this->get('/admin/customergroup?search=staff')->assertOk()->assertSee('Staff Price')->assertDontSee('Contractors');
    $this->get('/admin/customergroup?status=0')->assertOk()->assertSee('Staff Price')->assertDontSee('Contractors');
    $this->get('/admin/customergroup?type=2')->assertOk()->assertSee('Contractors')->assertDontSee('Staff Price');
    $this->get('/admin/customergroup?unit=1')->assertOk()->assertSee('Staff Price')->assertDontSee('Contractors');
    $this->get('/admin/customergroup?search=%25')->assertOk()->assertSee('No Records Found'); // % is a literal, not a wildcard
});

it('adds a group', function () {
    $this->post('/admin/customergroup', groupPayload(['GroupTitle' => '  Contractors  ']))
        ->assertRedirect('/admin/customergroup');

    $group = CustomerGroup::sole();
    expect($group->GroupTitle)->toBe('Contractors')
        ->and((int) $group->DiscountValue)->toBe(10)
        ->and((int) $group->type)->toBe(2)
        ->and((int) $group->Status)->toBe(1);
});

it('refuses invalid input', function (array $input, string $field) {
    groupRow(['GroupTitle' => 'Taken']);

    $this->from('/admin/customergroup/create')
        ->post('/admin/customergroup', groupPayload($input))
        ->assertRedirect('/admin/customergroup/create')
        ->assertSessionHasErrors($field);

    expect(CustomerGroup::count())->toBe(1);
})->with([
    'no name' => [['GroupTitle' => ' '], 'GroupTitle'],
    'duplicate name' => [['GroupTitle' => 'Taken'], 'GroupTitle'],
    'no value' => [['DiscountValue' => ''], 'DiscountValue'],
    'negative value' => [['DiscountValue' => '-5'], 'DiscountValue'],
    'decimal value' => [['DiscountValue' => '2.5'], 'DiscountValue'],
    'discount over 100%' => [['DiscountValue' => '101'], 'DiscountValue'],
    'unknown type' => [['type' => '3'], 'type'],
    'unknown unit' => [['DiscountType' => '9'], 'DiscountType'],
    'unknown status' => [['Status' => '2'], 'Status'],
]);

it('allows a price-up percentage over 100', function () {
    $this->post('/admin/customergroup', groupPayload(['type' => '1', 'DiscountValue' => '150']))->assertRedirect('/admin/customergroup');

    expect((int) CustomerGroup::sole()->DiscountValue)->toBe(150);
});

it('edits a group, keeping its own name allowed', function () {
    $id = groupRow();

    $this->get("/admin/customergroup/{$id}/edit")->assertOk()->assertSee('value="Contractors"', false);

    $this->put("/admin/customergroup/{$id}", groupPayload(['DiscountValue' => '12', 'DiscountType' => '1']))
        ->assertRedirect('/admin/customergroup');

    $group = CustomerGroup::find($id);
    expect((int) $group->DiscountValue)->toBe(12)->and((int) $group->DiscountType)->toBe(1);
});

it('toggles the status from the saved value, not the URL', function () {
    $id = groupRow(['Status' => 1]);

    $this->post("/admin/customergroup/{$id}/0/updatestatus")->assertRedirect('/admin/customergroup');
    expect((int) CustomerGroup::find($id)->Status)->toBe(0);

    $this->post("/admin/customergroup/{$id}/0/updatestatus");
    expect((int) CustomerGroup::find($id)->Status)->toBe(1);
});

it('deletes an unused group by marking it, and sets its product and brand prices In-Active', function () {
    $id = groupRow();
    $productPrice = Fixtures::insert('product_prices', ['GroupId' => $id, 'Status' => 1]);
    $brandPrice = Fixtures::insert('brand_prices', ['GroupId' => $id, 'Status' => 1]);
    $other = Fixtures::insert('product_prices', ['GroupId' => $id + 100, 'Status' => 1]);
    Log::spy();

    $this->post("/admin/customergroup/{$id}/destroy")->assertRedirect('/admin/customergroup')->assertSessionHas('success');

    expect((int) DB::table('groups')->where('Id', $id)->value('Status'))->toBe(CustomerGroup::DELETED)
        ->and((int) DB::table('product_prices')->where('Id', $productPrice)->value('Status'))->toBe(0)
        ->and((int) DB::table('brand_prices')->where('Id', $brandPrice)->value('Status'))->toBe(0)
        ->and((int) DB::table('product_prices')->where('Id', $other)->value('Status'))->toBe(1);

    Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => str_contains($message, 'Customer group deleted')
        && $context['group_id'] === $id && $context['product_prices_deactivated'] === [$productPrice] && $context['brand_prices_deactivated'] === [$brandPrice]);
});

it('hides a deleted group everywhere and frees its name', function () {
    $id = groupRow(['Status' => CustomerGroup::DELETED]);
    Fixtures::insert('product_prices', ['GroupId' => $id, 'Status' => 0, 'Prod' => 77, 'Price' => 12.34]);

    $this->get('/admin/customergroup')->assertOk()->assertDontSee('Contractors');
    $this->withoutExceptionHandling();
    expect(fn () => $this->get("/admin/customergroup/{$id}/edit"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $this->post("/admin/customergroup/{$id}/1/updatestatus"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $this->post("/admin/customergroup/{$id}/destroy"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    // Its price rows are left out of the product group price list
    $listed = \App\Models\ProductPrices::where('Prod', 77)->whereNotIn('GroupId', CustomerGroup::deletedIds())->count();
    expect($listed)->toBe(0);

    // The name can be used again
    $this->post('/admin/customergroup', groupPayload())->assertRedirect('/admin/customergroup')->assertSessionHasNoErrors();
    expect(CustomerGroup::notDeleted()->where('GroupTitle', 'Contractors')->count())->toBe(1);
});

it('refuses to delete a group that has customers, or the default group', function () {
    $id = groupRow();
    Fixtures::insert('customer_master', ['cust_type' => $id]);
    $default = groupRow(['Id' => CustomerGroup::DEFAULT_ID, 'GroupTitle' => 'General Members']);

    $this->post("/admin/customergroup/{$id}/destroy")->assertSessionHas('error', fn ($message) => str_contains($message, '1 customer(s)'));
    $this->post("/admin/customergroup/{$default}/destroy")->assertSessionHas('error');

    expect(CustomerGroup::notDeleted()->count())->toBe(2);
});

it('checks the add, edit, delete and status rights', function () {
    $id = groupRow();
    $this->actingAs(groupAdmin('15'), 'admin');

    $this->get('/admin/customergroup')->assertOk()->assertDontSee('/admin/customergroup/create', false);
    $this->get('/admin/customergroup/create')->assertForbidden();
    $this->post('/admin/customergroup', groupPayload(['GroupTitle' => 'New']))->assertForbidden();
    $this->get("/admin/customergroup/{$id}/edit")->assertForbidden();
    $this->put("/admin/customergroup/{$id}", groupPayload())->assertForbidden();
    $this->post("/admin/customergroup/{$id}/1/updatestatus")->assertForbidden();
    $this->post("/admin/customergroup/{$id}/destroy")->assertForbidden();

    expect(CustomerGroup::count())->toBe(1);
});

it('returns 404 for a group that does not exist', function () {
    // The site's 404 page needs settings rows the test DB lacks: check the exception instead
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/admin/customergroup/999999/edit'))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $this->put('/admin/customergroup/999999', groupPayload()))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});
