<?php

use App\Models\Admin;
use App\Models\Category;
use App\Models\CategoryShippingCharge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Category Shipping Charges (module 29): category groups with a fixed app delivery charge.

const CSC_URL = '/admin/category/shipping-charges';

function cscCat(array $attrs = []): Category
{
    return Category::find(Fixtures::insert('types', $attrs + [
        'EnName' => 'Cat ' . uniqid(), 'UniqueKey' => 'cat-' . uniqid(), 'ParentLevel' => 0, 'TypeStatus' => 1, 'DisplayOrder' => 1, 'offerCategory' => 0,
    ]));
}

function cscGroup(array $attrs = []): CategoryShippingCharge
{
    return CategoryShippingCharge::find(Fixtures::insert('category_shipping_charges', $attrs + ['name' => 'Group ' . uniqid(), 'category_ids' => '', 'amount' => 10, 'status' => 1]));
}

beforeEach(function () {
    $this->top = cscCat(['EnName' => 'Tools']);
    $this->sub = cscCat(['EnName' => 'Hand Tools', 'ParentLevel' => $this->top->TypeId]);
    $this->hammers = cscCat(['EnName' => 'Hammers', 'ParentLevel' => $this->sub->TypeId]);
    $this->saws = cscCat(['EnName' => 'Saws', 'ParentLevel' => $this->sub->TypeId]);
    $this->ladders = cscCat(['EnName' => 'Ladders', 'ParentLevel' => $this->top->TypeId]);
    $this->old = cscCat(['EnName' => 'Old Stuff', 'ParentLevel' => $this->top->TypeId, 'TypeStatus' => 0]);

    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists active groups with S.NO, category paths and search', function () {
    cscGroup(['name' => 'Heavy', 'category_ids' => $this->ladders->TypeId . ',' . $this->old->TypeId, 'amount' => 30]);
    cscGroup(['name' => 'Light', 'category_ids' => (string) $this->hammers->TypeId, 'amount' => 5]);
    cscGroup(['name' => 'Replaced', 'status' => 0]);
    cscGroup(['name' => 'Removed', 'status' => 2]);

    $this->get(CSC_URL)->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['Heavy', 'Tools &gt; Ladders', 'Tools &gt; Old Stuff', 'inactive', 'S$ 30.00', 'Light', 'Tools &gt; Hand Tools &gt; Hammers'], false)
        ->assertDontSee('Replaced')->assertDontSee('Removed');

    $this->get(CSC_URL . '?search=hammer')->assertSee('Light')->assertDontSee('Heavy');
    $this->get(CSC_URL . '?search=heav')->assertSee('Heavy')->assertDontSee('Light');
});

it('offers active leaf sub-categories not in another group, in a fixed number of queries', function () {
    cscGroup(['name' => 'Light', 'category_ids' => (string) $this->saws->TypeId]);

    DB::enableQueryLog();
    $response = $this->get(CSC_URL . '/create')->assertOk();
    $queries = count(DB::getQueryLog());

    $response->assertSee('>Hand Tools &gt; Hammers<', false)->assertSee('>Ladders<', false)
        ->assertDontSee('>Hand Tools<', false)   // has sub-categories
        ->assertDontSee('Old Stuff')             // inactive
        ->assertDontSee('Saws');                 // in another group

    // more categories, same number of queries
    foreach (range(1, 5) as $i) {
        cscCat(['ParentLevel' => $this->sub->TypeId]);
    }
    DB::flushQueryLog();
    $this->get(CSC_URL . '/create')->assertOk();
    expect(count(DB::getQueryLog()))->toBe($queries);
});

it('creates a group and logs it', function () {
    Log::spy();

    $this->post(CSC_URL . '/save', ['gname' => ' Heavy ', 'amount' => '20.5', 'categories' => [$this->hammers->TypeId, $this->ladders->TypeId]])
        ->assertRedirect(CSC_URL)->assertSessionHasNoErrors();

    $group = CategoryShippingCharge::where('name', 'Heavy')->firstOrFail();
    expect($group)->category_ids->toBe($this->hammers->TypeId . ',' . $this->ladders->TypeId)->amount->toBe('20.50')->status->toBe(1);
    Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Category shipping charge created');
});

it('validates the group', function (array $payload, string $error) {
    cscGroup(['name' => 'Light', 'category_ids' => (string) $this->saws->TypeId]);
    $ids = ['hammers' => $this->hammers->TypeId, 'saws' => $this->saws->TypeId, 'top' => $this->top->TypeId, 'sub' => $this->sub->TypeId, 'old' => $this->old->TypeId];
    if (isset($payload['categories'])) {
        $payload['categories'] = array_map(fn ($key) => $ids[$key], $payload['categories']);
    }

    $this->post(CSC_URL . '/save', $payload + ['gname' => 'New', 'amount' => '5', 'categories' => [$this->hammers->TypeId]])
        ->assertSessionHasErrors($error);
})->with([
    'name required' => [['gname' => ' '], 'gname'],
    'same name, spaces ignored' => [['gname' => 'L ight'], 'gname'],
    'amount required' => [['amount' => ''], 'amount'],
    'negative amount' => [['amount' => '-1'], 'amount'],
    'no categories' => [['categories' => []], 'categories'],
    'in another group' => [['categories' => ['saws']], 'categories'],
    'top level' => [['categories' => ['top']], 'categories'],
    'has sub-categories' => [['categories' => ['sub']], 'categories'],
    'inactive' => [['categories' => ['old']], 'categories'],
]);

