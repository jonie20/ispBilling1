<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$reports = new Reports();
$rows = $reports->overdueReport();

// ---- CSV export ----
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="overdue_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice #', 'Customer', 'Account #', 'Phone', 'Due Date', 'Days Overdue', 'Total', 'Paid', 'Balance', 'Customer Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['invoice_number'], $r['full_name'], $r['account_number'], $r['phone'],
            $r['due_date'], $r['days_overdue'], $r['total'], $r['amount_paid'], $r['balance'], $r['customer_status'],
        ]);
    }
    fclose($out);
    exit;
}

$totalOutstanding = array_sum(array_column($rows, 'balance'));

$pageTitle = 'Overdue Invoices';
$currentPage = 'overdue';
$extraCss = ['reports.css'];
$cdnCss = ['https://cdn.datatables.net/1.13.8/css/dataTables.dataTables.min.css'];
$cdnJs = ['https://code.jquery.com/jquery-3.7.1.min.js', 'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js'];

include __DIR__ . '/../includes/header.php';
?>

<div class="report-toolbar">
    <div style="flex:1;"></div>
    <a class="btn btn-primary" href="?export=csv">
        <i class="fa-solid fa-download"></i> Export CSV
    </a>
</div>

<div class="report-summary">
    <div class="stat-card accent-red">
        <div class="value mono">KES <?= number_format((float) $totalOutstanding, 2) ?></div>
        <div class="label">Total Outstanding</div>
    </div>
    <div class="stat-card">
        <div class="value mono"><?= number_format(count($rows)) ?></div>
        <div class="label">Overdue Invoices</div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <table class="data-table" id="overdueTable" style="width:100%;">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Customer</th>
                    <th>Phone</th>
                    <th>Due Date</th>
                    <th class="text-right">Days Overdue</th>
                    <th class="text-right">Balance</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($r['invoice_number'], ENT_QUOTES) ?></td>
                    <td>
                        <?= htmlspecialchars($r['full_name'], ENT_QUOTES) ?>
                        <div class="text-muted mono" style="font-size:11.5px;"><?= htmlspecialchars($r['account_number'], ENT_QUOTES) ?></div>
                    </td>
                    <td class="mono"><?= htmlspecialchars($r['phone'], ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars(date('M j, Y', strtotime($r['due_date'])), ENT_QUOTES) ?></td>
                    <td class="text-right mono"><?= (int) $r['days_overdue'] ?></td>
                    <td class="text-right mono">KES <?= number_format((float) $r['balance'], 2) ?></td>
                    <td><span class="badge badge-<?= htmlspecialchars($r['customer_status'], ENT_QUOTES) ?>"><?= htmlspecialchars($r['customer_status'], ENT_QUOTES) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && jQuery.fn.DataTable) {
        jQuery('#overdueTable').DataTable({ order: [[4, 'desc']], pageLength: 25, language: { emptyTable: 'No overdue invoices — nice work.' } });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
