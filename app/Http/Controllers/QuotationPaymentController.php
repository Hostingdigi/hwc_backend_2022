<?php

namespace App\Http\Controllers;

use App\Models\OrderDetails;
use App\Models\OrderMaster;
use App\Models\PaymentMethods;
use App\Models\Product;
use App\Models\ShippingMethods;
use App\Services\OrderPayments;
use App\Services\PaymentVerifier;
use App\Services\Payments\AtomeCheckout;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\PayPalCheckout;
use App\Services\Quotations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Paying a quotation as it is: its own lines and total (the quoted prices), never the cart.
 * Card goes through the Stripe page (GET /stripe?quote=ID); PayPal and Atome redirect to the
 * gateway and come back here. Every path ends in OrderPayments::markPaid() only after the
 * gateway confirms the money, which marks the quotation converted (quotation_status 1).
 */
class QuotationPaymentController extends Controller
{
    /** Methods a quotation can be paid with (GrabPay still only works from the cart). */
    private const METHODS = [GatewayCredentials::STRIPE, GatewayCredentials::PAYPAL, GatewayCredentials::ATOME];

    public function __construct(private OrderPayments $payments)
    {
    }

    /** GET /quotations/{id}/pay: choose how to pay. */
    public function show(Request $request, $orderid)
    {
        [$order, $error] = $this->payable($request, $orderid);
        if ($error) return $error;

        $methods = $this->methods();
        $lines = OrderDetails::where('order_id', $order->order_id)->get();
        $images = Product::whereIn('Id', $lines->pluck('prod_id'))->pluck('Image', 'Id');

        return view('frontend.customer.quotationpay', [
            'order' => $order,
            'lines' => $lines,
            'images' => $images,
            'methods' => $methods,
            'atomeEligible' => AtomeCheckout::isEligible($order->bill_country, $order->bill_mobile),
            'deliveryMethod' => (string) ShippingMethods::where('Id', $order->ship_method)->value('EnName'),
            'quotationNo' => $order->displayNumber(),
            'validUntil' => Quotations::expiresAt($order),
        ]);
    }

    /** POST /quotations/{id}/pay: start the chosen payment. */
    public function choose(Request $request, $orderid)
    {
        [$order, $error] = $this->payable($request, $orderid);
        if ($error) return $error;

        $payUrl = 'quotations/' . $order->order_id . '/pay';
        $method = $this->methods()->firstWhere('Id', (int) $request->input('paymentmethod'));
        if (! $method) return redirect($payUrl)->with('error', 'Please choose a payment method.');

        $id = (int) $method->Id;

        if ($id === GatewayCredentials::ATOME && ! AtomeCheckout::isEligible($order->bill_country, $order->bill_mobile)) {
            return redirect($payUrl)->with('error', 'Atome needs a billing address in a supported country and a mobile number of at least 8 digits.');
        }

        // pay_method tells PaymentVerifier (and the admin) which gateway this payment uses.
        OrderMaster::where('order_id', $order->order_id)->update(['pay_method' => $method->payment_name]);
        $order->pay_method = $method->payment_name;

        if ($id === GatewayCredentials::STRIPE) {
            return redirect('stripe?quote=' . $order->order_id);
        }

        try {
            if ($id === GatewayCredentials::PAYPAL) {
                $created = app(PayPalCheckout::class)->createOrder($order, url($payUrl . '/paypal/return'), url($payUrl . '?cancelled=1'));
                if (! $created['approve_url']) throw new \RuntimeException('PayPal returned no approval link.');

                return redirect()->away($created['approve_url']);
            }

            // A new reference per attempt (Atome refuses a reused one), saved for the return check.
            $reference = AtomeCheckout::newReference($order);
            $atomeUrl = app(AtomeCheckout::class)->createPayment($order, url($payUrl . '/atome/return'), url($payUrl . '?cancelled=1'), true, $reference);
            OrderMaster::where('order_id', $order->order_id)->update(['trans_id' => $reference]);

            return redirect()->away($atomeUrl);
        } catch (Throwable $e) {
            Log::error('QUOTATION PAYMENT START FAILED', ['order_id' => $order->order_id, 'method' => $method->payment_name, 'error' => $e->getMessage()]);

            return redirect($payUrl)->with('error', $method->payment_name . ' is not available right now. Please try another payment method.');
        }
    }

