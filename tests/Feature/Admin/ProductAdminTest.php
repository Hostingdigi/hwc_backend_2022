<?php

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductGallery;
use App\Models\ProductOptions;
use App\Models\ProductPrices;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Products (module 20): list, add / edit, stock, pictures, options and group prices.

const PRD_URL = '/admin/products';

function prdRow(array $attrs = []): Product
{
    $key = 'product-' . uniqid();

    return Product::find(Fixtures::insert('products', $attrs + [
        'EnName' => 'Product ' . uniqid(), 'UniqueKey' => $key, 'ProdCode' => 'CODE-' . uniqid(), 'Types' => 11, 'Brand' => 7,
        'Price' => 10, 'StandardPrice' => 8, 'Quantity' => 5, 'cust_qty_per_day' => 0, 'ShippingBox' => 'S', 'Weight' => 1,
        'ProdStatus' => 1, 'IsPromotion' => 0, 'IsNewarrival' => 0, 'DisplayOrder' => 1, 'selfCollection' => 1, 'localShipping' => 1,
    ]));
}

function prdPayload(array $overrides = []): array
{
    return $overrides + [
        'EnName' => 'Bosch Drill GSB 550 / 13mm', 'UniqueKey' => '', 'ProdCode' => 'GSB-550', 'barcode' => '1234567890123',
        'Types' => '11', 'Brand' => '7', 'Price' => '109.00', 'StandardPrice' => '80', 'Vendor' => 'Bosch SG', 'Supplier' => '',
        'gebiz_item' => '0', 'Color' => 'Blue', 'Size' => '', 'Specs' => '<p>550W</p>', 'Dimension' => '', 'MOQ' => '', 'unspsc' => '',
        'Quantity' => '12', 'cust_qty_per_day' => '0', 'enquiryProduct' => '0', 'enquiryNotes' => '', 'warningMessage' => '',
        'ShippingBox' => 'M', 'Weight' => '1.8', 'ProdTags' => 'drill', 'Video' => '', 'IsFeatured' => '0', 'IsPromotion' => '1',
        'IsNewarrival' => '0', 'selfCollection' => '1', 'localShipping' => '1', 'IsOverseasShippingTrue' => '0', 'onlineExclusive' => '0',
        'onlineExclusiveNotes' => '', 'EnShortDesc' => 'Drill', 'EnInfo' => '<p>Details</p>', 'MetaTitle' => '', 'MetaKey' => '',
        'MetaDesc' => '', 'DisplayOrder' => '', 'ProdStatus' => '1',
    ];
}

function prdLogin(string $rights, ?int $roleId = null): void
{
    $role = $roleId ?? Fixtures::insert('role_rights', ['role_name' => 'Role ' . uniqid(), 'rights' => $rights]);
    if ($roleId) {
        Fixtures::insert('role_rights', ['id' => $roleId, 'role_name' => 'Product Manager', 'rights' => $rights]);
    }
    test()->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'R', 'username' => 'r-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');
}

