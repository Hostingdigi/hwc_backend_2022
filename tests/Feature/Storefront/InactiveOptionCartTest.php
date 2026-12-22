<?php

use App\Models\Customer;
use App\Models\ProductOptions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\ApiV2\ApiV2Fixtures;
use Tests\Support\Fixtures;

// An option switched off (Status 0) or deleted (2) in admin after a customer put it in the cart
// can't be bought: the web cart drops the line, app v1 and API v2 checkout refuse it.

uses(ApiV2Fixtures::class);

beforeEach(function () {
    $this->seedStore(); // Bosch (7, active) + Bosch Drill (11 Power Tools)
    $this->size = Fixtures::insert('product_options', ['Prod' => $this->drill, 'Title' => 'Size A', 'Price' => 0, 'Quantity' => 10, 'Status' => 1]);
    $this->other = Fixtures::insert('product_options', ['Prod' => $this->drill, 'Title' => 'Size B', 'Price' => 0, 'Quantity' => 10, 'Status' => 1]);
});

function iocCartLine(Customer $customer, int $productId, int $optionId): void
{
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', ['user_id' => $customer->cust_id, 'prod_id' => $productId,
        'prod_name' => 'Bosch Drill', 'prod_option' => 'Size A', 'prod_option_id' => $optionId, 'prod_quantity' => 1, 'prod_unit_price' => 0]));
}

function iocSwitchOff(int $optionId, int $status = ProductOptions::INACTIVE): void
{
    DB::table('product_options')->where('Id', $optionId)->update(['Status' => $status]);
}

it('drops a switched-off option from the web cart and keeps the active one', function () {
    $item = fn ($option) => ['row_key' => $option, 'productId' => $this->drill, 'qty' => 1, 'option_id' => $option, 'price' => 0];
    iocSwitchOff($this->size);

    $this->withSession(['cartdata' => [$item($this->size), $item($this->other)]])->get('/cart')->assertOk();

    expect(collect(session('cartdata'))->pluck('option_id')->all())->toBe([$this->other]);
});

it('refuses to add a switched-off option to the web cart', function () {
    iocSwitchOff($this->size);

    $this->post('/addtocart', ['productId' => $this->drill, 'qty' => 1, 'variantId' => $this->size]);

    expect(collect(session('cartdata', []))->pluck('option_id')->all())->not->toContain($this->size);
});

it('refuses an app v1 order with a switched-off or deleted option', function (int $status) {
    $customer = $this->makeCustomer();
    iocCartLine($customer, $this->drill, $this->size);
    iocSwitchOff($this->size, $status);
    $orders = DB::table('order_master')->count();

    $response = $this->postJson('/api/createorder', ['orderinfo' => [[
        'customer_id' => $customer->cust_id, 'billing' => [['bill_email' => $customer->cust_email]], 'shipping' => [['ship_country' => 'SG']],
        'products' => [['id' => $this->drill, 'quantity' => 1, 'weight' => 1, 'option_id' => $this->size]],
        'subtotal' => '0', 'tax_collected' => '0', 'packagingfee' => '0', 'shippingcost' => '0', 'payable_amount' => '0',
        'paymethod' => 'Stripe Pay', 'discount' => '0', 'couponid' => '', 'discounttext' => '', 'deliverynote' => '', 'shipmethod' => 2,
    ]]])->assertOk();

    expect($response->json())->toBe(['response' => 'failed',
        'message' => 'Some items in your cart are no longer available: Bosch Drill. Please remove them and try again.'])
        ->and(DB::table('order_master')->count())->toBe($orders);
})->with(['in-active' => ProductOptions::INACTIVE, 'deleted' => ProductOptions::DELETED]);

it('does not flag an app v1 order whose options are active', function () {
    $customer = $this->makeCustomer();
    iocCartLine($customer, $this->drill, $this->size);

    $response = $this->postJson('/api/createorder', ['orderinfo' => [[
        'customer_id' => $customer->cust_id, 'billing' => [['bill_email' => $customer->cust_email]], 'shipping' => [['ship_country' => 'SG']],
        'products' => [['id' => $this->drill, 'quantity' => 1, 'weight' => 1, 'option_id' => $this->size]],
        'subtotal' => '0', 'tax_collected' => '0', 'packagingfee' => '0', 'shippingcost' => '0', 'payable_amount' => '0',
        'paymethod' => 'Stripe Pay', 'discount' => '0', 'couponid' => '', 'discounttext' => '', 'deliverynote' => '', 'shipmethod' => 2,
    ]]]);

    expect((string) $response->json('message'))->not->toContain('no longer available');
});

