<?php

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Tests\Feature\ApiV2\ApiV2Fixtures;
use Tests\Support\Fixtures;

// Products whose brand is not Active (inactive, deleted, or a brand id with no brands row: removed
// by the old hard delete) are hidden everywhere products are shown (web, app v1, API v2) and can't
// be ordered. Products with no brand (0/NULL) keep showing.

uses(ApiV2Fixtures::class);

beforeEach(function () {
    $this->seedStore(); // Bosch (7, active) + Bosch Drill (11 Power Tools)
    Fixtures::insert('static_pages', ['EnTitle' => 'Page not found', 'UniqueKey' => 'page-not-found', 'page_link' => 'page-not-found', 'ChContent' => 'Sorry', 'display_status' => 1]);
    Fixtures::insert('brands', ['BrandId' => 8, 'EnName' => 'Yale', 'UniqueKey' => 'yale', 'BrandStatus' => Brand::INACTIVE]);
    $this->lock = Fixtures::insert('products', ['EnName' => 'Yale Padlock', 'UniqueKey' => 'yale-padlock', 'Code' => 'YL-1', 'Price' => 20,
        'StandardPrice' => 20, 'Weight' => 1, 'ShippingBox' => '', 'Quantity' => 5, 'ProdStatus' => 1, 'Types' => 11, 'Brand' => 8, 'isPromotion' => 1]);
    $this->noBrand = Fixtures::insert('products', ['EnName' => 'Plain Nails', 'UniqueKey' => 'plain-nails', 'Price' => 2, 'StandardPrice' => 2,
        'Quantity' => 5, 'ProdStatus' => 1, 'Types' => 11, 'Brand' => 0]);
    $this->lostBrand = Fixtures::insert('products', ['EnName' => 'Orphan Screws', 'UniqueKey' => 'orphan-screws', 'Price' => 3, 'StandardPrice' => 3,
        'Quantity' => 5, 'ProdStatus' => 1, 'Types' => 11, 'Brand' => 99999]);
});

function ibpNames($products): array
{
    return collect($products)->pluck('EnName')->sort()->values()->all();
}

it('hides products of inactive, deleted and missing brands, but not of no brand', function () {
    Fixtures::insert('brands', ['BrandId' => 9, 'EnName' => 'Gone', 'UniqueKey' => 'gone', 'BrandStatus' => Brand::DELETED]);
    Fixtures::insert('products', ['EnName' => 'Gone Tape', 'Price' => 1, 'ProdStatus' => 1, 'Brand' => 9]);

    expect(ibpNames(Product::where('ProdStatus', 1)->ofActiveBrand()->get()))
        ->toBe(['Bosch Drill', 'Plain Nails'])
        ->and(Product::find($this->lock)->isSellable())->toBeFalse()
        ->and(Product::find($this->noBrand)->isSellable())->toBeTrue()
        ->and(Product::find($this->lostBrand)->isSellable())->toBeFalse()
        ->and(Product::find($this->drill)->forceFill(['ProdStatus' => 0])->isSellable())->toBeFalse();
});

it('shows the products again once the brand is switched back on', function () {
    expect(Product::whereKey($this->lock)->ofActiveBrand()->exists())->toBeFalse();

    Brand::find(8)->forceFill(['BrandStatus' => Brand::ACTIVE])->save(); // saved event clears the per-request list

    expect(Product::whereKey($this->lock)->ofActiveBrand()->exists())->toBeTrue();
});

it('does not open the web product page or brand page of an inactive brand', function () {
    $this->get('/prod/bosch-drill')->assertOk()->assertSee('Bosch Drill');
    $this->get('/prod/plain-nails')->assertOk()->assertSee('Plain Nails');

    $this->get('/prod/yale-padlock')->assertNotFound()->assertDontSee('Yale Padlock');
    $this->get('/brand/yale')->assertNotFound()->assertDontSee('Yale Padlock');
});

it('leaves inactive-brand products out of web listings', function () {
    $this->get('/promotions')->assertOk()->assertDontSee('Yale Padlock');
    $this->get('/search?searchkey=padlock')->assertOk()->assertDontSee('Yale Padlock');
});

it('drops an inactive-brand product from the web cart and refuses to add it', function () {
    $this->post('/addtocart', ['productid' => $this->lock, 'qty' => 1])->assertSessionMissing('cartdata.0');
    expect(collect(session('cartdata', []))->pluck('productId')->all())->not->toContain($this->lock);
});

it('leaves inactive-brand products out of the app lists and item details', function () {
    $all = $this->getJson('/api/allitems')->assertOk()->json();
    expect(json_encode($all))->not->toContain('Yale Padlock')->toContain('Bosch Drill');

    expect(json_encode($this->getJson('/api/promotionalitems')->json()))->not->toContain('Yale Padlock');
    expect(json_encode($this->getJson('/api/new-arrivals')->json()))->not->toContain('Yale Padlock')->toContain('Plain Nails');
    expect(json_encode($this->postJson('/api/itemdetails', ['productid' => $this->lock])->json()))->not->toContain('Yale Padlock');
});

it('refuses an app order that contains an inactive-brand product', function () {
    $customer = $this->makeCustomer();
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', ['user_id' => $customer->cust_id, 'prod_id' => $this->lock,
        'prod_name' => 'Yale Padlock', 'prod_quantity' => 1, 'prod_unit_price' => 20, 'prod_option_id' => 0]));
    $orders = DB::table('order_master')->count();

    $response = $this->postJson('/api/createorder', ['orderinfo' => [[
        'customer_id' => $customer->cust_id, 'billing' => [['bill_email' => $customer->cust_email]], 'shipping' => [['ship_country' => 'SG']],
        'products' => [['id' => $this->lock, 'quantity' => 1, 'weight' => 1]],
        'subtotal' => '18.35', 'tax_collected' => '1.65', 'packagingfee' => '0', 'shippingcost' => '8', 'payable_amount' => '28.00',
        'paymethod' => 'Stripe Pay', 'discount' => '0', 'couponid' => '', 'discounttext' => '', 'deliverynote' => '', 'shipmethod' => 2,
    ]]])->assertOk();

    expect($response->json())->toBe(['response' => 'failed',
        'message' => 'Some items in your cart are no longer available: Yale Padlock. Please remove them and try again.'])
        ->and(DB::table('order_master')->count())->toBe($orders);
});

it('hides inactive-brand products in API v2 and refuses them at checkout', function () {
    $this->getJson('/api/v2/products?category=10')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/v2/products/{$this->lock}")->assertNotFound();

    $customer = $this->signIn();
    $this->postJson('/api/v2/cart/items', ['product_id' => $this->lock, 'quantity' => 1])->assertStatus(422);

    $this->putInCart($customer, $this->lock); // added before the brand was switched off
    $this->getJson('/api/v2/cart')->assertOk()->assertJsonPath('data.items.0.in_stock', false);
    $this->postJson('/api/v2/orders', $this->orderPayload())->assertStatus(422);
});
