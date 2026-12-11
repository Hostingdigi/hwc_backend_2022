<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

/*
| Characterization tests: the original mobile app's cart endpoints (CartMobileController).
|
| They pin what the live app receives today (keys, value types and numbers) so the
| controller can be rewritten on top of the shared services without the app noticing.
| Tests named "KNOWN BUG" pin current behaviour that is wrong. When the rewrite fixes
| one, change that test on purpose in the same commit.
|
| The /api routes have no session middleware, so Session::put('cartdata') never
| survives to the next request in production. mobileCartCall() clears the session before
| every call so the tests see the same thing.
*/

beforeEach(function () {
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'taxtitle' => 'GST', 'taxpercentage' => 9]);
    Fixtures::insert('paymentsettings', ['id' => 1, 'discount_percentage' => 0, 'promo_discount_percentage' => 0]);

    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_status' => 1]);
    $this->drill = Fixtures::insert('products', ['EnName' => 'Drill', 'Code' => 'DR-1', 'Price' => 54.50, 'StandardPrice' => 54.50,
        'Weight' => 2, 'Image' => 'drill.jpg', 'MobileImage' => 'drill-m.jpg', 'Color' => 'Red', 'Size' => 'L', 'ShippingBox' => 'B1',
        'Quantity' => 10, 'ProdStatus' => 1]);
    $this->saw = Fixtures::insert('products', ['EnName' => 'Saw', 'Code' => 'SW-1', 'Price' => 20, 'StandardPrice' => 20,
        'Weight' => 1, 'Image' => '', 'Quantity' => 5, 'ProdStatus' => 1]);
    $this->sawBig = Fixtures::insert('product_options', ['Prod' => $this->saw, 'Title' => 'Big', 'Price' => 5]);
});

/** Calls a legacy cart endpoint the way the app does: no session carried over. */
function mobileCartCall($test, string $uri, array $data = [], string $method = 'post')
{
    app('session')->flush();

    return $method === 'get'
        ? $test->getJson($uri . '?' . http_build_query($data))
        : $test->postJson($uri, $data);
}

/** A cart line row, as the add endpoints store it. */
function mobileCartLine($test, int $productId, int $qty, $optionId = 0, ?int $customerId = null): void
{
    DB::table('cart_details')->insert(Fixtures::fill('cart_details', [
        'user_id' => $customerId ?? $test->customer, 'prod_id' => $productId, 'prod_option_id' => $optionId, 'prod_quantity' => $qty,
    ]));
}

/** Rows of the customer's cart, in insert order. */
function mobileCartRows($test, ?int $customerId = null): array
{
    return DB::table('cart_details')->where('user_id', $customerId ?? $test->customer)->orderBy('detail_id')
        ->get(['prod_id', 'prod_option_id', 'prod_option', 'prod_quantity', 'prod_unit_price'])
        ->map(fn ($row) => (array) $row)->all();
}

/** A number as the app receives it: JSON drops ".0", so whole numbers decode as integers. */
function mobileCartNumber(float $value): int|float
{
    return floor($value) == $value ? (int) $value : $value;
}

/** A line as the list endpoints return it (keys productoption / productcode). */
function mobileCartDrillLine($test, int $qty, string $option = '', float $price = 54.5, $optionId = 0): array
{
    return [
        'productId' => $test->drill, 'productName' => 'Drill', 'qty' => $qty, 'price' => mobileCartNumber($price), 'total' => mobileCartNumber($qty * $price),
        'image' => url('/uploads/product/drill-m.jpg'), 'productoption' => $option, 'option_id' => $optionId,
        'weight' => '2.000', 'productWeight' => '2.000', 'productcode' => 'DR-1', 'color' => 'Red', 'size' => 'L', 'shippingbox' => 'B1',
    ];
}

function mobileCartSawBigLine($test, int $qty): array
{
    return [
        'productId' => $test->saw, 'productName' => 'Saw', 'qty' => $qty, 'price' => 25, 'total' => $qty * 25,
        'image' => url('/images/noimage.png'), 'productoption' => 'Big', 'option_id' => $test->sawBig,
        'weight' => '1.000', 'productWeight' => '1.000', 'productcode' => 'SW-1', 'color' => null, 'size' => null, 'shippingbox' => '0',
    ];
}