it('marks a switched-off option out of stock in the API v2 cart and refuses the order', function () {
    $customer = $this->signIn();
    iocCartLine($customer, $this->drill, $this->size);

    $this->getJson('/api/v2/cart')->assertOk()->assertJsonPath('data.items.0.in_stock', true);

    iocSwitchOff($this->size);

    $this->getJson('/api/v2/cart')->assertOk()->assertJsonPath('data.items.0.in_stock', false);
    $this->postJson('/api/v2/orders', $this->orderPayload())->assertStatus(422);
});

// A product with active options is bought with one of them. A line without an option, added
// while every option was switched off, goes once an option is switched back on (no second line).

it('drops the option-less line from a guest web cart once the product has an active option', function () {
    $item = fn ($option) => ['row_key' => (int) $option, 'productId' => $this->drill, 'qty' => 1, 'option_id' => $option, 'price' => 0];

    $this->withSession(['cartdata' => [$item(null), $item($this->size)]])->get('/cart')->assertOk();

    expect(collect(session('cartdata'))->pluck('option_id')->all())->toBe([$this->size]);
});

it('drops the option-less line from a signed-in web cart', function () {
    $customer = $this->makeCustomer();
    iocCartLine($customer, $this->drill, 0);
    iocCartLine($customer, $this->drill, $this->size);

    $this->actingAs($customer)->get('/cart')->assertOk();

    expect(DB::table('cart_details')->where('user_id', $customer->cust_id)->pluck('prod_option_id')->all())->toBe([$this->size]);
});

it('asks for an option when adding a product with active options to the web cart', function () {
    $this->postJson('/addtocart', ['productId' => $this->drill, 'qty' => 1])->assertJsonPath('message', 'Please choose an option.');
    expect(session('cartdata', []))->toBe([]);

    $this->postJson('/addtocart', ['productId' => $this->drill, 'qty' => 1, 'variantId' => $this->size])->assertJsonPath('status', true);
    expect(collect(session('cartdata'))->pluck('option_id')->all())->toBe([$this->size]);
});

it('refuses another product\'s option on the web cart', function () {
    $nails = Fixtures::insert('products', ['EnName' => 'Nails', 'Price' => 2, 'StandardPrice' => 2, 'Quantity' => 5, 'ProdStatus' => 1, 'Types' => 11, 'Brand' => 0]);

    $this->postJson('/addtocart', ['productId' => $nails, 'qty' => 1, 'variantId' => $this->size])->assertJsonPath('message', 'Product variant is not available.');
});

it('lets a product whose options are all switched off be added without an option', function () {
    iocSwitchOff($this->size);
    iocSwitchOff($this->other);

    $this->postJson('/addtocart', ['productId' => $this->drill, 'qty' => 1])->assertJsonPath('status', true);
});

it('refuses an app v1 order with an option-less line once the product has an active option', function () {
    $customer = $this->makeCustomer();
    iocCartLine($customer, $this->drill, 0);

    $response = $this->postJson('/api/createorder', ['orderinfo' => [[
        'customer_id' => $customer->cust_id, 'billing' => [['bill_email' => $customer->cust_email]], 'shipping' => [['ship_country' => 'SG']],
        'products' => [['id' => $this->drill, 'quantity' => 1, 'weight' => 1]],
        'subtotal' => '0', 'tax_collected' => '0', 'packagingfee' => '0', 'shippingcost' => '0', 'payable_amount' => '0',
        'paymethod' => 'Stripe Pay', 'discount' => '0', 'couponid' => '', 'discounttext' => '', 'deliverynote' => '', 'shipmethod' => 2,
    ]]])->assertOk();

    expect($response->json('message'))->toBe('Some items in your cart are no longer available: Bosch Drill. Please remove them and try again.');
});

it('asks for an option in API v2 and marks an option-less line out of stock', function () {
    $customer = $this->signIn();
    $this->postJson('/api/v2/cart/items', ['product_id' => $this->drill, 'quantity' => 1])
        ->assertStatus(422)->assertJsonPath('errors.option_id.0', 'Please choose an option.');

    iocCartLine($customer, $this->drill, 0); // added while every option was off
    $this->getJson('/api/v2/cart')->assertOk()->assertJsonPath('data.items.0.in_stock', false);
    $this->postJson('/api/v2/orders', $this->orderPayload())->assertStatus(422);
});
