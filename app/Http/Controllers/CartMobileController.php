<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartDetail;
use App\Models\Country;
use App\Models\Couponcode;
use App\Models\CouponCodeUsage;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\OrderDetails;
use App\Models\OrderMaster;
use App\Models\PaymentMethods;
use App\Models\PaymentSettings;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductOptions;
use App\Models\Settings;
use App\Models\ShippingMethods;
use App\Services\CartServices;
use Illuminate\Support\Facades\DB;
use App\Services\MobileCheckoutQuote;
use App\Services\OrderLines;
use App\Services\PaymentVerifier;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\StripeConfig;
use App\Services\Payments\StripePayments;
use App\Services\Quotations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Stripe;
use App\Models\CategoryShippingCharge;
use App\Models\Category;

class CartMobileController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    protected $cartServices = null;

    protected $mobileCheckoutQuote;

    public function __construct(CartServices $cartServices, MobileCheckoutQuote $mobileCheckoutQuote)
    {
        $this->cartServices = $cartServices;
        $this->mobileCheckoutQuote = $mobileCheckoutQuote;
    }

    protected $orderStatus = [
        '0' => 'Payment Pending',
        '1' => 'Paid, Shipping Pending',
        '2' => 'Shipped',
        '3' => 'Shipped',
        '4' => 'Delivered',
        '5' => 'On The Way To You',
        '6' => 'Partially Delivered',
        '7' => 'Partially Refunded',
        '8' => 'Fully Refunded',
        '9' => 'Ready For Collection',
    ];

    /**
     * The cart lines the original app endpoints list, from cart_details. Lines
     * whose product is out of stock are left out.
     *
     * The responses are pinned by tests/Feature/Mobile/MobileCartTest.php,
     * including two KNOWN BUGs kept until each is fixed together with its test:
     *  - a line without an option shows the title and price of the option line
     *    before it ($optionPrice / $optionTitle carry over between lines);
     *  - a product deleted while in the cart makes the endpoint fail (500).
     *
     * $zeroOptionId: cart/list sends 0 for "no option", the others send the
     * stored value (0 or null). $rows: how many cart_details rows were read.
     */
    private function legacyCartLines($customerId, bool $zeroOptionId = false, ?int &$rows = null): array
    {
        $cartRows = DB::table('cart_details')->where('user_id', $customerId)->get();
        $rows = count($cartRows);

        $price = new Price();
        $lines = [];
        $optionPrice = 0;
        $optionTitle = '';

        foreach ($cartRows as $row) {
            $product = Product::where('Id', $row->prod_id)->first();
            if (!($product->Quantity > 0)) {
                continue;
            }

            $optionId = $zeroOptionId ? (!empty($row->prod_option_id) ? $row->prod_option_id : 0) : $row->prod_option_id;
            if ($optionId > 0 && ($option = ProductOptions::where('Id', $optionId)->first())) {
                $optionPrice = $price->getOptionPrice($row->prod_id, $optionId);
                $optionTitle = $option->Title;
            }

            $unitPrice = $price->getDiscountPrice($row->prod_id) + $optionPrice;

            $lines[] = [
                'productId' => $row->prod_id,
                'productName' => $product->EnName,
                'qty' => $row->prod_quantity,
                'price' => $unitPrice,
                'total' => $row->prod_quantity * $unitPrice,
                'image' => $this->legacyCartImage($product),
                'productoption' => $optionTitle,
                'option_id' => $optionId,
                'weight' => $product->Weight,
                'productWeight' => $product->Weight,
                'productcode' => $product->Code,
                'color' => $product->Color,
                'size' => $product->Size,
                'shippingbox' => $product->ShippingBox,
            ];
        }

        return $lines;
    }

    private function legacyCartImage(Product $product): string
    {
        if ($product->MobileImage != '') {
            return url('/uploads/product') . '/' . $product->MobileImage;
        }

        return $product->Image != '' ? url('/uploads/product') . '/' . $product->Image : url('/images/noimage.png');
    }

    /**
     * The listing keyed by customer id, as shoppingcart, updateshoppingcart and
     * removeshoppingcartitem send it: [] when every line is out of stock.
     */
    private function legacyCartByCustomer($customerId, array $lines, int $rows): array
    {
        if ($rows === 0) {
            return [$customerId => []];
        }

        return $lines ? [$customerId => $lines] : [];
    }

    public function cartLists(Request $request)
    {
        $sesid = $request->customerid;
        $rows = 0;
        $lines = $this->legacyCartLines($sesid, true, $rows);
        if ($rows > 0) {
            Session::put('cartdata', $lines ? [$sesid => $lines] : []);
        }

        $cart = new Cart();
        $country = $request->has('country_code') && !empty($request->country_code) ? trim($request->country_code) : '';
        $country = empty($country) ? 'SG' : $country;
        $subtotal = (float) str_replace(',', '', $cart->getCartSubTotal($sesid));

        // Prices include the country's tax: show the subtotal without it
        $countryDetails = Country::where('countrycode', $country)->first();
        $taxAmount = round((($subtotal * $countryDetails->taxpercentage) / (100 + $countryDetails->taxpercentage)), 2);
        $subtotal = round($subtotal - $taxAmount, 2);

        $taxDetails = $this->cartServices->getTax($subtotal, $country);
        $gst = $taxDetails['taxTotal'];
        $grandtotal = $cart->getGrandTotal($subtotal, $gst);

        return response()->json([
            'response' => 'success',
            'message' => 'Shopping Cart',
            'gstText' => $taxDetails['taxLabel'],
            'subtotal_text' => 'w/o ' . $taxDetails['taxLabelOnly'],
            'subtotal' => number_format($subtotal, 2),
            'gst' => $gst,
            'grandtotal' => $grandtotal,
            'cartcount' => count($lines),
            'cartdetails' => $lines
        ]);
    }

    public function shoppingcart(Request $request)
    {
        $sesid = $request->customerid;
        $rows = 0;
        $lines = $this->legacyCartLines($sesid, false, $rows);
        $cartdata = $this->legacyCartByCustomer($sesid, $lines, $rows);
        if ($rows > 0) {
            Session::put('cartdata', $cartdata);
        }

        $cart = new Cart();
        $subtotal = $cart->getCartSubTotal($sesid);
        // KNOWN BUG (pinned): adds 7% GST on top of tax-inclusive prices
        $gst = $cart->getGST($subtotal);
        $grandtotal = $cart->getGrandTotal($subtotal, $gst);

        // KNOWN BUG (pinned): cartcount is one more than the number of lines
        $cartcount = $rows > 0 ? count($lines) + 1 : 0;

        return response()->json([
            'response' => 'success',
            'message' => 'Shopping Cart',
            'cartdetails' => $cartdata,
            'subtotal' => $subtotal,
            'gst' => $gst,
            'grandtotal' => $grandtotal,
            'cartcount' => $cartcount
        ]);
    }

    public function addItem(Request $request)
    {

        $productid = $request->productid;
        $optionid = $request->has('optionid') ? (!empty($request->optionid) ? $request->optionid : 0) : 0;
        $qty = $request->has('qty') ? $request->qty : 1;
        $sesid = $request->customerid;

        $cartdata = [];
        $cartcount = $exist = $optionprice = 0;
        $prodoption = '';
        $product = Product::where('Id', $productid)->first();
        $message = $product ? 'Shopping Cart' : 'Product is not found';

        if ($product) {

            $cartdata = [
                'productId' => $productid,
                'productName' => $product->EnName,
                'price' => 0,
                'total' => 0,
                'image' => $product->Image ? url('/uploads/product') . '/' . $product->Image : url('/images/noimage.png'),
                'option' => $prodoption,
                'option_id' => $optionid,
                'qty' => $qty,
                'weight' => $product->Weight,
                'productWeight' => $product->Weight,
                'code' => $product->Code,
                'color' => $product->Color,
                'size' => $product->Size,
                'shippingbox' => $product->ShippingBox,
            ];

            // forOption: a line the web added without an option has NULL, not 0.
            $cartProducts = CartDetail::where([['user_id', '=', $sesid], ['prod_id', '=', $productid]])->forOption($optionid)->orderBy('detail_id')->first();

            if ($cartProducts) { //Already product is available

                $qty += $cartProducts->prod_quantity;

                $price = new \App\Models\Price();
                $ses_productprice = $price->getDiscountPrice($productid);

                $optionprice = ($optionid > 0) ? $price->getOptionPrice($productid, $optionid) : 0;
                $ses_productprice = $ses_productprice + $optionprice;

                $cartdata['qty'] = $qty;
                $cartdata['price'] = $ses_productprice;
                $cartdata['total'] = $qty * $ses_productprice;

                // Only this line: the product's other options keep their own quantity and price.
                DB::table('cart_details')->where('detail_id', $cartProducts->detail_id)->update(['prod_quantity' => $qty, 'prod_unit_price' => $ses_productprice]);
            } else { //New product

                $price = new \App\Models\Price();
                $ses_productprice = $price->getDiscountPrice($productid);

                if ($optionid > 0) {
                    $options = ProductOptions::where('Id', $optionid)->first();
                    $optionprice = $price->getOptionPrice($productid, $optionid);
                    $prodoption = $options->Title;
                }

                $ses_productprice = $ses_productprice + $optionprice;
                $ses_total = $qty * $ses_productprice;

                $cartdata['qty'] = $qty;
                $cartdata['price'] = $ses_productprice;
                $cartdata['total'] = $ses_total;
                $cartdata['option'] = $prodoption;

                DB::table('cart_details')->insert(['user_id' => $sesid, 'prod_id' => $productid, 'prod_name' => $product->EnName, 'prod_option' => $prodoption, 'prod_quantity' => $qty, 'prod_unit_price' => $ses_productprice, 'prod_code' => $product->Code, 'Weight' => $product->Weight, 'row_key' => $cartcount, 'prod_option_id' => $optionid]);
            }
        }

        return response()->json(['response' => 'success', 'message' => $message, 'cartdetails' => $cartdata]);
    }

    public function addtoshoppingcart(Request $request)
    {
        $data = [];
        $productid = $request->productid;
        $optionid = $request->optionid;
        $qty = 1;
        if (isset($request->qty)) {
            $qty = $request->qty;
        }

        $cart = $cartdata = [];
        $cartcount = 0;
        $optionprice = 0;
        $prodoption = '';
        $sesid = $request->customerid;
        $product = Product::where('Id', '=', $productid)->first();
        if ($product) {
            $price = new \App\Models\Price();
            $ses_productprice = $price->getDiscountPrice($productid);

            if ($optionid > 0) {
                $options = ProductOptions::where('Id', '=', $optionid)->first();
                $optionprice = $price->getOptionPrice($productid, $optionid);
                $prodoption = $options->Title;
            }

            $ses_productprice = $ses_productprice + $optionprice;

            // The product + option already in the cart (from the app or the web, which stores
            // "no option" as NULL instead of 0): add to that line instead of starting a second one.
            // (This used to look in the session, which the API never has, so it always added a line.)
            $existing = CartDetail::where([['user_id', '=', $sesid], ['prod_id', '=', $productid]])->forOption($optionid)->orderBy('detail_id')->first();
            $ses_qty = $existing ? $existing->prod_quantity + $qty : $qty;

            $cart['productId'] = $productid;
            $cart['productName'] = $product->EnName;
            $cart['qty'] = $ses_qty;
            $cart['price'] = $ses_productprice;
            $cart['total'] = $ses_qty * $ses_productprice;
            $cart['image'] = $product->Image;
            $cart['option'] = $prodoption;
            $cart['option_id'] = $optionid;
            $cart['weight'] = $product->Weight;
            $cart['productWeight'] = $product->Weight;
            $cart['code'] = $product->Code;
            $cart['color'] = $product->Color;
            $cart['size'] = $product->Size;
            $cart['shippingbox'] = $product->ShippingBox;
            if ($product->Image) {
                $cart['image'] = url('/uploads/product') . '/' . $product->Image;
            } else {
                $cart['image'] = url('/images/noimage.png');
            }
            $cartdata[$sesid][] = $cart;

            if ($existing) {
                DB::table('cart_details')->where('detail_id', $existing->detail_id)->update(['prod_quantity' => $ses_qty, 'prod_unit_price' => $ses_productprice]);
            } else {
                DB::table('cart_details')->insert(array('user_id' => $sesid, 'prod_id' => $productid, 'prod_name' => $product->EnName, 'prod_option' => $prodoption, 'prod_quantity' => $ses_qty, 'prod_unit_price' => $ses_productprice, 'prod_code' => $product->Code, 'Weight' => $product->Weight, 'row_key' => $cartcount, 'prod_option_id' => $optionid));
            }
            Session::put('cartdata', $cartdata);
        }

        return response()->json(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => $cartdata]);
    }

    public function removeshoppingcartitem(Request $request)
    {
        $sesid = $request->customerid;
        // With optionid (0 = the line without option), only that line goes. Without it the app
        // does not say which line, so every line of the product goes (the original behaviour).
        CartDetail::where([['user_id', '=', $sesid], ['prod_id', '=', $request->productid]])
            ->when($request->has('optionid'), fn($q) => $q->forOption($request->optionid))
            ->delete();

        $lines = $this->legacyCartLines($sesid);
        if (!$lines) {
            Session::forget('cartdata');

            return response()->json(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => '']);
        }

        Session::put('cartdata', [$sesid => $lines]);

        return response()->json(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => [$sesid => $lines]]);
    }

    public function updateItem(Request $request)
    {
        $sesid = $request->customerid;
        $productid = $request->products;
        $qty = !empty($request->quantities) ? $request->quantities : 1;
        $optionid = !empty($request->optionid) ? $request->optionid : 0;
        $message = 'Shopping Cart';

        $line = CartDetail::where([['user_id', '=', $sesid], ['prod_id', '=', $productid]])->forOption($optionid)->orderBy('detail_id')->first();

        if ($line) {
            $price = new Price();
            $unitPrice = $price->getDiscountPrice($productid) + (($optionid > 0) ? $price->getOptionPrice($productid, $optionid) : 0);
            DB::table('cart_details')->where('detail_id', $line->detail_id)->update(['prod_quantity' => $qty, 'prod_unit_price' => $unitPrice]);
        } else {
            $message = 'Product is not found';
        }

        $rows = 0;
        $lines = $this->legacyCartLines($sesid, false, $rows);
        if ($rows > 0) {
            Session::put('cartdata', $lines ? [$sesid => $lines] : []);
        }

        $cart = new Cart();
        $country = $request->has('country_code') && !empty($request->country_code) ? trim($request->country_code) : '';
        $country = empty($country) ? 'SG' : $country;
        $subtotal = (float) str_replace(',', '', $cart->getCartSubTotal($sesid));

        // Prices include the country's tax: show the subtotal without it
        $countryDetails = Country::where('countrycode', $country)->first();
        $taxAmount = round((($subtotal * $countryDetails->taxpercentage) / (100 + $countryDetails->taxpercentage)), 2);
        $subtotal = round($subtotal - $taxAmount, 2);

        $taxDetails = $this->cartServices->getTax($subtotal, $country);
        $gst = $taxDetails['taxTotal'];
        $grandtotal = $cart->getGrandTotal($subtotal, $gst);

        return response()->json([
            'response' => 'success',
            'message' => $message,
            'subtotal' => $subtotal,
            'gstText' => $taxDetails['taxLabel'],
            'gst' => $gst,
            'grandtotal' => $grandtotal,
            'cartcount' => count($lines),
            'cartdetails' => $lines
        ]);
    }

    public function updateshoppingcart(Request $request)
    {
        $sesid = $request->customerid;
        // Without products / quantities nothing is changed and the cart is returned as it is
        // (a missing "products" used to end in a 500).
        $products = $request->products ? explode(',', $request->products) : [];
        $quantities = $request->quantities ? explode(',', $request->quantities) : [];

        // KNOWN BUG (pinned): the n-th quantity goes to the n-th line in the cart,
        // not to the n-th entry in "products"
        foreach ($this->legacyCartLines($sesid) as $x => $line) {
            if (in_array($line['productId'], $products) && isset($quantities[$x]) && $line['qty'] != $quantities[$x]) {
                // Only this line's option: the product's other options keep their own quantity.
                CartDetail::where([['user_id', '=', $sesid], ['prod_id', '=', $line['productId']]])
                    ->forOption($line['option_id'])
                    ->update(['prod_quantity' => $quantities[$x]]);
            }
        }

        $rows = 0;
        $lines = $this->legacyCartLines($sesid, false, $rows);
        $cartdata = $this->legacyCartByCustomer($sesid, $lines, $rows);
        Session::put('cartdata', $cartdata);

        return response()->json(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => $cartdata]);
    }

    public function removeItem(Request $request)
    {
        $sesid = $request->customerId;
        $optionId = $request->has('optionId') && !empty($request->optionId) ? $request->optionId : 0;
        $where = [['user_id', '=', $sesid], ['prod_id', '=', $request->productId]];

        $line = CartDetail::where($where)->forOption($optionId)->orderBy('detail_id')->first();

        if (!$line) {
            return response()->json(['response' => 'success', 'message' => 'Product is not found', 'cartdetails' => []]);
        }

        DB::table('cart_details')->where('detail_id', $line->detail_id)->delete();

        return response()->json(['response' => 'success', 'message' => 'Product has been removed', 'cartdetails' => $this->legacyCartLines($sesid)]);
    }

    public function clearshoppingcart(Request $request)
    {
        $sesid = $request->customerid;
        DB::table('cart_details')->where('user_id', '=', $sesid)->delete();
        Session::forget('cartdata');

        return response()->json(['response' => 'success', 'message' => 'Shopping Cart', 'cartdetails' => [$sesid => []]]);
    }

    public function clearcustomershoppingcart(Request $request)
    {
        return $this->clearshoppingcart($request);
    }
    public function ListShippingmethods(Request $request)
    {

        $countrycode = $request->countrycode;
        $shippingType = $countrycode != 'SG' ? 1 : 0;

        $shipmethods = ShippingMethods::select(['Id as id', 'EnName as name', 'Price as price', 'FreeShipAvailable as freeshippingavailable', 'FreeShipCost as freeshipcost'])->where([['Status', '=', '1'], ['shipping_type', '=', $shippingType]])->orderBy('DisplayOrder', 'ASC')->get();
        $subTotal = 0;
        if ($countrycode == 'SG') {
            $cartdetails = DB::table('cart_details')->where('user_id', $request->customer_id)->get();
            $price = new \App\Models\Price();

            foreach ($cartdetails as $cartItem) {
                $productprice = $price->getDiscountPrice($cartItem->prod_id);
                $total = $productprice * $cartItem->prod_quantity;

                if ($cartItem->prod_option_id > 0) {
                    $optionprice = $price->getOptionPrice($cartItem->prod_id, $cartItem->prod_option_id) * $cartItem->prod_quantity;
                    $total += $optionprice;
                }
                $subTotal += $total;
            }

            $freeShipmethods = $shipmethods->filter(function ($item) {
                return $item->freeshippingavailable == 1;
            })->values();

            if (!empty($freeShipmethods) && $subTotal > $freeShipmethods[0]->freeshipcost) {
                $shipmethods = $shipmethods->filter(function ($item) {
                    return $item->id != 6;
                })->values();
            } else {
                $shipmethods = $shipmethods->filter(function ($item) {
                    return $item->id != 5;
                })->values();
            }
        }

        return response()->json(['ss' => $subTotal, 'response' => 'success', 'message' => 'Shipping Methods', 'shippingmethods' => $shipmethods]);
    }

    public function shippingmethods(Request $request)
    {
        $countrycode = $request->countrycode;
        $data = $shippingmenthods = [];
        if ($countrycode != 'SG' && $countrycode != '') {
            $shipmethods = ShippingMethods::where('Status', '=', '1')->where('shipping_type', '=', '1')->orderBy('DisplayOrder', 'ASC')->get();
        } else {
            $shipmethods = ShippingMethods::where('Status', '=', '1')->where('shipping_type', '=', '0')->orderBy('DisplayOrder', 'ASC')->get();
        }
        if ($shipmethods) {
            $x = 0;
            foreach ($shipmethods as $shipmethod) {
                $shippingmenthods[$x]['id'] = $shipmethod->Id;
                $shippingmenthods[$x]['name'] = $shipmethod->EnName;
                $shippingmenthods[$x]['price'] = $shipmethod->Price;
                $shippingmenthods[$x]['freeshippingavailable'] = $shipmethod->FreeShipAvailable;
                $shippingmenthods[$x]['freeshipcost'] = $shipmethod->FreeShipCost;
                ++$x;
            }
            $data = response()->json(['response' => 'success', 'message' => 'Shipping Methods', 'shippingmethods' => $shippingmenthods]);
        } else {
            $data = response()->json(['response' => 'success', 'message' => 'Shipping Methods', 'shippingmethods' => '']);
        }
        return $data;
    }

    public function paymethods(Request $request)
    {
        $type = $request->type;
        $data = $paymentmenthods = [];
        if ($type == 2) {
            $paymethods = PaymentMethods::available()->where('Id', '!=', 5)->where('status', '=', '1')->whereIn('type', [1, 2])->get();
        } else if ($type == 3) {
            $paymethods = PaymentMethods::available()->where('Id', '!=', 5)->where('status', '=', '1')->whereIn('type', [1, 3])->get();
        } else {
            return response()->json(['response' => 'Error', 'message' => 'Type is empty']);
        }

        if ($paymethods) {
            $x = 0;
            foreach ($paymethods as $paymethod) {
                $paymentmenthods[$x]['id'] = $paymethod->Id;
                $paymentmenthods[$x]['name'] = $paymethod->payment_name;
                $paymentmenthods[$x]['mode'] = $paymethod->payment_mode;
                $paymentmenthods[$x]['testing_url'] = $paymethod->testing_url;
                $paymentmenthods[$x]['live_url'] = $paymethod->live_url;
                $paymentmenthods[$x]['api_key'] = $paymethod->api_key;
                // api_signature holds the gateway SECRET (Stripe secret key, PayPal client
                // secret, Atome secret) and was sent to anyone calling this endpoint. The
                // field stays so the response shape is unchanged, but it is always empty.
                $paymentmenthods[$x]['api_signature'] = '';
                // $paymentmenthods[$x]['api_signature'] = $paymethod->api_signature;

                if ($paymethod->Id == 3) {
                    $paymentmenthods[$x]['test_api_key'] = $paymethod->test_api_key;
                    $paymentmenthods[$x]['test_api_signature'] = '';
                    // $paymentmenthods[$x]['test_api_signature'] = $paymethod->test_api_signature;
                }

                ++$x;
            }
            $data = response()->json(['response' => 'success', 'message' => 'Payment Methods', 'paymentmenthods' => $paymentmenthods]);
        } else {
            $data = response()->json(['response' => 'success', 'message' => 'Payment Methods', 'paymentmenthods' => '']);
        }
        return $data;
    }

    public function createorder(Request $request)
    {
        $data = [];
        $shipcountryname = $billcountryname = '';
        $orderincid = $orderid = $taxValue = 0;
        $orderinfo = $request->orderinfo;

        if ($orderinfo) {
            $orderinfo = $orderinfo[0];
            $userid = $orderinfo['customer_id'];

            $billinginfo = $orderinfo['billing'][0];
            $shippinginfo = $orderinfo['shipping'][0];
            //$carddetails = $orderinfo['carddetails'][0];

            $guestCheckout = $userid <= 0;
            if ($guestCheckout) {
                $chkcustomer = Customer::where('cust_email', '=', $billinginfo['bill_email'])->select('cust_id')->first();
                if (!$chkcustomer) {
                    // Fixed in Phase 3: $countryid was used before it was set (guest checkout
                    // crashed), and the new id was read back as "the highest cust_id" (a race
                    // when two customers are created at once).
                    $guestCountryId = (int) Country::where('countrycode', $billinginfo['bill_country'] ?? '')->value('countryid');
                    $userid = Customer::insertGetId(array('cust_firstname' => $billinginfo['bill_fname'], 'cust_lastname' => $billinginfo['bill_lname'], 'cust_email' => $billinginfo['bill_email'], 'cust_address1' => $billinginfo['bill_address1'] ?? '', 'cust_address2' => $billinginfo['bill_address2'] ?? '', 'cust_city' => $billinginfo['bill_city'], 'cust_state' => $billinginfo['bill_state'], 'cust_country' => $guestCountryId, 'cust_zip' => $billinginfo['bill_zip'], 'cust_phone' => $billinginfo['bill_mobile'], 'cust_status' => 0));
                } else {
                    $userid = $chkcustomer->cust_id;
                }
            }

            $subtotal = $orderinfo['subtotal'];
            $gst = $orderinfo['tax_collected'];
            $packingfee = $orderinfo['packagingfee'];
            $deliverycost = $orderinfo['shippingcost'];
            $grandtotal = $orderinfo['payable_amount'];
            $paymethodname = $orderinfo['paymethod'];
            $discount = $orderinfo['discount'];
            $couponid = $orderinfo['couponid'];
            $discounttext = $orderinfo['discounttext'];
            $deliverynote = $orderinfo['deliverynote'];
            $taxtitle = $deliverytype = '';
            $shipdata = ShippingMethods::where('Id', '=', $orderinfo['shipmethod'])->select('EnName')->first();
            if ($shipdata) {
                $deliverytype = $shipdata->EnName;
            }
            $existorderid = 0;
            if (isset($orderinfo['existorderid'])) {
                $existorderid = $orderinfo['existorderid'];
            }

            $countrydata = Country::where('countrycode', '=', $shippinginfo['ship_country'])->select('countryid', 'taxtitle', 'taxpercentage')->first();
            if ($countrydata) {
                $countryid = $countrydata->countryid;
                $taxtitle = $countrydata->taxtitle;
                $taxValue = $countrydata->taxpercentage;
            }
            // The app sends its own payable_amount. Check it against the server's quote
            // (the same calculation as get-shipping-package-price) so a tampered or
            // stale total can't create an order. See services.mobile_pricing.mode.
            $quote = $this->serverQuoteFor($userid, $guestCheckout, $orderinfo, $shippinginfo['ship_country']);
            $serverTotal = MobileCheckoutQuote::amount($quote);
            $appTotal = (float) str_replace(',', '', (string) $orderinfo['payable_amount']);
            if (abs($serverTotal - $appTotal) > 0.01) {
                Log::warning('MOBILE ORDER TOTAL MISMATCH', [
                    'customer_id' => $userid,
                    'app_total' => $appTotal,
                    'server_total' => $serverTotal,
                    'mode' => config('services.mobile_pricing.mode', 'enforce'),
                ]);
                if (config('services.mobile_pricing.mode', 'enforce') !== 'log') {
                    return response()->json(['response' => 'failed', 'message' => 'Your cart has changed. Please review your cart and try again.']);
                }
            } else {
                $grandtotal = number_format($serverTotal, 2, '.', '');
                $orderinfo['payable_amount'] = $grandtotal;
            }

            $couponId = 0;
            if (isset($orderinfo['couponid']) && !empty($orderinfo['couponid'])) {
                $coupondata = Couponcode::whereRaw('LOWER(coupon_code) = ?', [trim(strtolower($orderinfo['couponid']))])->where('status', '=', '1')->first();
                if ($coupondata) {
                    $couponId = $coupondata->id;
                }
            }

            //calculate fuelcharges - Start
            $handlingfee = $fuelcharges = 0;
            if ($shippinginfo['ship_country'] != 'SG') {
                $shCart = new \App\Models\Cart();
                $shippingbox = '';
                $quantity = $boxfees = 0;
                $totalweight = $deliverycosttotalitem = $totaldeliverycost = 0;
                foreach ($orderinfo['products'] as $item) {
                    $product = Product::where('Id', '=', $item['id'])->first();
                    $shippingbox = $product->ShippingBox;
                    $totalweight = $item['weight'];
                    if ($shippingbox == "L" || $shippingbox == "XL" || $shippingbox == "XXL" || $shippingbox == "P") {
                        $deliverycostperitem = $shCart->shippingCost($shippinginfo['ship_country'], $orderinfo['shipmethod'], $shippingbox, $item['quantity'], str_replace(',', '', $orderinfo['subtotal']), str_replace(',', '', $orderinfo['tax_collected']), $item['weight']);
                        $deliverycosttotalitem += $deliverycostperitem * $item['quantity'];
                    } else {
                        $product_weight = $item['weight'] * $item['quantity'];
                        //$totalweight += $product_weight;
                    }
                    $quantity = 1;
                    $boxfees += $shCart->getPackagingFee($shippinginfo['ship_country'], $totalweight, str_replace(',', '', $orderinfo['subtotal']), str_replace(',', '', $orderinfo['tax_collected']), $orderinfo['shipmethod'], $shippingbox, $quantity);
                }
                if ($totalweight > 0) {
                    $totaldeliverycost = $shCart->shippingCost($shippinginfo['ship_country'], $orderinfo['shipmethod'], $shippingbox, $quantity, str_replace(',', '', $orderinfo['subtotal']), str_replace(',', '', $orderinfo['tax_collected']), $totalweight);
                }

                $changedShippingCost = $deliverycosttotalitem + (float) str_replace(',', '', $totaldeliverycost);

                $fuelcharges = $this->cartServices->getFuelCharges($changedShippingCost, $shippinginfo['ship_country']);
                $fuelSettings = PaymentSettings::where('Id', '1')->select('fuelcharge_percentage')->first();
                $handlingfee = $this->cartServices->getHandlingFee($totalweight, $shippinginfo['ship_country']);
            } else {
                $changedShippingCost = $orderinfo['shippingcost'];
            }
            //calculate fuelcharges - End

            // Calculate default category shipping cost
            $defaultDeliveryCharges = [];
            if (!in_array($orderinfo['shipmethod'], [1, 3, 10])) {
                foreach ($orderinfo['products'] as $val) {
                    $product = Product::where('Id', $val['id'])->first();
                    if ($product) {
                        $category = Category::where('TypeId', $product->Types)->first();
                        if ($category) {
                            $existsCategoryShippingCharge = CategoryShippingCharge::where('status', 1)
                                ->whereRaw('FIND_IN_SET(?, category_ids)', [$product->Types])
                                ->first();
                            if ($existsCategoryShippingCharge && !in_array($existsCategoryShippingCharge->id, $defaultDeliveryCharges))
                                $defaultDeliveryCharges[] = $existsCategoryShippingCharge->id;
                        }
                    }
                }
            }

            if (!empty($defaultDeliveryCharges)) $changedShippingCost = CategoryShippingCharge::where('status', 1)
                ->whereIn('id', $defaultDeliveryCharges)->sum('amount');
            //End

            $ordermaster = new OrderMaster;
            $ordermaster['user_id'] = $userid;
            $ordermaster['ship_method'] = $orderinfo['shipmethod'];
            $ordermaster['pay_method'] = $orderinfo['paymethod'];
            $ordermaster['mobile_platform'] = $orderinfo['mobile_platform'] ?? '';
            $ordermaster['fuelcharge_percentage'] = $shippinginfo['ship_country'] != 'SG' ? ($fuelSettings ? $fuelSettings->fuelcharge_percentage : 0) : 0;
            $ordermaster['fuelcharges'] = $fuelcharges;
            $ordermaster['handlingfee'] = $handlingfee;
            $ordermaster['shipping_cost'] = $changedShippingCost;
            //$ordermaster['shipping_cost'] = str_replace(',', '', $orderinfo['shippingcost']);

            $ordermaster['packaging_fee'] = str_replace(',', '', $orderinfo['packagingfee']);
            $ordermaster['tax_collected'] = str_replace(',', '', $orderinfo['tax_collected']);
            $ordermaster['tax_label'] = trim($taxtitle . ' (' . $taxValue . '%)');
            $ordermaster['tax_percentage'] = $taxValue;
            $ordermaster['discount_amount'] = str_replace(',', '', $discount);
            $ordermaster['discount_id'] = $couponId;
            $ordermaster['payable_amount'] = str_replace(',', '', $orderinfo['payable_amount']);
            $ordermaster['order_status'] = '0';
            $ordermaster['order_from'] = '1';
            $ordermaster['delivery_instructions'] = $deliverynote;
            $ordermaster['if_items_unavailabel'] = $orderinfo['if_items_unavailabel'];
            $ordermaster['bill_fname'] = $billinginfo['bill_fname'];
            $ordermaster['bill_lname'] = $billinginfo['bill_lname'];
            $ordermaster['bill_email'] = $billinginfo['bill_email'];
            $ordermaster['bill_mobile'] = $billinginfo['bill_mobile'];
            $ordermaster['bill_compname'] = $billinginfo['bill_compname'];
            $ordermaster['bill_ads1'] = $billinginfo['bill_address1'];
            $ordermaster['bill_ads2'] = $billinginfo['bill_address2'];
            $ordermaster['bill_city'] = $billinginfo['bill_city'];
            $ordermaster['bill_state'] = $billinginfo['bill_state'];
            $ordermaster['bill_zip'] = $billinginfo['bill_zip'];
            $ordermaster['bill_country'] = $billinginfo['bill_country'];
            $ordermaster['ship_fname'] = $shippinginfo['ship_fname'];
            $ordermaster['ship_lname'] = $shippinginfo['ship_lname'];
            $ordermaster['ship_email'] = $shippinginfo['ship_email'];
            $ordermaster['ship_mobile'] = $shippinginfo['ship_mobile'];
            $ordermaster['ship_ads1'] = $shippinginfo['ship_address1'];
            $ordermaster['ship_ads2'] = $shippinginfo['ship_address2'];
            $ordermaster['ship_country'] = $shippinginfo['ship_country'];
            $ordermaster['ship_city'] = $shippinginfo['ship_city'];
            $ordermaster['ship_state'] = $shippinginfo['ship_state'];
            $ordermaster['ship_zip'] = $shippinginfo['ship_zip'];

            if ($existorderid > 0) {
                $orderid = $existorderid;
                $orderincid = $existorderid;
                $today = date('Y-m-d H:i:s');
                OrderMaster::where('order_id', '=', $orderincid)->update(array('pay_method' => $paymethodname, 'date_entered' => $today));
            } else {
                $ordermaster->save();

                // OrderMaster's $primaryKey is "id", so Eloquent puts the new order_id
                // there. (It used to re-query "the highest order_id": a race.)
                $orderid = $ordermaster->id;
                $orderincid = $ordermaster->id;
            }

            $atomeitems = [];
            $cartitems = $orderinfo['products'];

            $itemdetails = '<table style="width:100%; background:#f1f1f1;">';
            $itemdetails .= '<tr><th>Item</th><th >Qty</th><th style="text-align:right">Price</th><th>Total</th></tr>';

            // Order lines + stock, replacing (not duplicating) them when the app retries
            // with existorderid. Fixed in Phase 3.
            OrderLines::sync($orderid, collect($cartitems)->map(fn($cart) => [
                'prod_id' => $cart['id'],
                'prod_name' => $cart['name'],
                'prod_quantity' => $cart['quantity'],
                'prod_unit_price' => str_replace(',', '', $cart['price']),
                'prod_option' => $cart['option'],
                'Weight' => $cart['weight'],
                'prod_code' => $cart['code'],
            ])->values()->all());

            foreach ($cartitems as $cart) {
                $desc = $image = '';

                // Description and image only when stock remains (same rule as before:
                // "stock left after this order > 0" == "stock before > quantity")
                $product = Product::where('Id', '=', $cart['id'])->select('Quantity', 'Image', 'EnShortDesc')->first();
                if ($product->Quantity > 0) {
                    $desc = $product->EnShortDesc;
                    if ($desc == '') {
                        $desc = $cart['name'];
                    }
                    $image = url('/') . '/uploads/product/' . $product->Image;
                }

                $productname = $cart['name'];

                $sku = $ean = "";
                if ($cart['code']) {
                    $sku = $cart['code'];
                    $ean = $cart['code'];
                }

                $hoolahitems = array("name" => $productname, "description" => $desc, "sku" => $sku, "ean" => $ean, "quantity" => $cart['quantity'], "originalPrice" => $cart['price'], "price" => $cart['price'], "images" => array(array("imageLocation" => $image)), "taxAmount" => "0", "discount" => "0", "detailDescription" => $desc);

                $atomeitems = array("name" => $productname, "description" => $desc, "sku" => $sku, "ean" => $ean, "quantity" => $cart['quantity'], "originalPrice" => $cart['price'], "price" => $cart['price'], "images" => array(array("imageLocation" => $image)), "taxAmount" => "0", "discount" => "0", "detailDescription" => $desc);

                $itemdetails .= '<tr><td>' . $cart['name'] . '</td><td>' . $cart['quantity'] . '</td><td style="text-align:right">$' . number_format($cart['price'], 2) . '</td><td>$' . number_format($cart['total'], 2) . '</td></tr>';
            }

            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Sub Total</td><td>$' . $subtotal . '</td></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>' . $taxtitle . '</td><td>$' . $gst . '</td></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Shipping (' . $deliverytype . ')</td><td>$' . $deliverycost . '</td></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Packing Fee</td><td>$' . $packingfee . '</td></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td><b>Grand Total</b></td><td><b>$' . $grandtotal . '</b></td></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';

            $itemdetails .= '</table>';

            $countrydata = Country::where('countrycode', '=', $billinginfo['bill_country'])->select('countryid', 'countryname')->first();
            if ($countrydata) {
                $countryid = $countrydata->countryid;
                $billcountryname = $countrydata->countryname;
            }

            $shipcountrydata = Country::where('countrycode', '=', $shippinginfo['ship_country'])->select('countryid', 'countryname')->first();
            if ($shipcountrydata) {
                $shipcountryname = $shipcountrydata->countryname;
            }

            Customer::where('cust_id', '=', $userid)->update(array('cust_firstname' => $billinginfo['bill_fname'], 'cust_lastname' => $billinginfo['bill_lname'], 'cust_address1' => $billinginfo['bill_address1'], 'cust_address2' => $billinginfo['bill_address2'], 'cust_city' => $billinginfo['bill_city'], 'cust_state' => $billinginfo['bill_state'], 'cust_country' => $countryid, 'cust_zip' => $billinginfo['bill_zip'], 'cust_phone' => $billinginfo['bill_mobile']));

            $setting = Settings::where('id', '=', '1')->first();
            if ($setting) {
                $companyname = $setting->company_name;
                $adminemail = $setting->admin_email;
                $ccemail = $setting->cc_email;
            }

            $billing = '';
            $billing .= '<p>' . $billinginfo['bill_fname'] . ' ' . $billinginfo['bill_lname'] . '</p>';
            $billing .= '<p>' . $billinginfo['bill_address1'] . '</p>';
            $billing .= '<p>' . $billinginfo['bill_address2'] . '</p>';
            $billing .= '<p>' . $billinginfo['bill_city'] . '</p>';
            $billing .= '<p>' . $billinginfo['bill_state'] . ' - ' . $billinginfo['bill_zip'] . '</p>';
            $billing .= '<p>' . $billinginfo['bill_country'] . '</p>';

            $shipping = '';
            $shipping .= '<p>' . $shippinginfo['ship_fname'] . ' ' . $shippinginfo['ship_lname'] . '</p>';
            $shipping .= '<p>' . $shippinginfo['ship_address1'] . '</p>';
            $shipping .= '<p>' . $shippinginfo['ship_address2'] . '</p>';
            $shipping .= '<p>' . $shippinginfo['ship_city'] . '</p>';
            $shipping .= '<p>' . $shippinginfo['ship_state'] . ' - ' . $shippinginfo['ship_zip'] . '</p>';
            $shipping .= '<p>' . $shippinginfo['ship_country'] . '</p>';

            $emailtemplate = EmailTemplate::where('template_type', '=', '2')->where('status', '=', '1')->first();
            if ($emailtemplate && 1 == 2) {

                if (strlen($orderid) == 3) {
                    $orderid = date('Ymd') . '0' . $orderid;
                } elseif (strlen($orderid) == 2) {
                    $orderid = date('Ymd') . '00' . $orderid;
                } elseif (strlen($orderid) == 1) {
                    $orderid = date('Ymd') . '000' . $orderid;
                } else {
                    $orderid = date('Ymd') . $orderid;
                }

                $emailsubject = $emailtemplate->subject;
                $emailcontent = $emailtemplate->content;
                $logo = url('/') . '/front/img/logo.png';
                $logo = '<img src="' . $logo . '">';
                $emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
                $emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
                $emailcontent = str_replace('{customername}', $billinginfo['bill_fname'] . ' ' . $billinginfo['bill_lname'], $emailcontent);
                $emailcontent = str_replace('{logo}', $logo, $emailcontent);
                $emailcontent = str_replace('{email}', $adminemail, $emailcontent);
                $emailcontent = str_replace('{orderid}', $orderid, $emailcontent);
                $emailcontent = str_replace('{datetime}', date("M d Y H:i A"), $emailcontent);
                $emailcontent = str_replace('{billinginfo}', $billing, $emailcontent);
                $emailcontent = str_replace('{shippinginfo}', $shipping, $emailcontent);
                $emailcontent = str_replace('{paymentmethod}', $paymethodname, $emailcontent);
                $emailcontent = str_replace('{shippingmethod}', $deliverytype, $emailcontent);
                $emailcontent = str_replace('{orderdetails}', $itemdetails, $emailcontent);

                $custemail = $billinginfo['bill_email'];

                Mail::to($custemail)->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));
            }

            $grandtotal = str_replace(',', '', $grandtotal);
            $deliverycost = str_replace(',', '', $deliverycost);
            $gst = str_replace(',', '', $gst);
            $discount = str_replace(',', '', $discount);

            $currency = 'SGD';
            $paysettings = PaymentSettings::where('id', '=', '1')->select('currency_type')->first();
            if ($paysettings) {
                $currency = $paysettings->currency_type;
            }

            if ($orderinfo['paymethod'] == 'Stripe Pay' || $orderinfo['paymethod'] == 'Native Pay' || $orderinfo['paymethod'] == 'Googlepay' || $orderinfo['paymethod'] == 'Applepay') {


                $stripesignature = '';
                $paymode = 'live';
                $paymentmethod = PaymentMethods::where('id', '=', '3')->orWhere('payment_name', 'LIKE', '%Credit Card')->select(['payment_mode', 'api_signature', 'test_api_signature'])->first();

                if ($paymentmethod) {
                    $paymode = $paymentmethod->payment_mode;
                    if ($paymode == 'live') {
                        $stripesignature = $paymentmethod->api_signature;
                    } else {
                        $stripesignature = $paymentmethod->test_api_signature;
                    }
                }

                Stripe\Stripe::setApiKey($stripesignature);

                $token = $orderinfo['token'];

                if (!empty($token)) { // Do payment from backend

                    $stripe = new \Stripe\StripeClient($stripesignature);
                    $response = $stripe->charges->create([
                        'amount' => $grandtotal * 100,
                        'currency' => $currency,
                        'source' => $token,
                        'description' => 'Payment from hardwarecity.com.sg',
                        'metadata' => array("order_id" => $orderid),
                    ]);

                    if ($response) {
                        $transid = $response['id'];
                        OrderMaster::where('order_id', '=', $orderincid)->update(array('trans_id' => $transid, 'order_status' => '1'));
                    }
                } else { // Dont do payment, mobile end will do payment

                }

                $successurl = url('/') . '/successorder?orderid=' . $orderincid . '&transactionid=';
                $cancelurl = url('/') . '/cancelorder?orderid=' . $orderincid . '&transactionid=';

                $data = response()->json(['response' => 'success', 'message' => 'Order Created', 'orderid' => $orderincid, 'successurl' => $successurl, 'cancelurl' => $cancelurl, 'paymenturl' => '', 'apikey' => '']);
            } elseif ($orderinfo['paymethod'] == 'Hoolah') {
                // If Hoolah can't be reached or refuses, reply "Order Not Created" instead of a 500
                $data = response()->json(['response' => 'success', 'message' => 'Order Not Created', 'orderid' => 0, 'orderContentToken' => '', 'hoolahpaymenturl' => '']);
                $paymode = 'live';
                $apikey = $apisignature = $paymenturl = '';
                $paymentmethod = PaymentMethods::where('id', '=', '4')->orWhere('payment_name', 'LIKE', '%hoolah')->first();

                if ($paymentmethod) {
                    $paymode = $paymentmethod->payment_mode;
                    if ($paymode == 'live') {
                        $apikey = $paymentmethod->api_key;
                        $apisignature = $paymentmethod->api_signature;
                        $paymenturl = $paymentmethod->live_url;
                    } else {
                        $apikey = $paymentmethod->test_api_key;
                        $apisignature = $paymentmethod->test_api_signature;
                        $paymenturl = $paymentmethod->testing_url;
                    }
                }

                $url = $paymenturl . "/auth/login";
                $ch = curl_init($url);
                $payload = json_encode(array("username" => $apikey, "password" => $apisignature));
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type:application/json'));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                $result = curl_exec($ch);
                curl_close($ch);
                if ($result) {
                    $response = json_decode($result);
                    $authtoken = $response->token ?? '';

                    if ($authtoken != '') {

                        $url = $paymenturl . "/order/initiate";

                        $billmobile = $billinginfo['bill_mobile'];
                        $orderurl = 'https://demo-js.demo-hoolah.co/';
                        if ($billinginfo['bill_country'] == 'SG') {
                            $billmobile = '+65' . $billmobile;
                            if ($paymode == 'live') {
                                $orderurl = 'https://js.secure-hoolah.co/';
                            }
                        } elseif ($billinginfo['bill_country'] == 'MY') {
                            $billmobile = '+60' . $billmobile;
                            $orderurl = 'https://my.demo-js.demo-hoolah.co/';
                            if ($paymode == 'live') {
                                $orderurl = 'https://my.js.secure-hoolah.co/';
                            }
                        }

                        $billadd2 = $shipadd2 = "";
                        if ($billinginfo['bill_address2']) {
                            $billadd2 = $billinginfo['bill_address2'];
                        }

                        if ($shippinginfo['ship_address2']) {
                            $shipadd2 = $shippinginfo['ship_address2'];
                        }

                        $closeurl = url('/') . '/hoolahcancelpayment?orderid=' . $orderincid;
                        $returnurl = url('/') . '/hoolahsuccess?orderid=' . $orderincid;

                        $ch = curl_init($url);
                        # Setup request to send json via POST.
                        $payload = array("consumerTitle" => "", "consumerFirstName" => $billinginfo['bill_fname'], "consumerLastName" => $billinginfo['bill_lname'], "consumerMiddleName" => "", "consumerEmail" => $billinginfo['bill_email'], "consumerPhoneNumber" => $billmobile, "shippingAddress" => array("line1" => $shippinginfo['ship_address1'], "line2" => $shipadd2, "suburb" => $shipcountryname, "postcode" => $shippinginfo['ship_zip'], "countryCode" => $shippinginfo['ship_country']), "billingAddress" => array("line1" => $billinginfo['bill_address1'], "line2" => $billadd2, "suburb" => $billcountryname, "postcode" => $billinginfo['bill_zip'], "countryCode" => $billinginfo['bill_country']), "items" => array($hoolahitems), "totalAmount" => $grandtotal, "originalAmount" => $grandtotal, "taxAmount" => $gst, "cartId" => $orderid, "orderType" => "ONLINE", "shippingAmount" => $deliverycost, "shippingMethod" => "FREE", "discount" => $discount, "voucherCode" => "", "currency" => $currency,  "closeUrl" => $closeurl, "returnToShopUrl" => $returnurl);


                        $payload = json_encode($payload);

                        //print_r($payload); exit;
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                        $header_str = "Authorization: Bearer " . $authtoken;
                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                            "Content-Type: application/json",
                            "Accept: application/json",
                            $header_str
                        ));
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        $result = curl_exec($ch);
                        curl_close($ch);

                        if ($result) {
                            $response = json_decode($result);

                            $orderContentToken = $response->orderContextToken ?? '';
                            if ($orderContentToken) {
                                OrderMaster::where('order_id', '=', $orderincid)->update(array('trans_id' => $orderContentToken));

                                if ($discounttext != '' && $discount != 0) {
                                    CouponCodeUsage::insert(array('coupon_id' => $couponid, 'customer_id' => $userid, 'order_id' => $orderincid));
                                }

                                $hoolahpaymenturl = $orderurl . '?ORDER_CONTEXT_TOKEN=' . $orderContentToken . '&platform=bespoke&version=1.0.1';

                                $data = response()->json(['response' => 'success', 'message' => 'Order Created', 'orderid' => $orderincid, 'orderContentToken' => $orderContentToken, 'hoolahpaymenturl' => $hoolahpaymenturl]);
                            }
                        }
                    }
                }
            } elseif ($orderinfo['paymethod'] == 'Paypal') {
                $payurl = url('/') . '/api/paypalpayment';
                $successurl = url('/') . '/successorder?orderid=' . $orderincid . '&transactionid=';
                $cancelurl = url('/') . '/cancelorder?orderid=' . $orderincid . '&transactionid=';
                $data = response()->json(['response' => 'success', 'message' => 'Order Created', 'orderid' => $orderincid, 'paymenturl' => $payurl, 'successurl' => $successurl, 'cancelurl' => $cancelurl, 'apikey' => '']);
                //return view('public/Payment.paypalapi', compact('orderincid', 'orderinfo'));
            } elseif ($orderinfo['paymethod'] == 'Googlepay-Test' || $orderinfo['paymethod'] == 'Applepay-Test') {
                $payurl = '';
                $successurl = url('/') . '/successorder?orderid=' . $orderincid . '&transactionid=';
                $cancelurl = url('/') . '/cancelorder?orderid=' . $orderincid . '&transactionid=';
                $data = response()->json(['response' => 'success', 'message' => 'Order Created', 'orderid' => $orderincid, 'paymenturl' => $payurl, 'successurl' => $successurl, 'cancelurl' => $cancelurl, 'apikey' => '']);
                //return view('public/Payment.paypalapi', compact('orderincid', 'orderinfo'));
            } elseif ($orderinfo['paymethod'] == 'Atome') {
                $paymode = 'live';
                $paymentmethod = PaymentMethods::where('id', '=', '7')->orWhere('payment_name', 'LIKE', '%Atome')->first();

                if ($paymentmethod) {
                    $paymode = $paymentmethod->payment_mode;
                    if ($paymode == 'live') {
                        $apikey = $paymentmethod->api_key;
                        $apisignature = $paymentmethod->api_signature;
                        $paymenturl = $paymentmethod->live_url;
                    } else {
                        $apikey = $paymentmethod->test_api_key;
                        $apisignature = $paymentmethod->test_api_signature;
                        $paymenturl = $paymentmethod->testing_url;
                    }
                }

                $url = $paymenturl . "/auth";
                $ch = curl_init($url);
                $auth = base64_encode($apikey . ':' . $apisignature);
                $header_str = "Authorization: Basic " . $auth;
                $payload = json_encode(array("callbackUrl" => "https://hardwarecity.com.sg/atomecallback", "countryCode" => "SG"));
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                    "Content-Type: application/json",
                    "Accept: application/json",
                    $header_str,
                ));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                $result = curl_exec($ch);
                curl_close($ch);


                if ($result) {
                    $response = json_decode($result);


                    $authtoken = $response->code;

                    if ($authtoken == 'SUCCESS') {

                        $url = $paymenturl . "/payments";

                        $billmobile = $billinginfo['bill_mobile'];

                        if (strlen($billmobile) > 8) {
                            $billmobile = substr($billmobile, -8);
                        }

                        $billadd2 = $shipadd2 = "";
                        if ($billinginfo['bill_address2']) {
                            $billadd2 = $billinginfo['bill_address2'];
                        }

                        if ($shippinginfo['ship_address2']) {
                            $shipadd2 = $shippinginfo['ship_address2'];
                        }

                        $closeurl = url('/') . '/cancelorder?orderid=' . $orderincid;
                        $returnurl = url('/') . '/successorder?orderid=' . $orderincid;

                        $ch = curl_init($url);
                        # Setup request to send json via POST.

                        $payload = json_encode(array(
                            "referenceId" => $orderincid,
                            "currency" => $currency,
                            "amount" => $grandtotal * 100,
                            "callbackUrl" => url('/') . "/atomecallback",
                            "paymentResultUrl" => $returnurl,
                            "paymentCancelUrl" => $closeurl,
                            "merchantReferenceId" => $orderincid,
                            "customerInfo" => [
                                "mobileNumber" => $billmobile,
                                "fullName" => $billinginfo['bill_fname'] . ' ' . $billinginfo['bill_lname'],
                                "email" => $billinginfo['bill_email'],
                            ],
                            "shippingAddress" => [
                                "countryCode" => $shippinginfo['ship_country'],
                                "lines" => [
                                    $shippinginfo['ship_address1'],
                                ],
                                "postCode" => $shippinginfo['ship_zip'],
                            ],
                            "billingAddress" => [
                                "countryCode" => $billinginfo['bill_country'],
                                "lines" => [
                                    $billinginfo['bill_address1'],
                                ],
                                "postCode" => $billinginfo['bill_zip'],
                            ],
                            "taxAmount" => $gst * 100,
                            "shippingAmount" => $deliverycost * 100,
                            "originalAmount" => $grandtotal * 100,
                            "items" => [$atomeitems],
                        ));

                        $url = $paymenturl . '/payments';
                        $ch = curl_init($url);
                        # Setup request to send json via POST.

                        $auth = base64_encode($apikey . ':' . $apisignature);
                        $header_str = "Authorization: Basic " . $auth;
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                            "Content-Type: application/json",
                            "Accept: application/json",
                            $header_str,
                        ));
                        # Return response instead of printing.
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        # Send request.
                        $result = curl_exec($ch);
                        curl_close($ch);

                        if ($result) {
                            $response = json_decode($result);

                            $apiPaymentUrl = $response->appPaymentUrl;

                            if ($apiPaymentUrl) {
                                //OrderMaster::where('order_id', '=', $orderincid)->update(array('trans_id' => $orderContentToken));

                                if ($discounttext != '' && $discount != 0) {
                                    CouponCodeUsage::insert(array('coupon_id' => $couponid, 'customer_id' => $userid, 'order_id' => $orderincid));
                                }

                                $successurl = url('/') . '/successorder?orderid=' . $orderincid . '&transactionid=';
                                $cancelurl = url('/') . '/cancelorder?orderid=' . $orderincid . '&transactionid=';

                                $data = response()->json(['response' => 'success', 'message' => 'Order Created', 'orderid' => $orderincid, 'paymenturl' => $apiPaymentUrl, 'successurl' => $successurl, 'cancelurl' => $cancelurl, 'apikey' => '']);
                            }
                        }
                    }
                }
            }

            DB::table('cart_details')->where('user_id', $userid)->delete();
            //print_r($products);
        } else {
            $data = response()->json(['response' => 'success', 'message' => 'Order Not Created', 'orderid' => 0, 'orderContentToken' => '', 'hoolahpaymenturl' => '']);
        }
        return $data;
    }

    public function paypalpayment(Request $request)
    {
        $data = $orderdetails = [];

        $authtoken = $username = $password = $paymenturl = $apikey = $apisignature = $billcountryname = $shipcountryname = '';

        $orderid = $request->orderid;
        $userid = $grandtotal = 0;
        //$transactionid = $request->transactionid;
        //OrderMaster::where('order_id', '=', $orderid)->update(array('trans_id' => $transactionid, 'order_status' => '1'));

        $order = OrderMaster::where('order_id', '=', $orderid)->first();
        if ($order) {
            if ($order->order_type == 2) {
                OrderMaster::where('order_id', '=', $orderid)->update(array('quotation_status' => '1'));
            }
            $orderdetails = OrderDetails::where('order_id', '=', $orderid)->get();
            $userid = $order->user_id;
            $grandtotal = $order->payable_amount;
        }

        DB::table('cart_details')->where('user_id', '=', $userid)->delete();

        $currency = 'SGD';
        $paysettings = PaymentSettings::where('id', '=', '1')->select('currency_type')->first();
        if ($paysettings) {
            $currency = $paysettings->currency_type;
        }

        $paymode = 'live';
        $payenv = 'production';
        $paymentmethod = PaymentMethods::where('id', '=', '6')->orWhere('payment_name', 'LIKE', '%Paypal')->first();

        if ($paymentmethod) {
            $paymode = $paymentmethod->payment_mode;
            if ($paymode == 'live') {
                $apikey = $paymentmethod->api_key;
                $apisignature = $paymentmethod->api_signature;
                $paymenturl = $paymentmethod->live_url;
                $payenv = 'production';
            } else {
                $apikey = $paymentmethod->test_api_key;
                $apisignature = $paymentmethod->test_api_signature;
                $paymenturl = $paymentmethod->testing_url;
                $payenv = 'sandbox';
            }
        }

        $discounttext = '';
        if (!empty($order->discount_id)) {
            $coupondata = Couponcode::where('id', '=', $order->discount_id)->where('status', '=', '1')->first();
            if ($coupondata) {
                $discounttext = 'Coupon discount(' . ($coupondata->discount_type == 1 ? $coupondata->discount . '%)' : '$' . $coupondata->discount . ')');
            }
        }

        return view('frontend.payment.paypalpayment', compact('orderid', 'order', 'orderdetails', 'payenv', 'paymenturl', 'apikey', 'apisignature', 'userid', 'currency', 'grandtotal', 'discounttext'));
    }

    public function hoolahcancelpayment(Request $request)
    {
        $data = [];
        $orderid = $request->orderid;
        return view('frontend.payment.hoolahcancelpayment');
    }

    /**
     * Hoolah's return page. It used to mark any order paid from the orderid in the URL alone.
     * It now goes through the same check as successorder: PaymentVerifier has no Hoolah check,
     * so the order stays pending (logged as PAYMENT VERIFICATION FAILED) for staff to confirm
     * in the Hoolah merchant portal. The customer still sees the same page.
     */
    public function hoolahsuccess(Request $request)
    {
        $orderid = $request->orderid;
        $order = OrderMaster::where('order_id', '=', $orderid)->first();
        if ($order && stripos((string) $order->pay_method, 'hoolah') !== false) {
            $this->paymentConfirmed($request, $orderid);
        }
        return view('frontend.payment.hoolahsuccess');
    }
    /**
     * GET|POST /api/stripepayment?orderid=ID: card payment page the v1 app opens in a web view.
     * Same Stripe Payment Element as the web checkout (PaymentController::stripe), for the order's
     * stored total. The app's contract is unchanged: after paying, the web view lands on
     * /successorder?orderid=ID&transactionid=pi_..., which checks the payment and marks it paid.
     * The app's apikey parameter is ignored: the key comes from StripeConfig, like the web.
     *
     * Stripe.js returns to this same page, so a payment that failed (or a page opened again after
     * paying) is recognised here and never reported to the app as a success or charged twice.
     */
    public function stripepayment(Request $request, StripePayments $stripe)
    {
        $unavailable = fn(string $message, int $status = 200) => response()->view('frontend.payment.stripepayment', ['notice' => $message], $status);

        $order = OrderMaster::where('order_id', (int) $request->orderid)->first();
        if (! $order) {
            return $unavailable('Order not found.', 404);
        }

        $successUrl = url('successorder') . '?orderid=' . $order->order_id . '&transactionid=';

        if ((int) $order->order_status === 1) {
            return redirect($successUrl . urlencode((string) $order->trans_id)); // paid already (e.g. by the webhook)
        }
        if ((int) $order->order_status !== 0 || (float) $order->payable_amount <= 0) {
            return $unavailable('This order cannot be paid online. Please contact us.');
        }

        if (StripeConfig::problems()) {
            Log::error('STRIPE NOT CONFIGURED', ['mode' => StripeConfig::mode(), 'problems' => StripeConfig::problems()]);
            return $unavailable('Card payments are temporarily unavailable. Please choose another payment method.', 503);
        }

        $payError = null;

        try {
            $previous = $this->previousStripeIntent($order, $stripe);

            if ($previous && $previous->status === 'succeeded') {
                // A quotation is paid on its own; the customer's current cart is unrelated and stays.
                if ((int) $order->order_type !== 2) {
                    DB::table('cart_details')->where('user_id', $order->user_id)->delete();
                }
                return redirect($successUrl . $previous->id);
            }
            if ($previous && $previous->status === 'processing') {
                return $unavailable('Your payment is being processed. We will email you once it is confirmed. Please do not pay again.');
            }
            if ($previous && $request->query('payment_intent') === $previous->id) {
                $payError = $previous->last_payment_error->message ?? 'Your payment was not completed. Please try again.';
            }

            if ((int) $order->order_type === 2) {
                $owner = Customer::find($order->user_id);
                $reason = $owner ? Quotations::whyNotPayable($owner, $order) : 'Quotation not found.';
                if ($reason) {
                    return $unavailable($reason);
                }
            }

            $intent = $stripe->intentForOrder($order, $order->trans_id);
        } catch (\Throwable $e) {
            Log::error('STRIPE INTENT FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            return $unavailable('Card payments are temporarily unavailable. Please try again later.', 503);
        }

        // pay_method tells PaymentVerifier this is a card payment; trans_id lets a retry reuse the intent.
        $cardMethodName = (string) PaymentMethods::where('Id', GatewayCredentials::STRIPE)->value('payment_name');
        OrderMaster::where('order_id', $order->order_id)->update(['trans_id' => $intent['id'], 'pay_method' => $cardMethodName ?: 'Debit / Credit Card']);

        $fees = (float) $order->shipping_cost + (float) $order->packaging_fee + (float) $order->tax_collected
            + (float) $order->fuelcharges + (float) $order->handlingfee;

        return view('frontend.payment.stripepayment', [
            'notice' => null,
            'payError' => $payError,
            'order' => $order,
            'orderdetails' => OrderDetails::where('order_id', $order->order_id)->get(),
            'subtotal' => (float) $order->payable_amount + (float) $order->discount_amount - $fees,
            'billingDetails' => StripePayments::billingDetails($order->only([
                'bill_fname',
                'bill_lname',
                'bill_email',
                'bill_mobile',
                'bill_ads1',
                'bill_ads2',
                'bill_city',
                'bill_state',
                'bill_zip',
                'bill_country',
            ])),
            'stripeKey' => StripeConfig::publishableKey(),
            'stripeTestMode' => ! StripeConfig::isLive(),
            'clientSecret' => $intent['client_secret'],
            'returnUrl' => url('api/stripepayment') . '?orderid=' . $order->order_id,
        ]);
    }

    /** The intent this page last created for the order, or null when there is none (or it is from the other Stripe mode). */
    private function previousStripeIntent(OrderMaster $order, StripePayments $stripe): ?\Stripe\PaymentIntent
    {
        if (! str_starts_with((string) $order->trans_id, 'pi_')) {
            return null;
        }

        try {
            $intent = $stripe->retrieveIntent($order->trans_id);
        } catch (\Stripe\Exception\InvalidRequestException $e) {
            return null;
        }

        return ($intent->metadata->order_id ?? null) === (string) $order->order_id ? $intent : null;
    }

    public function paypalsuccess(Request $request)
    {
        $data = [];
        $orderid = $request->orderid;
        if (!$this->paymentConfirmed($request, $orderid)) {
            return $this->paymentPendingResponse($orderid);
        }
        return response()->json(['response' => 'success', 'message' => 'Your order has been completed', 'orderid' => $orderid]);
    }
    /**
     * Confirms the payment with the gateway (App\Services\PaymentVerifier) and, if it
     * checks out, marks the order paid. Returns false when the order must stay pending.
     * Only a pending order changes: one that is paid, shipped, delivered or refunded keeps its status.
     */
    private function paymentConfirmed(Request $request, $orderid)
    {
        $order = OrderMaster::where('order_id', '=', $orderid)->first();
        if ($order && (int) $order->order_status !== 0) {
            return true;
        }

        $paymentVerifier = app(PaymentVerifier::class);
        $verification = $paymentVerifier->verify($order, $request->all());

        if (!$paymentVerifier->allowsMarkingPaid($verification, $orderid)) {
            return false;
        }

        if ($order) {
            $transactionid = $verification['transaction_id'] ?: $request->transactionid;
            OrderMaster::where('order_id', '=', $orderid)->where('order_status', 0)->update(array('trans_id' => $transactionid, 'order_status' => '1'));
        }
        return true;
    }

    private function paymentPendingResponse($orderid)
    {
        return response()->json(['response' => 'failed', 'message' => 'Payment could not be verified yet. Your order is pending confirmation.', 'orderid' => $orderid]);
    }

    public function successorder(Request $request)
    {
        $data = [];
        $orderid = $request->orderid;
        $transactionid = $request->transactionid;
        if (!$this->paymentConfirmed($request, $orderid)) {
            return $this->paymentPendingResponse($orderid);
        }

        $order = OrderMaster::where('order_id', '=', $orderid)->first();
        if ($order) {
            if ($order->order_type == 2) {
                OrderMaster::where('order_id', '=', $orderid)->update(array('quotation_status' => '1'));
            }
            $orderdetails = OrderDetails::where('order_id', '=', $orderid)->get();

            $logo = url('/') . '/front/img/logo.png';
            $logo = '<img src="' . $logo . '">';

            $itemdetails = '<table style="width:100%;" border="0" cellpadding="5" cellspacing="0">';
            $itemdetails .= '<tr><th width="40%" style="text-align:left; border:1px solid #dee2e6;">Item</th><th width="15%" style="text-align:center; border:1px solid #dee2e6;">Quantity</th><th width="25%" style="text-align:right; border:1px solid #dee2e6;">Price</th><th width="20%" style="text-align:right; border:1px solid #dee2e6;">Total</th></tr>';

            $orderid = $order->order_id;
            if (strlen($orderid) == 3) {
                $orderid = date('Ymd', strtotime($order->date_entered)) . '0' . $orderid;
            } elseif (strlen($orderid) == 2) {
                $orderid = date('Ymd', strtotime($order->date_entered)) . '00' . $orderid;
            } elseif (strlen($orderid) == 1) {
                $orderid = date('Ymd', strtotime($order->date_entered)) . '000' . $orderid;
            } else {
                $orderid = date('Ymd', strtotime($order->date_entered)) . $orderid;
            }

            $tax = '';
            $taxes = Country::where('countrycode', '=', $order->ship_country)->first();
            if ($taxes) {
                $tax = $taxes->taxtitle . ' - ' . $taxes->taxpercentage;
            }

            if ($orderdetails) {
                foreach ($orderdetails as $orderdetail) {
                    $itemdetails .= '<tr><td style="border:1px solid #dee2e6;">' . $orderdetail->prod_name;
                    if ($orderdetail->prod_option != '') {
                        $itemdetails .= '<span style="color: #6c757d !important">Option: ' . $orderdetail->prod_option . '</span>';
                    }
                    $itemdetails .= '</td><td style="text-align:center; border:1px solid #dee2e6;">' . $orderdetail->prod_quantity . '</td>';
                    $itemdetails .= '<td style="text-align:right; border:1px solid #dee2e6;">S$' . $orderdetail->prod_unit_price . '</td>';
                    $itemdetails .= '<td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format(($orderdetail->prod_quantity * $orderdetail->prod_unit_price), 2) . '</td></tr>';
                }
            }

            $itemdetails .= '<tr><td colspan="4" style="border:1px solid #dee2e6;">&nbsp;</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Sub Total</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->payable_amount - ($order->shipping_cost + $order->packaging_fee + $order->tax_collected), 2) . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Tax (' . $tax . '%)</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->tax_collected, 2) . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Shipping</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->shipping_cost, 2) . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Packaging Fee</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->packaging_fee, 2) . '</td></tr>';
            if ($order->discount_amount != '0.00') {
                $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Discount</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->discount_amount, 2) . '</td></tr>';
            }
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;"><b>Grand Total</b></td><td style="text-align:right; border:1px solid #dee2e6;"><b>S$' . number_format($order->payable_amount, 2) . '</b></td></tr>';

            $emailsubject = $emailcontent = '';

            $companyname = $adminemail = $ccemail = $customername = $customeremail = $companydetails = $statusdetails = '';
            $shippinginfo = $billinginfo = '';
            $shipmethod = '';

            $setting = Settings::where('id', '=', '1')->first();
            if ($setting) {
                $companyname = $setting->company_name;
                $adminemail = $setting->admin_email;
                $ccemail = $setting->cc_email;

                $companydetails .= '<table><tr><td>' . nl2br($setting->company_address) . '</td></tr>';
                $companydetails .= '<tr><td>Fax: ' . $setting->company_fax . '</td></tr>';
                $companydetails .= '<tr><td>GST No: ' . $setting->GST_res_no . '</td></tr></table>';

                $statusdetails .= '<table><tr><td style="vertical-align:top">Date: ' . date("d/m/Y", strtotime($order->date_entered)) . '</td></tr>';

                if ($order->order_status == 0) {
                    $statusdetails .= '<tr><td>Status: Payment Pending</td></tr>';
                } elseif ($order->order_status == 1) {
                    $statusdetails .= '<tr><td>Status: Paid, Shipping Pending</td></tr>';
                }

                $shipping = ShippingMethods::where('Id', '=', $order->ship_method)->select('EnName')->first();
                if ($shipping) {
                    $statusdetails .= '<tr><td>Delivery Method: ' . $shipping->EnName . '</td></tr>';
                    $shipmethod = $shipping->EnName;
                }

                if ($order->if_items_unavailabel == 1) {
                    $statusdetails .= '<tr><td>If item(s) unavailable: Call Me</td></tr>';
                } elseif ($order->if_items_unavailabel == 2) {
                    $statusdetails .= '<tr><td>If item(s) unavailable: Do Not Replace</td></tr>';
                } else {
                    $statusdetails .= '<tr><td>If item(s) unavailable: Replace</td></tr>';
                }

                if (stripos($shipmethod, 'Self Collect') !== false) {
                    $shippinginfo .= '<table><tr><td>' . $shipmethod . '</td></tr></table>';
                } else {
                    $shippinginfo .= '<table><tr><td>' . $order->ship_fname . ' ' . $order->ship_lname . '</td></tr>';
                    $shippinginfo .= '<tr><td>' . $order->ship_ads1 . '</td></tr>';
                    if ($order->ship_ads2) {
                        $shippinginfo .= '<tr><td>' . $order->ship_ads2 . '</td></tr>';
                    }
                    $shippinginfo .= '<tr><td>' . $order->ship_city . '</td></tr>';
                    $shippinginfo .= '<tr><td>' . $order->ship_state . ' - ' . $order->ship_zip . '</td></tr>';
                    $shippinginfo .= '<tr><td>Email: ' . $order->ship_email . '</td></tr>';
                    $shippinginfo .= '<tr><td>Mobile: ' . $order->ship_mobile . '</td></tr>';
                    $shippinginfo .= '</table>';
                }
                $billinginfo .= '<table><tr><td>' . $order->bill_fname . ' ' . $order->bill_lname . '</td></tr>';
                $billinginfo .= '<tr><td>' . $order->bill_ads1 . '</td></tr>';
                if ($order->bill_ads2) {
                    $billinginfo .= '<tr><td>' . $order->bill_ads2 . '</td></tr>';
                }
                $billinginfo .= '<tr><td>' . $order->bill_city . '</td></tr>';
                $billinginfo .= '<tr><td>' . $order->bill_state . ' - ' . $order->bill_zip . '</td></tr>';
                $billinginfo .= '<tr><td>Email: ' . $order->bill_email . '</td></tr>';
                $billinginfo .= '<tr><td>Mobile: ' . $order->bill_mobile . '</td></tr>';
                $billinginfo .= '</table>';

                $emailtemplate = EmailTemplate::where('template_type', '=', '2')->where('status', '=', '1')->first();
                if ($emailtemplate) {
                    $emailsubject = $emailtemplate->subject;
                    $emailcontent = $emailtemplate->content;
                }

                $customer = Customer::where('cust_id', '=', $order->user_id)->first();
                if ($customer) {
                    $customername = $customer->cust_firstname . ' ' . $customer->cust_lastname;
                    $customeremail = $customer->cust_email;
                }

                $emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
                $emailsubject = str_replace('{status}', 'payment is successful', $emailsubject);
                $emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
                $emailcontent = str_replace('{customername}', $customername, $emailcontent);
                $emailcontent = str_replace('{logo}', $logo, $emailcontent);
                $emailcontent = str_replace('{email}', $adminemail, $emailcontent);
                $emailcontent = str_replace('{orderid}', $orderid, $emailcontent);
                $emailcontent = str_replace('{companyaddress}', $companydetails, $emailcontent);
                $emailcontent = str_replace('{statusdetails}', $statusdetails, $emailcontent);
                $emailcontent = str_replace('{billinginfo}', $billinginfo, $emailcontent);
                $emailcontent = str_replace('{shippinginfo}', $shippinginfo, $emailcontent);
                $emailcontent = str_replace('{paymentmethod}', $order->pay_method, $emailcontent);
                $emailcontent = str_replace('{orderdetails}', $itemdetails, $emailcontent);


                Mail::to([$customeremail, $adminemail])->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));
            }
        }

        return response()->json(['response' => 'success', 'message' => 'Your order has been completed', 'orderid' => $orderid]);
    }

    public function cancelorder(Request $request)
    {
        $data = [];
        $orderid = $request->orderid;

        $order = OrderMaster::where('order_id', '=', $orderid)->first();
        if ($order) {
            if ($order->order_type == 2) {
                OrderMaster::where('order_id', '=', $orderid)->update(array('quotation_status' => '1'));
            }
            $orderdetails = OrderDetails::where('order_id', '=', $orderid)->get();

            $logo = url('/') . '/front/img/logo.png';
            $logo = '<img src="' . $logo . '">';

            $itemdetails = '<table style="width:100%;" border="0" cellpadding="5" cellspacing="0">';
            $itemdetails .= '<tr><th width="40%" style="text-align:left; border:1px solid #dee2e6;">Item</th><th width="15%" style="text-align:center; border:1px solid #dee2e6;">Quantity</th><th width="25%" style="text-align:right; border:1px solid #dee2e6;">Price</th><th width="20%" style="text-align:right; border:1px solid #dee2e6;">Total</th></tr>';

            $orderid = $order->order_id;
            if (strlen($orderid) == 3) {
                $orderid = date('Ymd', strtotime($order->date_entered)) . '0' . $orderid;
            } elseif (strlen($orderid) == 2) {
                $orderid = date('Ymd', strtotime($order->date_entered)) . '00' . $orderid;
            } elseif (strlen($orderid) == 1) {
                $orderid = date('Ymd', strtotime($order->date_entered)) . '000' . $orderid;
            } else {
                $orderid = date('Ymd', strtotime($order->date_entered)) . $orderid;
            }

            $tax = '';
            $taxes = Country::where('countrycode', '=', $order->ship_country)->first();
            if ($taxes) {
                $tax = $taxes->taxtitle . ' - ' . $taxes->taxpercentage;
            }

            if ($orderdetails) {
                foreach ($orderdetails as $orderdetail) {
                    $itemdetails .= '<tr><td style="border:1px solid #dee2e6;">' . $orderdetail->prod_name;
                    if ($orderdetail->prod_option != '') {
                        $itemdetails .= '<span style="color: #6c757d !important">Option: ' . $orderdetail->prod_option . '</span>';
                    }
                    $itemdetails .= '</td><td style="text-align:center; border:1px solid #dee2e6;">' . $orderdetail->prod_quantity . '</td>';
                    $itemdetails .= '<td style="text-align:right; border:1px solid #dee2e6;">S$' . $orderdetail->prod_unit_price . '</td>';
                    $itemdetails .= '<td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format(($orderdetail->prod_quantity * $orderdetail->prod_unit_price), 2) . '</td></tr>';
                }
            }

            $itemdetails .= '<tr><td colspan="4" style="border:1px solid #dee2e6;">&nbsp;</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Sub Total</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->payable_amount - ($order->shipping_cost + $order->packaging_fee + $order->tax_collected), 2) . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Tax (' . $tax . '%)</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->tax_collected, 2) . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Shipping</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->shipping_cost, 2) . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Packaging Fee</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->packaging_fee, 2) . '</td></tr>';
            if ($order->discount_amount != '0.00') {
                $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;">Discount</td><td style="text-align:right; border:1px solid #dee2e6;">S$' . number_format($order->discount_amount, 2) . '</td></tr>';
            }
            $itemdetails .= '<tr><td colspan="2" style="border:1px solid #dee2e6;">&nbsp;</td><td style="border:1px solid #dee2e6;"><b>Grand Total</b></td><td style="text-align:right; border:1px solid #dee2e6;"><b>S$' . number_format($order->payable_amount, 2) . '</b></td></tr>';

            $emailsubject = $emailcontent = '';

            $companyname = $adminemail = $ccemail = $customername = $customeremail = $companydetails = $statusdetails = '';
            $shippinginfo = $billinginfo = '';
            $shipmethod = '';

            $setting = Settings::where('id', '=', '1')->first();
            if ($setting) {
                $companyname = $setting->company_name;
                $adminemail = $setting->admin_email;
                $ccemail = $setting->cc_email;

                $companydetails .= '<table><tr><td>' . nl2br($setting->company_address) . '</td></tr>';
                $companydetails .= '<tr><td>Fax: ' . $setting->company_fax . '</td></tr>';
                $companydetails .= '<tr><td>GST No: ' . $setting->GST_res_no . '</td></tr></table>';

                $statusdetails .= '<table><tr><td style="vertical-align:top">Date: ' . date("d/m/Y", strtotime($order->date_entered)) . '</td></tr>';

                if ($order->order_status == 0) {
                    $statusdetails .= '<tr><td>Status: Payment Pending</td></tr>';
                } elseif ($order->order_status == 1) {
                    $statusdetails .= '<tr><td>Status: Paid, Shipping Pending</td></tr>';
                }

                $shipping = ShippingMethods::where('Id', '=', $order->ship_method)->select('EnName')->first();
                if ($shipping) {
                    $statusdetails .= '<tr><td>Delivery Method: ' . $shipping->EnName . '</td></tr>';
                    $shipmethod = $shipping->EnName;
                }

                if ($order->if_items_unavailabel == 1) {
                    $statusdetails .= '<tr><td>If item(s) unavailable: Call Me</td></tr>';
                } elseif ($order->if_items_unavailabel == 2) {
                    $statusdetails .= '<tr><td>If item(s) unavailable: Do Not Replace</td></tr>';
                } else {
                    $statusdetails .= '<tr><td>If item(s) unavailable: Replace</td></tr>';
                }

                if (stripos($shipmethod, 'Self Collect') !== false) {
                    $shippinginfo .= '<table><tr><td>' . $shipmethod . '</td></tr></table>';
                } else {
                    $shippinginfo .= '<table><tr><td>' . $order->ship_fname . ' ' . $order->ship_lname . '</td></tr>';
                    $shippinginfo .= '<tr><td>' . $order->ship_ads1 . '</td></tr>';
                    if ($order->ship_ads2) {
                        $shippinginfo .= '<tr><td>' . $order->ship_ads2 . '</td></tr>';
                    }
                    $shippinginfo .= '<tr><td>' . $order->ship_city . '</td></tr>';
                    $shippinginfo .= '<tr><td>' . $order->ship_state . ' - ' . $order->ship_zip . '</td></tr>';
                    $shippinginfo .= '<tr><td>Email: ' . $order->ship_email . '</td></tr>';
                    $shippinginfo .= '<tr><td>Mobile: ' . $order->ship_mobile . '</td></tr>';
                    $shippinginfo .= '</table>';
                }
                $billinginfo .= '<table><tr><td>' . $order->bill_fname . ' ' . $order->bill_lname . '</td></tr>';
                $billinginfo .= '<tr><td>' . $order->bill_ads1 . '</td></tr>';
                if ($order->bill_ads2) {
                    $billinginfo .= '<tr><td>' . $order->bill_ads2 . '</td></tr>';
                }
                $billinginfo .= '<tr><td>' . $order->bill_city . '</td></tr>';
                $billinginfo .= '<tr><td>' . $order->bill_state . ' - ' . $order->bill_zip . '</td></tr>';
                $billinginfo .= '<tr><td>Email: ' . $order->bill_email . '</td></tr>';
                $billinginfo .= '<tr><td>Mobile: ' . $order->bill_mobile . '</td></tr>';
                $billinginfo .= '</table>';

                $emailtemplate = EmailTemplate::where('template_type', '=', '2')->where('status', '=', '1')->first();
                if ($emailtemplate) {
                    $emailsubject = $emailtemplate->subject;
                    $emailcontent = $emailtemplate->content;
                }

                $customer = Customer::where('cust_id', '=', $order->user_id)->first();
                if ($customer) {
                    $customername = $customer->cust_firstname . ' ' . $customer->cust_lastname;
                    $customeremail = $customer->cust_email;
                }

                $emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
                $emailsubject = str_replace('{status}', 'payment not successful', $emailsubject);
                $emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
                $emailcontent = str_replace('{customername}', $customername, $emailcontent);
                $emailcontent = str_replace('{logo}', $logo, $emailcontent);
                $emailcontent = str_replace('{email}', $adminemail, $emailcontent);
                $emailcontent = str_replace('{orderid}', $orderid, $emailcontent);
                $emailcontent = str_replace('{companyaddress}', $companydetails, $emailcontent);
                $emailcontent = str_replace('{statusdetails}', $statusdetails, $emailcontent);
                $emailcontent = str_replace('{billinginfo}', $billinginfo, $emailcontent);
                $emailcontent = str_replace('{shippinginfo}', $shippinginfo, $emailcontent);
                $emailcontent = str_replace('{paymentmethod}', $order->pay_method, $emailcontent);
                $emailcontent = str_replace('{orderdetails}', $itemdetails, $emailcontent);

                $headers = 'From: ' . $companyname . ' ' . $adminemail . '' . "\r\n";
                $headers .= 'Reply-To: ' . $adminemail . "\r\n";
                $headers .= 'X-Mailer: PHP/' . phpversion();
                $headers .= "MIME-Version: 1.0\r\n";
                $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";

                //@mail($customeremail, $emailsubject, $emailcontent, $headers);

                //@mail($adminemail, $emailsubject, $emailcontent, $headers);
                Mail::to([$customeremail, $adminemail])->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));
            }
        }

        $data = response()->json(['response' => 'failed', 'message' => 'Your Payment Transaction has been cancelled', 'orderid' => $orderid]);
        return $data;
    }

    /**
     * The app reports an order's payment result here. Public, so nothing it says is trusted: an
     * unpaid order becomes paid only when the gateway confirms the payment, and no other status
     * can be set (shipping and refunds are admin only). Request and success response are unchanged.
     */
    public function updateorder(Request $request)
    {
        $orderid = $request->orderid;
        $requested = (string) $request->orderstatus;
        $updated = response()->json(['response' => 'success', 'message' => 'Order Update', 'orderid' => $orderid]);

        $order = OrderMaster::where('order_id', '=', $orderid)->first();
        $isPending = $order && (int) $order->order_status === 0;

        if ($order && $requested === '1') {
            // Already paid or further along (shipped, ...): leave it as it is.
            if (! $isPending || $this->paymentConfirmed($request, $order->order_id)) {
                return $updated;
            }
            return $this->paymentPendingResponse($orderid);
        }

        // "Still pending" for a pending order: nothing to change.
        if ($isPending && $requested === '0') {
            return $updated;
        }

        Log::warning('UPDATEORDER REFUSED', ['order_id' => $orderid, 'requested_status' => $requested, 'current_status' => $order->order_status ?? null]);

        return response()->json(['response' => 'failed', 'message' => 'Order status could not be updated', 'orderid' => $orderid]);
    }

    /**
     * Server-side quote for a mobile order: the customer's server cart (cart_details)
     * when they have one, otherwise the products in the request priced from the
     * database (guest checkout).
     */
    private function serverQuoteFor($customerId, $guestCheckout, array $orderinfo, $shipCountry): array
    {
        $items = $guestCheckout ? collect() : DB::table('cart_details')->where('user_id', $customerId)->get();

        if ($items->isEmpty()) {
            $items = collect($orderinfo['products'] ?? [])->map(fn($p) => (object) [
                'prod_id' => $p['id'],
                'prod_quantity' => $p['quantity'],
                'prod_option_id' => $p['option_id'] ?? 0,
            ]);
        }

        return $this->mobileCheckoutQuote->forItems($items, $shipCountry, $orderinfo['shipmethod'], $orderinfo['couponid'] ?? '');
    }

    public function getShippingPackagePrice(Request $request)
    {
        $orderinfo = $request->orderinfo[0] ?? null;
        $quote = [];

        if ($orderinfo) {
            $quote = $this->mobileCheckoutQuote->forCustomer(
                $orderinfo['customer_id'],
                $orderinfo['country'],
                $orderinfo['shipmethod'],
                $orderinfo['couponcode'] ?? ''
            );
        }

        return response()->json(['response' => 'success', 'message' => 'Shipping & Packaing Price'] + $quote);
    }

    public function getshipandpackingprice(Request $request)
    {
        $data = [];
        $packagingprice = $shippingprice = $deliverycost = $packingfee = $grandtotal = 0;
        $orderinfo = $request->orderinfo;

        if ($orderinfo) {
            $orderinfo = $orderinfo[0];
            $subtotal = $orderinfo['subtotal'];
            $gst = $orderinfo['tax_collected'];
            $deliverymethod = $orderinfo['shipmethod'];
            $country = $orderinfo['country'];
            $couponcode = $orderinfo['couponcode'];

            $cartitems = $orderinfo['products'];

            $settings = PaymentSettings::where('Id', '=', '1')->select('min_package_fee')->first();
            if ($country != 'SG') {
                $packingfee = $settings->min_package_fee;
            }

            $boxfees = $totalweight = 0;

            $cart = new Cart();

            foreach ($cartitems as $cartitem) {
                $totalweight = $totalweight + $cartitem['weight'];
                $shippingbox = $cartitem['shippingbox'];
                $quantity = $cartitem['quantity'];
                $deliverycost += $cart->shippingCost($country, $deliverymethod, $shippingbox, $quantity, $subtotal, $gst);
                $boxfees = $cart->getPackagingFee($country, $totalweight, $subtotal, $gst, $deliverymethod, $shippingbox, $quantity);
            }

            // Calculate default category shipping cost
            $defaultDeliveryCharges = [];
            if (!in_array($deliverymethod, [1, 3, 10])) {
                foreach ($cartitems as $val) {
                    $product = Product::where('Id', $val['id'])->first();
                    if ($product) {
                        $category = Category::where('TypeId', $product->Types)->first();
                        if ($category) {
                            $existsCategoryShippingCharge = CategoryShippingCharge::where('status', 1)
                                ->whereRaw('FIND_IN_SET(?, category_ids)', [$product->Types])
                                ->first();
                            if ($existsCategoryShippingCharge && !in_array($existsCategoryShippingCharge->id, $defaultDeliveryCharges))
                                $defaultDeliveryCharges[] = $existsCategoryShippingCharge->id;
                        }
                    }
                }
            }

            if (!empty($defaultDeliveryCharges)) $deliverycost = CategoryShippingCharge::where('status', 1)
                ->whereIn('id', $defaultDeliveryCharges)->sum('amount');
            //End

            $packingfee = number_format(($packingfee + $boxfees), 2);

            $discounttype = $disamount = 0;
            $discounttext = '';

            $discount = $cart->getDiscount($subtotal, $gst, $deliverycost, $packingfee, $discounttype, $disamount);

            $grandtotal = $cart->getGrandTotal($subtotal, $gst, $deliverycost, $packingfee, $discount);
        }

        return response()->json(['response' => 'success', 'message' => 'Shipping & Packaing Price', 'packagingprice' => $packingfee, 'shippingprice' => $deliverycost, 'grandtotal' => $grandtotal]);
    }

    public function discountcoupon(Request $request)
    {
        $data = [];

        $orderinfo = $request->orderinfo;
        $usage = 0;
        $countryid = $allowapply = 0;
        $chkcategory = $chkbrand = 1;
        $country = $response = '';
        if ($orderinfo) {
            $orderinfo = $orderinfo[0];
            $customerid = $orderinfo['customer_id'];
            $couponcode = $orderinfo['couponcode'];
            $cartitems = $orderinfo['products'];

            $cust = Customer::where('cust_id', '=', $customerid)->first();

            $coupondata = Couponcode::where('coupon_code', '=', $couponcode)->where('status', '=', '1')->first();

            if (!empty($coupondata)) {
                $date = date('Y-m-d');

                if (strtotime($coupondata->validity) >= strtotime($date)) {

                    if ($cartitems) {
                        if ($coupondata->category_id > 0) {
                            foreach ($cartitems as $cartitem) {
                                $chkproduct = Product::where('Id', '=', $cartitem['id'])->where('Types', '=', $coupondata->category_id)->where('ProdStatus', '=', '1')->first();
                                if (!$chkproduct) {
                                    $chkcategory = 0;
                                    break;
                                }
                            }
                        }
                        if ($coupondata->brand_id > 0) {
                            foreach ($cartitems as $cartitem) {
                                $chkproduct = Product::where('Id', '=', $cartitem['id'])->where('Brand', '=', $coupondata->brand_id)->where('ProdStatus', '=', '1')->first();
                                if (!$chkproduct) {
                                    $chkbrand = 0;
                                    break;
                                }
                            }
                        }

                        if ($coupondata->customer_id > 0) {
                            if ($customerid == $coupondata->customer_id) {
                                if ($coupondata->customer_type == 1) {
                                    $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customerid)->count();
                                } elseif ($coupondata->customer_type == 2) {
                                    $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->count();
                                }
                                if ($coupondata->nooftimes > $usage) {
                                    $allowapply = 1;
                                } else {
                                    $response = 'Coupon Code Usage Limit Exceeded!';
                                }
                            } else {
                                $allowapply = 0;
                                $response = 'Invalid Coupon Code!';
                            }
                        } else {
                            if ($coupondata->customer_type == 3) {
                                if ($cust->group_admin == 1) {
                                    $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customerid)->count();
                                    if ($coupondata->nooftimes > $usage) {
                                        $allowapply = 1;
                                    } else {
                                        $response = 'Coupon Code Usage Limit Exceeded!';
                                    }
                                } else {
                                    $allowapply = 0;
                                }
                            } else {
                                if ($coupondata->customer_type == 1) {
                                    $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customerid)->count();
                                } elseif ($coupondata->customer_type == 2) {
                                    $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->count();
                                }
                                if ($coupondata->nooftimes > $usage) {
                                    $allowapply = 1;
                                } else {
                                    $response = 'Coupon Code Usage Limit Exceeded!';
                                }
                            }
                        }
                    }
                } else {
                    $response = 'Coupon Code Expired!';
                }
            } else {
                $response = 'Invalid Coupon Code!';
            }

            if ($allowapply == 1 && $chkbrand == 1 && $chkcategory == 1) {
                $discounttext = '';
                if ($coupondata->discount_type == 1) {
                    $discounttext = $coupondata->discount . '%';
                } else {
                    $discounttext = '$' . $coupondata->discount;
                }
                $data = response()->json(['response' => 'success', 'message' => 'Valid Coupon Code', 'discount' => $coupondata->discount, 'discounttext' => $discounttext, 'couponid' => $coupondata->id]);
            } else {
                $data = response()->json(['response' => 'success', 'message' => $response, 'discount' => '', 'discounttext' => '', 'couponid' => '']);
            }
        } else {
            $data = response()->json(['response' => 'success', 'message' => $response, 'discount' => '', 'discounttext' => '', 'couponid' => '']);
        }
        return $data;
    }

    public function iOSCreateStripePaymentIntend(Request $request)
    {
        $data = ['status' => false];
        $paymentmethod = PaymentMethods::where('id', 3)->orWhere('payment_name', 'LIKE', '%Credit Card')->select(['payment_mode', 'api_signature', 'test_api_signature'])->first();

        if ($paymentmethod) {

            $stripesignature = $paymentmethod->payment_mode == 'live' ? $paymentmethod->api_signature : $paymentmethod->test_api_signature;

            Stripe\Stripe::setApiKey($stripesignature);

            try {

                $shippingAddress = $request->has('shipping') ? $request->shipping[0] : [];

                // Charge the order's stored (server-checked) total when the app names the
                // order; fall back to the amount it sent. Stripe needs whole cents.
                $amount = $request['orderinfo'][0]['amount'];
                if ($request->filled('order_id')) {
                    $order = OrderMaster::where('order_id', $request->order_id)->where('order_status', 0)->first();
                    if ($order) {
                        $amount = $order->payable_amount;
                    }
                }

                $paymentIntent = \Stripe\PaymentIntent::create([
                    'amount' => (int) round((float) str_replace(',', '', (string) $amount) * 100),
                    'currency' => 'sgd',
                    'automatic_payment_methods' => [
                        'enabled' => true,
                    ],
                    "description" => "Payment from Ios Application and payment method is - " . ($request->has('payment_method') ? $request->payment_method : '') . ".",
                    "metadata" => ["order_id" => $request->has('order_id') ? $request->order_id : ''],
                    "shipping" => [
                        'name' => !empty($shippingAddress) ? $shippingAddress['ship_fname'] . ' ' . $shippingAddress['ship_lname'] : '-',
                        'address' => !empty($shippingAddress) ? [
                            "line1" => $shippingAddress['ship_address1'],
                            "line2" => $shippingAddress['ship_address2'],
                            "city" => $shippingAddress['ship_city'],
                            "state" => $shippingAddress['ship_state'],
                            "postal_code" => $shippingAddress['ship_zip'],
                            "country" => $shippingAddress['ship_country'],
                        ] : [],
                    ],
                ]);

                $data['status'] = true;
                $data['clientSecret'] = $paymentIntent->client_secret;
            } catch (\Exception $e) {
                // Was "catch (Exception ...)" with no import, i.e. a class that does not
                // exist, so Stripe errors became 500s instead of this JSON reply.
                $data['message'] = $e->getMessage();
            }
        } else {
            $data['message'] = 'Payment method is not found';
        }

        return response()->json($data);
    }

    public function createquotation(Request $request)
    {
        $data = [];
        $shipcountryname = $billcountryname = '';
        $orderincid = $orderid = $taxValue = 0;
        $orderinfo = $request->orderinfo;

        if ($orderinfo) {
            $orderinfo = $orderinfo[0];
            $userid = $orderinfo['customer_id'];

            $billinginfo = $orderinfo['billing'][0];
            $shippinginfo = $orderinfo['shipping'][0];
            //$carddetails = $orderinfo['carddetails'][0];

            $guestCheckout = $userid <= 0;
            if ($guestCheckout) {
                $chkcustomer = Customer::where('cust_email', '=', $billinginfo['bill_email'])->select('cust_id')->first();
                if (!$chkcustomer) {
                    // Fixed in Phase 3: $countryid was used before it was set (guest checkout
                    // crashed), and the new id was read back as "the highest cust_id" (a race
                    // when two customers are created at once).
                    $guestCountryId = (int) Country::where('countrycode', $billinginfo['bill_country'] ?? '')->value('countryid');
                    $userid = Customer::insertGetId(array('cust_firstname' => $billinginfo['bill_fname'], 'cust_lastname' => $billinginfo['bill_lname'], 'cust_email' => $billinginfo['bill_email'], 'cust_address1' => $billinginfo['bill_address1'] ?? '', 'cust_address2' => $billinginfo['bill_address2'] ?? '', 'cust_city' => $billinginfo['bill_city'], 'cust_state' => $billinginfo['bill_state'], 'cust_country' => $guestCountryId, 'cust_zip' => $billinginfo['bill_zip'], 'cust_phone' => $billinginfo['bill_mobile'], 'cust_status' => 0));
                } else {
                    $userid = $chkcustomer->cust_id;
                }
            }

            $subtotal = $orderinfo['subtotal'];
            $gst = $orderinfo['tax_collected'];
            $packingfee = $orderinfo['packagingfee'];
            $deliverycost = $orderinfo['shippingcost'];
            $grandtotal = $orderinfo['payable_amount'];
            $paymethodname = $orderinfo['paymethod'];
            $discount = $orderinfo['discount'];
            $couponid = $orderinfo['couponid'];
            $discounttext = $orderinfo['discounttext'];
            $deliverynote = $orderinfo['deliverynote'];
            $taxtitle = $deliverytype = '';
            $shipdata = ShippingMethods::where('Id', '=', $orderinfo['shipmethod'])->select('EnName')->first();
            if ($shipdata) {
                $deliverytype = $shipdata->EnName;
            }

            $countrydata = Country::where('countrycode', '=', $shippinginfo['ship_country'])->select('countryid', 'taxtitle', 'taxpercentage')->first();
            if ($countrydata) {
                $countryid = $countrydata->countryid;
                $taxtitle = $countrydata->taxtitle;
                $taxValue = $countrydata->taxpercentage;
            }

            $ordermaster = new OrderMaster;
            $ordermaster['user_id'] = $userid;
            $ordermaster['ship_method'] = $orderinfo['shipmethod'];
            $ordermaster['pay_method'] = $orderinfo['paymethod'];
            $ordermaster['mobile_platform'] = $orderinfo['mobile_platform'] ?? '';
            $ordermaster['shipping_cost'] = str_replace(',', '', $orderinfo['shippingcost']);
            $ordermaster['packaging_fee'] = str_replace(',', '', $orderinfo['packagingfee']);
            $ordermaster['tax_label'] = trim($taxtitle . ' (' . $taxValue . '%)');
            $ordermaster['tax_percentage'] = $taxValue;
            $ordermaster['tax_collected'] = str_replace(',', '', $orderinfo['tax_collected']);
            $ordermaster['discount_amount'] = str_replace(',', '', $discount);
            $ordermaster['discount_id'] = $couponid;
            $ordermaster['payable_amount'] = str_replace(',', '', $orderinfo['payable_amount']);
            $ordermaster['order_status'] = '0';
            $ordermaster['order_from'] = '1';
            $ordermaster['order_type'] = '2';
            $ordermaster['delivery_instructions'] = $deliverynote;
            $ordermaster['if_items_unavailabel'] = $orderinfo['if_items_unavailabel'];
            $ordermaster['bill_fname'] = $billinginfo['bill_fname'];
            $ordermaster['bill_lname'] = $billinginfo['bill_lname'];
            $ordermaster['bill_email'] = $billinginfo['bill_email'];
            $ordermaster['bill_mobile'] = $billinginfo['bill_mobile'];
            $ordermaster['bill_compname'] = $billinginfo['bill_compname'];
            $ordermaster['bill_ads1'] = $billinginfo['bill_address1'];
            $ordermaster['bill_ads2'] = $billinginfo['bill_address2'];
            $ordermaster['bill_city'] = $billinginfo['bill_city'];
            $ordermaster['bill_state'] = $billinginfo['bill_state'];
            $ordermaster['bill_zip'] = $billinginfo['bill_zip'];
            $ordermaster['bill_country'] = $billinginfo['bill_country'];
            $ordermaster['ship_fname'] = $shippinginfo['ship_fname'];
            $ordermaster['ship_lname'] = $shippinginfo['ship_lname'];
            $ordermaster['ship_email'] = $shippinginfo['ship_email'];
            $ordermaster['ship_mobile'] = $shippinginfo['ship_mobile'];
            $ordermaster['ship_ads1'] = $shippinginfo['ship_address1'];
            $ordermaster['ship_ads2'] = $shippinginfo['ship_address2'];
            $ordermaster['ship_country'] = $shippinginfo['ship_country'];
            $ordermaster['ship_city'] = $shippinginfo['ship_city'];
            $ordermaster['ship_state'] = $shippinginfo['ship_state'];
            $ordermaster['ship_zip'] = $shippinginfo['ship_zip'];
            $ordermaster->save();

            // The new order's id from the insert ($primaryKey is "id"), not the racy "highest order_id"
            $order = (object) ['order_id' => $ordermaster->id];
            if ($order) {
                $orderid = $order->order_id;
                $orderincid = $order->order_id;
                $quotationid = $order->order_id;
            }

            $atomeitems = [];
            $cartitems = $orderinfo['products'];

            $itemdetails = '<table style="width:100%; background:#f1f1f142; padding:10px;">';
            $itemdetails .= '<tr><th width="40%">Item</th><th width="15%" style="text-align:center;">Quantity</th><th width="25%" style="text-align:right">Price</th><th width="20%" style="text-align:right">Total</th></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';

            // Order lines + stock, replacing (not duplicating) them when the app retries
            // with existorderid. Fixed in Phase 3.
            OrderLines::sync($orderid, collect($cartitems)->map(fn($cart) => [
                'prod_id' => $cart['id'],
                'prod_name' => $cart['name'],
                'prod_quantity' => $cart['quantity'],
                'prod_unit_price' => str_replace(',', '', $cart['price']),
                'prod_option' => $cart['option'],
                'Weight' => $cart['weight'],
                'prod_code' => $cart['code'],
            ])->values()->all());

            foreach ($cartitems as $cart) {
                $desc = $image = '';

                // Description and image only when stock remains (same rule as before:
                // "stock left after this order > 0" == "stock before > quantity")
                $product = Product::where('Id', '=', $cart['id'])->select('Quantity', 'Image', 'EnShortDesc')->first();
                if ($product->Quantity > 0) {
                    $desc = $product->EnShortDesc;
                    if ($desc == '') {
                        $desc = $cart['name'];
                    }
                    $image = url('/') . '/uploads/product/' . $product->Image;
                }

                $productname = $cart['name'];

                $sku = $ean = "";
                if ($cart['code']) {
                    $sku = $cart['code'];
                    $ean = $cart['code'];
                }

                $itemdetails .= '<tr><td>' . $cart['name'] . '</td><td style="text-align:center;">' . $cart['quantity'] . '</td><td style="text-align:right">$' . number_format($cart['price'], 2) . '</td><td style="text-align:right">$' . number_format($cart['total'], 2) . '</td></tr>';
            }

            $countrydata = Country::where('countrycode', '=', $billinginfo['bill_country'])->select('countryid', 'countryname')->first();
            if ($countrydata) {
                $countryid = $countrydata->countryid;
                $billcountryname = $countrydata->countryname;
            }

            $shipcountrydata = Country::where('countrycode', '=', $shippinginfo['ship_country'])->select('countryid', 'countryname')->first();
            if ($shipcountrydata) {
                $shipcountryname = $shipcountrydata->countryname;
            }

            Customer::where('cust_id', '=', $userid)->update(array('cust_firstname' => $billinginfo['bill_fname'], 'cust_lastname' => $billinginfo['bill_lname'], 'cust_address1' => $billinginfo['bill_address1'], 'cust_address2' => $billinginfo['bill_address2'], 'cust_city' => $billinginfo['bill_city'], 'cust_state' => $billinginfo['bill_state'], 'cust_country' => $countryid, 'cust_zip' => $billinginfo['bill_zip'], 'cust_phone' => $billinginfo['bill_mobile']));

            $setting = Settings::where('id', '=', '1')->first();
            if ($setting) {
                $companyname = $setting->company_name;
                $adminemail = $setting->admin_email;
                $ccemail = $setting->cc_email;
            }

            $currency = 'SGD';
            $paysettings = PaymentSettings::where('id', '=', '1')->select('currency_type')->first();
            if ($paysettings) {
                $currency = $paysettings->currency_type;
            }

            //Start
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Sub Total</td><td style="text-align:right;">$' . $subtotal . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>' . $taxtitle . '</td><td style="text-align:right;">$' . $gst . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Shipping (' . $deliverytype . ')</td><td style="text-align:right;">$' . $deliverycost . '</td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Packing Fee</td><td style="text-align:right;">$' . $packingfee . '</td></tr>';
            if ($discounttext != '' && $discount != 0) {
                $itemdetails .= '<tr><td colspan="2"></td><td>Discount(' . $discounttext . ')</td><td style="text-align:right;">$' . $discount . '</td></tr>';
            }
            $itemdetails .= '<tr><td colspan="2"></td><td><b>Grand Total</b></td><td style="text-align:right;"><b>$' . $grandtotal . '</b></td></tr>';
            $itemdetails .= '</table>';

            $billing = '';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_fname'] . ' ' . $billinginfo['bill_lname'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_address1'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_address2'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_city'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_state'] . ' - ' . $billinginfo['bill_zip'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_country'] . '</p>';

            $shipping = '';
            $shipping .= '<p style="margin:0;">' . $shippinginfo['ship_fname'] . ' ' . $shippinginfo['ship_lname'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $shippinginfo['ship_address1'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $shippinginfo['ship_address2'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $shippinginfo['ship_city'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $shippinginfo['ship_state'] . ' - ' . $shippinginfo['ship_zip'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $shippinginfo['ship_country'] . '</p>';

            $emailtemplate = EmailTemplate::where('template_type', '=', '10')->where('status', '=', '1')->first();
            if ($emailtemplate) {

                if (strlen($orderid) == 3) {
                    $orderid = '0' . $orderid;
                } elseif (strlen($orderid) == 2) {
                    $orderid = '00' . $orderid;
                } elseif (strlen($orderid) == 1) {
                    $orderid = '000' . $orderid;
                }
                $orderid = 'Q' . date('Ymd') . $orderid;

                $emailsubject = $emailtemplate->subject;
                $emailcontent = $emailtemplate->content;
                $logo = url('/') . '/front/img/logo.png';
                $logo = '<img src="' . $logo . '">';
                $emailsubject = str_replace('{companyname}', $setting->company_name, $emailsubject);
                $emailsubject = str_replace('{date}', date("d-M-Y"), $emailsubject);
                $emailcontent = str_replace('{companyname}', $setting->company_name, $emailcontent);
                $emailcontent = str_replace('{companyaddress}', nl2br($setting->company_address), $emailcontent);
                $emailcontent = str_replace('{companyfax}', $setting->company_fax, $emailcontent);
                $emailcontent = str_replace('{companygstno}', $setting->GST_res_no, $emailcontent);
                $emailcontent = str_replace('{logo}', $logo, $emailcontent);
                $emailcontent = str_replace('{email}', $adminemail, $emailcontent);
                $emailcontent = str_replace('{invoiceno}', $orderid, $emailcontent);
                $emailcontent = str_replace('{date}', date("d-M-Y"), $emailcontent);
                $emailcontent = str_replace('{orderstatus}', 'Payment Pending', $emailcontent);
                $emailcontent = str_replace('{billinginfo}', $billing, $emailcontent);
                $emailcontent = str_replace('{shippinginfo}', $shipping, $emailcontent);
                $emailcontent = str_replace('{deliverymethod}', $deliverytype, $emailcontent);
                $emailcontent = str_replace('{orderdetails}', $itemdetails, $emailcontent);

                $custemail = $billinginfo['bill_email'];


                Mail::to($custemail)->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));
            }
            //End

            $data = response()->json(['response' => 'success', 'message' => 'Quotation Created', 'orderid' => $orderincid]);
        } else {
            $data = response()->json(['response' => 'success', 'message' => 'Quotation Not Created', 'orderid' => 0]);
        }
        return $data;
    }

    public function makerepayment(Request $request)
    {
        $data = [];
        $orderid = $request->orderid;
        $orders = OrderMaster::where('order_id', '=', $orderid)->first();
        $orderdetails = OrderDetails::where('order_id', '=', $orderid)->get();
        $paymentmethods = PaymentMethods::available()->where('status', '=', '1')->get();

        $cart = $cartdata = $cartdataMobile = $quotionDetails = [];
        $cartcount = 1;
        $optionprice = 0;
        $prodoption = '';
        $sesid = $request->customerid;
        $ifItemsUnavailabel = [
            '1' => 'Call me',
            '2' => 'Do not replace',
            '3' => 'Replace',
        ];

        if ($orderdetails) {

            $quotionDetails[0]['order_id'] = $orders->order_id;
            $quotionDetails[0]['payable_amount'] = $orders->payable_amount;
            $quotionDetails[0]['paymethod'] = $orders->pay_method;
            $quotionDetails[0]['order_status'] = $this->orderStatus[$orders->order_status] ?? $this->orderStatus['0'];
            $quotionDetails[0]['order_date'] = $orders->date_entered;
            $quotionDetails[0]['deliveryMethod'] = $orders->ship_method;
            $quotionDetails[0]['deliveryNotes'] = $orders->delivery_instructions;
            $quotionDetails[0]['ifItemsUnavailabel'] = $ifItemsUnavailabel[$orders->if_items_unavailabel] ?? '';

            $quotionDetails[0]['billingAddress'][] = [
                'first_name' => $orders->bill_fname,
                'last_name' => $orders->bill_lname,
                'address_line_one' => $orders->bill_ads1,
                'address_line_two' => $orders->bill_ads2,
                'city' => $orders->bill_city,
                'state' => $orders->bill_state,
                'country' => $orders->bill_country,
                'zipCode' => $orders->bill_zip,
                'ipAddress' => $orders->bill_ipaddress,
                'companyName' => $orders->bill_compname,
                'nameOnCard' => $orders->bill_name_oncard,
                'email' => $orders->bill_email,
                'mobile' => $orders->bill_mobile,
                'fax' => $orders->bill_fax,
                'landLine' => $orders->bill_landline,
            ];
            $quotionDetails[0]['shippingAddres'][] = [
                'first_name' => $orders->ship_fname,
                'last_name' => $orders->ship_lname,
                'address_line_one' => $orders->ship_ads1,
                'address_line_two' => $orders->ship_ads2,
                'city' => $orders->ship_city,
                'state' => $orders->ship_state,
                'country' => $orders->ship_country,
                'zipCode' => $orders->ship_zip,
                'ipAddress' => $orders->ship_ipaddress,
                'companyName' => $orders->ship_compname,
                'nameOnCard' => $orders->ship_name_oncard,
                'email' => $orders->ship_email,
                'mobile' => $orders->ship_mobile,
                'fax' => $orders->ship_fax,
                'landLine' => $orders->ship_landline,
            ];

            DB::table('cart_details')->where('user_id', '=', $sesid)->delete();
            foreach ($orderdetails as $orderdetail) {
                $product = Product::where('Id', '=', $orderdetail->prod_id)->first();

                if ($product->Quantity > 0) {
                    $ses_productid = $orderdetail->prod_id;
                    $productid = $orderdetail->prod_id;
                    $ses_productname = $product->EnName;
                    $ses_qty = $orderdetail->prod_quantity;
                    $optionid = $orderdetail->prod_option;

                    //$price = new \App\Models\Price();
                    //$productprice = $price->getPrice($orderdetail->prod_id);

                    if ($orders->order_type == 1) {

                        $price = new \App\Models\Price();
                        $productprice = $price->getDiscountPrice($productid);
                        if ($optionid > 0) {
                            $options = ProductOptions::where('Id', '=', $optionid)->first();
                            $optionprice = $options->Price;
                            $optionprice = $price->getOptionPrice($productid, $optionid);
                            $prodoption = $options->Title;
                            //$optionid = $options->Id;
                        }

                        $productprice = $productprice + $optionprice;
                    } else {
                        $productprice = $orderdetail->prod_unit_price;
                    }

                    /*if($optionid > 0) {
                    $options = ProductOptions::where('Id', '=', $optionid)->first();
                    $optionprice = $options->Price;
                    $prodoption = $options->Title;
                    }*/

                    //$productprice = $productprice + $optionprice;

                    $ses_productprice = $productprice;
                    $ses_total = $ses_qty * $productprice;
                    $cart['productId'] = $ses_productid;
                    $cart['productName'] = $ses_productname;
                    $cart['qty'] = $ses_qty;
                    $cart['price'] = $ses_productprice;
                    $cart['total'] = $ses_total;
                    $cart['image'] = $product->Image;
                    $cart['productoption'] = $prodoption;
                    $cart['option_id'] = $optionid;
                    $cart['weight'] = $product->Weight;
                    $cart['productWeight'] = $product->Weight;
                    $cart['productcode'] = $product->Code;
                    $cart['color'] = $product->Color;
                    $cart['size'] = $product->Size;
                    $cart['shippingbox'] = $product->ShippingBox;
                    $cartdata[$sesid][] = $cart;
                    $cartdataMobile[] = $cart;
                    ++$cartcount;

                    DB::table('cart_details')->insert(array('user_id' => $sesid, 'prod_id' => $productid, 'prod_name' => $ses_productname, 'prod_option' => $prodoption, 'prod_quantity' => $ses_qty, 'prod_unit_price' => $ses_productprice, 'prod_code' => $product->Code, 'Weight' => $product->Weight, 'row_key' => $cartcount, 'prod_option_id' => $optionid));
                }
            }

            Session::put('cartdata', $cartdata);
        }

        $data = response()->json(['response' => 'success', 'message' => 'Shopping Cart', 'subtotal' => (!empty($orders) ? (string) ($orders->payable_amount - $orders->tax_collected) : 0), 'gst' => $orders->tax_collected ?? 0, 'grandtotal' => $orders->payable_amount ?? 0, 'cartcount' => count($cartdataMobile), 'quotionDetails' => $quotionDetails, 'cartdetails' => $cartdataMobile]);
        return $data;
    }
}
