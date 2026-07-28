<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');

$reports = new Reports();
$rows = $reports->revenueReport($from, $to);

// ---- CSV export ----
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="revenue_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Receipt #', 'Date', 'Customer', 'Account #', 'Method', 'Amount', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['receipt_number'], $r['created_at'], $r['full_name'], $r['account_number'],
            $r['method'], $r['amount'], $r['status'],
        ]);
    }
    fclose($out);
    exit;
}

$totalCompleted = 0.0;
$countCompleted = 0;
foreach ($rows as $r) {
    if ($r['status'] === 'completed') {
        $totalCompleted += (float) $r['amount'];
        $countCompleted++;
    }
}

$pageTitle = 'Revenue Report';
$currentPage = 'revenue';
$extraCss = ['reports.css'];
$cdnCss = ['https://cdn.datatables.net/1.13.8/css/dataTables.dataTables.min.css'];
$cdnJs = ['https://code.jquery.com/jquery-3.7.1.min.js', 'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js'];

include __DIR__ . '/../includes/header.php';
?>

<form class="report-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to, ENT_QUOTES) ?>">
    </div>
    <button type="submit" class="btn btn-outline">Apply</button>
    <a class="btn btn-primary" href="?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv">
        <i class="fa-solid fa-download"></i> Export CSV
    </a>
</form>

<div class="report-summary">
    <div class="stat-card accent-green">
        <div class="value mono">KES <?= number_format($totalCompleted, 2) ?></div>
        <div class="label">Total Collected</div>
    </div>
    <div class="stat-card">
        <div class="value mono"><?= number_format($countCompleted) ?></div>
        <div class="label">Completed Payments</div>
    </div>
    <div class="stat-card">
        <div class="value mono"><?= number_format(count($rows)) ?></div>
        <div class="label">Total Transactions</div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <table class="data-table" id="revenueTable" style="width:100%;">
            <thead>
                <tr>
                    <th>Receipt #</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Account #</th>
                    <th>Method</th>
                    <th class="text-right">Amount</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($r['receipt_number'], ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars(date('M j, Y g:i A', strtotime($r['created_at'])), ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars($r['full_name'], ENT_QUOTES) ?></td>
                    <td class="mono"><?= htmlspecialchars($r['account_number'], ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $r['method'])), ENT_QUOTES) ?></td>
                    <td class="text-right mono">KES <?= number_format((float) $r['amount'], 2) ?></td>
                    <td><span class="badge badge-<?= $r['status'] === 'completed' ? 'active' : 'pending' ?>"><?= htmlspecialchars($r['status'], ENT_QUOTES) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && jQuery.fn.DataTable) {
        jQuery('#revenueTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'No payments found for this date range.' } });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
