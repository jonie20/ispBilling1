<?php
/**
 * Core application configuration.
 * Loads environment variables from .env and defines global constants.
 */

declare(strict_types=1);

// ---------------------------------------------------------------------
// .env loader (no external dependency required)
// ---------------------------------------------------------------------
function loadEnv(string $path): void
{
    if (!file_exists($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");

        if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

loadEnv(dirname(__DIR__) . '/.env');

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null) {
        return $default;
    }
    return match (strtolower((string) $value)) {
        'true' => true,
        'false' => false,
        'null' => null,
        default => $value,
    };
}

// ---------------------------------------------------------------------
// Application constants
// ---------------------------------------------------------------------
define('APP_NAME', env('APP_NAME', 'ISP Billing System'));
define('APP_URL', rtrim((string) env('APP_URL', 'http://localhost/ISP-BILLING'), '/'));
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', (bool) env('APP_DEBUG', false));

define('ROOT_PATH', dirname(__DIR__));
define('UPLOADS_PATH', ROOT_PATH . '/uploads');
define('DOWNLOADS_PATH', ROOT_PATH . '/downloads');

define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', 120)); // minutes
define('CSRF_TOKEN_NAME', env('CSRF_TOKEN_NAME', 'csrf_token'));
define('PASSWORD_PEPPER', env('PASSWORD_PEPPER', ''));
define('ENCRYPTION_KEY', env('ENCRYPTION_KEY', ''));

define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);

// ---------------------------------------------------------------------
// Error handling
// ---------------------------------------------------------------------
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', ROOT_PATH . '/storage_errors.log');
}

date_default_timezone_set((string) env('APP_TIMEZONE', 'Africa/Nairobi'));

// ---------------------------------------------------------------------
// Fatal-error safety net for JSON endpoints
// ---------------------------------------------------------------------
// If something throws or fatals partway through an api/*.php script — a
// missing table, a typo, a misconfigured .env — this guarantees the
// response is still valid JSON instead of a half-printed HTML error page
// (which is what makes fetch()/apiRequest() fail with "Unexpected server
// response" on the client). It only kicks in when nothing has been
// echoed yet, so normal HTML pages are unaffected.
register_shutdown_function(function (): void {
    $error = error_get_last();
    if (!$error || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    error_log(sprintf('Fatal error: %s in %s:%d', $error['message'], $error['file'], $error['line']));

    if (headers_sent()) {
        return;
    }

    $isJsonEndpoint = false;
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type: application/json') === 0) {
            $isJsonEndpoint = true;
            break;
        }
    }

    if (!$isJsonEndpoint) {
        return;
    }

    http_response_code(500);
    // No output should exist yet on this path (fatal happened before any
    // echo), so it's safe to emit a clean JSON body here.
    echo json_encode([
        'success' => false,
        'message' => APP_DEBUG
            ? $error['message'] . ' in ' . basename($error['file']) . ':' . $error['line']
            : 'A server error occurred. Please try again or contact support.',
    ]);
});

// ---------------------------------------------------------------------
// Secure session bootstrap
// ---------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME * 60,
        'path' => '/',
        'domain' => '',
        'secure' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('isp_billing_session');
    session_start();
}

// Autoload classes
spl_autoload_register(function (string $class): void {
    $file = ROOT_PATH . '/classes/' . $class . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

require_once __DIR__ . '/database.php';

/**
 * Call at the top of every api/*.php script instead of setting the
 * Content-Type header manually. Also forces display_errors off for the
 * rest of this request, so a stray warning/notice can never get echoed
 * into what's supposed to be a pure JSON body — it still goes to the
 * error log via the ini_set('log_errors', '1') set above.
 */
function json_response_mode(): void
{
    header('Content-Type: application/json');
    ini_set('display_errors', '0');
}
