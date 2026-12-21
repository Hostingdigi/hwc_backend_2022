<?php

use App\Models\Admin;
use App\Models\Category;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Category (module 18). Category Shipping Charges: CategoryShippingChargeAdminTest.

const CAT_URL = '/admin/category';

function catRow(array $attrs = []): Category
{
    return Category::find(Fixtures::insert('types', $attrs + [
        'EnName' => 'Cat ' . uniqid(), 'UniqueKey' => 'cat-' . uniqid(), 'ParentLevel' => 0, 'TypeStatus' => 1, 'DisplayOrder' => 1, 'offerCategory' => 0,
    ]));
}

function catPayload(array $overrides = []): array
{
    return $overrides + ['EnName' => 'Power Tools', 'UniqueKey' => 'power-tools', 'ParentLevel' => '0', 'Details' => '<p>Drills</p>', 'offerCategory' => '0', 'TypeStatus' => '1', 'DisplayOrder' => ''];
}

beforeEach(function () {
    $this->top = catRow(['EnName' => 'Tools', 'UniqueKey' => 'tools', 'DisplayOrder' => 4]);
    $this->sub = catRow(['EnName' => 'Hand Tools', 'UniqueKey' => 'hand-tools', 'ParentLevel' => $this->top->TypeId]);
    $this->leaf = catRow(['EnName' => 'Hammers', 'UniqueKey' => 'hammers', 'ParentLevel' => $this->sub->TypeId]);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists categories in tree order with S.NO, counts, filters and no per-row queries', function () {
    Fixtures::insert('products', ['Types' => $this->leaf->TypeId, 'ProdStatus' => 1]);
    Fixtures::insert('products', ['Types' => $this->leaf->TypeId, 'ProdStatus' => 0]);
    catRow(['EnName' => 'Gone', 'TypeStatus' => 2]);

    \Illuminate\Support\Facades\DB::enableQueryLog();
    $this->get(CAT_URL)->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['Tools', 'Hand Tools', 'Hammers', '1 / 2'])
        ->assertSee('Tools &gt; Hand Tools', false)->assertDontSee('Gone');
    expect(count(\Illuminate\Support\Facades\DB::getQueryLog()))->toBeLessThan(25);

    $this->get(CAT_URL . '?Types=' . $this->sub->TypeId)->assertSee('Hammers')->assertDontSee('>Tools</strong>', false);
    $this->get(CAT_URL . '?EnName=hamm')->assertSee('Hammers')->assertDontSee('<strong>Hand Tools</strong>', false);
    $this->get(CAT_URL . '?EnName=hammer&Nametype=1')->assertDontSee('>Hammers</strong>', false);
    $this->get(CAT_URL . '?TypeStatus=0')->assertDontSee('Hammers');
});

it('creates a category placed last among its level, with an image', function () {
    $this->post(CAT_URL, catPayload(['Image' => UploadedFile::fake()->image('drill.jpg')]))
        ->assertRedirect(CAT_URL)->assertSessionHasNoErrors();

    $category = Category::where('UniqueKey', 'power-tools')->firstOrFail();
    expect((int) $category->DisplayOrder)->toBe(5)
        ->and($category->Image)->not->toBe('')
        ->and($category->MobileImage)->toBe('')
        ->and($category->meta_title)->toBe('');
    @unlink(public_path('uploads/category/' . $category->Image));
});

