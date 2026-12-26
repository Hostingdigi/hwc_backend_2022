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

    // Staging / local with a database copied from live: an uploaded file (product, brand, category
    // images ...) that is not on this server is fetched from the live site instead (redirect to
    // LIVE_MEDIA_URL/uploads/...). Files on this server, such as new uploads, are still served here.
    // Leave USE_LIVE_MEDIA off on the live site itself.
    'live_media' => [
        'enabled' => (bool) env('USE_LIVE_MEDIA', false),
        'url' => rtrim((string) env('LIVE_MEDIA_URL', ''), '/'),
    ],

    // Payment gateways (Stripe, GrabPay, PayPal, Atome) are managed in admin > Payment Methods:
    // each row's Payment Mode picks test or live, and the row holds the keys for both modes.
    // PAYMENT_MODE=test|live here forces every gateway into that mode (STRIPE_MODE: Stripe only).
    // Leave empty to follow the admin. Set PAYMENT_MODE=test on staging/local as a safety lock when
    // the database is copied from production (rows set to live).
    'payments' => [
        'mode' => env('PAYMENT_MODE'),
    ],

    // GrabPay (App\Services\Payments\GrabPayCheckout): keys from admin > Payment Methods > GrabPay.
    // The API address is fixed per mode here. The key values below are only used for fields left
    // empty in the admin.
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
        'mode' => env('STRIPE_MODE'), // empty: PAYMENT_MODE, then the admin's Payment Mode
        // Keys and webhook secrets come from admin > Payment Methods > Debit / Credit Card; these are
        // only used for fields left empty there.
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
