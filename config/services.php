<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Shared key for the catalogue/order sync endpoints in routes/api.php (ApiController)
    'integration' => [
        'key' => env('INTEGRATION_API_KEY'),
    ],

    // App\Services\PaymentVerifier: "enforce" keeps unverified orders pending, "log" only logs
    'payment_verification' => [
        'mode' => env('PAYMENT_VERIFICATION_MODE', 'enforce'),
    ],

    // Order status SMS (App\Models\SMS). Sending is still switched off in that
    // class; with no SID the client is not even created.
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        'messaging_service' => env('TWILIO_MESSAGING_SERVICE'),
    ],

    // Mobile createorder: "enforce" refuses an order whose app-sent total differs
    // from the server quote; "log" accepts it (old behaviour) but logs the mismatch
    'mobile_pricing' => [
        'mode' => env('MOBILE_PRICING_MODE', 'enforce'),
    ],

    // cXML punchout: the SharedSecret the buyer's procurement system sends in
    // Header/Sender/Credential. Setup requests are refused while this is empty.
    'punchout' => [
        'shared_secret' => env('PUNCHOUT_SHARED_SECRET'),
    ],

    // Stripe (App\Services\Payments\StripeConfig).
    // mode: "test" or "live". Empty = live in production, test everywhere else
    //       (local, staging). Staging can be switched to live with STRIPE_MODE=live.
    // Keys: per mode from here; an empty value falls back to the admin
    //       (Payment Methods > Debit / Credit Card: test_* columns / live columns).
    // Webhook: Stripe dashboard > Developers > Webhooks, events payment_intent.succeeded and payment_intent.payment_failed,
    //       URL https://<your domain>/api/webhooks/stripe. Test and live endpoints have
    //       different signing secrets; STRIPE_WEBHOOK_SECRET is the fallback for both.
    // Test or live for every payment gateway (Stripe, PayPal, Atome): "test" or "live".
    // Empty = live in production, test everywhere else. Keys stay in admin > Payment Methods
    // (test columns in test mode, live columns in live mode). STRIPE_MODE overrides it for Stripe.
    'payments' => [
        'mode' => env('PAYMENT_MODE'),
    ],

    // GrabPay (App\Services\Payments\GrabPayCheckout), mode from PAYMENT_MODE.
    // live: these values, each falling back to admin > Payment Methods > GrabPay (legacy columns:
    //       partner id = test_api_key, partner secret = api_key, client id = test_api_signature,
    //       client secret = api_signature, merchant id = merchant_id).
    // test: Grab's staging API with the GRABPAY_TEST_* values only (no database fallback, so a copied
    //       production row is never used). Without them GrabPay is hidden in test mode.
    'grabpay' => [
        'live' => [
            'url' => env('GRABPAY_LIVE_URL', 'https://partner-api.grab.com'),
            'partner_id' => env('GRABPAY_LIVE_PARTNER_ID'),
            'partner_secret' => env('GRABPAY_LIVE_PARTNER_SECRET'),
            'client_id' => env('GRABPAY_LIVE_CLIENT_ID'),
            'client_secret' => env('GRABPAY_LIVE_CLIENT_SECRET'),
            'merchant_id' => env('GRABPAY_LIVE_MERCHANT_ID'),
        ],
        'test' => [
            'url' => env('GRABPAY_TEST_URL', 'https://partner-api.stg-myteksi.com'),
            'partner_id' => env('GRABPAY_TEST_PARTNER_ID'),
            'partner_secret' => env('GRABPAY_TEST_PARTNER_SECRET'),
            'client_id' => env('GRABPAY_TEST_CLIENT_ID'),
            'client_secret' => env('GRABPAY_TEST_CLIENT_SECRET'),
            'merchant_id' => env('GRABPAY_TEST_MERCHANT_ID'),
        ],
    ],

    'stripe' => [
        'mode' => env('STRIPE_MODE'), // empty: StripeConfig falls back to PAYMENT_MODE
        'test' => [
            'publishable_key' => env('STRIPE_TEST_PUBLISHABLE_KEY'),
            'secret_key' => env('STRIPE_TEST_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_TEST_WEBHOOK_SECRET'),
        ],
        'live' => [
            'publishable_key' => env('STRIPE_LIVE_PUBLISHABLE_KEY'),
            'secret_key' => env('STRIPE_LIVE_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_LIVE_WEBHOOK_SECRET'),
        ],
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'recaptcha' => [
        'site_key' => env('GOOGLE_CAPTCHA_SITE_KEY'),
        'secret' => env('GOOGLE_CAPTCHA_SECRET_KEY'),
    ],

];
