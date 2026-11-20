<?php

namespace App\Services\Payments;

use App\Models\OrderMaster;

/**
 * Stripe PaymentIntents (web checkout and API v2) plus webhook verification.
 * The intent is always for the stored order total, in the mode StripeConfig decides.
 */
class StripePayments
{
    private function client(): \Stripe\StripeClient
    {
        return new \Stripe\StripeClient(StripeConfig::secretKey());
    }

    /** Order total in cents, as Stripe wants it (integer; float * 100 can be 1998.9999). */
    public static function amountInCents(OrderMaster $order): int
    {
        return (int) round((float) str_replace(',', '', (string) $order->payable_amount) * 100);
    }

    /** @return array{id: string, client_secret: string} */
    public function createIntent(OrderMaster $order): array
    {
        $intent = $this->client()->paymentIntents->create($this->intentParams($order));

        return ['id' => $intent->id, 'client_secret' => $intent->client_secret];
    }

    /**
     * Web checkout: the order's existing intent when it can still be paid (refresh, back button,
     * declined card), with its amount brought up to date; otherwise a new one.
     *
     * @return array{id: string, client_secret: string}
     */
    public function intentForOrder(OrderMaster $order, ?string $existingId): array
    {
        $client = $this->client();

        if ($existingId && str_starts_with($existingId, 'pi_')) {
            try {
                $intent = $client->paymentIntents->retrieve($existingId);
                $reusable = in_array($intent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)
                    && ($intent->metadata->order_id ?? null) === (string) $order->order_id;

                if ($reusable) {
                    if ((int) $intent->amount !== self::amountInCents($order)) {
                        $intent = $client->paymentIntents->update($intent->id, ['amount' => self::amountInCents($order)]);
                    }

                    return ['id' => $intent->id, 'client_secret' => $intent->client_secret];
                }
            } catch (\Stripe\Exception\InvalidRequestException $e) {
                // e.g. an intent from the other mode (test id while live): start a new one
            }
        }

        return $this->createIntent($order);
    }

    /**
     * Billing details for the card, from the checkout's (validated) billing info. The card form hides
     * its address fields, and Stripe then requires every address field to be sent at confirmation,
     * so each one is present (empty string when unknown) and the country is a valid 2-letter code.
     */
    public static function billingDetails(array $billinginfo): array
    {
        $text = fn (string $key) => trim((string) ($billinginfo[$key] ?? ''));

        $details = [
            'name' => trim($text('bill_fname') . ' ' . $text('bill_lname')),
            'phone' => $text('bill_mobile'),
            'address' => [
                'line1' => $text('bill_ads1'),
                'line2' => $text('bill_ads2'),
                'city' => $text('bill_city'),
                'state' => $text('bill_state'),
                'postal_code' => $text('bill_zip'),
                'country' => self::countryCode($text('bill_country')),
            ],
        ];

        // Stripe rejects an empty or invalid email, so it is only sent when valid.
        if (filter_var($text('bill_email'), FILTER_VALIDATE_EMAIL)) {
            $details['email'] = $text('bill_email');
        }

        return $details;
    }

    private static function countryCode(string $code): string
    {
        $code = strtoupper($code);

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : 'SG';
    }

    public function retrieveIntent(string $id): \Stripe\PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($id);
    }

    /**
     * Verifies a webhook payload against the signing secret of the current mode.
     *
     * @throws \Stripe\Exception\SignatureVerificationException|\UnexpectedValueException
     */
    public function webhookEvent(string $payload, string $signatureHeader): \Stripe\Event
    {
        return \Stripe\Webhook::constructEvent($payload, $signatureHeader, StripeConfig::webhookSecret());
    }

    private function intentParams(OrderMaster $order): array
    {
        $params = [
            'amount' => self::amountInCents($order),
            'currency' => 'sgd',
            'automatic_payment_methods' => ['enabled' => true],
            'description' => 'HardwareCity order ' . $order->order_id,
            'metadata' => ['order_id' => (string) $order->order_id],
        ];

        if (filter_var($order->bill_email, FILTER_VALIDATE_EMAIL)) {
            $params['receipt_email'] = $order->bill_email;
        }

        // Shipping address, set here on the server (fraud checks, and shown in the Stripe dashboard).
        if (trim((string) $order->ship_ads1) !== '') {
            $params['shipping'] = [
                'name' => trim($order->ship_fname . ' ' . $order->ship_lname) ?: 'Customer',
                'phone' => (string) $order->ship_mobile,
                'address' => [
                    'line1' => (string) $order->ship_ads1,
                    'line2' => (string) $order->ship_ads2,
                    'city' => (string) $order->ship_city,
                    'state' => (string) $order->ship_state,
                    'postal_code' => (string) $order->ship_zip,
                    'country' => self::countryCode((string) $order->ship_country),
                ],
            ];
        }

        return $params;
    }
}
