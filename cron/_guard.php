<?php

declare(strict_types=1);

/**
 * Included by every cron/*.php entrypoint. Allows execution from the
 * command line unconditionally (real crontab / cPanel "Cron Jobs" set to
 * run `php /path/to/cron/daily.php`). If invoked over HTTP instead — the
 * fallback for hosts that only offer "cron via URL" — a `?token=` query
 * parameter matching CRON_SECRET in .env is required. If CRON_SECRET
 * isn't set, HTTP execution is refused entirely (fail closed, not open).
 */

if (PHP_SAPI === 'cli') {
    return;
}

$secret = env('CRON_SECRET', '');

if ($secret === '' || $secret === null) {
    http_response_code(403);
    die('Cron HTTP access is disabled — set CRON_SECRET in .env to enable URL-triggered cron.');
}

$provided = $_GET['token'] ?? '';

if (!is_string($provided) || !hash_equals($secret, $provided)) {
    http_response_code(403);
    die('Invalid or missing cron token.');
}
