<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\BrandPrice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Brands (module 19) and each brand's customer group prices.

const BRD_URL = '/admin/brands';

function brdRow(array $attrs = []): Brand
{
    return Brand::find(Fixtures::insert('brands', $attrs + [
        'EnName' => 'Brand ' . uniqid(), 'UniqueKey' => 'brand-' . uniqid(), 'BrandStatus' => 1, 'PopularBrand' => 0,
        'dis_type' => 0, 'exclude_global_dis' => 0, 'DisplayOrder' => 1, 'ParentLevel' => 0,
    ]));
}

function brdPrice(array $attrs): BrandPrice
{
    return BrandPrice::find(Fixtures::insert('brand_prices', $attrs + ['GroupId' => 1, 'type' => 2, 'Price' => 5, 'Status' => 1]));
}

function brdPayload(array $overrides = []): array
{
    return $overrides + [
        'EnName' => 'Bosch', 'UniqueKey' => 'bosch', 'PopularBrand' => '1', 'youtube_available' => '0', 'Details' => '<p>Tools</p>',
        'dis_type' => '1', 'exclude_global_dis' => '0', 'meta_title' => 'Bosch tools', 'meta_keywords' => '', 'meta_description' => '',
        'seo_star_script' => '', 'DisplayOrder' => '', 'BrandStatus' => '1',
    ];
}

