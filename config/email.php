<?php
/**
 * SMTP configuration. All secrets come from .env.
 */

declare(strict_types=1);

return [
    'host' => env('SMTP_HOST', ''),
    'port' => (int) env('SMTP_PORT', 587),
    'encryption' => strtolower((string) env('SMTP_ENCRYPTION', 'tls')), // tls | ssl | none
    'username' => env('SMTP_USERNAME', ''),
    'password' => env('SMTP_PASSWORD', ''),
    'from_email' => env('SMTP_FROM_EMAIL', ''),
    'from_name' => env('SMTP_FROM_NAME', APP_NAME),
];
