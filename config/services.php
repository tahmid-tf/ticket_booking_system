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

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
        'webhook_secret' => env('BREVO_WEBHOOK_SECRET'),
    ],

    /*
    | "http" fits most Bangladeshi bulk-SMS gateways: set the URL and the names
    | of the parameters your provider expects. "log" writes to the app log.
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'url' => env('SMS_API_URL'),
        'key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID'),
        'method' => env('SMS_HTTP_METHOD', 'post'),
        'params' => [
            'key' => env('SMS_PARAM_KEY', 'api_key'),
            'sender' => env('SMS_PARAM_SENDER', 'senderid'),
            'to' => env('SMS_PARAM_TO', 'number'),
            'message' => env('SMS_PARAM_MESSAGE', 'message'),
        ],
        // Number format the provider wants: "880" (8801XXXXXXXXX), "e164" (+880...) or "local" (01XXXXXXXXX).
        'number_format' => env('SMS_NUMBER_FORMAT', '880'),
        // Optional JSON field and value that mean "accepted", e.g. response_code=202.
        'success_field' => env('SMS_SUCCESS_FIELD'),
        'success_value' => env('SMS_SUCCESS_VALUE'),
        'message_id_field' => env('SMS_MESSAGE_ID_FIELD'),
        // Fixed OTP used while no SMS gateway credentials are set (never in production). Empty = always random.
        'test_code' => env('SMS_TEST_CODE', '000000'),
    ],

    'apple_wallet' => [
        'pass_type_id' => env('APPLE_WALLET_PASS_TYPE_ID'),
        'team_id' => env('APPLE_WALLET_TEAM_ID'),
        'certificate' => env('APPLE_WALLET_CERTIFICATE'),
        'certificate_password' => env('APPLE_WALLET_CERTIFICATE_PASSWORD'),
        'wwdr_certificate' => env('APPLE_WALLET_WWDR_CERTIFICATE'),
    ],

    'google_wallet' => [
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        'service_account' => env('GOOGLE_WALLET_SERVICE_ACCOUNT'),
    ],

    /*
    | Which driver handles each gateway. "sandbox" is a local fake checkout
    | (never available in production); live drivers arrive in Phase 7.
    */
    'payments' => [
        'sandbox' => env('PAYMENTS_SANDBOX', env('APP_ENV') !== 'production'),
        'drivers' => [
            'bkash' => env('PAYMENTS_BKASH_DRIVER', 'sandbox'),
            'eps' => env('PAYMENTS_EPS_DRIVER', 'sandbox'),
            'stripe' => env('PAYMENTS_STRIPE_DRIVER', 'sandbox'),
        ],
    ],

    'bkash' => [
        'sandbox' => env('BKASH_SANDBOX', true),
        'base_url' => env('BKASH_BASE_URL', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'),
        'app_key' => env('BKASH_APP_KEY'),
        'app_secret' => env('BKASH_APP_SECRET'),
        'username' => env('BKASH_USERNAME'),
        'password' => env('BKASH_PASSWORD'),
    ],

    'eps' => [
        'sandbox' => env('EPS_SANDBOX', true),
        'base_url' => env('EPS_BASE_URL', 'https://sandboxpgapi.eps.com.bd/v1'),
        'merchant_id' => env('EPS_MERCHANT_ID'),
        'store_id' => env('EPS_STORE_ID'),
        'username' => env('EPS_USERNAME'),
        'password' => env('EPS_PASSWORD'),
        'hash_key' => env('EPS_HASH_KEY'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    /*
    | Cloudflare Turnstile bot check on checkout and the waiting room. Leave the
    | secret empty to turn it off (local development and tests).
    */
    /*
    | Browser error reporting (the server side is configured in config/sentry.php).
    */
    'sentry_browser' => [
        'dsn' => env('VITE_SENTRY_DSN'),
    ],

    /*
    | Optional privacy-friendly analytics (Plausible or Umami): no cookies,
    | so no consent banner. Off unless both values are set.
    */
    'analytics' => [
        'script_url' => env('ANALYTICS_SCRIPT_URL'),
        'domain' => env('ANALYTICS_DOMAIN'),
    ],

    /*
    | Where Horizon sends "long wait" alerts when a queue backs up.
    */
    'horizon' => [
        'notify_email' => env('HORIZON_NOTIFY_EMAIL'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

];
