<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$mpesaModel = new Mpesa();
$transactions = $mpesaModel->recent(100);

$pageTitle = 'M-Pesa Transactions';
$currentPage = 'mpesa';
$extraCss = ['customers.css', 'reports.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];
$extraJs = ['mpesa.js'];

include __DIR__ . '/../includes/header.php';
?>

<?= Auth::csrfField() ?>

<div class="report-summary">
    <div class="stat-card">
        <div class="value mono"><?= number_format(count(array_filter($transactions, fn($t) => $t['status'] === 'pending'))) ?></div>
        <div class="label">Pending</div>
    </div>
    <div class="stat-card accent-green">
        <div class="value mono"><?= number_format(count(array_filter($transactions, fn($t) => $t['status'] === 'success'))) ?></div>
        <div class="label">Successful</div>
    </div>
    <div class="stat-card accent-red">
        <div class="value mono"><?= number_format(count(array_filter($transactions, fn($t) => $t['status'] === 'failed'))) ?></div>
        <div class="label">Failed</div>
    </div>
</div>

<div class="card">
    <div class="card-header">Recent STK Push Attempts (last 100)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Customer</th>
                <th>Invoice</th>
                <th>Phone</th>
                <th class="text-right">Amount</th>
                <th>Receipt</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($transactions)): ?>
            <tr><td colspan="8" class="text-muted" style="padding:20px;">No M-Pesa transactions yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($transactions as $t): ?>
            <tr>
                <td class="text-muted"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($t['created_at'])), ENT_QUOTES) ?></td>
                <td>
                    <?= $t['full_name'] ? htmlspecialchars($t['full_name'], ENT_QUOTES) : '<span class="text-muted">—</span>' ?>
                    <?php if ($t['account_number']): ?><div class="text-muted mono" style="font-size:11.5px;"><?= htmlspecialchars($t['account_number'], ENT_QUOTES) ?></div><?php endif; ?>
                </td>
                <td class="mono"><?= htmlspecialchars((string) ($t['invoice_number'] ?? '—'), ENT_QUOTES) ?></td>
                <td class="mono"><?= htmlspecialchars($t['phone'], ENT_QUOTES) ?></td>
                <td class="text-right mono">KES <?= number_format((float) $t['amount'], 2) ?></td>
                <td class="mono"><?= htmlspecialchars((string) ($t['mpesa_receipt'] ?? '—'), ENT_QUOTES) ?></td>
                <td>
                    <span class="badge badge-<?= $t['status'] === 'success' ? 'active' : ($t['status'] === 'failed' ? 'expired' : 'pending') ?>"><?= htmlspecialchars($t['status'], ENT_QUOTES) ?></span>
                    <?php if ($t['result_desc']): ?><div class="text-muted" style="font-size:11px; max-width:200px;"><?= htmlspecialchars($t['result_desc'], ENT_QUOTES) ?></div><?php endif; ?>
                </td>
                <td>
                    <?php if ($t['status'] === 'pending'): ?>
                    <button type="button" class="btn btn-outline requery-btn" data-checkout-id="<?= htmlspecialchars($t['checkout_request_id'], ENT_QUOTES) ?>" style="padding:5px 10px; font-size:12px;">
                        <i class="fa-solid fa-arrows-rotate"></i> Re-check
                    </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
