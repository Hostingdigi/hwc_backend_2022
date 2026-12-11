<?php

use App\Models\CartDetail;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// The web and the v1 app share one cart per customer (cart_details). These pin the
// points where they meet: "no option" stored as NULL (web) or 0 (app), and a cart
// changed in the app while the customer is on the web payment page.

beforeEach(function () {
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'taxtitle' => 'GST', 'taxpercentage' => 9]);
    Fixtures::insert('paymentsettings', ['id' => 1, 'discount_percentage' => 0, 'promo_discount_percentage' => 0]);

    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1]);
    $this->drill = Fixtures::insert('products', ['EnName' => 'Drill', 'Code' => 'DR-1', 'Price' => 54.50, 'StandardPrice' => 54.50,
        'Weight' => 2, 'Quantity' => 10, 'ProdStatus' => 1]);
});

function sharedCartLine(int $customerId, int $productId, int $qty, $optionId): int
{
    return DB::table('cart_details')->insertGetId(Fixtures::fill('cart_details', [
        'user_id' => $customerId, 'prod_id' => $productId, 'prod_option_id' => $optionId, 'prod_quantity' => $qty,
    ]));
}

it('forOption treats NULL and 0 as "no option"', function () {
    sharedCartLine($this->customer, $this->drill, 1, null);
    sharedCartLine($this->customer, $this->drill, 1, 0);
    sharedCartLine($this->customer, $this->drill, 1, 7);

    expect(CartDetail::forCustomer($this->customer)->forOption(null)->count())->toBe(2)
        ->and(CartDetail::forCustomer($this->customer)->forOption(0)->count())->toBe(2)
        ->and(CartDetail::forCustomer($this->customer)->forOption('')->count())->toBe(2)
        ->and(CartDetail::forCustomer($this->customer)->forOption(7)->count())->toBe(1);
});

it('web add-to-cart adds to the line the app stored with option 0', function () {
    sharedCartLine($this->customer, $this->drill, 2, 0);
    $this->actingAs(Customer::find($this->customer), 'web');

    $this->post('/addtocart', ['productId' => $this->drill, 'qty' => 1])->assertJson(['status' => true]);

    expect(DB::table('cart_details')->where('user_id', $this->customer)->pluck('prod_quantity')->all())->toBe([3]);
});

it('the signature changes when the cart changes', function () {
    $line = sharedCartLine($this->customer, $this->drill, 2, 0);
    $before = CartDetail::signature($this->customer);

    expect(CartDetail::signature($this->customer))->toBe($before);

    DB::table('cart_details')->where('detail_id', $line)->update(['prod_quantity' => 3]);
    expect(CartDetail::signature($this->customer))->not->toBe($before);
});

it('web payment sends the customer back to the place-order page when the cart changed since', function (string $uri) {
    sharedCartLine($this->customer, $this->drill, 2, 0);
    Fixtures::insert('session_cart', ['cust_id' => $this->customer, 'billinginfo' => json_encode(['ship_country' => 'SG']),
        'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs(Customer::find($this->customer), 'web');

    // Totals worked out for this cart; then the app adds an item.
    $signature = CartDetail::signature($this->customer);
    sharedCartLine($this->customer, $this->drill, 1, 5);

    // A Singapore mobile number, so Atome gets past its own eligibility check to the cart check.
    $billing = ['ship_country' => 'SG', 'bill_country' => 'SG', 'bill_mobile' => '81234567'];
    $this->withSession(['billinginfo' => $billing, 'deliverymethod' => '1', 'checkout_cart_signature' => $signature])
        ->get($uri)
        ->assertRedirect('placeorder')
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'Your cart has changed'));

    expect(DB::table('order_master')->where('user_id', $this->customer)->count())->toBe(0);
})->with(['/stripe', '/paypal', '/atome']);