beforeEach(function () {
    Fixtures::insert('types', ['TypeId' => 10, 'EnName' => 'Tools', 'UniqueKey' => 'tools', 'ParentLevel' => 0, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 11, 'EnName' => 'Power Tools', 'UniqueKey' => 'power-tools', 'ParentLevel' => 10, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 20, 'EnName' => 'Paint', 'UniqueKey' => 'paint', 'ParentLevel' => 0, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 30, 'EnName' => 'Old', 'UniqueKey' => 'old', 'ParentLevel' => 0, 'TypeStatus' => 2]);
    Fixtures::insert('brands', ['BrandId' => 7, 'EnName' => 'Bosch', 'UniqueKey' => 'bosch', 'BrandStatus' => 1]);
    Fixtures::insert('brands', ['BrandId' => 8, 'EnName' => 'Nippon', 'UniqueKey' => 'nippon', 'BrandStatus' => 1]);
    foreach ([1 => 'General Members', 4 => 'Trade'] as $id => $title) {
        Fixtures::insert('groups', ['Id' => $id, 'GroupTitle' => $title, 'Status' => 1, 'type' => 1]);
    }

    $this->drill = prdRow(['EnName' => 'Bosch Drill', 'UniqueKey' => 'bosch-drill', 'ProdCode' => 'DR-1', 'barcode' => '4001', 'IsPromotion' => 1]);
    $this->paint = prdRow(['EnName' => 'Nippon Paint 5L', 'UniqueKey' => 'nippon-paint', 'ProdCode' => 'NP-5', 'Types' => 20, 'Brand' => 8, 'Quantity' => 0]);

    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists products with S.NO, category path and brand in a fixed number of queries, without deleted ones', function () {
    prdRow(['EnName' => 'Gone Hammer', 'ProdStatus' => 2]);

    DB::enableQueryLog();
    $response = $this->get(PRD_URL)->assertOk();
    $queries = count(DB::getQueryLog());

    $response->assertSee('S.NO')->assertSeeInOrder(['Nippon Paint 5L', 'Paint', 'Nippon', 'Bosch Drill', 'Tools &gt; Power Tools', 'Bosch'], false)
        ->assertDontSee('Gone Hammer');

    foreach (range(1, 5) as $i) {
        prdRow(['Types' => 20, 'Brand' => 8]);
    }
    DB::flushQueryLog();
    $this->get(PRD_URL)->assertOk();
    expect(count(DB::getQueryLog()))->toBe($queries);
});

it('filters by name, code, barcode (product or option), category with sub-categories, stock and promo', function () {
    Fixtures::insert('product_options', ['Prod' => $this->paint->Id, 'Title' => 'White', 'barcode' => 'OPT-777', 'Price' => 0, 'Status' => 1]);

    $this->get(PRD_URL . '?EnName=drill')->assertSee('Bosch Drill')->assertDontSee('Nippon Paint 5L');
    $this->get(PRD_URL . '?EnName=Bosch&Nametype=1')->assertDontSee('Bosch Drill');
    // The code is in ProdCode (the old filter looked at the empty Code column)
    $this->get(PRD_URL . '?EnName=&productcode=NP-5')->assertSee('Nippon Paint 5L')->assertDontSee('Bosch Drill');
    $this->get(PRD_URL . '?productcode=&barcode=OPT-777')->assertSee('Nippon Paint 5L')->assertDontSee('Bosch Drill');
    $this->get(PRD_URL . '?barcode=4001')->assertSee('Bosch Drill')->assertDontSee('Nippon Paint 5L');
    $this->get(PRD_URL . '?barcode=&Types=10')->assertSee('Bosch Drill')->assertDontSee('Nippon Paint 5L');
    $this->get(PRD_URL . '?Types=&Qty=0&Qtytype=1')->assertSee('Nippon Paint 5L')->assertDontSee('Bosch Drill');
    $this->get(PRD_URL . '?Qty=&IsPromotion=1')->assertSee('Bosch Drill')->assertDontSee('Nippon Paint 5L');
});

it('remembers the filters until they are cleared', function () {
    $this->get(PRD_URL . '?EnName=drill')->assertDontSee('Nippon Paint 5L');
    $this->get(PRD_URL)->assertSee('Bosch Drill')->assertDontSee('Nippon Paint 5L');

    $this->get('/admin/clearproductsearch')->assertRedirect(PRD_URL);
    $this->get(PRD_URL)->assertSee('Nippon Paint 5L');
});

it('binds the filters instead of putting them in the SQL', function () {
    DB::enableQueryLog();
    $this->get(PRD_URL . '?status=' . urlencode('1 OR 1=1') . '&Types=' . urlencode('5) OR (1=1') . '&EnName=' . urlencode("x' OR '1'='1"))->assertOk();
    $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");

    expect($sql)->not->toContain('OR 1=1')->not->toContain('(1=1')->not->toContain("'1'='1");
});