// ---------------------------------------------------------------------------
// POST /api/cart/add_item  (CartMobileController@addItem)
// ---------------------------------------------------------------------------

describe('cart/add_item', function () {
    it('adds a new line and returns it with the price and total', function () {
        $response = mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->drill, 'qty' => 2])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success',
            'message' => 'Shopping Cart',
            'cartdetails' => [
                'productId' => $this->drill, 'productName' => 'Drill', 'price' => 54.5, 'total' => 109,
                'image' => url('/uploads/product/drill.jpg'), 'option' => '', 'option_id' => 0, 'qty' => 2,
                'weight' => '2.000', 'productWeight' => '2.000', 'code' => 'DR-1', 'color' => 'Red', 'size' => 'L', 'shippingbox' => 'B1',
            ],
        ])->and(mobileCartRows($this))->toBe([
            ['prod_id' => $this->drill, 'prod_option_id' => 0, 'prod_option' => '', 'prod_quantity' => 2, 'prod_unit_price' => '54.50'],
        ]);
    });

    it('adds the quantity to an existing line and returns the combined line', function () {
        mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->drill, 'qty' => 2]);

        $response = mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->drill, 'qty' => 1]);

        expect($response->json('cartdetails'))->toMatchArray(['qty' => 3, 'price' => 54.5, 'total' => 163.5])
            ->and(mobileCartRows($this))->toHaveCount(1)
            ->and(mobileCartRows($this)[0]['prod_quantity'])->toBe(3);
    });

    it('defaults the quantity to 1', function () {
        mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->drill]);

        expect(mobileCartRows($this)[0]['prod_quantity'])->toBe(1);
    });

    it('prices an option line as product price + option price, with the option title', function () {
        $response = mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->saw, 'optionid' => $this->sawBig, 'qty' => 1]);

        expect($response->json('cartdetails'))->toBe([
            'productId' => $this->saw, 'productName' => 'Saw', 'price' => 25, 'total' => 25,
            'image' => url('/images/noimage.png'), 'option' => 'Big', 'option_id' => $this->sawBig, 'qty' => 1,
            'weight' => '1.000', 'productWeight' => '1.000', 'code' => 'SW-1', 'color' => null, 'size' => null, 'shippingbox' => '0',
        ])->and(mobileCartRows($this))->toBe([
            ['prod_id' => $this->saw, 'prod_option_id' => $this->sawBig, 'prod_option' => 'Big', 'prod_quantity' => 1, 'prod_unit_price' => '25.00'],
        ]);
    });

    it('answers "Product is not found" (still response success) for an unknown product', function () {
        $response = mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => 999999])->assertOk();

        expect($response->json())->toBe(['response' => 'success', 'message' => 'Product is not found', 'cartdetails' => []])
            ->and(mobileCartRows($this))->toBe([]);
    });

    it('re-adding a product without option leaves its option lines alone', function () {
        mobileCartLine($this, $this->saw, 1, 0);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);

        mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->saw, 'qty' => 1]);

        expect(array_map(fn ($r) => [$r['prod_option_id'], $r['prod_quantity']], mobileCartRows($this)))
            ->toBe([[0, 2], [$this->sawBig, 1]]);
    });

    it('adds to a line the web stored without option (NULL) instead of adding a second line', function () {
        mobileCartLine($this, $this->drill, 2, null);

        mobileCartCall($this, '/api/cart/add_item', ['customerid' => $this->customer, 'productid' => $this->drill, 'qty' => 1]);

        expect(array_map(fn ($r) => [$r['prod_option_id'], $r['prod_quantity']], mobileCartRows($this)))->toBe([[null, 3]]);
    });
});

// ---------------------------------------------------------------------------
// POST /api/cart/list  (CartMobileController@cartLists)
// ---------------------------------------------------------------------------

