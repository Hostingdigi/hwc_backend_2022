<?php

namespace App\Services\Payments;

use App\Models\PaymentMethods;

/**
 * Credentials for a payment gateway from its paymentmethods row (managed in the
 * admin under Settings > Payment Methods): the test or the live values.
 *
 * Test or live comes from the environment, not the row's payment_mode, so a database
 * copied from production to local / staging can never take real payments:
 * PAYMENT_MODE=test|live (services.payments.mode); empty = live in production, test elsewhere.
 * Stripe has its own StripeConfig (STRIPE_MODE, falling back to PAYMENT_MODE).
 */
class GatewayCredentials
{
    // paymentmethods.Id values used throughout the app
    public const STRIPE = 3;
    public const PAYPAL = 6;
    public const ATOME = 7;

    public const TEST = 'test';
    public const LIVE = 'live';

    /** "test" or "live" for every gateway except Stripe (see StripeConfig). */
    public static function mode(): string
    {
        $mode = strtolower(trim((string) config('services.payments.mode')));

        if (in_array($mode, [self::TEST, self::LIVE], true)) {
            return $mode;
        }

        return app()->isProduction() ? self::LIVE : self::TEST;
    }

    public static function modeIsExplicit(): bool
    {
        return in_array(strtolower(trim((string) config('services.payments.mode'))), [self::TEST, self::LIVE], true);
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

        $pm = PaymentMethods::where('id', $paymentMethodId)->first();
        $live = self::mode() === self::LIVE;

        return [
            'live' => $live,
            'key' => (string) ($pm ? ($live ? $pm->api_key : $pm->test_api_key) : ''),
            'secret' => (string) ($pm ? ($live ? $pm->api_signature : $pm->test_api_signature) : ''),
            'url' => (string) ($pm ? ($live ? $pm->live_url : $pm->testing_url) : ''),
        ];
    }
}
