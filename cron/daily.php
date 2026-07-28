<?php
/**
 * Run once a day (off-peak, e.g. 1am). Suggested crontab:
 *   0 1 * * * php /home/USER/public_html/ISP-BILLING/cron/daily.php >> /home/USER/isp_cron.log 2>&1
 *
 * URL-trigger fallback (cPanel "Cron via URL" plans), if CRON_SECRET is
 * set in .env:
 *   0 1 * * * curl -s "https://yourdomain.com/cron/daily.php?token=YOUR_SECRET" > /dev/null
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/_guard.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain');
}

$scheduler = new Scheduler();
$summary = $scheduler->runDaily();

echo "[" . date('Y-m-d H:i:s') . "] Daily scheduler run complete\n";
foreach ($summary as $key => $value) {
    echo "  $key: $value\n";
}

if ($summary['reminders_sent'] > 0 || $summary['reminders_failed'] > 0) {
    echo "\nReminders: $summary[reminders_sent] sent, $summary[reminders_failed] failed.\n";
}