beforeEach(function () {
    foreach ([1 => 'General Members', 4 => 'Shopback', 2 => 'Old Group'] as $id => $title) {
        Fixtures::insert('groups', ['Id' => $id, 'GroupTitle' => $title, 'Status' => $id === 2 ? 0 : 1, 'type' => 1]);
    }
    $this->makita = brdRow(['EnName' => 'Makita', 'UniqueKey' => 'makita', 'PopularBrand' => 1, 'dis_type' => 1, 'DisplayOrder' => 3]);
    $this->stanley = brdRow(['EnName' => 'Stanley', 'UniqueKey' => 'stanley', 'exclude_global_dis' => 1, 'BrandStatus' => 0]);

    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('lists brands with S.NO, product counts, General Members price and filters, in a fixed number of queries', function () {
    Fixtures::insert('products', ['Brand' => $this->makita->BrandId]);
    Fixtures::insert('products', ['Brand' => $this->makita->BrandId]);
    brdPrice(['Brand' => $this->makita->BrandId, 'type' => 2, 'Price' => 7.5]);
    brdPrice(['Brand' => $this->makita->BrandId, 'GroupId' => 4, 'Price' => 20]);
    brdRow(['EnName' => 'Gone Brand', 'BrandStatus' => 2]);

    DB::enableQueryLog();
    $response = $this->get(BRD_URL)->assertOk();
    $queries = count(DB::getQueryLog());

    $response->assertSee('S.NO')->assertSeeInOrder(['Stanley', 'Makita'])
        ->assertSeeInOrder(['Makita', '/brand/makita', '>2<', 'Yes', 'Yes', 'Included', 'Now: Discount 7.5%'], false)
        ->assertDontSee('Gone Brand');

    foreach (range(1, 5) as $i) {
        brdPrice(['Brand' => brdRow()->BrandId]);
    }
    DB::flushQueryLog();
    $this->get(BRD_URL)->assertOk();
    expect(count(DB::getQueryLog()))->toBe($queries);

    $this->get(BRD_URL . '?EnName=mak')->assertSee('Makita')->assertDontSee('Stanley');
    $this->get(BRD_URL . '?EnName=makit&Nametype=1')->assertDontSee('/brand/makita');
    $this->get(BRD_URL . '?exclude_global_dis=1')->assertSee('Stanley')->assertDontSee('/brand/makita');
    $this->get(BRD_URL . '?exclude_global_dis=0')->assertSee('/brand/makita')->assertDontSee('/brand/stanley');
    $this->get(BRD_URL . '?BrandStatus=0')->assertSee('Stanley')->assertDontSee('/brand/makita');
    $this->get(BRD_URL . '?PopularBrand=1&dis_type=1')->assertSee('/brand/makita')->assertDontSee('/brand/stanley');
});

it('warns about page URLs used by two brands', function () {
    brdRow(['EnName' => 'MAKITA old', 'UniqueKey' => 'MAKITA']);

    $this->get(BRD_URL)->assertSee('used by more than one brand')->assertSee('URL used twice');
});

it('creates a brand with logos, placed last', function () {
    Storage::fake('uploads');

    $this->get(BRD_URL . '/create')->assertOk();
    $this->post(BRD_URL, brdPayload(['Image' => UploadedFile::fake()->image('bosch.png')]))->assertRedirect(BRD_URL)->assertSessionHasNoErrors();

    $brand = Brand::where('UniqueKey', 'bosch')->firstOrFail();
    expect($brand)->EnName->toBe('Bosch')->PopularBrand->toBe(1)->dis_type->toBe(1)->exclude_global_dis->toBe(0)
        ->BrandStatus->toBe(1)->DisplayOrder->toBe(4)->MobileImage->toBe('');
    Storage::disk('uploads')->assertExists('brands/' . $brand->Image);
});

it('validates the brand', function (array $payload, string $error) {
    $this->post(BRD_URL, brdPayload($payload))->assertSessionHasErrors($error);
})->with([
    'title required' => [['EnName' => ' '], 'EnName'],
    'URL required' => [['UniqueKey' => ''], 'UniqueKey'],
    'URL taken, any case' => [['UniqueKey' => 'MAKITA'], 'UniqueKey'],
    'URL not URL-safe' => [['UniqueKey' => 'bosch tools'], 'UniqueKey'],
    'logo not an image' => [['Image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], 'Image'],
    'bad status' => [['BrandStatus' => '2'], 'BrandStatus'],
    'bad order' => [['DisplayOrder' => '-1'], 'DisplayOrder'],
]);

it('lets a deleted brand\'s URL be used again, and keeps an old URL unchanged on edit', function () {
    brdRow(['UniqueKey' => 'bosch', 'BrandStatus' => 2]);
    $this->post(BRD_URL, brdPayload())->assertSessionHasNoErrors();

    $old = brdRow(['UniqueKey' => 'Old Key']);
    $this->put(BRD_URL . '/' . $old->BrandId, brdPayload(['UniqueKey' => 'Old Key', 'EnName' => 'Renamed']))->assertSessionHasNoErrors();
    expect($old->fresh()->EnName)->toBe('Renamed');
});

it('updates a brand, keeping logos and order when left empty', function () {
    $this->makita->forceFill(['Image' => 'makita.png', 'youtube_available' => 1])->save();

    $this->get(BRD_URL . '/' . $this->makita->BrandId . '/edit')->assertOk()->assertSee('value="makita"', false);
    $this->put(BRD_URL . '/' . $this->makita->BrandId, brdPayload(['EnName' => 'Makita', 'UniqueKey' => 'makita', 'dis_type' => '0', 'exclude_global_dis' => '1', 'youtube_available' => '0']))
        ->assertRedirect(BRD_URL)->assertSessionHasNoErrors();

    expect($this->makita->fresh())->Image->toBe('makita.png')->DisplayOrder->toBe(3)
        ->dis_type->toBe(0)->exclude_global_dis->toBe(1)->youtube_available->toBe(0);
});

it('deletes a brand without products by setting status 2, and keeps one with products', function () {
    Log::spy();
    Fixtures::insert('products', ['Brand' => $this->makita->BrandId]);

    $this->post(BRD_URL . '/' . $this->makita->BrandId . '/destroy')->assertSessionHas('error', fn ($m) => str_contains($m, '1 product(s)'));
    expect($this->makita->fresh()->BrandStatus)->toBe(1);

    $this->post(BRD_URL . '/' . $this->stanley->BrandId . '/destroy')->assertSessionHas('success');
    expect($this->stanley->fresh()->BrandStatus)->toBe(2);
    Log::shouldHaveReceived('info')->withArgs(fn ($m, $c) => $m === 'Brand deleted' && $c['id'] === $this->stanley->BrandId);

    $this->get('/brand/stanley'); // storefront: no deleted brand
    expect(Brand::whereRaw('LOWER(UniqueKey) = ?', ['stanley'])->notDeleted()->exists())->toBeFalse();
});

it('gives 404 for a deleted brand', function () {
    $gone = brdRow(['BrandStatus' => 2]);
    $this->withoutExceptionHandling();
    $this->get(BRD_URL . '/' . $gone->BrandId . '/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('flips the stored status, whatever the link says', function () {
    $this->post(BRD_URL . '/' . $this->stanley->BrandId . '/0/updatestatus');
    expect($this->stanley->fresh()->BrandStatus)->toBe(1);
});

it('applies the bulk flag actions to the selected brands only, with the right field', function (string $action, string $field, int $value) {
    $other = brdRow(['PopularBrand' => 1 - $value, 'dis_type' => 1 - $value, 'exclude_global_dis' => 1 - $value, 'BrandStatus' => 1 - $value]);
    $a = brdRow(['PopularBrand' => 1 - $value, 'dis_type' => 1 - $value, 'exclude_global_dis' => 1 - $value, 'BrandStatus' => 1 - $value]);
    $b = brdRow(['PopularBrand' => 1 - $value, 'dis_type' => 1 - $value, 'exclude_global_dis' => 1 - $value, 'BrandStatus' => 1 - $value]);

    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => $action, 'brandids' => [$a->BrandId, $b->BrandId]])->assertSessionHas('success');

    expect($a->fresh()->$field)->toBe($value)->and($b->fresh()->$field)->toBe($value)->and($other->fresh()->$field)->toBe(1 - $value);
    // exclude / include no longer change "popular"
    if (str_contains($action, 'discount')) {
        expect($a->fresh()->PopularBrand)->toBe(1 - $value);
    }
})->with([
    ['status_active', 'BrandStatus', 1], ['status_inactive', 'BrandStatus', 0],
    ['assign_promo', 'dis_type', 1], ['remove_promo', 'dis_type', 0],
    ['assign_papular', 'PopularBrand', 1], ['remove_papular', 'PopularBrand', 0],
    ['exclude_discount', 'exclude_global_dis', 1], ['include_discount', 'exclude_global_dis', 0],
]);

it('bulk deletes only brands without products', function () {
    Fixtures::insert('products', ['Brand' => $this->makita->BrandId]);

    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'delete', 'brandids' => [$this->makita->BrandId, $this->stanley->BrandId]])
        ->assertSessionHas('success', '1 brand(s) deleted. 1 brand(s) with products were kept.');

    expect($this->makita->fresh()->BrandStatus)->toBe(1)->and($this->stanley->fresh()->BrandStatus)->toBe(2);
});

it('bulk updates display orders, refusing non-numbers', function () {
    $ids = [$this->makita->BrandId, $this->stanley->BrandId];

    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'update_disporder', 'brandids' => $ids, 'DisplayOrder' => [$ids[0] => '7', $ids[1] => 'x']])
        ->assertSessionHas('error');
    expect($this->makita->fresh()->DisplayOrder)->toBe(3);

    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'update_disporder', 'brandids' => $ids, 'DisplayOrder' => [$ids[0] => '7', $ids[1] => '8']])
        ->assertSessionHas('success');
    expect($this->makita->fresh()->DisplayOrder)->toBe(7)->and($this->stanley->fresh()->DisplayOrder)->toBe(8);
});

