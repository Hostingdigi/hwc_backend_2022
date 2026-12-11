<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Country;
use App\Models\Couponcode;
use App\Models\CouponCodeUsage;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\OrderDetails;
use App\Models\OrderMaster;
use App\Models\Paymentlog;
use App\Models\PaymentMethods;
use App\Models\PaymentSettings;
use App\Models\Product;
use App\Models\SessionCart;
use App\Models\Settings;
use App\Models\ShippingMethods;
use App\Services\CartServices;
use App\Services\OrderServices;
use App\Services\PaymentVerifier;
use DB;
use Illuminate\Http\Request;
use Mail;
use Session;
use Stripe;
use Log;
use Exception;
use App\Models\OrderPayment;

class PaymentController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    protected $cartServices = null;
    protected $orderServices = null;

    public function __construct(CartServices $cartServices, OrderServices $orderServices)
    {
        $this->cartServices = $cartServices;
        $this->orderServices = $orderServices;

    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    /**
     * GET /stripe: card payment page (Stripe Payment Element + PaymentIntent).
     *
     * Card details go from the browser straight to Stripe; this server never sees them.
     * The order is created (or the customer's unpaid one reused) here, and the intent is for
     * its stored total, so the amount shown is the amount charged. 3D Secure is handled by
     * Stripe.js, which then sends the customer to GET /stripe/return.
     * Test or live: StripeConfig (STRIPE_MODE; default live only in production).
     */
    public function stripe(Request $request, \App\Services\Payments\StripePayments $stripe)
    {
        $user = $request->user();

        // Paying a quotation (from /makepayment): the quotation itself, not the cart.
        if ($request->filled('quote')) return $this->stripeForQuotation($request, $stripe, (int) $request->query('quote'));

        if (! $user->cartDetails()->exists()) return redirect('cart');

        $sessionCart = SessionCart::where('cust_id', $user->cust_id)->first();
        if (! $sessionCart || ! Session::has('billinginfo')) return redirect('checkout');
        if ($this->cartChangedSinceCheckout($user)) return $this->backToReviewChangedCart();

        $problems = \App\Services\Payments\StripeConfig::problems();
        if ($problems) {
            Log::error('STRIPE NOT CONFIGURED', ['mode' => \App\Services\Payments\StripeConfig::mode(), 'problems' => $problems]);
            return redirect('placeorder')->with('error', 'Card payments are temporarily unavailable. Please choose another payment method.');
        }

        // Creates the order, or reuses this customer's unpaid one (refresh / retry); lines follow the cart.
        $orderCreate = $this->orderServices->createOrder();
        if (! $orderCreate['status']) return redirect('placeorder')->with('error', 'We could not create your order. Please try again.');

        $order = OrderMaster::where('order_id', $orderCreate['orderId'])->first();

        try {
            $intent = $stripe->intentForOrder($order, $order->trans_id);
        } catch (\Throwable $e) {
            Log::error('STRIPE INTENT FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            return redirect('placeorder')->with('error', 'Card payments are temporarily unavailable. Please choose another payment method.');
        }

        // Remember the intent on the order, so a retry reuses it and the payment can be verified.
        OrderMaster::where('order_id', $order->order_id)->update(['trans_id' => $intent['id']]);

        $billinginfo = json_decode($sessionCart->billinginfo, true) ?: [];
        $cartItems = $this->cartServices->cartItems($billinginfo['ship_country'] ?? null);
        if (empty($cartItems['cartItems'])) return redirect('cart');

        return view('frontend.payment.stripe', [
            'cartdata' => $cartItems['cartItems'],
            'subtotal' => $cartItems['subTotal'],
            'taxtitle' => $sessionCart->taxtitle,
            'taxLabelOnly' => $sessionCart->taxLabelOnly,
            'gst' => $sessionCart->gst,
            'deliverytype' => $sessionCart->deliverytype,
            'deliverycost' => $sessionCart->deliverycost,
            'packingfee' => $sessionCart->packingfee,
            'fuelcharges' => $sessionCart->fuelcharges,
            'handlingfee' => $sessionCart->handlingfee,
            'discount' => $sessionCart->discount,
            'discounttext' => $sessionCart->discounttext,
            'grandtotal' => $order->payable_amount, // exactly what the intent charges
            // The card form does not ask for the address (country / postal code); these go to Stripe instead.
            'billingDetails' => \App\Services\Payments\StripePayments::billingDetails($billinginfo),
            'stripeKey' => \App\Services\Payments\StripeConfig::publishableKey(),
            'stripeTestMode' => ! \App\Services\Payments\StripeConfig::isLive(),
            'clientSecret' => $intent['client_secret'],
            'returnUrl' => url('stripe/return'),
            'backUrl' => url('placeorder'),
        ]);
    }

    /**
     * Card payment for a quotation, at its quoted prices and totals (no cart, no new order):
     * the intent is for the quotation's own payable_amount, so the amount shown is the amount charged.
     */
    private function stripeForQuotation(Request $request, \App\Services\Payments\StripePayments $stripe, int $quoteId)
    {
        $user = $request->user();
        $order = OrderMaster::where('order_id', $quoteId)->where('order_type', 2)->first();

        $reason = \App\Services\Quotations::whyNotPayable($user, $order);
        if ($reason) return redirect($order ? 'quotations/' . $order->order_id : 'quotations')->with('error', $reason);

        $backUrl = url('quotations/' . $order->order_id . '/pay'); // choose another payment method

        $problems = \App\Services\Payments\StripeConfig::problems();
        if ($problems) {
            Log::error('STRIPE NOT CONFIGURED', ['mode' => \App\Services\Payments\StripeConfig::mode(), 'problems' => $problems]);
            return redirect($backUrl)->with('error', 'Card payments are temporarily unavailable. Please contact us to pay this quotation.');
        }

        try {
            $intent = $stripe->intentForOrder($order, $order->trans_id);
        } catch (\Throwable $e) {
            Log::error('STRIPE INTENT FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            return redirect($backUrl)->with('error', 'Card payments are temporarily unavailable. Please try again later.');
        }

        // pay_method tells PaymentVerifier this is a card payment; trans_id lets a retry reuse the intent.
        $cardMethodName = (string) PaymentMethods::where('Id', \App\Services\Payments\GatewayCredentials::STRIPE)->value('payment_name');
        OrderMaster::where('order_id', $order->order_id)->update(['trans_id' => $intent['id'], 'pay_method' => $cardMethodName ?: 'Debit / Credit Card']);

        // The quotation's own lines and totals, shaped like cart lines for the card page.
        $lines = OrderDetails::where('order_id', $order->order_id)->get();
        $images = Product::whereIn('Id', $lines->pluck('prod_id'))->pluck('Image', 'Id');
        $cartdata = $lines->map(fn ($line) => [
            'productName' => $line->prod_name,
            'productoption' => $line->prod_option,
            'qty' => $line->prod_quantity,
            'price' => $line->prod_unit_price,
            'total' => $line->prod_unit_price * $line->prod_quantity,
            'image' => $images[$line->prod_id] ?? '',
        ])->all();

        $fees = (float) $order->shipping_cost + (float) $order->packaging_fee + (float) $order->tax_collected
            + (float) $order->fuelcharges + (float) $order->handlingfee;

        return view('frontend.payment.stripe', [
            'cartdata' => $cartdata,
            'subtotal' => (float) $order->payable_amount + (float) $order->discount_amount - $fees,
            'taxtitle' => $order->tax_label ?: 'Tax',
            'taxLabelOnly' => '',
            'gst' => $order->tax_collected,
            'deliverytype' => (string) ShippingMethods::where('Id', $order->ship_method)->value('EnName'),
            'deliverycost' => $order->shipping_cost,
            'packingfee' => $order->packaging_fee,
            'fuelcharges' => $order->fuelcharges,
            'handlingfee' => $order->handlingfee,
            'discount' => $order->discount_amount,
            'discounttext' => (float) $order->discount_amount != 0 ? 'Coupon' : '',
            'grandtotal' => $order->payable_amount,
            'billingDetails' => \App\Services\Payments\StripePayments::billingDetails($order->only([
                'bill_fname', 'bill_lname', 'bill_email', 'bill_mobile', 'bill_ads1', 'bill_ads2', 'bill_city', 'bill_state', 'bill_zip', 'bill_country',
            ])),
            'stripeKey' => \App\Services\Payments\StripeConfig::publishableKey(),
            'stripeTestMode' => ! \App\Services\Payments\StripeConfig::isLive(),
            'clientSecret' => $intent['client_secret'],
            'returnUrl' => url('stripe/return'),
            'backUrl' => $backUrl,
            'quotationNumber' => $order->displayNumber(),
        ]);
    }

    /**
     * GET /stripe/return?payment_intent=pi_...: where Stripe.js sends the customer after paying
     * (and after 3D Secure). The intent is checked with Stripe, never trusted from the URL.
     */
    public function stripeReturn(Request $request, \App\Services\Payments\StripePayments $stripe,
        \App\Services\OrderPayments $payments, PaymentVerifier $verifier)
    {
        $intentId = (string) $request->query('payment_intent', '');
        if (! str_starts_with($intentId, 'pi_')) return redirect('placeorder');

        try {
            $intent = $stripe->retrieveIntent($intentId);
        } catch (\Throwable $e) {
            Log::error('STRIPE RETURN: intent not found', ['intent' => $intentId, 'error' => $e->getMessage()]);
            return redirect('stripe')->with('pay_error', 'We could not confirm your payment. Please try again.');
        }

        // Only the customer's own order, or a quotation of their group (a group admin may pay it).
        $user = $request->user();
        $order = OrderMaster::where('order_id', (int) ($intent->metadata->order_id ?? 0))->first();
        if ($order && (int) $order->user_id !== (int) $user->cust_id && ! \App\Services\Quotations::canView($user, $order)) {
            $order = null;
        }
        if (! $order) {
            Log::warning('STRIPE RETURN: order not matched', ['intent' => $intentId, 'user' => $request->user()->cust_id]);
            return redirect('placeorder');
        }

        if ($intent->status === 'succeeded') {
            // Same checks as everywhere else: status, amount, intent not used by another order.
            $result = $verifier->verify($order, ['payment_intent' => $intentId]);
            if (! $result['verified']) {
                Log::warning('STRIPE RETURN: verification failed', ['order_id' => $order->order_id, 'reason' => $result['reason']]);
                return view('frontend.payment.pendingverification', ['orderid' => $order->order_id]);
            }

            // Idempotent (the webhook may get there first): paid, cart emptied, confirmation emailed.
            $payments->markPaid($order, $intentId);

            return redirect('success?orderid=' . $order->order_id);
        }

        if ($intent->status === 'processing') {
            // Settles shortly; the webhook marks it paid.
            return view('frontend.payment.pendingverification', ['orderid' => $order->order_id]);
        }

        // Declined / 3D Secure failed or cancelled: back to the card page to try again (same order).
        $message = $intent->last_payment_error->message ?? 'Your payment was not completed. Please try again.';
        OrderPayment::where('order_id', $order->order_id)->latest('id')->limit(1)->update(['error_reason' => $message]);

        $retryUrl = (int) $order->order_type === 2 ? 'stripe?quote=' . $order->order_id : 'stripe';

        return redirect($retryUrl)->with('pay_error', $message);
    }

    public function paymentLogUpdate($orderId, $status, $errorMessage = null)
    {
        OrderMaster::where('order_id', $orderId)->update(['is_fulfilled' => 1]);

        $lastPayment = OrderPayment::where('order_id', $orderId)->latest()->first();
        if($lastPayment){
            $paymentData = [
                'payment_status' => $status,
            ];
            if($errorMessage) $paymentData += ['error_reason' => $errorMessage];
            $lastPayment->update($paymentData);
        }
    }

    /**
     * Cart checkout: the order for the current cart (created, or the customer's unpaid one reused,
     * by OrderServices::createOrder(), which also writes its lines and stock), or a redirect.
     *
     * @return array{0: ?OrderMaster, 1: mixed}
     */
    private function cartOrder(Request $request): array
    {
        $user = $request->user();
        if (! $user->cartDetails()->exists()) return [null, redirect('cart')];
        if (! SessionCart::where('cust_id', $user->cust_id)->exists() || ! Session::has('billinginfo')) return [null, redirect('checkout')];
        if ($this->cartChangedSinceCheckout($user)) return [null, $this->backToReviewChangedCart()];

        $orderCreate = $this->orderServices->createOrder();
        if (! $orderCreate['status']) {
            return [null, redirect('placeorder')->with('error', 'We could not create your order. Please try again.')];
        }

        return [OrderMaster::where('order_id', $orderCreate['orderId'])->first(), null];
    }

    /**
     * True when the cart is not the one the place-order page worked the totals out for
     * (lines added, removed or changed since, e.g. in the app, which shares cart_details).
     * The session_cart totals would then not match the order lines.
     */
    private function cartChangedSinceCheckout($user): bool
    {
        return ! hash_equals((string) Session::get('checkout_cart_signature', ''), \App\Models\CartDetail::signature($user->cust_id));
    }

    /** Back to the place-order page, which works the totals out again for the current cart. */
    private function backToReviewChangedCart()
    {
        return redirect('placeorder')->with('error', 'Your cart has changed (for example in our app). Please check the updated total and choose your payment method again.');
    }

    /** The signed-in customer's own cart order a gateway sent them back for (?order=ID). */
    private function returnedOrder(Request $request): ?OrderMaster
    {
        return OrderMaster::where('order_id', (int) $request->query('order'))
            ->where('user_id', $request->user()->cust_id)->where('order_type', 1)->first();
    }

    /**
     * GET /paypal (from paymentform): PayPal Orders v2 for the order's stored total; the customer
     * approves at PayPal and comes back to GET /paypal/return, where the payment is captured.
     * Test or live: PAYMENT_MODE (GatewayCredentials).
     */
    public function paypal(Request $request, \App\Services\Payments\PayPalCheckout $paypal)
    {
        [$order, $redirect] = $this->cartOrder($request);
        if ($redirect) return $redirect;

        $back = 'paypal/return?order=' . $order->order_id;

        try {
            $created = $paypal->createOrder($order, url($back), url($back . '&cancelled=1'));
            if (! $created['approve_url']) throw new \RuntimeException('PayPal returned no approval link.');
        } catch (\Throwable $e) {
            Log::error('PAYPAL START FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            return redirect('placeorder')->with('error', 'PayPal is not available right now. Please choose another payment method.');
        }

        return redirect()->away($created['approve_url']);
    }

    /** GET /paypal/return?order=ID&token=...: capture, then success (or back to the payment choice). */
    public function paypalReturn(Request $request, \App\Services\Payments\PayPalCheckout $paypal, \App\Services\OrderPayments $payments)
    {
        $order = $this->returnedOrder($request);
        if (! $order) return redirect('placeorder');
        if ((int) $order->order_status !== 0) return redirect('success?orderid=' . $order->order_id); // already paid (refresh)

        if ($request->boolean('cancelled')) {
            return redirect('placeorder')->with('error', 'The PayPal payment was cancelled. You have not been charged.');
        }

        $captureId = null;
        $paypalOrderId = (string) $request->query('token', '');
        if ($paypalOrderId !== '') {
            try {
                // Captures, then checks it belongs to this order and paid its full total.
                $captureId = $paypal->capture($order, $paypalOrderId);
            } catch (\Throwable $e) {
                Log::error('PAYPAL CAPTURE FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            }
        }

        if (! $captureId) {
            return redirect('placeorder')->with('error', 'Your PayPal payment was not completed. You have not been charged; please try again.');
        }

        // Paid, cart emptied, confirmation emailed (idempotent).
        $payments->markPaid($order, $captureId);

        return redirect('success?orderid=' . $order->order_id);
    }

    /**
     * GET /atome (from paymentform): Atome payment for the order's stored total; the customer pays at
     * Atome and comes back to GET /atome/return, where the result is checked with Atome.
     * Test or live: PAYMENT_MODE (GatewayCredentials).
     */
    public function atome(Request $request, \App\Services\Payments\AtomeCheckout $atome)
    {
        $billinginfo = Session::get('billinginfo', []);
        if (! \App\Services\Payments\AtomeCheckout::isEligible($billinginfo['bill_country'] ?? '', $billinginfo['bill_mobile'] ?? '')) {
            return redirect('placeorder')->with('error', 'Invalid Country / Phone Number');
        }

        [$order, $redirect] = $this->cartOrder($request);
        if ($redirect) return $redirect;

        $back = 'atome/return?order=' . $order->order_id;

        try {
            // A new reference per attempt (Atome refuses a reused one; the cart order is reused on retry).
            $reference = \App\Services\Payments\AtomeCheckout::newReference($order);
            $url = $atome->createPayment($order, url($back), url($back . '&cancelled=1'), true, $reference);
            OrderMaster::where('order_id', $order->order_id)->update(['trans_id' => $reference]);
        } catch (\Throwable $e) {
            Log::error('ATOME START FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            return redirect('placeorder')->with('error', 'Atome is not available right now. Please choose another payment method.');
        }

        return redirect()->away($url);
    }

    /** GET /atome/return?order=ID: ask Atome whether it is paid, then success / pending / back to the choice. */
    public function atomeReturn(Request $request, PaymentVerifier $verifier, \App\Services\OrderPayments $payments)
    {
        $order = $this->returnedOrder($request);
        if (! $order) return redirect('placeorder');
        if ((int) $order->order_status !== 0) return redirect('success?orderid=' . $order->order_id);

        if ($request->boolean('cancelled')) {
            return redirect('placeorder')->with('error', 'The Atome payment was cancelled. You have not been charged.');
        }

        // GET /payments/{reference} at Atome: status PAID and the full order amount.
        $result = $verifier->verify($order);
        if ($result['verified']) {
            $payments->markPaid($order, (string) $result['transaction_id']);

            return redirect('success?orderid=' . $order->order_id);
        }

        Log::warning('ATOME NOT CONFIRMED', ['order_id' => $order->order_id, 'reason' => $result['reason']]);

        if (str_contains(strtoupper($result['reason']), 'PROCESSING')) {
            return view('frontend.payment.pendingverification', ['orderid' => $order->order_id]);
        }

        return redirect('placeorder')->with('error', 'Your Atome payment was not completed. Please try again or choose another payment method.');
    }

    public function clearAllSession()
    {
        // Clear sessions
        session()->forget(['cartdata', 'deliverymethod', 'if_unavailable','billinginfo','paymentmethod','discount','discounttext','couponcode',
            'discounttype','old_order_id']);
    }

    public function success(Request $request)
    {
        $orderid = $request->orderid;

        // GrabPay sends the customer back to this URL (the redirect URI registered with Grab):
        // ?orderid=..&code=..&state=.. when approved, ?orderid=..&error=.. when not.
        if ($request->has('code') || $request->has('error')) {
            $grabResult = $this->completeGrabPay($request, (int) $orderid);
            if ($grabResult !== true) return $grabResult;
        }

        // Clear sessions (after GrabPay: a failed GrabPay goes back to the payment choice, which needs them)
        $this->clearAllSession();

        // Non-GrabPay returns (PayPal, Atome, Hoolah, Stripe) must be confirmed with the gateway
        if (!$request->has('code')) {
            $paymentVerifier = app(PaymentVerifier::class);
            $verification = $paymentVerifier->verify(OrderMaster::where('order_id', '=', $orderid)->first(), $request->all());
            if (!$paymentVerifier->allowsMarkingPaid($verification, $orderid)) {
                return view('frontend.payment.pendingverification', compact('orderid'));
            }
        }

        // Payment success, update order fulfillment status and payment details
        $this->paymentLogUpdate($orderid, 1);

        OrderMaster::where('order_id', '=', $orderid)->update(array('order_status' => '1'));
        $order = OrderMaster::where('order_id', '=', $orderid)->select('order_type')->first();
        if ($order) {
            
            if ($order->order_type == 2) OrderMaster::where('order_id', '=', $orderid)->update(array('quotation_status' => '1'));

            $order = OrderMaster::where('order_id', '=', $orderid)->first();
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
                $emailsubject = str_replace('{status}', 'Confirmed', $emailsubject);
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

                try
                {
                    // Mail::send([], [], function ($message) use ($adminemail, $customeremail, $emailsubject, $emailcontent) {
                    //     $message->to([$customeremail, $adminemail])
                    //         ->subject($emailsubject)
                    //         ->from(env('MAIL_USERNAME'), env('APP_NAME'))
                    //         ->html($emailcontent);
                    // });
                    
                }catch(Exception $e){}
            }
        }
        
        return view('frontend.payment.success', $this->successPageData($request));
    }

    /**
     * Order number and links for the success page: only a paid order the signed-in customer may see
     * (their own, or a quotation of their group). The order id comes from the URL, so anything
     * else gets the plain "order completed" message without details.
     */
    private function successPageData(Request $request): array
    {
        $user = $request->user();
        $order = OrderMaster::where('order_id', (int) $request->query('orderid', $request->input('orderid')))->where('order_status', '>', 0)->first();

        if (! $order || ! $user || ((int) $order->user_id !== (int) $user->cust_id && ! \App\Services\Quotations::canView($user, $order))) {
            return [];
        }

        // Only what the page shows: the number, the email it went to, and links to the order / invoice.
        return [
            'order' => $order,
            'orderNumber' => $order->displayNumber(),
        ];
    }

    public function grabpaywebhook(Request $request)
    {
        Log::info('Grabpay hook : ' . serialize($request->all()));
    }

    /**
     * GET /grabpay (from paymentform): charge/init for the order's stored total, then GrabID, where the
     * customer approves; Grab sends them back to /success?orderid=ID (completeGrabPay()).
     * Test or live: PAYMENT_MODE; test mode needs GRABPAY_TEST_* (GrabPay is hidden otherwise).
     */
    public function grabpay(Request $request, \App\Services\Payments\GrabPayCheckout $grab)
    {
        if (! $grab->isConfigured()) {
            return redirect('placeorder')->with('error', 'GrabPay is not available right now. Please choose another payment method.');
        }

        [$order, $redirect] = $this->cartOrder($request);
        if ($redirect) return $redirect;

        // One partnerTxID per attempt (Grab refuses a reused one; the cart order is reused on retry).
        $partnerTxId = \App\Services\Payments\GrabPayCheckout::newPartnerTxId($order);

        try {
            $grabRequest = $grab->initCharge($order, $partnerTxId);
        } catch (\Throwable $e) {
            Log::error('GRABPAY INIT FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            return redirect('placeorder')->with('error', 'GrabPay is not available right now. Please choose another payment method.');
        }

        // PKCE verifier and OAuth state stay on the server (session), not in browser cookies.
        $codeVerifier = bin2hex(random_bytes(32));
        $state = bin2hex(random_bytes(16));
        Session::put('grabpay', ['order_id' => (int) $order->order_id, 'partner_tx_id' => $partnerTxId, 'code_verifier' => $codeVerifier, 'state' => $state]);
        OrderMaster::where('order_id', $order->order_id)->update(['trans_id' => $partnerTxId]);

        return redirect()->away($grab->authorizeUrl($grabRequest, $this->grabPayRedirectUri($order->order_id), $codeVerifier, $state));
    }

    /** The redirect URI registered with Grab (it must be identical in authorize and token exchange). */
    private function grabPayRedirectUri(int $orderId): string
    {
        return url('success?orderid=' . $orderId);
    }

    /**
     * GrabPay return (from success()): exchange the code, complete the charge, mark the order paid.
     *
     * @return true|\Illuminate\Http\RedirectResponse true when the order is paid; otherwise where to go
     */
    private function completeGrabPay(Request $request, int $orderId)
    {
        $grab = app(\App\Services\Payments\GrabPayCheckout::class);
        $attempt = Session::get('grabpay');

        // Only the signed-in customer's own order.
        $order = OrderMaster::where('order_id', $orderId)->where('user_id', $request->user()->cust_id)->first();
        if (! $order) return redirect('placeorder');
        if ((int) $order->order_status !== 0) return true; // already paid (refresh)

        $retry = fn (string $message) => redirect('placeorder')->with('error', $message);

        if ($request->has('error')) {
            Session::forget('grabpay');
            return $retry('The GrabPay payment was cancelled. You have not been charged.');
        }

        // This browser must have started this attempt, and the OAuth state must match.
        if (! $attempt || (int) $attempt['order_id'] !== $orderId
            || ! hash_equals((string) $attempt['state'], (string) $request->query('state', $attempt['state']))) {
            Log::warning('GRABPAY RETURN: no matching attempt', ['order_id' => $orderId]);
            return $retry('Your GrabPay session has expired. Please try again; you have not been charged.');
        }

        try {
            $token = $grab->exchangeCode((string) $request->query('code'), $attempt['code_verifier'], $this->grabPayRedirectUri($orderId));
            $result = $grab->completeCharge($token, $attempt['partner_tx_id']);
        } catch (\Throwable $e) {
            Log::error('GRABPAY COMPLETE FAILED', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            return $retry('Your GrabPay payment could not be completed. Please try again or choose another payment method.');
        }

        try {
            Paymentlog::create(['pay_method' => 'GrabPay', 'order_id' => $orderId, 'received_values' => json_encode($result['body']), 'status' => $result['status']]);
        } catch (\Throwable $e) {
            Log::info('GRABPAY COMPLETE RESPONSE', ['order_id' => $orderId, 'status' => $result['status'], 'body' => $result['body']]);
        }

        if (! $result['paid']) {
            Log::warning('GRABPAY NOT PAID', ['order_id' => $orderId, 'status' => $result['status']]);
            return $retry('Your GrabPay payment was not completed. Please try again or choose another payment method.');
        }

        Session::forget('grabpay');
        // Paid, cart emptied, coupon recorded, confirmation emailed (idempotent).
        app(\App\Services\OrderPayments::class)->markPaid($order, (string) ($result['tx_id'] ?: $attempt['partner_tx_id']));

        return true;
    }
}