describe('cart/list', function () {
    it('lists the lines with totals: prices include tax, so tax is backed out of the subtotal', function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);

        $response = mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer])->assertOk();

        // 163.50 + 25.00 = 188.50 incl. 9% GST: tax 188.50 * 9 / 109 = 15.56, subtotal 172.94
        expect($response->json())->toBe([
            'response' => 'success',
            'message' => 'Shopping Cart',
            'gstText' => 'GST (9.00%)',
            'subtotal_text' => 'w/o GST',
            'subtotal' => '172.94',
            'gst' => 15.56,
            'grandtotal' => '188.50',
            'cartcount' => 2,
            'cartdetails' => [mobileCartDrillLine($this, 3), mobileCartSawBigLine($this, 1)],
        ]);
    });

    it('uses SG when no country_code is sent (same answer as country_code SG)', function () {
        mobileCartLine($this, $this->drill, 3);

        $without = mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer])->json();
        $withSg = mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer, 'country_code' => 'SG'])->json();

        expect($without)->toBe($withSg);
    });

    it('answers an empty cart with zero totals', function () {
        $response = mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer])->assertOk();

        expect($response->json())->toMatchArray([
            'response' => 'success', 'subtotal' => '0.00', 'grandtotal' => '0.00', 'cartcount' => 0, 'cartdetails' => [],
        ]);
    });

    it('leaves out lines whose product is out of stock, but keeps them in the cart', function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
        DB::table('products')->where('Id', $this->drill)->update(['Quantity' => 0]);

        $response = mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer]);

        expect($response->json('cartcount'))->toBe(1)
            ->and($response->json('cartdetails'))->toBe([mobileCartSawBigLine($this, 1)])
            ->and($response->json('grandtotal'))->toBe('25.00')
            ->and(mobileCartRows($this))->toHaveCount(2);
    });

    it('KNOWN BUG: a line without option after an option line gets that option title and price', function () {
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
        mobileCartLine($this, $this->drill, 1);

        $response = mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer]);

        // Drill should be 54.50 with no option; $optionprice / $prodoption are not reset per line.
        expect($response->json('cartdetails.1'))->toMatchArray(['productName' => 'Drill', 'productoption' => 'Big', 'price' => 59.5, 'total' => 59.5])
            ->and($response->json('grandtotal'))->toBe('84.50');
    });

    it('KNOWN BUG: a cart line whose product was deleted makes the whole cart fail (500)', function () {
        mobileCartLine($this, $this->drill, 1);
        DB::table('products')->where('Id', $this->drill)->delete();

        mobileCartCall($this, '/api/cart/list', ['customerid' => $this->customer])->assertStatus(500);
    });

    it('KNOWN ISSUE: returns any customer\'s cart for the customerid sent (no authentication)', function () {
        $other = Fixtures::insert('customer_master', ['cust_email' => 'other@example.test', 'cust_status' => 1]);
        mobileCartLine($this, $this->drill, 1, 0, $other);

        expect(mobileCartCall($this, '/api/cart/list', ['customerid' => $other])->json('cartcount'))->toBe(1);
    });
});

// ---------------------------------------------------------------------------
// POST /api/shoppingcart  (CartMobileController@shoppingcart)
// ---------------------------------------------------------------------------

describe('shoppingcart', function () {
    it('lists the lines keyed by customer id, with the old totals', function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);

        $response = mobileCartCall($this, '/api/shoppingcart', ['customerid' => $this->customer])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success',
            'message' => 'Shopping Cart',
            'cartdetails' => [(string) $this->customer => [mobileCartDrillLine($this, 3), mobileCartSawBigLine($this, 1)]],
            // KNOWN BUG: subtotal is tax-inclusive, then 7% "GST" is added on top: 188.50 * 7% = 13.20 (rounded from 13.195)
            'subtotal' => '188.50',
            'gst' => '13.20',
            'grandtotal' => '201.70',
            // KNOWN BUG: the counter starts at 1, so it is one more than the number of lines
            'cartcount' => 3,
        ]);
    });

    it('answers an empty cart with an empty list under the customer id and cartcount 0', function () {
        $response = mobileCartCall($this, '/api/shoppingcart', ['customerid' => $this->customer])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => [(string) $this->customer => []],
            'subtotal' => '0.00', 'gst' => '0.00', 'grandtotal' => '0.00', 'cartcount' => 0,
        ]);
    });
});