it('adds a product, making the page URL from the name and saving every field', function () {
    Storage::fake('uploads');
    Log::spy();

    $this->get(PRD_URL . '/create')->assertOk()->assertSee('Add New Product')->assertSee('— Power Tools', false)->assertDontSee('>Old<', false);
    $this->post(PRD_URL, prdPayload(['Image' => UploadedFile::fake()->image('drill.png')]))->assertRedirect(PRD_URL)->assertSessionHasNoErrors();

    $product = Product::where('ProdCode', 'GSB-550')->first();
    expect($product)->not->toBeNull()
        ->and($product->UniqueKey)->toBe('bosch-drill-gsb-550-13mm')
        ->and((int) $product->Types)->toBe(11)
        ->and((float) $product->Price)->toBe(109.0)
        ->and((int) $product->IsPromotion)->toBe(1)
        ->and((int) $product->IsNewarrival)->toBe(0)
        ->and((int) $product->selfCollection)->toBe(1)
        ->and($product->ShippingBox)->toBe('M')
        ->and((int) $product->DisplayOrder)->toBeGreaterThan(0)
        ->and($product->Tds)->toBe('');
    Storage::disk('uploads')->assertExists('product/' . $product->Image);
    Log::shouldHaveReceived('info')->withArgs(fn ($m, $c) => $m === 'Product created' && $c['id'] === $product->Id);
});

it('refuses a product with wrong values', function (array $payload, string $field) {
    $this->post(PRD_URL, prdPayload($payload))->assertSessionHasErrors($field);
    expect(Product::where('ProdCode', 'GSB-550')->exists())->toBeFalse();
})->with([
    'no name' => [['EnName' => ' '], 'EnName'],
    'no code' => [['ProdCode' => ''], 'ProdCode'],
    'deleted category' => [['Types' => '30'], 'Types'],
    'unknown brand' => [['Brand' => '999'], 'Brand'],
    'URL with spaces' => [['UniqueKey' => 'bosch drill'], 'UniqueKey'],
    'URL of another product' => [['UniqueKey' => 'BOSCH-DRILL'], 'UniqueKey'],
    'negative price' => [['Price' => '-1'], 'Price'],
    'text quantity' => [['Quantity' => 'ten'], 'Quantity'],
    'unknown box' => [['ShippingBox' => 'HUGE'], 'ShippingBox'],
    'image not a picture' => [['Image' => UploadedFile::fake()->create('x.exe', 10)], 'Image'],
]);

it('edits a product: unticked boxes save 0 and the old URL, category and box may stay as they are', function () {
    Log::spy();
    $old = prdRow(['UniqueKey' => 'Old Key With Spaces', 'Types' => 30, 'ShippingBox' => '15', 'IsPromotion' => 1]);

    $this->get(PRD_URL . '/' . $old->Id . '/edit')->assertOk()->assertSee('Update Product')
        ->assertSee('Category #30: deleted')->assertSee('15 (not a box size)');

    $this->put(PRD_URL . '/' . $old->Id, prdPayload(['UniqueKey' => 'Old Key With Spaces', 'Types' => '30', 'ShippingBox' => '15', 'IsPromotion' => '0', 'EnName' => 'Renamed']))
        ->assertRedirect(PRD_URL)->assertSessionHasNoErrors();

    $old->refresh();
    expect($old->EnName)->toBe('Renamed')->and($old->UniqueKey)->toBe('Old Key With Spaces')
        ->and((int) $old->IsPromotion)->toBe(0)->and($old->ShippingBox)->toBe('15');
    Log::shouldHaveReceived('info')->withArgs(fn ($m, $c) => $m === 'Product updated' && in_array('EnName', $c['changed'], true) && !in_array('UniqueKey', $c['changed'], true));

    // A changed URL must be valid
    $this->put(PRD_URL . '/' . $old->Id, prdPayload(['UniqueKey' => 'New Key', 'Types' => '30']))->assertSessionHasErrors('UniqueKey');
});

