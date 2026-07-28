<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$db = Database::getInstance();

$status = (string) ($_GET['status'] ?? '');
$type = (string) ($_GET['type'] ?? '');

$conditions = [];
$params = [];
if ($status !== '') {
    $conditions[] = 'sl.status = :status';
    $params['status'] = $status;
}
if ($type !== '') {
    $conditions[] = 'sl.type = :type';
    $params['type'] = $type;
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

$stmt = $db->prepare(
    "SELECT sl.*, c.full_name, c.account_number
     FROM sms_logs sl
     LEFT JOIN customers c ON c.id = sl.customer_id
     $where
     ORDER BY sl.created_at DESC
     LIMIT 100"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'SMS Logs';
$currentPage = 'sms_logs';
$extraCss = ['customers.css', 'reports.css'];

include __DIR__ . '/../includes/header.php';
?>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <?php foreach (['sent', 'failed', 'queued'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">Type</label>
        <select name="type" class="form-control">
            <option value="">All types</option>
            <?php foreach (['welcome', 'activation', 'suspension', 'invoice', 'payment', 'reminder'] as $t): ?>
            <option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
</form>

<div class="card">
    <div class="card-header">Recent SMS (last 100)</div>
    <table class="data-table">
        <thead>
            <tr><th>Date</th><th>Customer</th><th>Phone</th><th>Type</th><th>Message</th><th>Status</th></tr>
        </thead>
        <tbody>
            <?php if (empty($logs)): ?>
            <tr><td colspan="6" class="text-muted" style="padding:20px;">No SMS sent yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $log): ?>
            <tr>
                <td class="text-muted"><?= htmlspecialchars(date('M j, g:i A', strtotime($log['created_at'])), ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars((string) ($log['full_name'] ?? '—'), ENT_QUOTES) ?></td>
                <td class="mono"><?= htmlspecialchars($log['phone'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucfirst($log['type']), ENT_QUOTES) ?></td>
                <td style="max-width:320px; font-size:12.5px;" class="text-muted"><?= htmlspecialchars($log['message'], ENT_QUOTES) ?></td>
                <td><span class="badge badge-<?= $log['status'] === 'sent' ? 'active' : ($log['status'] === 'failed' ? 'expired' : 'pending') ?>"><?= htmlspecialchars($log['status'], ENT_QUOTES) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
