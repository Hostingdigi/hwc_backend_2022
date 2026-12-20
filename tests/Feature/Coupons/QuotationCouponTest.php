<?php

use App\Models\Customer;
use App\Models\OrderMaster;
use App\Services\Quotations;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// A quotation keeps its quoted prices, but not the discount of a coupon that was de-activated,
// deleted or expired after the quotation was made: it is taken off before payment (web and app).

beforeEach(function () {
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'taxtitle' => 'GST', 'taxpercentage' => 9]);
    DB::table('paymentsettings')->delete();
    Fixtures::insert('paymentsettings', ['id' => 1, 'currency_type' => 'SGD', 'quotation_expiry_day' => 30]);
    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1, 'group_admin' => 0]);
    $this->product = Fixtures::insert('products', ['EnName' => 'Drill', 'Price' => 24, 'Quantity' => 5, 'ProdStatus' => 1]);
    $this->coupon = Fixtures::insert('coupon_code', [
        'coupon_code' => 'TWOD', 'discount_type' => 2, 'discount' => 2, 'validity' => now()->addDay()->toDateString(),
        'nooftimes' => 5, 'customer_type' => 1, 'status' => 1,
    ]);
});

// Like quotation 10: S$24.00 item + S$7.50 delivery = S$31.50, minus the S$2 coupon = S$29.50
function quotationWithCoupon($test, array $overrides = [])
{
    $id = Fixtures::insert('order_master', $overrides + [
        'user_id' => $test->customer, 'order_type' => 2, 'order_status' => 0, 'quotation_status' => 0, 'order_from' => 0,
        'payable_amount' => 29.50, 'discount_amount' => 2.00, 'discount_id' => $test->coupon, 'tax_collected' => 1.98,
        'shipping_cost' => 7.50, 'bill_country' => 'SG', 'bill_mobile' => '81234567', 'date_entered' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('order_details')->insert(Fixtures::fill('order_details', ['order_id' => $id, 'prod_id' => $test->product, 'prod_name' => 'Drill', 'prod_quantity' => 1, 'prod_unit_price' => 24]));
    DB::table('coupon_code_usage')->insert(['coupon_id' => $test->coupon, 'customer_id' => $test->customer, 'order_id' => $id]);

    return $id;
}

function quotationRow($id)
{
    return DB::table('order_master')->where('order_id', $id)->first();
}

it('keeps the discount while the coupon is still active and valid', function () {
    $id = quotationWithCoupon($this);

    expect(Quotations::dropInvalidCoupon(OrderMaster::where('order_id', $id)->first()))->toBeFalse()
        ->and((float) quotationRow($id)->payable_amount)->toEqual(29.50);
});

it('takes the discount off when the coupon was de-activated, deleted or has expired', function (array $change) {
    $id = quotationWithCoupon($this);
    $change ? DB::table('coupon_code')->where('id', $this->coupon)->update($change) : DB::table('coupon_code')->where('id', $this->coupon)->delete();

    $order = OrderMaster::where('order_id', $id)->first();
    expect(Quotations::dropInvalidCoupon($order))->toBeTrue()
        ->and((float) $order->payable_amount)->toEqual(31.50);

    $row = quotationRow($id);
    expect((float) $row->payable_amount)->toEqual(31.50)
        ->and((float) $row->discount_amount)->toEqual(0.0)
        ->and((int) $row->discount_id)->toBe(0)
        ->and(DB::table('coupon_code_usage')->where('order_id', $id)->count())->toBe(0); // the use is released
})->with([
    'de-activated' => [['status' => 0]],
    'expired' => [['validity' => now()->subDay()->toDateString()]],
    'deleted' => [[]],
]);

it('rounds the new total up to 5 cents, like every order total', function () {
    // 10% coupon of S$3.13 on S$31.32: quoted 28.19 -> 28.20
    $id = quotationWithCoupon($this, ['payable_amount' => 28.20, 'discount_amount' => 3.13]);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);

    Quotations::dropInvalidCoupon(OrderMaster::where('order_id', $id)->first());

    expect((float) quotationRow($id)->payable_amount)->toEqual(31.35);
});

it('never changes a paid quotation', function () {
    $id = quotationWithCoupon($this, ['order_status' => 1, 'quotation_status' => 1]);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);

    expect(Quotations::dropInvalidCoupon(OrderMaster::where('order_id', $id)->first()))->toBeFalse()
        ->and((float) quotationRow($id)->payable_amount)->toEqual(29.50);
});

it('web: Proceed Payment on a quotation with a de-activated coupon shows the full price', function () {
    $id = quotationWithCoupon($this);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);
    $this->actingAs(Customer::find($this->customer), 'web');

    $this->get('/makepayment/' . $id)->assertRedirect('quotations/' . $id . '/pay');

    expect((float) quotationRow($id)->payable_amount)->toEqual(31.50);
});

it('web: the quotation payment page charges the full price', function () {
    $id = quotationWithCoupon($this);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);
    $this->actingAs(Customer::find($this->customer), 'web');

    $this->get('/quotations/' . $id . '/pay')->assertOk()->assertSee('31.50')->assertDontSee('29.50');
});

it('app: makerepayment returns the full price', function () {
    $id = quotationWithCoupon($this);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);

    $response = $this->postJson('/api/makerepayment', ['orderid' => $id, 'customerid' => $this->customer])->assertOk();

    expect((float) str_replace(',', '', (string) $response->json('quotionDetails.0.payable_amount')))->toEqual(31.50);
});

it('web: the quotation details page shows the full price and no discount line', function () {
    $id = quotationWithCoupon($this);
    $this->actingAs(Customer::find($this->customer), 'web');

    // Still active: the discount shows
    $this->get('/quotations/' . $id)->assertOk()->assertSee('Discount(S$2.00)')->assertSee('S$29.50');

    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);

    $this->get('/quotations/' . $id)->assertOk()->assertDontSee('Discount(')->assertSee('S$31.50')->assertDontSee('S$29.50');
});

it('web: the quotations list shows the full price', function () {
    $id = quotationWithCoupon($this);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);
    $this->actingAs(Customer::find($this->customer), 'web');

    $this->get('/quotations')->assertOk()->assertSee('S$31.50')->assertDontSee('S$29.50');
});

it('app: quotationlist returns the full price', function () {
    $id = quotationWithCoupon($this);
    DB::table('coupon_code')->where('id', $this->coupon)->update(['status' => 0]);

    $this->postJson('/api/quotationlist', ['customerid' => $this->customer])->assertOk();

    expect((float) quotationRow($id)->payable_amount)->toEqual(31.50);
});