it('lets the Product Manager role change only barcodes', function () {
    prdLogin('20,20_Edit,20_Product Options', 5);
    $option = ProductOptions::find(Fixtures::insert('product_options', ['Prod' => $this->drill->Id, 'Title' => 'Kit', 'barcode' => 'A', 'Price' => 5, 'Status' => 1]));

    $this->get(PRD_URL . '/' . $this->drill->Id . '/edit')->assertOk()->assertDontSee('name="Price"', false)->assertSee('name="barcode"', false);
    $this->put(PRD_URL . '/' . $this->drill->Id, prdPayload(['barcode' => '999', 'Price' => '1']))->assertRedirect(PRD_URL);

    $this->drill->refresh();
    expect($this->drill->barcode)->toBe('999')->and((float) $this->drill->Price)->toBe(10.0)->and($this->drill->EnName)->toBe('Bosch Drill');

    $this->post(PRD_URL . '/updateoptions', ['id' => $this->drill->Id, 'editid' => $option->Id, 'barcode' => 'B', 'Price' => '0', 'Title' => 'X'])->assertRedirect();
    expect($option->fresh()->barcode)->toBe('B')->and($option->fresh()->Title)->toBe('Kit');

    $this->post(PRD_URL . '/addoptions', ['id' => $this->drill->Id, 'Title' => 'New', 'Price' => '1', 'Status' => 1])->assertForbidden();
});

