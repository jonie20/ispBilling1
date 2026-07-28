<?php
/**
 * M-Pesa Daraja API configuration. All secrets come from .env — never
 * hardcode consumer key/secret/passkey here.
 */

declare(strict_types=1);

$env = strtolower((string) env('MPESA_ENV', 'sandbox'));
$isProd = $env === 'production' || $env === 'live';

return [
    'env' => $isProd ? 'production' : 'sandbox',
    'base_url' => $isProd ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke',
    'consumer_key' => env('MPESA_CONSUMER_KEY', ''),
    'consumer_secret' => env('MPESA_CONSUMER_SECRET', ''),
    'shortcode' => env('MPESA_SHORTCODE', ''),
    'passkey' => env('MPESA_PASSKEY', ''),
    'callback_url' => env('MPESA_CALLBACK_URL', ''),
    'transaction_type' => 'CustomerPayBillOnline',
    'token_cache_file' => ROOT_PATH . '/storage_mpesa_token.json',
];
