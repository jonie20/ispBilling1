<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$reports = new Reports();
$rows = $reports->subscriptionsReport();

// ---- CSV export ----
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="subscriptions_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Package', 'Price (KES)', 'Total Customers', 'Active', 'Suspended', 'Expired']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['package_name'], $r['price'], $r['total_customers'],
            $r['active_customers'], $r['suspended_customers'], $r['expired_customers'],
        ]);
    }
    fclose($out);
    exit;
}

$totalSubscribers = array_sum(array_column($rows, 'total_customers'));
$totalActive = array_sum(array_column($rows, 'active_customers'));

$pageTitle = 'Subscriptions Report';
$currentPage = 'subscriptions';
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
    <div class="stat-card">
        <div class="value mono"><?= number_format($totalSubscribers) ?></div>
        <div class="label">Total Subscribers</div>
    </div>
    <div class="stat-card accent-green">
        <div class="value mono"><?= number_format($totalActive) ?></div>
        <div class="label">Currently Active</div>
    </div>
    <div class="stat-card">
        <div class="value mono"><?= number_format(count($rows)) ?></div>
        <div class="label">Packages Offered</div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <table class="data-table" id="subsTable" style="width:100%;">
            <thead>
                <tr>
                    <th>Package</th>
                    <th class="text-right">Price</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Active</th>
                    <th class="text-right">Suspended</th>
                    <th class="text-right">Expired</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= htmlspecialchars($r['package_name'], ENT_QUOTES) ?></td>
                    <td class="text-right mono">KES <?= number_format((float) $r['price'], 2) ?></td>
                    <td class="text-right mono"><?= number_format((int) $r['total_customers']) ?></td>
                    <td class="text-right mono"><?= number_format((int) $r['active_customers']) ?></td>
                    <td class="text-right mono"><?= number_format((int) $r['suspended_customers']) ?></td>
                    <td class="text-right mono"><?= number_format((int) $r['expired_customers']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && jQuery.fn.DataTable) {
        jQuery('#subsTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'No packages found yet.' } });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