it('bulk sets the General Members price without touching other groups', function () {
    $general = brdPrice(['Brand' => $this->makita->BrandId, 'GroupId' => 1, 'type' => 2, 'Price' => 5]);
    $shopback = brdPrice(['Brand' => $this->makita->BrandId, 'GroupId' => 4, 'type' => 2, 'Price' => 20]);
    $m = $this->makita->BrandId;
    $s = $this->stanley->BrandId;

    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'update_group_price', 'brandids' => [$m, $s],
        'type' => [$m => '1', $s => '2'], 'Price' => [$m => '3', $s => '12.5']])->assertSessionHas('success');

    expect($general->fresh())->type->toBe(1)->Price->toBe('3.00')->GroupId->toBe(1)
        ->and($shopback->fresh())->GroupId->toBe(4)->Price->toBe('20.00')
        ->and(BrandPrice::where('Brand', $s)->where('GroupId', 1)->where('Status', 1)->value('Price'))->toBe('12.50');

    // empty fields leave a brand alone; a discount over 100% is refused
    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'update_group_price', 'brandids' => [$m], 'type' => [$m => ''], 'Price' => [$m => '']])->assertSessionHas('error');
    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'update_group_price', 'brandids' => [$m], 'type' => [$m => '2'], 'Price' => [$m => '150']])->assertSessionHas('error');
    expect($general->fresh()->Price)->toBe('3.00');
});