// ---------------------------------------------------------------------------
// POST /api/cart/update  (CartMobileController@updateItem)
// ---------------------------------------------------------------------------

describe('cart/update', function () {
    beforeEach(function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
    });

    it('sets the quantity of the line and returns the whole cart', function () {
        $response = mobileCartCall($this, '/api/cart/update', ['customerid' => $this->customer, 'products' => $this->drill, 'quantities' => 4])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success',
            'message' => 'Shopping Cart',
            'subtotal' => '243.00',
            // KNOWN BUG: without country_code the label is the old "GST(7%)" and 7% is added on top of tax-inclusive prices
            'gstText' => 'GST(7%)',
            'gst' => '17.01',
            'grandtotal' => '260.01',
            'cartcount' => 2,
            'cartdetails' => [mobileCartDrillLine($this, 4), mobileCartSawBigLine($this, 1)],
        ])->and(mobileCartRows($this)[0])->toMatchArray(['prod_quantity' => 4, 'prod_unit_price' => '54.50']);
    });

    it('KNOWN BUG: with country_code, adds the tax-inclusive GST part on top again', function () {
        $response = mobileCartCall($this, '/api/cart/update', ['customerid' => $this->customer, 'products' => $this->drill, 'quantities' => 4, 'country_code' => 'SG']);

        // 243.00 * 9 / 109 = 20.06 is the GST already inside 243.00, yet the grand total adds it
        expect($response->json())->toMatchArray([
            'subtotal' => '243.00', 'gstText' => 'GST (9.00%)', 'gst' => '20.06', 'grandtotal' => '263.06',
        ]);
    });

    it('updates the option line when optionid is sent', function () {
        mobileCartCall($this, '/api/cart/update', ['customerid' => $this->customer, 'products' => $this->saw, 'optionid' => $this->sawBig, 'quantities' => 3]);

        expect(mobileCartRows($this)[1])->toMatchArray(['prod_option_id' => $this->sawBig, 'prod_quantity' => 3, 'prod_unit_price' => '25.00']);
    });

    it('answers "Product is not found" for a product not in the cart and changes nothing', function () {
        $before = mobileCartRows($this);

        $response = mobileCartCall($this, '/api/cart/update', ['customerid' => $this->customer, 'products' => 999999, 'quantities' => 4]);

        expect($response->json('message'))->toBe('Product is not found')
            ->and($response->json('cartcount'))->toBe(2)
            ->and(mobileCartRows($this))->toBe($before);
    });
});

// ---------------------------------------------------------------------------
// POST /api/updateshoppingcart  (CartMobileController@updateshoppingcart)
// ---------------------------------------------------------------------------

describe('updateshoppingcart', function () {
    beforeEach(function () {
        mobileCartLine($this, $this->drill, 4);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
    });

    it('sets quantities from comma separated lists and returns the cart keyed by customer id', function () {
        $response = mobileCartCall($this, '/api/updateshoppingcart', [
            'customerid' => $this->customer, 'products' => $this->drill . ',' . $this->saw, 'quantities' => '3,2',
        ])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success', 'message' => 'Shopping Cart',
            'cartdetails' => [(string) $this->customer => [mobileCartDrillLine($this, 3), mobileCartSawBigLine($this, 2)]],
        ])->and(array_column(mobileCartRows($this), 'prod_quantity'))->toBe([3, 2]);
    });

    it('KNOWN BUG: quantities are matched by position in the cart, not by position in the products list', function () {
        // Only the saw (2nd cart line) is sent; its quantity is read from quantities[1], which does not exist.
        mobileCartCall($this, '/api/updateshoppingcart', ['customerid' => $this->customer, 'products' => (string) $this->saw, 'quantities' => '5']);

        expect(array_column(mobileCartRows($this), 'prod_quantity'))->toBe([4, 1]);
    });

    it('sets the quantity of that option line only, not the other options of the product', function () {
        mobileCartLine($this, $this->saw, 1, null); // the saw again, without option (as the web stores it)

        // Cart order: drill, saw Big, saw (no option); only the saw without option changes.
        mobileCartCall($this, '/api/updateshoppingcart', ['customerid' => $this->customer, 'products' => (string) $this->saw, 'quantities' => '4,1,3'])->assertOk();

        expect(array_map(fn ($r) => [$r['prod_option_id'], $r['prod_quantity']], mobileCartRows($this)))
            ->toBe([[0, 4], [$this->sawBig, 1], [null, 3]]);
    });

    it('returns the cart unchanged when products or quantities are missing', function (array $data) {
        $response = mobileCartCall($this, '/api/updateshoppingcart', ['customerid' => $this->customer] + $data)->assertOk();

        expect($response->json('cartdetails'))->toBe([(string) $this->customer => [mobileCartDrillLine($this, 4), mobileCartSawBigLine($this, 1)]])
            ->and(array_column(mobileCartRows($this), 'prod_quantity'))->toBe([4, 1]);
    })->with([
        'no products' => [['quantities' => '3,2']],
        'no quantities' => [['products' => '1,2']],
        'neither' => [[]],
    ]);
});

