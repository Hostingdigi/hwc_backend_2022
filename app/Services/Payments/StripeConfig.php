<?php

namespace App\Services\Payments;

/**
 * Which Stripe mode this server uses, and its keys. The one place that decides it, for the web
 * checkout, API v2, the webhook, payment verification and preflight.
 *
 * Managed in admin > Payment Methods > Debit / Credit Card (Id 3):
 *  - Payment Mode: test or live;
 *  - test: test_api_key (pk_test_), test_api_signature (sk_test_), test_webhook_secret;
 *  - live: api_key (pk_live_), api_signature (sk_live_), webhook_secret.
 *
 * .env can override: STRIPE_MODE=test|live (else PAYMENT_MODE) forces the mode; STRIPE_{TEST,LIVE}_*
 * keys and STRIPE_*WEBHOOK_SECRET are used only when the admin field is empty.
 * A key from the other mode (pk_live_ while in test) blocks card payments, see problems().
 */
class StripeConfig
{
    public const TEST = 'test';
    public const LIVE = 'live';

    public static function mode(): string
    {
        return self::override() ?? GatewayCredentials::modeFor(GatewayCredentials::STRIPE);
    }

    public static function isLive(): bool
    {
        return self::mode() === self::LIVE;
    }

    /** STRIPE_MODE from .env when set to test or live. */
    public static function override(): ?string
    {
        $mode = strtolower(trim((string) config('services.stripe.mode')));

        return in_array($mode, [self::TEST, self::LIVE], true) ? $mode : null;
    }

    /** Where the mode comes from, for diagnostics (preflight). */
    public static function modeSource(): string
    {
        if (self::override() !== null) {
            return 'STRIPE_MODE in .env';
        }

        return GatewayCredentials::modeSource(GatewayCredentials::STRIPE);
    }

    public static function publishableKey(): string
    {
        return self::value(self::isLive() ? 'api_key' : 'test_api_key', 'publishable_key');
    }

    public static function secretKey(): string
    {
        return self::value(self::isLive() ? 'api_signature' : 'test_api_signature', 'secret_key');
    }

    public static function webhookSecret(): string
    {
        $secret = self::value(self::isLive() ? 'webhook_secret' : 'test_webhook_secret', 'webhook_secret');

        return $secret !== '' ? $secret : trim((string) config('services.stripe.webhook_secret'));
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

    /** The admin field, else the .env value (services.stripe.{mode}.{configKey}). */
    private static function value(string $column, string $configKey): string
    {
        $value = trim((string) (GatewayCredentials::row(GatewayCredentials::STRIPE)?->{$column} ?? ''));
        if ($value !== '') {
            return $value;
        }

        return trim((string) config('services.stripe.' . self::mode() . '.' . $configKey));
    }
}