it('refuses invalid input', function (array $overrides, string $field) {
    // Datasets cannot see the ids made in beforeEach: placeholders are swapped here
    $overrides = array_map(fn ($v) => match ($v) {
        'LEAF' => (string) $this->leaf->TypeId,
        'PDF' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        default => $v,
    }, $overrides);

    $this->post(CAT_URL, catPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no name' => [['EnName' => ' '], 'EnName'],
    'no URL' => [['UniqueKey' => ''], 'UniqueKey'],
    'URL taken (any case)' => [['UniqueKey' => 'TOOLS'], 'UniqueKey'],
    'URL with a space' => [['UniqueKey' => 'power tools'], 'UniqueKey'],
    'URL with a quote' => [['UniqueKey' => "x'or'1"], 'UniqueKey'],
    'parent 3 levels deep' => [['ParentLevel' => 'LEAF'], 'ParentLevel'],
    'unknown parent' => [['ParentLevel' => '999999'], 'ParentLevel'],
    'not an image' => [['Image' => 'PDF'], 'Image'],
    'bad status' => [['TypeStatus' => '2'], 'TypeStatus'],
]);

it('keeps old URL keys with spaces when they do not change', function () {
    $old = catRow(['EnName' => 'Material Handling', 'UniqueKey' => 'Material Handling']);

    $this->put(CAT_URL . '/' . $old->TypeId, catPayload(['EnName' => 'Material Handling', 'UniqueKey' => 'Material Handling']))
        ->assertSessionHasNoErrors();
});

it('moves a category to another parent (never saved before) and warns about a changed URL', function () {
    $other = catRow(['EnName' => 'Garden', 'UniqueKey' => 'garden']);

    $this->put(CAT_URL . '/' . $this->leaf->TypeId, catPayload(['EnName' => 'Hammers', 'UniqueKey' => 'hammers-new', 'ParentLevel' => (string) $other->TypeId]))
        ->assertSessionHasNoErrors()->assertSessionHas('warning');

    $leaf = $this->leaf->fresh();
    expect((int) $leaf->ParentLevel)->toBe($other->TypeId)->and($leaf->UniqueKey)->toBe('hammers-new');
});

it('will not put a category under itself or below 3 levels', function () {
    // Tools has 2 levels under it: it can only stay at the top
    $this->put(CAT_URL . '/' . $this->top->TypeId, catPayload(['EnName' => 'Tools', 'UniqueKey' => 'tools', 'ParentLevel' => (string) $this->leaf->TypeId]))
        ->assertSessionHasErrors('ParentLevel');
    $other = catRow();
    $this->put(CAT_URL . '/' . $this->top->TypeId, catPayload(['EnName' => 'Tools', 'UniqueKey' => 'tools', 'ParentLevel' => (string) $other->TypeId]))
        ->assertSessionHasErrors('ParentLevel');

    $this->get(CAT_URL . '/' . $this->sub->TypeId . '/edit')->assertOk()
        ->assertSee('value="' . $this->leaf->TypeId . '"  disabled', false);
});

it('deletes only an empty category, by setting status 2', function () {
    $this->post(CAT_URL . '/' . $this->sub->TypeId . '/destroy')->assertSessionHas('error');

    Fixtures::insert('products', ['Types' => $this->leaf->TypeId, 'ProdStatus' => 0]);
    $this->post(CAT_URL . '/' . $this->leaf->TypeId . '/destroy')->assertSessionHas('error');

    $empty = catRow(['ParentLevel' => $this->top->TypeId]);
    $this->post(CAT_URL . '/' . $empty->TypeId . '/destroy')->assertSessionHas('success');
    expect((int) $empty->fresh()->TypeStatus)->toBe(2);
});

it('runs the bulk actions', function () {
    $a = catRow(['DisplayOrder' => 1]);
    $b = catRow(['DisplayOrder' => 2]);

    $this->post(CAT_URL . '/bulkupdate', ['bulk_action' => 'update_disporder', 'typeids' => [$a->TypeId, $b->TypeId], 'DisplayOrder' . $a->TypeId => '7', 'DisplayOrder' . $b->TypeId => '2'])
        ->assertSessionHas('success', 'Display order updated for 1 category(ies).');
    expect((int) $a->fresh()->DisplayOrder)->toBe(7);

    $this->post(CAT_URL . '/bulkupdate', ['bulk_action' => 'update_disporder', 'typeids' => [$a->TypeId], 'DisplayOrder' . $a->TypeId => 'x'])->assertSessionHas('error');

    $this->post(CAT_URL . '/bulkupdate', ['bulk_action' => 'status_inactive', 'typeids' => [$a->TypeId, $b->TypeId]]);
    expect((int) $b->fresh()->TypeStatus)->toBe(0);

    $this->post(CAT_URL . '/bulkupdate', ['bulk_action' => 'delete', 'typeids' => [$a->TypeId, $this->top->TypeId]])
        ->assertSessionHas('success', '1 category(ies) deleted.')->assertSessionHas('error');
    expect((int) $a->fresh()->TypeStatus)->toBe(2)->and((int) $this->top->fresh()->TypeStatus)->toBe(1);
});

it('flips the stored status, whatever the link says', function () {
    $this->post(CAT_URL . '/' . $this->leaf->TypeId . '/0/updatestatus');
    expect((int) $this->leaf->fresh()->TypeStatus)->toBe(0);
});

it('checks the Add / Edit / Delete / Status / Bulk Action rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '18']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');

    $this->get(CAT_URL)->assertOk()->assertDontSee('/edit"', false);
    $this->get(CAT_URL . '/create')->assertForbidden();
    $this->put(CAT_URL . '/' . $this->leaf->TypeId, catPayload())->assertForbidden();
    $this->post(CAT_URL . '/' . $this->leaf->TypeId . '/destroy')->assertForbidden();
    $this->post(CAT_URL . '/' . $this->leaf->TypeId . '/1/updatestatus')->assertForbidden();
    $this->post(CAT_URL . '/bulkupdate', ['bulk_action' => 'delete', 'typeids' => [$this->leaf->TypeId]])->assertForbidden();
});

it('gives 404 for a deleted category', function () {
    $gone = catRow(['TypeStatus' => 2]);
    $this->withoutExceptionHandling();
    $this->get(CAT_URL . '/' . $gone->TypeId . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('looks up storefront categories with the key bound, not built into the SQL', function () {
    \Illuminate\Support\Facades\DB::enableQueryLog();
    $this->get("/category/x'or'1'='1");

    $sql = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->first(fn ($q) => str_contains($q, 'LOWER(UniqueKey)'));
    expect($sql)->not->toBeNull()->and($sql)->not->toContain("or'1");
    expect(Category::findActiveByKey('HAMMERS')?->TypeId)->toBe($this->leaf->TypeId);
});
