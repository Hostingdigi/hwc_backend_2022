<?php

namespace App\Services\Payments;

use App\Models\OrderDetails;
use App\Models\OrderMaster;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Atome "pay later" payments for API v2 orders (the same calls as the v1
 * createorder Atome branch). The result is confirmed afterwards with
 * GET /payments/{order_id} (PaymentVerifier).
 */
class AtomeCheckout
{
    /** Countries Atome serves (billing country); Atome also needs a mobile number of 8+ digits. */
    public const COUNTRIES = ['SG', 'MY', 'HK', 'ID', 'TH', 'TW', 'VN', 'PH', 'JP', 'KR'];

    public static function isEligible(?string $billCountry, ?string $mobile): bool
    {
        return in_array(strtoupper((string) $billCountry), self::COUNTRIES, true)
            && strlen(preg_replace('/\D/', '', (string) $mobile)) >= 8;
    }

    /**
     * A reference for one payment attempt: "{order_id}-{time}". Atome refuses a second payment with
     * the same reference, so a retry on the same order needs a new one. Saved in order.trans_id;
     * PaymentVerifier looks the payment up by it.
     */
    public static function newReference(OrderMaster $order): string
    {
        return $order->order_id . '-' . time();
    }

    /** The Atome reference of an order: its saved attempt reference, else the order id (app orders). */
    public static function referenceOf(OrderMaster $order): string
    {
        $saved = (string) $order->trans_id;

        return str_starts_with($saved, $order->order_id . '-') ? $saved : (string) $order->order_id;
    }

    /**
     * @param  bool  $forBrowser  web checkout: Atome's web page (redirectUrl) instead of the app link
     * @param  string|null  $reference  this attempt's reference (newReference()); default the order id
     * @return string the URL to send the customer to
     */
    public function createPayment(OrderMaster $order, string $resultUrl, string $cancelUrl, bool $forBrowser = false, ?string $reference = null): string
    {
        $reference = $reference ?? (string) $order->order_id;
        $creds = GatewayCredentials::for(GatewayCredentials::ATOME);
        $cents = fn ($v) => (int) round((float) str_replace(',', '', (string) $v) * 100);
        $mobile = substr(preg_replace('/\D/', '', (string) $order->bill_mobile), -8);

        $items = OrderDetails::where('order_id', $order->order_id)->get()->map(fn ($l) => [
            'itemId' => (string) $l->prod_id, 'name' => $l->prod_name, 'quantity' => (int) $l->prod_quantity,
            'price' => $cents($l->prod_unit_price), 'originalPrice' => $cents($l->prod_unit_price),
        ])->all();

        $response = Http::withBasicAuth($creds['key'], $creds['secret'])->acceptJson()->post(rtrim($creds['url'], '/') . '/payments', [
            'referenceId' => $reference,
            'merchantReferenceId' => $reference,
            'currency' => 'SGD',
            'amount' => $cents($order->payable_amount),
            'originalAmount' => $cents($order->payable_amount),
            'taxAmount' => $cents($order->tax_collected),
            'shippingAmount' => $cents($order->shipping_cost),
            'callbackUrl' => url('/atomecallback'),
            'paymentResultUrl' => $resultUrl,
            'paymentCancelUrl' => $cancelUrl,
            'customerInfo' => ['mobileNumber' => $mobile, 'fullName' => trim($order->bill_fname . ' ' . $order->bill_lname), 'email' => $order->bill_email],
            'shippingAddress' => ['countryCode' => $order->ship_country, 'lines' => [$order->ship_ads1], 'postCode' => $order->ship_zip],
            'billingAddress' => ['countryCode' => $order->bill_country, 'lines' => [$order->bill_ads1], 'postCode' => $order->bill_zip],
            'items' => $items,
        ]);

        $url = $forBrowser
            ? ($response->json('redirectUrl') ?? $response->json('appPaymentUrl'))
            : ($response->json('appPaymentUrl') ?? $response->json('redirectUrl'));
        if (!$response->successful() || !$url) {
            throw new RuntimeException('Atome payment could not be created.');
        }

        return $url;
    }
}
