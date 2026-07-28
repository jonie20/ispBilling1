<?php
/**
 * Run every hour. Suggested crontab (adjust the PHP/path for your host):
 *   0 * * * * php /home/USER/public_html/ISP-BILLING/cron/hourly.php >> /home/USER/isp_cron.log 2>&1
 *
 * URL-trigger fallback (cPanel "Cron via URL" plans), if CRON_SECRET is
 * set in .env:
 *   0 * * * * curl -s "https://yourdomain.com/cron/hourly.php?token=YOUR_SECRET" > /dev/null
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/_guard.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain');
}

$scheduler = new Scheduler();
$summary = $scheduler->runHourly();

echo "[" . date('Y-m-d H:i:s') . "] Hourly scheduler run complete\n";
foreach ($summary as $key => $value) {
    echo "  $key: $value\n";
}