// ---------------------------------------------------------------------------
// POST /api/addtoshoppingcart  (CartMobileController@addtoshoppingcart)
// ---------------------------------------------------------------------------

describe('addtoshoppingcart', function () {
    it('adds a line (option id stored as NULL) and returns it keyed by customer id', function () {
        $response = mobileCartCall($this, '/api/addtoshoppingcart', ['customerid' => $this->customer, 'productid' => $this->drill])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success', 'message' => 'Shopping Cart',
            'cartdetails' => [(string) $this->customer => [[
                'productId' => $this->drill, 'productName' => 'Drill', 'qty' => 1, 'price' => 54.5, 'total' => 54.5,
                'image' => url('/uploads/product/drill.jpg'), 'option' => '', 'option_id' => null,
                'weight' => '2.000', 'productWeight' => '2.000', 'code' => 'DR-1', 'color' => 'Red', 'size' => 'L', 'shippingbox' => 'B1',
            ]]],
        ])->and(mobileCartRows($this))->toBe([
            ['prod_id' => $this->drill, 'prod_option_id' => null, 'prod_option' => '', 'prod_quantity' => 1, 'prod_unit_price' => '54.50'],
        ]);
    });

    it('adds to the line already in the cart and returns the combined line', function () {
        mobileCartCall($this, '/api/addtoshoppingcart', ['customerid' => $this->customer, 'productid' => $this->drill, 'qty' => 2]);
        $response = mobileCartCall($this, '/api/addtoshoppingcart', ['customerid' => $this->customer, 'productid' => $this->drill, 'qty' => 1]);

        expect(array_column(mobileCartRows($this), 'prod_quantity'))->toBe([3])
            ->and($response->json('cartdetails.' . $this->customer . '.0'))->toMatchArray(['qty' => 3, 'price' => 54.5, 'total' => 163.5]);
    });

    it('adds to a line the app stored with option 0, and keeps other options apart', function () {
        mobileCartLine($this, $this->saw, 2, 0);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);

        mobileCartCall($this, '/api/addtoshoppingcart', ['customerid' => $this->customer, 'productid' => $this->saw, 'qty' => 1]);

        expect(array_map(fn ($r) => [$r['prod_option_id'], $r['prod_quantity']], mobileCartRows($this)))
            ->toBe([[0, 3], [$this->sawBig, 1]]);
    });
});

// ---------------------------------------------------------------------------
// POST /api/cart/remove  (CartMobileController@removeItem)
// ---------------------------------------------------------------------------

