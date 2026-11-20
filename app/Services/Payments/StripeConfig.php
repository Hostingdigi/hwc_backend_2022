<?php

namespace App\Services\Payments;

use App\Models\PaymentMethods;

/**
 * Which Stripe account mode this server uses, and its keys. The one place that decides it,
 * for the web checkout, API v2, the webhook, payment verification and preflight.
 *
 * Mode comes from the environment, not the database: STRIPE_MODE=test|live, and when empty,
 * live in production and test everywhere else. (The database is shared/copied between
 * environments, so a "live" row copied to local or staging must not take real payments.)
 *
 * Keys come from config/services.php (STRIPE_TEST_* / STRIPE_LIVE_*), falling back to the
 * admin's Payment Methods row (Id 3): test_api_key / test_api_signature for test,
 * api_key / api_signature for live.
 */
class StripeConfig
{
    public const TEST = 'test';
    public const LIVE = 'live';

    /** STRIPE_MODE, else PAYMENT_MODE (shared with PayPal / Atome), else live only in production. */
    public static function mode(): string
    {
        if (self::modeIsExplicit()) {
            return strtolower(trim((string) config('services.stripe.mode')));
        }

        return GatewayCredentials::mode();
    }

    public static function isLive(): bool
    {
        return self::mode() === self::LIVE;
    }

    /** Whether the mode was set explicitly (STRIPE_MODE) rather than defaulted from APP_ENV. */
    public static function modeIsExplicit(): bool
    {
        return in_array(strtolower(trim((string) config('services.stripe.mode'))), [self::TEST, self::LIVE], true);
    }

    public static function publishableKey(): string
    {
        return self::value('publishable_key', self::isLive() ? 'api_key' : 'test_api_key');
    }

    public static function secretKey(): string
    {
        return self::value('secret_key', self::isLive() ? 'api_signature' : 'test_api_signature');
    }

    public static function webhookSecret(): string
    {
        $secret = (string) config('services.stripe.' . self::mode() . '.webhook_secret');

        return $secret !== '' ? $secret : (string) config('services.stripe.webhook_secret');
    }

    /**
     * Configuration problems that must block card payments (empty = ready).
     * Catches a missing key and, above all, a key from the other mode
     * (e.g. a live key while in test mode would take real money).
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $mode = self::mode();
        $problems = [];

        foreach (['publishable' => self::publishableKey(), 'secret' => self::secretKey()] as $type => $key) {
            if ($key === '') {
                $problems[] = "Stripe $mode $type key is empty";
                continue;
            }

            $keyMode = self::keyMode($key);
            if ($keyMode !== $mode) {
                $problems[] = "Stripe $type key is a " . ($keyMode ?? 'unrecognised') . " key but the mode is $mode";
            }
        }

        return $problems;
    }

    /** "test" / "live" from a key prefix (pk_test_, sk_live_, rk_test_ ...), null if unrecognised. */
    public static function keyMode(string $key): ?string
    {
        if (preg_match('/^(pk|sk|rk)_(test|live)_/', $key, $m)) {
            return $m[2];
        }

        return null;
    }

    private static function value(string $configKey, string $column): string
    {
        $value = trim((string) config('services.stripe.' . self::mode() . '.' . $configKey));
        if ($value !== '') {
            return $value;
        }

        static $row = false;
        if ($row === false) {
            $row = PaymentMethods::where('Id', GatewayCredentials::STRIPE)->first();
        }

        return trim((string) ($row->{$column} ?? ''));
    }
}
