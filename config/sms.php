<?php
/**
 * SMS provider configuration. All secrets come from .env. SMS_PROVIDER
 * selects which of the four drivers classes/SMS.php uses.
 */

declare(strict_types=1);

return [
    'provider' => strtolower((string) env('SMS_PROVIDER', 'africastalking')),

    'africastalking' => [
        'username' => env('AT_USERNAME', 'sandbox'),
        'api_key' => env('AT_API_KEY', ''),
        'sender_id' => env('AT_SENDER_ID', ''),
        'base_url' => env('AT_USERNAME', 'sandbox') === 'sandbox'
            ? 'https://api.sandbox.africastalking.com/version1/messaging'
            : 'https://api.africastalking.com/version1/messaging',
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID', ''),
        'auth_token' => env('TWILIO_AUTH_TOKEN', ''),
        'from_number' => env('TWILIO_FROM_NUMBER', ''),
    ],

    'beem' => [
        'api_key' => env('BEEM_API_KEY', ''),
        'secret_key' => env('BEEM_SECRET_KEY', ''),
        'sender_id' => env('BEEM_SENDER_ID', ''),
    ],

    'textsms' => [
        'api_key' => env('TEXTSMS_API_KEY', ''),
        'partner_id' => env('TEXTSMS_PARTNER_ID', ''),
        'shortcode' => env('TEXTSMS_SHORTCODE', ''),
    ],
];
