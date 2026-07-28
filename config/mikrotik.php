<?php
/**
 * Default connection parameters for MikroTik RouterOS API.
 * Per-router overrides are stored in the `routers` table (see Router.php,
 * introduced in the Router Integration module).
 */

declare(strict_types=1);

return [
    'default_port' => (int) env('MIKROTIK_DEFAULT_PORT', 8728),
    'default_ssl_port' => (int) env('MIKROTIK_DEFAULT_SSL_PORT', 8729),
    'connect_timeout' => 5, // seconds
    'read_timeout' => 10,   // seconds
];
