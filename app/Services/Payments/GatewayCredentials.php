<?php

namespace App\Services\Payments;

use App\Models\PaymentMethods;

/**
 * Test or live, and the credentials, for each payment gateway, managed in admin > Payment Methods
 * (table paymentmethods): the row's "Payment Mode" picks test or live, and the row holds the keys.
 *
 * Optional override from .env: PAYMENT_MODE=test|live forces every gateway into that mode
 * (STRIPE_MODE does the same for Stripe only). Leave them empty to follow the admin settings.
 * Setting PAYMENT_MODE=test on staging / local is a safety lock: a database copied from production
 * (rows set to live) then still can't take real payments.
 */
class GatewayCredentials
{
    // paymentmethods.Id values used throughout the app
    public const STRIPE = 3;
    public const GRABPAY = 5;
    public const PAYPAL = 6;
    public const ATOME = 7;

    public const TEST = 'test';
    public const LIVE = 'live';

    /** "test" or "live" for a gateway: the .env override if set, else the admin row's Payment Mode. */
    public static function modeFor(int $paymentMethodId): string
    {
        return self::override() ?? self::rowMode($paymentMethodId);
    }

    /** PAYMENT_MODE from .env when it is set to test or live; null = follow the admin settings. */
    public static function override(): ?string
    {
        $mode = strtolower(trim((string) config('services.payments.mode')));

        return in_array($mode, [self::TEST, self::LIVE], true) ? $mode : null;
    }

    /** The row's payment_mode; anything other than "live" (empty, missing row) counts as test. */
    public static function rowMode(int $paymentMethodId): string
    {
        $mode = strtolower(trim((string) self::row($paymentMethodId)?->payment_mode));

        return $mode === self::LIVE ? self::LIVE : self::TEST;
    }

    /** Where the mode comes from, for diagnostics (preflight). */
    public static function modeSource(int $paymentMethodId): string
    {
        return self::override() !== null ? 'PAYMENT_MODE in .env' : 'admin > Payment Methods';
    }

    public static function row(int $paymentMethodId): ?PaymentMethods
    {
        return PaymentMethods::where('Id', $paymentMethodId)->first();
    }

    /** @return array{live: bool, key: string, secret: string, url: string} */
    public static function for(int $paymentMethodId): array
    {
        if ($paymentMethodId === self::STRIPE) {
            return [
                'live' => StripeConfig::isLive(),
                'key' => StripeConfig::publishableKey(),
                'secret' => StripeConfig::secretKey(),
                'url' => '',
            ];
        }

        $pm = self::row($paymentMethodId);
        $live = self::modeFor($paymentMethodId) === self::LIVE;

        return [
            'live' => $live,
            'key' => trim((string) ($pm ? ($live ? $pm->api_key : $pm->test_api_key) : '')),
            'secret' => trim((string) ($pm ? ($live ? $pm->api_signature : $pm->test_api_signature) : '')),
            'url' => trim((string) ($pm ? ($live ? $pm->live_url : $pm->testing_url) : '')),
        ];
    }
}
