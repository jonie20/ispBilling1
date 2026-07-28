<?php
/**
 * Run once a day, ideally off-peak and at a different minute than
 * daily.php so they don't compete for DB/router connections. Suggested
 * crontab:
 *   30 2 * * * php /home/USER/public_html/ISP-BILLING/cron/backup.php >> /home/USER/isp_cron.log 2>&1
 *
 * URL-trigger fallback (cPanel "Cron via URL" plans), if CRON_SECRET is
 * set in .env:
 *   30 2 * * * curl -s "https://yourdomain.com/cron/backup.php?token=YOUR_SECRET" > /dev/null
 *
 * See README's "What backup/restore does and doesn't do" note (Module 8)
 * — router backups are saved on the router itself, not downloaded here.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/_guard.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain');
}

$scheduler = new Scheduler();
$result = $scheduler->runBackups();

echo "[" . date('Y-m-d H:i:s') . "] Backup run complete\n";
echo '  database: ' . ($result['database']['success'] ? 'OK — ' . $result['database']['message'] : 'FAILED — ' . $result['database']['message']) . "\n";
echo "  routers: {$result['routers']['succeeded']}/{$result['routers']['attempted']} succeeded\n";
