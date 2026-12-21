<?php

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// Web cart coupon box: POST /applycouponcode, GET /cancelcoupon (CartController + App\Services\Coupons).

beforeEach(function () {
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'taxtitle' => 'GST', 'taxpercentage' => 9]);
    Fixtures::insert('paymentsettings', ['id' => 1, 'discount_percentage' => 0, 'promo_discount_percentage' => 0]);

    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1, 'group_admin' => 0]);
    // A product whose brand has no brands row is hidden from the shop (Product::activeBrandSql)
    Fixtures::insert('brands', ['BrandId' => 7, 'EnName' => 'Bosch', 'UniqueKey' => 'bosch', 'BrandStatus' => 1]);
    $this->drill = Fixtures::insert('products', ['EnName' => 'Drill', 'Code' => 'DR-1', 'Price' => 109, 'StandardPrice' => 109,
        'Types' => 50, 'Brand' => 7, 'Weight' => 2, 'Quantity' => 10, 'ProdStatus' => 1]);
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', [
        'user_id' => $this->customer, 'prod_id' => $this->drill, 'prod_option_id' => 0, 'prod_quantity' => 1, 'prod_unit_price' => 109,
    ]));

    $this->actingAs(Customer::find($this->customer), 'web');
});

function webCoupon(array $overrides = [])
{
    return Fixtures::insert('coupon_code', $overrides + [
        'coupon_code' => 'SAVE10', 'discount_type' => 1, 'discount' => 10, 'validity' => now()->addMonth()->toDateString(),
        'nooftimes' => 5, 'customer_type' => 1, 'customer_id' => 0, 'category_id' => 0, 'brand_id' => 0, 'status' => 1,
    ]);
}

function applyWebCoupon($test, string $code)
{
    return $test->postJson('/applycouponcode', ['couponcode' => $code]);
}

it('applies a valid coupon and returns the new cart totals', function () {
    webCoupon();

    // S$109 incl. 9% GST = 100.00 + 9.00; 10% of 109.00 = 10.90
    applyWebCoupon($this, 'SAVE10')->assertOk()->assertJson([
        'status' => true, 'message' => 'Coupon "SAVE10" applied.',
        'subtotal' => '100.00', 'gst' => '9.00', 'discount' => '10.90', 'grandtotal' => '98.10', 'couponcode' => 'SAVE10',
    ]);

    expect(session('couponcode'))->toBe('SAVE10');
});

it('accepts the code in any letter case and with spaces around it', function () {
    webCoupon();

    applyWebCoupon($this, '  save10 ')->assertOk()->assertJson(['status' => true]);
});

it('applies a fixed coupon, never below zero', function () {
    webCoupon(['discount_type' => 2, 'discount' => 500]);

    applyWebCoupon($this, 'SAVE10')->assertOk()->assertJson(['discount' => '109.00', 'grandtotal' => '0.00']);
});

it('refuses coupons the rules do not allow, and clears any applied one', function (array $coupon, string $message) {
    $id = webCoupon($coupon);
    if (($coupon['nooftimes'] ?? null) === 1) {
        DB::table('coupon_code_usage')->insert(['coupon_id' => $id, 'customer_id' => $this->customer, 'order_id' => 1]);
    }

    $this->withSession(['couponcode' => 'OLD', 'discount' => 5, 'discounttype' => 2, 'discounttext' => 'S$5.00']);

    applyWebCoupon($this, 'SAVE10')->assertStatus(422)->assertJson(['status' => false, 'message' => $message, 'discount' => '0.00']);
    expect(session('couponcode'))->toBeNull();
})->with([
    'unknown' => [['coupon_code' => 'OTHER'], 'Invalid Coupon Code!'],
    'inactive' => [['status' => 0], 'Invalid Coupon Code!'],
    'expired' => [['validity' => '2020-01-01'], 'Coupon Code Expired!'],
    'usage limit' => [['nooftimes' => 1], 'Coupon Code Usage Limit Exceeded!'],
    'another customer' => [['customer_id' => 999999], 'Invalid Coupon Code!'],
    'group admins only' => [['customer_type' => 3], 'Invalid Coupon Code!'],
    'other category' => [['category_id' => 99], 'This coupon is only valid when every item in your cart is from one category.'],
    'other brand' => [['brand_id' => 8], 'This coupon is only valid when every item in your cart is from one brand.'],
]);

it('counts every customer\'s uses for an Overall coupon', function () {
    $id = webCoupon(['customer_type' => 2, 'nooftimes' => 1]);
    DB::table('coupon_code_usage')->insert(['coupon_id' => $id, 'customer_id' => 999, 'order_id' => 1]);

    applyWebCoupon($this, 'SAVE10')->assertStatus(422)->assertJson(['message' => 'Coupon Code Usage Limit Exceeded!']);
});

it('lets a group admin use a group-admin coupon', function () {
    DB::table('customer_master')->where('cust_id', $this->customer)->update(['group_admin' => 1]);
    $this->actingAs(Customer::find($this->customer), 'web'); // reload, as a real request would
    webCoupon(['customer_type' => 3]);

    applyWebCoupon($this, 'SAVE10')->assertOk()->assertJson(['status' => true]);
});

it('asks for a code, and for a login', function () {
    applyWebCoupon($this, ' ')->assertStatus(422)->assertJson(['message' => 'Please enter a coupon code.']);

    auth()->logout();
    applyWebCoupon($this, 'SAVE10')->assertStatus(401);
});

it('refuses a coupon on an empty cart', function () {
    webCoupon();
    DB::table('cart_details')->delete();

    applyWebCoupon($this, 'SAVE10')->assertStatus(422)->assertJson(['message' => 'Your cart is empty.']);
});

it('cancels the coupon', function () {
    webCoupon();
    applyWebCoupon($this, 'SAVE10');

    $this->get('/cancelcoupon')->assertRedirect('/cart');

    expect(session('couponcode'))->toBeNull()->and(session('discount'))->toBeNull();
});

it('drops a coupon that expired after it was applied, with a notice on the cart page', function () {
    $id = webCoupon();
    applyWebCoupon($this, 'SAVE10');
    DB::table('coupon_code')->where('id', $id)->update(['validity' => '2020-01-01']);

    $this->get('/cart')->assertOk()->assertSee('Your coupon &quot;SAVE10&quot; was removed: Coupon Code Expired!', false);

    expect(session('couponcode'))->toBeNull();
});
