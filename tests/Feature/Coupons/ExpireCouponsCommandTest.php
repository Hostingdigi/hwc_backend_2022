<?php

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// php artisan coupons:expire: active coupons past their validity date -> status 2 (expired).
// Status: 0 inactive, 1 active, 2 expired, 3 deleted.

function expiringCoupon(string $code, string $validity, int $status = 1)
{
    return Fixtures::insert('coupon_code', [
        'coupon_code' => $code, 'discount_type' => 1, 'discount' => 10, 'validity' => $validity,
        'nooftimes' => 5, 'customer_type' => 1, 'status' => $status,
    ]);
}

function couponStatus($id): int
{
    return (int) DB::table('coupon_code')->where('id', $id)->value('status');
}

it('expires only active coupons whose date has passed', function () {
    $past = expiringCoupon('OLD', now()->subDay()->toDateString());
    $today = expiringCoupon('TODAY', now()->toDateString());          // still valid today
    $future = expiringCoupon('NEW', now()->addWeek()->toDateString());
    $inactive = expiringCoupon('OFF', now()->subDay()->toDateString(), 0);
    $deleted = expiringCoupon('GONE', now()->subDay()->toDateString(), 3);

    $this->artisan('coupons:expire')->expectsOutputToContain('1 coupon(s) expired.')->assertSuccessful();

    expect(couponStatus($past))->toBe(2)
        ->and(couponStatus($today))->toBe(1)
        ->and(couponStatus($future))->toBe(1)
        ->and(couponStatus($inactive))->toBe(0)
        ->and(couponStatus($deleted))->toBe(3);
});

it('changes nothing in a dry run', function () {
    $past = expiringCoupon('OLD', now()->subDay()->toDateString());

    $this->artisan('coupons:expire --dry-run')->expectsOutputToContain('1 coupon(s) would be expired')->assertSuccessful();

    expect(couponStatus($past))->toBe(1);
});

it('says so when there is nothing to expire', function () {
    $this->artisan('coupons:expire')->expectsOutput('No coupons to expire.')->assertSuccessful();
});

it('is scheduled daily', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($event) => $event->description === 'coupons:expire'); // runs through ScheduledTasks

    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('5 0 * * *');
});

it('tells the customer an expired coupon has expired (web and app)', function () {
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'taxtitle' => 'GST', 'taxpercentage' => 9]);
    Fixtures::insert('paymentsettings', ['id' => 1, 'discount_percentage' => 0, 'promo_discount_percentage' => 0]);
    $customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1]);
    $product = Fixtures::insert('products', ['EnName' => 'Drill', 'Price' => 10, 'Quantity' => 5, 'ProdStatus' => 1]);
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', ['user_id' => $customer, 'prod_id' => $product, 'prod_quantity' => 1, 'prod_option_id' => 0, 'prod_unit_price' => 10]));
    expiringCoupon('OLD', now()->subDay()->toDateString(), 2);

    $this->actingAs(Customer::find($customer), 'web');
    $this->postJson('/applycouponcode', ['couponcode' => 'OLD'])->assertStatus(422)->assertJson(['message' => 'Coupon Code Expired!']);

    $this->postJson('/api/discountcoupon', ['orderinfo' => [['customer_id' => $customer, 'couponcode' => 'OLD', 'products' => [['id' => $product]]]]])
        ->assertJson(['message' => 'Coupon Code Expired!', 'couponid' => '']);
});

it('treats inactive and deleted coupons as unknown at checkout', function (int $status) {
    $customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1]);
    $product = Fixtures::insert('products', ['EnName' => 'Drill', 'Price' => 10, 'Quantity' => 5, 'ProdStatus' => 1]);
    expiringCoupon('CODE', now()->addWeek()->toDateString(), $status);

    $this->postJson('/api/discountcoupon', ['orderinfo' => [['customer_id' => $customer, 'couponcode' => 'CODE', 'products' => [['id' => $product]]]]])
        ->assertJson(['message' => 'Invalid Coupon Code!']);
})->with(['inactive' => 0, 'deleted' => 3]);

it('uses the live coupon when a deleted one had the same code', function () {
    $customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1]);
    $product = Fixtures::insert('products', ['EnName' => 'Drill', 'Price' => 10, 'Quantity' => 5, 'ProdStatus' => 1]);
    expiringCoupon('CODE', now()->addWeek()->toDateString(), 3);
    $live = expiringCoupon('CODE', now()->addWeek()->toDateString(), 1);

    $this->postJson('/api/discountcoupon', ['orderinfo' => [['customer_id' => $customer, 'couponcode' => 'CODE', 'products' => [['id' => $product]]]]])
        ->assertJson(['message' => 'Valid Coupon Code', 'couponid' => $live]);
});
