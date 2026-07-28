<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$db = Database::getInstance();
$stmt = $db->prepare(
    "SELECT * FROM activity_logs WHERE module = 'scheduler' ORDER BY created_at DESC LIMIT 30"
);
$stmt->execute();
$logs = $stmt->fetchAll();

$lastByAction = [];
foreach ($logs as $log) {
    if (!isset($lastByAction[$log['action']])) {
        $lastByAction[$log['action']] = $log['created_at'];
    }
}

$scheduler = new Scheduler();
$remindersDue = $scheduler->customersNeedingReminder();

$pageTitle = 'Scheduler Status';
$currentPage = 'scheduler';
$extraCss = ['customers.css', 'reports.css'];

include __DIR__ . '/../includes/header.php';

function timeAgo(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 3600) {
        return max(1, (int) round($diff / 60)) . ' min ago';
    }
    if ($diff < 86400) {
        return round($diff / 3600, 1) . ' hr ago';
    }
    return round($diff / 86400, 1) . ' days ago';
}
?>

<div class="report-summary">
    <div class="stat-card <?= isset($lastByAction['scheduler_hourly']) && (time() - strtotime($lastByAction['scheduler_hourly'])) < 7200 ? 'accent-green' : 'accent-red' ?>">
        <div class="value" style="font-size:14px;">
            <?= isset($lastByAction['scheduler_hourly']) ? htmlspecialchars(timeAgo($lastByAction['scheduler_hourly']), ENT_QUOTES) : 'Never run' ?>
        </div>
        <div class="label">Last Hourly Run</div>
    </div>
    <div class="stat-card <?= isset($lastByAction['scheduler_daily']) && (time() - strtotime($lastByAction['scheduler_daily'])) < 172800 ? 'accent-green' : 'accent-red' ?>">
        <div class="value" style="font-size:14px;">
            <?= isset($lastByAction['scheduler_daily']) ? htmlspecialchars(timeAgo($lastByAction['scheduler_daily']), ENT_QUOTES) : 'Never run' ?>
        </div>
        <div class="label">Last Daily Run</div>
    </div>
    <div class="stat-card <?= isset($lastByAction['scheduler_backup']) && (time() - strtotime($lastByAction['scheduler_backup'])) < 172800 ? 'accent-green' : 'accent-red' ?>">
        <div class="value" style="font-size:14px;">
            <?= isset($lastByAction['scheduler_backup']) ? htmlspecialchars(timeAgo($lastByAction['scheduler_backup']), ENT_QUOTES) : 'Never run' ?>
        </div>
        <div class="label">Last Backup Run</div>
    </div>
    <div class="stat-card">
        <div class="value mono"><?= number_format(count($remindersDue)) ?></div>
        <div class="label">Due Within 3 Days (reminder SMS sent nightly)</div>
    </div>
</div>

<?php if (!isset($lastByAction['scheduler_hourly']) && !isset($lastByAction['scheduler_daily'])): ?>
<div class="alert alert-error">
    No scheduler runs recorded yet. Cron probably isn't set up — see the
    "Scheduler / Cron Setup" section of the README for the exact crontab
    lines (or cPanel "Cron Jobs" equivalent) for
    <span class="mono">cron/hourly.php</span>, <span class="mono">cron/daily.php</span>,
    and <span class="mono">cron/backup.php</span>.
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Recent Scheduler Activity</div>
    <table class="data-table">
        <thead>
            <tr><th>Date</th><th>Task</th><th>Summary</th></tr>
        </thead>
        <tbody>
            <?php if (empty($logs)): ?>
            <tr><td colspan="3" class="text-muted" style="padding:20px;">No scheduler activity yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $log): ?>
            <tr>
                <td class="text-muted"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($log['created_at'])), ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $log['action'])), ENT_QUOTES) ?></td>
                <td class="mono" style="font-size:12px;"><?= htmlspecialchars((string) $log['description'], ENT_QUOTES) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (!empty($remindersDue)): ?>
<div class="card" style="margin-top:16px;">
    <div class="card-header">Customers With a Payment Due Soon</div>
    <table class="data-table">
        <thead>
            <tr><th>Customer</th><th>Invoice</th><th>Due Date</th><th class="text-right">Balance</th></tr>
        </thead>
        <tbody>
            <?php foreach ($remindersDue as $c): ?>
            <tr>
                <td><?= htmlspecialchars($c['full_name'], ENT_QUOTES) ?></td>
                <td class="mono"><?= htmlspecialchars($c['invoice_number'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(date('M j, Y', strtotime($c['due_date'])), ENT_QUOTES) ?></td>
                <td class="text-right mono">KES <?= number_format((float) $c['balance'], 2) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