it('asks to select brands for a bulk action', function () {
    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'status_active'])->assertSessionHas('error', 'Select the brands first.');
});

it('adds, edits and deletes group prices, one active price per group', function () {
    $m = $this->makita->BrandId;

    $this->get(BRD_URL . '/' . $m . '/groupprice')->assertOk()->assertSee('Shopback')->assertDontSee('Old Group');

    $this->post(BRD_URL . '/addgroupprice', ['brandid' => $m, 'GroupId' => 4, 'type' => 2, 'Price' => '10', 'Status' => 1])
        ->assertRedirect(BRD_URL . '/' . $m . '/groupprice')->assertSessionHasNoErrors();
    $price = BrandPrice::where('Brand', $m)->where('GroupId', 4)->firstOrFail();
    $this->get(BRD_URL . '/groupprice/' . $price->Id . '/' . $m . '/editgroupprice')->assertOk()->assertSee('value="10.00"', false);

    $this->post(BRD_URL . '/addgroupprice', ['brandid' => $m, 'GroupId' => 4, 'type' => 2, 'Price' => '5', 'Status' => 1])->assertSessionHasErrors('GroupId');
    $this->post(BRD_URL . '/addgroupprice', ['brandid' => $m, 'GroupId' => 4, 'type' => 2, 'Price' => '5', 'Status' => 0])->assertSessionHasNoErrors();
    $this->post(BRD_URL . '/addgroupprice', ['brandid' => $m, 'GroupId' => 1, 'type' => 2, 'Price' => '101', 'Status' => 1])->assertSessionHasErrors('Price');
    $this->post(BRD_URL . '/addgroupprice', ['brandid' => $m, 'GroupId' => 99, 'type' => 2, 'Price' => '5', 'Status' => 1])->assertSessionHasErrors('GroupId');

    $this->post(BRD_URL . '/updategroupprice', ['brandid' => $m, 'editid' => $price->Id, 'GroupId' => 4, 'type' => 1, 'Price' => '15', 'Status' => 1])
        ->assertSessionHasNoErrors();
    expect($price->fresh())->type->toBe(1)->Price->toBe('15.00');

    $this->post(BRD_URL . '/groupprice/' . $price->Id . '/' . $m . '/destroygroupprice')->assertSessionHas('success');
    expect($price->fresh()->Status)->toBe(2);
    $this->get(BRD_URL . '/' . $m . '/groupprice')->assertDontSee('Up 15%');
});

it('refuses a group price of another brand', function () {
    $price = brdPrice(['Brand' => $this->stanley->BrandId]);

    $this->withoutExceptionHandling();
    $this->post(BRD_URL . '/updategroupprice', ['brandid' => $this->makita->BrandId, 'editid' => $price->Id, 'GroupId' => 1, 'type' => 2, 'Price' => '1', 'Status' => 1]);
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('checks the Add / Edit / Delete / Status / Bulk Action rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '19']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');
    $m = $this->makita->BrandId;

    $this->get(BRD_URL)->assertOk()->assertDontSee('brands/create', false)->assertDontSee('/edit"', false)
        ->assertDontSee('onclick="chkdelete(', false)->assertDontSee('name="bulk_action"', false);
    $this->get(BRD_URL . '/create')->assertForbidden();
    $this->post(BRD_URL, brdPayload())->assertForbidden();
    $this->put(BRD_URL . '/' . $m, brdPayload())->assertForbidden();
    $this->post(BRD_URL . '/' . $m . '/destroy')->assertForbidden();
    $this->post(BRD_URL . '/' . $m . '/1/updatestatus')->assertForbidden();
    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'assign_papular', 'brandids' => [$m]])->assertForbidden();
    $this->post(BRD_URL . '/bulkupdate', ['bulk_action' => 'delete', 'brandids' => [$m]])->assertForbidden();
    $this->get(BRD_URL . '/' . $m . '/groupprice')->assertForbidden();
    $this->post(BRD_URL . '/addgroupprice', ['brandid' => $m, 'GroupId' => 1, 'type' => 2, 'Price' => '5', 'Status' => 1])->assertForbidden();
});

it('sends the old /admin/brand address to the brand list', function () {
    $this->get('/admin/brand')->assertRedirect('/admin/brands');
});
