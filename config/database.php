<?php
/**
 * Database connection settings consumed by classes/Database.php (PDO singleton).
 * Do not open a connection here directly — see Database::getInstance().
 */

declare(strict_types=1);

return [
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'name' => env('DB_NAME', 'isp_billing'),
    'user' => env('DB_USER', 'root'),
    'pass' => env('DB_PASS', ''),
    'charset' => 'utf8mb4',
];
