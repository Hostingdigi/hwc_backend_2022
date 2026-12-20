<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// Characterization tests: POST /api/discountcoupon (CartMobileController@discountcoupon).
// NOTE: coupon_code / coupon_code_usage are reconstructed tables (see the
// 2026_10_31 migration), so only behaviour, not column formats, is asserted.

beforeEach(function () {
    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1, 'group_admin' => 0]);
    $this->product = Fixtures::insert('products', ['EnName' => 'Hammer', 'Types' => 50, 'Brand' => 7, 'ProdStatus' => 1]);
});

function coupon(array $overrides = [])
{
    return Fixtures::insert('coupon_code', $overrides + [
        'coupon_code' => 'SAVE10', 'discount_type' => 1, 'discount' => 10, 'validity' => now()->addMonth()->toDateString(),
        'nooftimes' => 1, 'customer_type' => 1, 'customer_id' => 0, 'category_id' => 0, 'brand_id' => 0, 'status' => 1,
    ]);
}

function applyCoupon($test, $code)
{
    return $test->postJson('/api/discountcoupon', ['orderinfo' => [[
        'customer_id' => $test->customer,
        'couponcode' => $code,
        'products' => [['id' => $test->product, 'qty' => 1]],
    ]]]);
}

it('accepts a valid percentage coupon', function () {
    $id = coupon();

    $response = applyCoupon($this, 'SAVE10')->assertOk();

    expect($response->json('message'))->toBe('Valid Coupon Code')
        ->and((float) $response->json('discount'))->toEqual(10.0)
        ->and($response->json('discounttext'))->toEndWith('%')
        ->and($response->json('couponid'))->toBe($id);
});

it('labels a fixed-amount coupon with a dollar sign', function () {
    coupon(['discount_type' => 2, 'discount' => 5]);

    expect(applyCoupon($this, 'SAVE10')->json('discounttext'))->toStartWith('$');
});

it('rejects an unknown or inactive code', function () {
    coupon(['status' => 0]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Invalid Coupon Code!')
        ->and(applyCoupon($this, 'NOPE')->json('message'))->toBe('Invalid Coupon Code!');
});

it('rejects an expired coupon', function () {
    coupon(['validity' => now()->subDay()->toDateString()]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Coupon Code Expired!');
});

it('accepts a coupon on its last valid day', function () {
    coupon(['validity' => now()->toDateString()]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Valid Coupon Code');
});

it('enforces the per-customer usage limit (customer_type 1)', function () {
    $id = coupon(['nooftimes' => 1, 'customer_type' => 1]);
    DB::table('coupon_code_usage')->insert(['coupon_id' => $id, 'customer_id' => $this->customer, 'order_id' => 1]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Coupon Code Usage Limit Exceeded!');
});

it('counts other customers\' uses toward a global limit (customer_type 2)', function () {
    $id = coupon(['nooftimes' => 1, 'customer_type' => 2]);
    DB::table('coupon_code_usage')->insert(['coupon_id' => $id, 'customer_id' => 999, 'order_id' => 1]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Coupon Code Usage Limit Exceeded!');
});

it('only lets group admins use customer_type 3 coupons', function () {
    coupon(['customer_type' => 3]);

    // Not a group admin: rejected (this used to come back with an empty message)
    expect(applyCoupon($this, 'SAVE10')->json())->toMatchArray(['message' => 'Invalid Coupon Code!', 'couponid' => '']);

    DB::table('customer_master')->where('cust_id', $this->customer)->update(['group_admin' => 1]);
    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Valid Coupon Code');
});

it('rejects a category coupon when any cart item is outside the category, saying why (used to be an empty message)', function () {
    Fixtures::insert('types', ['TypeId' => 99, 'EnName' => 'Power Tools', 'ParentLevel' => 0]);
    coupon(['category_id' => 99]);

    expect(applyCoupon($this, 'SAVE10')->json())->toMatchArray([
        'message' => 'This coupon is only valid when every item in your cart is from "Power Tools".', 'discount' => '', 'couponid' => '',
    ]);
});

it('accepts a category coupon when every item is in the category', function () {
    coupon(['category_id' => 50]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Valid Coupon Code');
});

// Fixed in Phase 3: these two kinds of coupon used to crash with a 500

it('accepts a brand coupon when every item is that brand', function () {
    coupon(['brand_id' => 7]);

    expect(applyCoupon($this, 'SAVE10')->assertOk()->json('message'))->toBe('Valid Coupon Code');
});

it('rejects a brand coupon when an item is another brand, saying why (used to be an empty message)', function () {
    coupon(['brand_id' => 8]);

    expect(applyCoupon($this, 'SAVE10')->assertOk()->json())->toMatchArray([
        'message' => 'This coupon is only valid when every item in your cart is from one brand.', 'couponid' => '',
    ]);
});

it('accepts a customer-specific coupon for that customer', function () {
    coupon(['customer_id' => $this->customer]);

    expect(applyCoupon($this, 'SAVE10')->assertOk()->json('message'))->toBe('Valid Coupon Code');
});

it('rejects a customer-specific coupon for anyone else', function () {
    coupon(['customer_id' => $this->customer + 1000]);

    expect(applyCoupon($this, 'SAVE10')->assertOk()->json('message'))->toBe('Invalid Coupon Code!');
});

it('enforces the usage limit on a customer-specific coupon', function () {
    $id = coupon(['customer_id' => $this->customer, 'nooftimes' => 1, 'customer_type' => 1]);
    DB::table('coupon_code_usage')->insert(['coupon_id' => $id, 'customer_id' => $this->customer, 'order_id' => 1]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Coupon Code Usage Limit Exceeded!');
});

// Checked against the customer's cart on the server, the cart createorder charges

it('checks the category against the server cart, not the products the app sends', function () {
    $other = Fixtures::insert('products', ['EnName' => 'Paint', 'Types' => 60, 'Brand' => 7, 'ProdStatus' => 1]);
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', ['user_id' => $this->customer, 'prod_id' => $other, 'prod_quantity' => 1, 'prod_option_id' => 0]));
    coupon(['category_id' => 50]);

    // The app claims the cart is only a hammer (category 50); the server cart has paint (60)
    expect(applyCoupon($this, 'SAVE10')->json('couponid'))->toBe('');
});

it('says so when the cart is empty', function () {
    coupon();

    $response = $this->postJson('/api/discountcoupon', ['orderinfo' => [['customer_id' => $this->customer, 'couponcode' => 'SAVE10', 'products' => []]]]);

    expect($response->json('message'))->toBe('Your cart is empty.');
});

it('rejects a group-admin coupon for a guest instead of crashing', function () {
    coupon(['customer_type' => 3]);

    $response = $this->postJson('/api/discountcoupon', ['orderinfo' => [['customer_id' => '', 'couponcode' => 'SAVE10', 'products' => [['id' => $this->product]]]]]);

    expect($response->assertOk()->json('message'))->toBe('Invalid Coupon Code!');
});

it('enforces the per-customer limit on a group-admin coupon (it used to be unlimited)', function () {
    DB::table('customer_master')->where('cust_id', $this->customer)->update(['group_admin' => 1]);
    $id = coupon(['customer_type' => 3, 'customer_id' => $this->customer, 'nooftimes' => 1]);
    DB::table('coupon_code_usage')->insert(['coupon_id' => $id, 'customer_id' => $this->customer, 'order_id' => 1]);

    expect(applyCoupon($this, 'SAVE10')->json('message'))->toBe('Coupon Code Usage Limit Exceeded!');
});
