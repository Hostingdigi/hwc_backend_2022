<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;

// GET /api/stripepayment: the card page the v1 app opens in a web view. The app only
// knows orderid + apikey going in and /successorder?orderid=..&transactionid=.. coming out.

/** Stripe with one intent in memory; nothing leaves the machine. */
class MobilePageFakeStripe implements \Stripe\HttpClient\ClientInterface
{
    public string $status = 'requires_payment_method';
    public int $created = 0;
    public int $amount = 0;
    public string $orderId = '';
    public ?array $error = null;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        if ($method === 'post' && str_ends_with($absUrl, '/payment_intents')) {
            $this->created++;
            $this->orderId = $params['metadata']['order_id'];
        }
        $this->amount = $params['amount'] ?? $this->amount;

        return [json_encode(['id' => 'pi_page', 'object' => 'payment_intent', 'client_secret' => 'pi_page_secret', 'status' => $this->status,
            'amount' => $this->amount, 'amount_received' => $this->status === 'succeeded' ? $this->amount : 0,
            'last_payment_error' => $this->error, 'metadata' => ['order_id' => $this->orderId]]), 200, []];
    }
}

beforeEach(function () {
    Mail::fake();
    DB::table('paymentmethods')->delete();
    DB::table('paymentsettings')->delete();
    Fixtures::insert('paymentsettings', ['id' => 1, 'currency_type' => 'SGD', 'quotation_expiry_day' => 30]);
    Fixtures::insert('paymentmethods', ['Id' => 3, 'payment_name' => 'Debit / Credit Card', 'payment_mode' => 'test', 'status' => 1,
        'test_api_key' => 'pk_test_fake', 'test_api_signature' => 'sk_test_fake']);
    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1]);
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', ['user_id' => $this->customer, 'prod_id' => 1, 'prod_name' => 'Drill', 'prod_quantity' => 1]));
    $this->stripe = new MobilePageFakeStripe();
    \Stripe\ApiRequestor::setHttpClient($this->stripe);
});

afterEach(fn () => \Stripe\ApiRequestor::setHttpClient(null));

function appOrder($test, array $attributes = [])
{
    $id = Fixtures::insert('order_master', $attributes + ['user_id' => $test->customer, 'order_status' => 0, 'order_type' => 1, 'order_from' => 1,
        'payable_amount' => 62.50, 'pay_method' => 'Native Pay', 'bill_country' => 'SG', 'date_entered' => now(), 'created_at' => now()]);
    Fixtures::insert('order_details', ['order_id' => $id, 'prod_id' => 1, 'prod_name' => 'Drill', 'prod_quantity' => 1, 'prod_unit_price' => 62.50]);

    return $id;
}

function cartLines($test)
{
    return DB::table('cart_details')->where('user_id', $test->customer)->count();
}

it('shows the Stripe form for the stored total and keeps the cart until the order is paid', function (string $method) {
    $id = appOrder($this);

    $this->$method("/api/stripepayment?orderid=$id&apikey=pk_from_app")->assertOk()
        ->assertSee('payment-element', false)->assertSee('S$62.50')->assertSee('pk_test_fake')->assertSee('pi_page_secret')
        ->assertDontSee('sk_test_fake')->assertDontSee('pk_from_app');

    expect($this->stripe->amount)->toBe(6250)->and(cartLines($this))->toBe(1);
})->with(['get', 'post']);

it('sends the app to the success URL it watches for, which marks the order paid', function () {
    $id = appOrder($this);
    $this->get("/api/stripepayment?orderid=$id");
    $this->stripe->status = 'succeeded';

    $this->get("/api/stripepayment?orderid=$id&payment_intent=pi_page&redirect_status=succeeded")
        ->assertRedirect(url('successorder') . "?orderid=$id&transactionid=pi_page");
    $this->get("/successorder?orderid=$id&transactionid=pi_page")->assertOk()->assertJson(['response' => 'success']);

    expect((int) DB::table('order_master')->where('order_id', $id)->value('order_status'))->toBe(1)
        ->and(cartLines($this))->toBe(0)
        ->and($this->stripe->created)->toBe(1);

    // Opened again: no second charge.
    $this->get("/api/stripepayment?orderid=$id")->assertRedirect(url('successorder') . "?orderid=$id&transactionid=pi_page");
    expect($this->stripe->created)->toBe(1);
});

it('shows a failed payment on the page, ready to retry on the same intent', function () {
    $id = appOrder($this);
    $this->get("/api/stripepayment?orderid=$id");
    $this->stripe->error = ['message' => 'Your card was declined.'];

    $this->get("/api/stripepayment?orderid=$id&payment_intent=pi_page&redirect_status=failed")->assertOk()
        ->assertSee('Your card was declined.')->assertSee('payment-element', false);

    expect($this->stripe->created)->toBe(1)->and(cartLines($this))->toBe(1);
});

it('does not offer a second payment while one is processing', function () {
    $id = appOrder($this);
    $this->get("/api/stripepayment?orderid=$id");
    $this->stripe->status = 'processing';

    $this->get("/api/stripepayment?orderid=$id")->assertOk()->assertSee('being processed')->assertDontSee('payment-element', false);
});

it('shows a message, not a form, when the order cannot be paid', function () {
    $this->get('/api/stripepayment?orderid=99999999')->assertNotFound()->assertSee('Order not found.');
    $this->get('/api/stripepayment?orderid=' . appOrder($this, ['order_status' => 4]))->assertOk()->assertSee('cannot be paid online');

    DB::table('paymentmethods')->update(['test_api_key' => 'pk_live_wrong']);
    $this->get('/api/stripepayment?orderid=' . appOrder($this))->assertStatus(503)->assertSee('temporarily unavailable');

    expect($this->stripe->created)->toBe(0)->and(cartLines($this))->toBe(1);
});

it('takes payment for a quotation without marking it paid first, and refuses an expired one', function () {
    $id = appOrder($this, ['order_type' => 2, 'quotation_status' => 0]);
    $this->get("/api/stripepayment?orderid=$id")->assertOk()->assertSee('payment-element', false);
    expect((int) DB::table('order_master')->where('order_id', $id)->value('quotation_status'))->toBe(0);

    $old = appOrder($this, ['order_type' => 2, 'quotation_status' => 0, 'created_at' => now()->subDays(60)]);
    $this->get("/api/stripepayment?orderid=$old")->assertOk()->assertSee('expired')->assertDontSee('payment-element', false);
});