describe('cart/remove', function () {
    it('removes the matching option line and returns the remaining lines as a flat list', function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);

        $response = mobileCartCall($this, '/api/cart/remove', ['customerId' => $this->customer, 'productId' => $this->saw, 'optionId' => $this->sawBig])->assertOk();

        expect($response->json())->toBe([
            'response' => 'success', 'message' => 'Product has been removed', 'cartdetails' => [mobileCartDrillLine($this, 3)],
        ])->and(mobileCartRows($this))->toHaveCount(1);
    });

    it('removes a line stored with a NULL option when no optionId is sent', function () {
        mobileCartLine($this, $this->drill, 1, null);

        $response = mobileCartCall($this, '/api/cart/remove', ['customerId' => $this->customer, 'productId' => $this->drill]);

        expect($response->json())->toBe(['response' => 'success', 'message' => 'Product has been removed', 'cartdetails' => []])
            ->and(mobileCartRows($this))->toBe([]);
    });

    it('removes only one line when the product is in the cart twice', function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->drill, 1, null);

        $response = mobileCartCall($this, '/api/cart/remove', ['customerId' => $this->customer, 'productId' => $this->drill]);

        expect($response->json('cartdetails'))->toBe([mobileCartDrillLine($this, 1, '', 54.5, null)])
            ->and(mobileCartRows($this))->toHaveCount(1);
    });

    it('answers "Product is not found" with an empty list when nothing matches', function () {
        mobileCartLine($this, $this->drill, 3);

        $response = mobileCartCall($this, '/api/cart/remove', ['customerId' => $this->customer, 'productId' => 999999]);

        expect($response->json())->toBe(['response' => 'success', 'message' => 'Product is not found', 'cartdetails' => []])
            ->and(mobileCartRows($this))->toHaveCount(1);
    });
});

// ---------------------------------------------------------------------------
// GET /api/removeshoppingcartitem  (CartMobileController@removeshoppingcartitem)
// ---------------------------------------------------------------------------

describe('removeshoppingcartitem', function () {
    it('removes every line of the product, whatever the option, and returns the rest keyed by customer id', function () {
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
        mobileCartLine($this, $this->saw, 2, 0);

        $response = mobileCartCall($this, '/api/removeshoppingcartitem', ['customerid' => $this->customer, 'productid' => $this->saw], 'get')->assertOk();

        expect($response->json())->toBe([
            'response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => [(string) $this->customer => [mobileCartDrillLine($this, 3)]],
        ])->and(mobileCartRows($this))->toHaveCount(1);
    });

    it('with optionid, removes only that option line', function () {
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
        mobileCartLine($this, $this->saw, 2, null);

        mobileCartCall($this, '/api/removeshoppingcartitem', ['customerid' => $this->customer, 'productid' => $this->saw, 'optionid' => $this->sawBig], 'get')->assertOk();
        expect(array_column(mobileCartRows($this), 'prod_option_id'))->toBe([null]);

        mobileCartCall($this, '/api/removeshoppingcartitem', ['customerid' => $this->customer, 'productid' => $this->saw, 'optionid' => 0], 'get')->assertOk();
        expect(mobileCartRows($this))->toBe([]);
    });

    it('answers cartdetails "" (a string) once the cart is empty', function () {
        mobileCartLine($this, $this->drill, 3);

        $response = mobileCartCall($this, '/api/removeshoppingcartitem', ['customerid' => $this->customer, 'productid' => $this->drill], 'get');

        expect($response->json())->toBe(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => ''])
            ->and(mobileCartRows($this))->toBe([]);
    });
});

// ---------------------------------------------------------------------------
// POST /api/clearshoppingcart, /api/clearcustomershoppingcart
// ---------------------------------------------------------------------------

describe('clearshoppingcart / clearcustomershoppingcart', function () {
    it('empties only this customer\'s cart', function (string $uri) {
        $other = Fixtures::insert('customer_master', ['cust_email' => 'other@example.test', 'cust_status' => 1]);
        mobileCartLine($this, $this->drill, 3);
        mobileCartLine($this, $this->saw, 1, $this->sawBig);
        mobileCartLine($this, $this->drill, 1, 0, $other);

        $response = mobileCartCall($this, $uri, ['customerid' => $this->customer])->assertOk();

        expect($response->json())->toBe(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => [(string) $this->customer => []]])
            ->and(mobileCartRows($this))->toBe([])
            ->and(mobileCartRows($this, $other))->toHaveCount(1);
    })->with(['/api/clearshoppingcart', '/api/clearcustomershoppingcart']);
});