    /** GET /quotations/{id}/pay/paypal/return?token=...: PayPal sends the buyer back; capture the payment. */
    public function paypalReturn(Request $request, $orderid, PayPalCheckout $paypal)
    {
        $order = $this->ownQuotation($request, $orderid);
        if (! $order) return redirect('quotations');
        if ((int) $order->order_status !== 0) return redirect('success?orderid=' . $order->order_id); // already paid (refresh)

        $paypalOrderId = (string) $request->query('token', '');
        $captureId = null;

        if ($paypalOrderId !== '') {
            try {
                // Captures, then checks it belongs to this quotation and paid its full total.
                $captureId = $paypal->capture($order, $paypalOrderId);
            } catch (Throwable $e) {
                Log::error('QUOTATION PAYPAL CAPTURE FAILED', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
            }
        }

        if (! $captureId) {
            return redirect('quotations/' . $order->order_id . '/pay')->with('error', 'Your PayPal payment was not completed. You have not been charged; please try again.');
        }

        $this->payments->markPaid($order, $captureId);

        return redirect('success?orderid=' . $order->order_id);
    }

    /** GET /quotations/{id}/pay/atome/return: Atome sends the customer back; ask Atome whether it is paid. */
    public function atomeReturn(Request $request, $orderid, PaymentVerifier $verifier)
    {
        $order = $this->ownQuotation($request, $orderid);
        if (! $order) return redirect('quotations');
        if ((int) $order->order_status !== 0) return redirect('success?orderid=' . $order->order_id);

        // GET /payments/{order_id} at Atome: status PAID and the full quotation amount.
        $result = $verifier->verify($order);
        if ($result['verified']) {
            $this->payments->markPaid($order, (string) $result['transaction_id']);

            return redirect('success?orderid=' . $order->order_id);
        }

        Log::warning('QUOTATION ATOME NOT CONFIRMED', ['order_id' => $order->order_id, 'reason' => $result['reason']]);

        // Still processing at Atome: tell the customer it is being confirmed rather than asking them to pay again.
        if (str_contains(strtoupper($result['reason']), 'PROCESSING')) {
            return view('frontend.payment.pendingverification', ['orderid' => $order->order_id]);
        }

        return redirect('quotations/' . $order->order_id . '/pay')->with('error', 'Your Atome payment was not completed. Please try again or choose another payment method.');
    }

    /** Active methods a quotation can use, in the admin's order. */
    private function methods()
    {
        return PaymentMethods::available()->where('status', 1)->whereIn('Id', self::METHODS)
            ->get(['Id', 'payment_name', 'payment_logo']);
    }

    /** @return array{0: ?OrderMaster, 1: mixed} the quotation, or a redirect explaining why it cannot be paid */
    private function payable(Request $request, $orderid): array
    {
        $order = OrderMaster::where('order_id', (int) $orderid)->where('order_type', 2)->first();
        $reason = Quotations::whyNotPayable($request->user(), $order);

        if ($reason) {
            return [null, redirect($order ? 'quotations/' . $order->order_id : 'quotations')->with('error', $reason)];
        }

        return [$order, null];
    }

    /** For the gateway returns: the quotation this customer may pay (owner, or group admin). */
    private function ownQuotation(Request $request, $orderid): ?OrderMaster
    {
        $order = OrderMaster::where('order_id', (int) $orderid)->where('order_type', 2)->first();

        return Quotations::canView($request->user(), $order) ? $order : null;
    }
}