it('names the group a category is already in', function () {
    cscGroup(['name' => 'Light', 'category_ids' => (string) $this->saws->TypeId]);

    $this->post(CSC_URL . '/save', ['gname' => 'New', 'amount' => '5', 'categories' => [$this->saws->TypeId]])
        ->assertSessionHasErrors(['categories' => 'Some categories are already in another group: Light.']);
});

it('keeps the old row on edit and saves a new one', function () {
    $group = cscGroup(['name' => 'Heavy', 'category_ids' => (string) $this->hammers->TypeId, 'amount' => 20]);

    $this->get(CSC_URL . '/edit/' . $group->id)->assertOk()->assertSee('value="Heavy"', false)
        ->assertSee('<option value="' . $this->hammers->TypeId . '" selected', false);

    $this->post(CSC_URL . '/update', ['group_id' => $group->id, 'gname' => 'Heavy', 'amount' => '25', 'categories' => [$this->hammers->TypeId, $this->ladders->TypeId]])
        ->assertRedirect(CSC_URL)->assertSessionHasNoErrors();

    expect($group->fresh()->status)->toBe(0);
    $new = CategoryShippingCharge::active()->where('name', 'Heavy')->firstOrFail();
    expect($new)->amount->toBe('25.00')->category_ids->toBe($this->hammers->TypeId . ',' . $this->ladders->TypeId);
});

it('shows a category that no longer qualifies on edit, and refuses to keep it', function () {
    $group = cscGroup(['name' => 'Heavy', 'category_ids' => $this->hammers->TypeId . ',' . $this->old->TypeId]);

    $this->get(CSC_URL . '/edit/' . $group->id)->assertSee('Old Stuff (no longer offered: remove it)');

    $this->post(CSC_URL . '/update', ['group_id' => $group->id, 'gname' => 'Heavy', 'amount' => '10', 'categories' => [$this->hammers->TypeId, $this->old->TypeId]])
        ->assertSessionHasErrors('categories');
    $this->post(CSC_URL . '/update', ['group_id' => $group->id, 'gname' => 'Heavy', 'amount' => '10', 'categories' => [$this->hammers->TypeId]])
        ->assertSessionHasNoErrors();
});

it('deletes by setting status 2', function () {
    $group = cscGroup();

    $this->post(CSC_URL . '/delete/' . $group->id)->assertRedirect(CSC_URL)->assertSessionHas('success');

    expect($group->fresh()->status)->toBe(2);
});

it('gives 404 for a replaced or deleted group', function (int $status) {
    $group = cscGroup(['status' => $status]);
    $this->withoutExceptionHandling();
    $this->get(CSC_URL . '/edit/' . $group->id);
})->with([0, 2])->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('checks the Add / Edit / Delete rights of module 29', function () {
    $group = cscGroup();
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '29']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');

    $this->get(CSC_URL)->assertOk()->assertDontSee('shipping-charges/create', false)->assertDontSee('shipping-charges/edit', false)->assertDontSee('onclick="chkdelete(', false);
    $this->get(CSC_URL . '/create')->assertForbidden();
    $this->post(CSC_URL . '/save', ['gname' => 'X', 'amount' => '1', 'categories' => [$this->hammers->TypeId]])->assertForbidden();
    $this->get(CSC_URL . '/edit/' . $group->id)->assertForbidden();
    $this->post(CSC_URL . '/update', ['group_id' => $group->id])->assertForbidden();
    $this->post(CSC_URL . '/delete/' . $group->id)->assertForbidden();
});

it('finds the app checkout groups in a fixed number of queries, as the old per-product lookup did', function () {
    $heavy = cscGroup(['name' => 'Heavy', 'category_ids' => $this->ladders->TypeId . ',' . $this->saws->TypeId, 'amount' => 30]);
    $light = cscGroup(['name' => 'Light', 'category_ids' => (string) $this->hammers->TypeId, 'amount' => 5]);
    cscGroup(['name' => 'Old', 'category_ids' => (string) $this->hammers->TypeId, 'status' => 0]);

    $ladder = Fixtures::insert('products', ['Types' => $this->ladders->TypeId]);
    $saw = Fixtures::insert('products', ['Types' => $this->saws->TypeId]);
    $hammer = Fixtures::insert('products', ['Types' => $this->hammers->TypeId]);
    $plain = Fixtures::insert('products', ['Types' => $this->sub->TypeId]);
    $orphan = Fixtures::insert('products', ['Types' => 999999]);

    expect(CategoryShippingCharge::groupIdsForProducts([$ladder, $saw, $plain, $orphan]))->toBe([$heavy->id])
        ->and(CategoryShippingCharge::groupIdsForProducts([$hammer, $ladder, $hammer]))->toEqualCanonicalizing([$heavy->id, $light->id])
        ->and(CategoryShippingCharge::groupIdsForProducts([$plain]))->toBe([])
        ->and(CategoryShippingCharge::groupIdsForProducts([]))->toBe([]);

    DB::enableQueryLog();
    CategoryShippingCharge::groupIdsForProducts([$ladder, $saw, $hammer, $plain]);
    expect(count(DB::getQueryLog()))->toBe(3);
});
