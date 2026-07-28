<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$id = (int) ($_GET['id'] ?? 0);
$invoiceModel = new Invoice();
$invoice = $id ? $invoiceModel->find($id) : null;

if (!$invoice) {
    http_response_code(404);
    die('Invoice not found.');
}

$db = Database::getInstance();
$settingsRows = $db->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
$settings = array_column($settingsRows, 'setting_value', 'setting_key');
$companyName = $settings['company_name'] ?? APP_NAME;
$currency = $settings['currency'] ?? 'KES';

$balance = (float) $invoice['total'] - (float) $invoice['amount_paid'];

$statusBadge = ['unpaid' => 'pending', 'partial' => 'suspended', 'paid' => 'active', 'overdue' => 'expired', 'cancelled' => 'pending'];

$pageTitle = 'Invoice ' . $invoice['invoice_number'];
$currentPage = 'invoices';
$extraCss = ['customers.css', 'invoice.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];
$extraJs = ['mpesa.js'];

include __DIR__ . '/../includes/header.php';
?>

<?= Auth::csrfField() ?>

<div class="no-print" style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center;">
    <a href="<?= APP_URL ?>/billing/invoices.php" style="font-size:13px;">&larr; Back to Invoices</a>
    <div style="display:flex; gap:10px;">
        <?php if ($invoice['status'] === 'unpaid' || $invoice['status'] === 'partial'): ?>
        <a href="<?= APP_URL ?>/billing/payments.php?invoice_id=<?= (int) $invoice['id'] ?>" class="btn btn-primary">
            <i class="fa-solid fa-money-bill-wave"></i> Record Payment
        </a>
        <button type="button" class="btn btn-outline" id="showMpesaPanel">
            <i class="fa-solid fa-mobile-screen-button"></i> Pay with M-Pesa
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline" onclick="window.print()">
            <i class="fa-solid fa-print"></i> Print / Save as PDF
        </button>
        <button type="button" class="btn btn-outline" id="emailInvoiceBtn">
            <i class="fa-solid fa-envelope"></i> Email Invoice
        </button>
        <?php if (Auth::hasRole(['super_admin', 'administrator']) && !in_array($invoice['status'], ['paid', 'cancelled'], true)): ?>
        <button type="button" class="btn btn-outline" id="cancelInvoiceBtn" style="color:var(--color-red); border-color:#F6C7C7;">
            <i class="fa-solid fa-ban"></i> Cancel
        </button>
        <?php endif; ?>
    </div>
</div>

<div class="card no-print" id="mpesaPanel" style="display:none; margin-bottom:16px;">
    <div class="card-header">Pay with M-Pesa</div>
    <div id="mpesaStatus" class="alert" style="display:none; margin:16px 20px 0;"></div>
    <form id="mpesaStkForm" class="card-body form-grid">
        <input type="hidden" name="customer_id" value="<?= (int) ($invoice['customer_id'] ?? 0) ?>">
        <input type="hidden" name="invoice_id" value="<?= (int) $invoice['id'] ?>">
        <div class="form-group">
            <label class="form-label" for="mpesa_phone">Phone Number</label>
            <input type="text" id="mpesa_phone" name="phone" class="form-control" value="<?= htmlspecialchars($invoice['phone'], ENT_QUOTES) ?>" placeholder="07XXXXXXXX">
        </div>
        <div class="form-group">
            <label class="form-label" for="mpesa_amount">Amount (KES)</label>
            <input type="number" id="mpesa_amount" name="amount" class="form-control" step="0.01" min="1" value="<?= number_format($balance, 2, '.', '') ?>">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <button type="submit" class="btn btn-primary" id="mpesaStkSubmit">
                <i class="fa-solid fa-paper-plane"></i> Send Payment Prompt
            </button>
        </div>
    </form>
</div>

<div class="card invoice-sheet">
    <div class="invoice-head">
        <div>
            <div class="invoice-company"><?= htmlspecialchars($companyName, ENT_QUOTES) ?></div>
            <div class="text-muted" style="font-size:12.5px;">Internet Service Provider</div>
        </div>
        <div class="invoice-meta">
            <div class="invoice-title">INVOICE</div>
            <div class="mono"><?= htmlspecialchars($invoice['invoice_number'], ENT_QUOTES) ?></div>
            <span class="badge badge-<?= $statusBadge[$invoice['status']] ?? 'pending' ?>"><?= htmlspecialchars($invoice['status'], ENT_QUOTES) ?></span>
        </div>
    </div>

    <div class="invoice-parties">
        <div>
            <div class="label">Billed To</div>
            <div class="value"><?= htmlspecialchars($invoice['full_name'], ENT_QUOTES) ?></div>
            <div class="text-muted mono" style="font-size:12.5px;"><?= htmlspecialchars($invoice['account_number'], ENT_QUOTES) ?></div>
            <?php if ($invoice['address']): ?><div class="text-muted" style="font-size:12.5px;"><?= htmlspecialchars($invoice['address'], ENT_QUOTES) ?></div><?php endif; ?>
            <div class="text-muted" style="font-size:12.5px;"><?= htmlspecialchars($invoice['phone'], ENT_QUOTES) ?><?= $invoice['email'] ? ' · ' . htmlspecialchars($invoice['email'], ENT_QUOTES) : '' ?></div>
        </div>
        <div>
            <div class="label">Issue Date</div>
            <div class="value"><?= htmlspecialchars(date('M j, Y', strtotime($invoice['issue_date'])), ENT_QUOTES) ?></div>
        </div>
        <div>
            <div class="label">Due Date</div>
            <div class="value"><?= htmlspecialchars(date('M j, Y', strtotime($invoice['due_date'])), ENT_QUOTES) ?></div>
        </div>
    </div>

    <table class="data-table invoice-items">
        <thead>
            <tr>
                <th>Description</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><?= htmlspecialchars($invoice['package_name'] ?? 'Service charge', ENT_QUOTES) ?></td>
                <td class="text-right mono"><?= $currency ?> <?= number_format((float) $invoice['subtotal'], 2) ?></td>
            </tr>
            <?php if ((float) $invoice['vat_amount'] > 0): ?>
            <tr>
                <td>VAT</td>
                <td class="text-right mono"><?= $currency ?> <?= number_format((float) $invoice['vat_amount'], 2) ?></td>
            </tr>
            <?php endif; ?>
            <?php if ((float) $invoice['late_fee'] > 0): ?>
            <tr>
                <td>Late Fee</td>
                <td class="text-right mono"><?= $currency ?> <?= number_format((float) $invoice['late_fee'], 2) ?></td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="invoice-totals">
        <div class="row"><span>Total</span><span class="mono"><?= $currency ?> <?= number_format((float) $invoice['total'], 2) ?></span></div>
        <div class="row"><span>Amount Paid</span><span class="mono"><?= $currency ?> <?= number_format((float) $invoice['amount_paid'], 2) ?></span></div>
        <div class="row grand"><span>Balance Due</span><span class="mono"><?= $currency ?> <?= number_format($balance, 2) ?></span></div>
    </div>

    <?php if (!empty($invoice['notes'])): ?>
    <div class="invoice-notes">
        <div class="label">Notes</div>
        <div><?= nl2br(htmlspecialchars($invoice['notes'], ENT_QUOTES)) ?></div>
    </div>
    <?php endif; ?>

    <div class="invoice-footer">
        Generated by <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?> on <?= date('M j, Y g:i A') ?>
    </div>
</div>

<script>
const cancelBtn = document.getElementById('cancelInvoiceBtn');

document.getElementById('emailInvoiceBtn').addEventListener('click', async function () {
    const btn = this;
    btn.disabled = true;
    const res = await apiRequest(window.APP_URL + '/api/email_document.php', {
        method: 'POST',
        body: { action: 'send_invoice', id: <?= (int) $invoice['id'] ?> },
    });
    showToast(res.message || (res.success ? 'Invoice emailed.' : 'Could not email this invoice.'), res.success ? 'success' : 'error');
    btn.disabled = false;
});

if (cancelBtn) {
    cancelBtn.addEventListener('click', function () {
        Swal.fire({
            title: 'Cancel this invoice?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Cancel Invoice',
            confirmButtonColor: '#D64545',
        }).then(async function (result) {
            if (!result.isConfirmed) return;
            const res = await apiRequest(window.APP_URL + '/api/invoice.php', {
                method: 'POST',
                body: { action: 'cancel', id: <?= (int) $invoice['id'] ?> },
            });
            if (res.success) {
                showToast('Invoice cancelled.', 'success');
                setTimeout(function () { window.location.reload(); }, 500);
            } else {
                Swal.fire('Error', res.message || 'Could not cancel this invoice.', 'error');
            }
        });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