it('deletes a product by setting status 2: hidden from the list, the shop and the edit page', function () {
    Log::spy();

    $this->post(PRD_URL . '/' . $this->drill->Id . '/destroy')->assertRedirect(PRD_URL);

    expect((int) $this->drill->fresh()->ProdStatus)->toBe(Product::DELETED);
    Log::shouldHaveReceived('info')->withArgs(fn ($m, $c) => $m === 'Product deleted' && $c['id'] === $this->drill->Id);
    $this->get(PRD_URL)->assertDontSee('Bosch Drill');

    $this->withoutExceptionHandling();
    $this->get(PRD_URL . '/' . $this->drill->Id . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('flips the status with a POST and no longer by a GET link', function () {
    $this->post(PRD_URL . '/' . $this->drill->Id . '/1/updatestatus')->assertRedirect(PRD_URL);
    expect((int) $this->drill->fresh()->ProdStatus)->toBe(0);

    $this->post(PRD_URL . '/' . $this->drill->Id . '/1/updatestatus');
    expect((int) $this->drill->fresh()->ProdStatus)->toBe(1);

    $this->get(PRD_URL . '/' . $this->drill->Id . '/1/updatestatus')->assertStatus(405);
});

it('runs the bulk actions and checks every row value before saving any', function () {
    $ids = [$this->drill->Id, $this->paint->Id];

    $this->post(PRD_URL . '/bulkupdate', ['bulk_action' => 'assign_new', 'productids' => $ids])->assertSessionHas('success');
    expect(Product::whereIn('Id', $ids)->where('IsNewarrival', 1)->count())->toBe(2);

    $this->post(PRD_URL . '/bulkupdate', ['bulk_action' => 'update_price', 'productids' => $ids, 'Price' . $ids[0] => '12.5', 'Price' . $ids[1] => 'abc'])
        ->assertSessionHas('error');
    expect((float) $this->drill->fresh()->Price)->toBe(10.0);

    $this->post(PRD_URL . '/bulkupdate', ['bulk_action' => 'update_boxsize', 'productids' => $ids, 'ShippingBox' . $ids[0] => 'xl', 'ShippingBox' . $ids[1] => 'S']);
    expect($this->drill->fresh()->ShippingBox)->toBe('XL');

    $this->post(PRD_URL . '/bulkupdate', ['bulk_action' => 'delete', 'productids' => [$ids[1]]]);
    expect((int) $this->paint->fresh()->ProdStatus)->toBe(2);
});

it('adds or takes off stock in the database and never below zero', function () {
    $this->get(PRD_URL . '/' . $this->drill->Id . '/quantity')->assertOk()->assertSee('Quantity in stock');

    $this->post(PRD_URL . '/updatequantity', ['id' => $this->drill->Id, 'Quantity' => '7', 'remaining_qty' => '1000'])->assertRedirect(PRD_URL);
    expect((int) $this->drill->fresh()->Quantity)->toBe(12);

    $this->post(PRD_URL . '/updatequantity', ['id' => $this->drill->Id, 'Quantity' => '-2']);
    expect((int) $this->drill->fresh()->Quantity)->toBe(10);

    $this->post(PRD_URL . '/updatequantity', ['id' => $this->drill->Id, 'Quantity' => '-11'])->assertSessionHasErrors('Quantity');
    $this->post(PRD_URL . '/updatequantity', ['id' => $this->drill->Id, 'Quantity' => 'x'])->assertSessionHasErrors('Quantity');
    expect((int) $this->drill->fresh()->Quantity)->toBe(10);
});

it('adds, switches off and deletes product pictures', function () {
    Storage::fake('uploads');
    $url = PRD_URL . '/' . $this->drill->Id . '/gallery';

    $this->post(PRD_URL . '/addgallery', ['id' => $this->drill->Id, 'Title' => 'Side'])->assertSessionHasErrors('Image');
    $this->post(PRD_URL . '/addgallery', ['id' => $this->drill->Id, 'Title' => 'Side', 'Image' => UploadedFile::fake()->image('side.jpg')])->assertRedirect($url);

    $gallery = ProductGallery::where('ProdId', $this->drill->Id)->first();
    expect((int) $gallery->Status)->toBe(1)->and((int) $gallery->DisplayOrder)->toBe(1);
    $this->get($url)->assertOk()->assertSee('Side');

    $this->post(PRD_URL . '/' . $gallery->Id . '/1/updategallerystatus')->assertRedirect($url);
    expect((int) $gallery->fresh()->Status)->toBe(0);

    $this->post(PRD_URL . '/' . $gallery->Id . '/destroygallery')->assertRedirect($url);
    expect((int) $gallery->fresh()->Status)->toBe(2);
    $this->get($url)->assertDontSee('Side');
});

it('manages options: unique titles, status, delete (gone everywhere) and bulk price', function () {
    $url = PRD_URL . '/' . $this->drill->Id . '/productoptions';
    $option = ['id' => $this->drill->Id, 'Title' => 'Kit', 'barcode' => '', 'Price' => '20', 'Quantity' => '3', 'cust_qty_per_day' => '0', 'ShippingBox' => 'S', 'Weight' => '1', 'Status' => '1'];

    $this->post(PRD_URL . '/addoptions', $option)->assertRedirect($url);
    $this->post(PRD_URL . '/addoptions', $option)->assertSessionHasErrors('Title');
    $kit = ProductOptions::where('Prod', $this->drill->Id)->where('Title', 'Kit')->first();

    $this->get(PRD_URL . '/options/' . $kit->Id . '/' . $this->drill->Id . '/editoptions')->assertOk()->assertSee('Edit Option');
    $this->post(PRD_URL . '/updateoptions', ['editid' => $kit->Id, 'Price' => '25'] + $option)->assertRedirect($url);
    expect((float) $kit->fresh()->Price)->toBe(25.0);

    $this->post(PRD_URL . '/options/bulkoptionupdate', ['prodid' => $this->drill->Id, 'bulk_action' => 'update_price', 'optionids' => [$kit->Id], 'Price' . $kit->Id => '30'])
        ->assertSessionHas('success');
    expect((float) $kit->fresh()->Price)->toBe(30.0);

    $this->post(PRD_URL . '/options/' . $kit->Id . '/1/updateoptionstatus')->assertRedirect($url);
    expect((int) $kit->fresh()->Status)->toBe(0);

    $this->post(PRD_URL . '/options/' . $kit->Id . '/destroyoption')->assertRedirect($url);
    expect(ProductOptions::find($kit->Id))->toBeNull()
        ->and(DB::table('product_options')->where('Id', $kit->Id)->value('Status'))->toBe(2);
    $this->get($url)->assertDontSee('>Kit<', false);
});

it('keeps one active group price per group and deletes by status 2', function () {
    $url = PRD_URL . '/' . $this->drill->Id . '/groupprice';

    $this->post(PRD_URL . '/addgroupprice', ['productid' => $this->drill->Id, 'GroupId' => 4, 'Price' => '9', 'Status' => 1])->assertRedirect($url);
    $this->post(PRD_URL . '/addgroupprice', ['productid' => $this->drill->Id, 'GroupId' => 4, 'Price' => '8', 'Status' => 1])->assertSessionHasErrors('GroupId');
    $this->post(PRD_URL . '/addgroupprice', ['productid' => $this->drill->Id, 'GroupId' => 0, 'Price' => '8', 'Status' => 1])->assertSessionHasErrors('GroupId');

    $price = ProductPrices::where('Prod', $this->drill->Id)->first();
    $this->get($url)->assertOk()->assertSee('Trade')->assertSee('$9.00');

    $this->post(PRD_URL . '/updategroupprice', ['productid' => $this->drill->Id, 'editid' => $price->Id, 'GroupId' => 4, 'Price' => '7.5', 'Status' => 1])->assertRedirect($url);
    expect((float) $price->fresh()->Price)->toBe(7.5);

    $this->post(PRD_URL . '/groupprice/' . $price->Id . '/' . $this->drill->Id . '/destroygroupprice')->assertRedirect($url);
    expect((int) $price->fresh()->Status)->toBe(2);
    $this->get($url)->assertDontSee('$7.50');
});

it('exports the filtered products with their code, without deleted ones', function () {
    prdRow(['EnName' => 'Gone Hammer', 'ProdStatus' => 2]);
    Fixtures::insert('product_options', ['Prod' => $this->drill->Id, 'Title' => 'Kit', 'Price' => 0, 'Status' => 1]);

    $csv = $this->get('/admin/exportproducts?Types=10')->assertOk()->streamedContent();

    expect($csv)->toContain('Bosch Drill')->toContain('DR-1')->toContain('Tools > Power Tools')->toContain(',Kit,')
        ->not->toContain('Nippon Paint 5L')->not->toContain('Gone Hammer');
});

it('checks each action right', function () {
    prdLogin('20');
    $id = $this->drill->Id;

    $this->get(PRD_URL)->assertOk()->assertDontSee('products/create', false)->assertDontSee('/edit"', false)
        ->assertDontSee('onclick="chkdelete(', false)->assertDontSee('name="bulk_action"', false)->assertDontSee('Export CSV');
    $this->get(PRD_URL . '/create')->assertForbidden();
    $this->post(PRD_URL, prdPayload())->assertForbidden();
    $this->put(PRD_URL . '/' . $id, prdPayload())->assertForbidden();
    $this->post(PRD_URL . '/' . $id . '/destroy')->assertForbidden();
    $this->post(PRD_URL . '/' . $id . '/1/updatestatus')->assertForbidden();
    $this->post(PRD_URL . '/bulkupdate', ['bulk_action' => 'assign_promo', 'productids' => [$id]])->assertForbidden();
    $this->post(PRD_URL . '/bulkupdate', ['bulk_action' => 'delete', 'productids' => [$id]])->assertForbidden();
    $this->get(PRD_URL . '/' . $id . '/quantity')->assertForbidden();
    $this->get(PRD_URL . '/' . $id . '/gallery')->assertForbidden();
    $this->get(PRD_URL . '/' . $id . '/productoptions')->assertForbidden();
    $this->get(PRD_URL . '/' . $id . '/groupprice')->assertForbidden();
    $this->get('/admin/exportproducts')->assertForbidden();
});

it('sends the old /admin/product address to the product list', function () {
    $this->get('/admin/product')->assertRedirect('/admin/products');
});
