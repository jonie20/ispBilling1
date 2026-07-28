<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$db = Database::getInstance();

$presetInvoiceId = (int) ($_GET['invoice_id'] ?? 0);
$presetInvoice = null;
if ($presetInvoiceId) {
    $stmt = $db->prepare(
        'SELECT i.id, i.invoice_number, i.total, i.amount_paid, (i.total - i.amount_paid) AS balance,
                c.id AS customer_id, c.full_name, c.account_number
         FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
         WHERE i.id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $presetInvoiceId]);
    $presetInvoice = $stmt->fetch() ?: null;
}

$customers = $db->query('SELECT id, account_number, full_name FROM customers ORDER BY full_name LIMIT 2000')->fetchAll();

$keyword = trim((string) ($_GET['q'] ?? ''));
$method = (string) ($_GET['method'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$paymentModel = new Payment();
$result = $paymentModel->search($keyword, $method, $status, $from, $to, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'Payments';
$currentPage = 'payments';
$extraCss = ['customers.css', 'reports.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];
$extraJs = ['payment-form.js'];

include __DIR__ . '/../includes/header.php';

function payQs(array $overrides = []): string
{
    return htmlspecialchars('?' . http_build_query(array_merge($_GET, $overrides)), ENT_QUOTES);
}
?>

<?= Auth::csrfField() ?>

<div class="card" id="recordPaymentPanel" style="margin-bottom:20px; <?= $presetInvoice ? '' : 'display:none;' ?>">
    <div class="card-header">Record a Payment</div>
    <div id="paymentAlert" class="alert alert-error" style="display:none; margin:16px 20px 0;"></div>
    <form id="paymentForm" class="card-body form-grid">
        <input type="hidden" name="action" value="create">

        <div class="form-group">
            <label class="form-label" for="customer_id">Customer *</label>
            <select id="customer_id" name="customer_id" class="form-control" data-validate="required" data-label="Customer" required <?= $presetInvoice ? 'disabled' : '' ?>>
                <option value="">— Select customer —</option>
                <?php foreach ($customers as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $presetInvoice && (int) $presetInvoice['customer_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['account_number'] . ' — ' . $c['full_name'], ENT_QUOTES) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <?php if ($presetInvoice): ?>
            <input type="hidden" name="customer_id" value="<?= (int) $presetInvoice['customer_id'] ?>">
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label class="form-label" for="invoice_id">Apply to Invoice (optional)</label>
            <select id="invoice_id" name="invoice_id" class="form-control">
                <?php if ($presetInvoice): ?>
                <option value="<?= (int) $presetInvoice['id'] ?>" selected data-balance="<?= htmlspecialchars((string) $presetInvoice['balance'], ENT_QUOTES) ?>">
                    <?= htmlspecialchars($presetInvoice['invoice_number'], ENT_QUOTES) ?> — Balance KES <?= number_format((float) $presetInvoice['balance'], 2) ?>
                </option>
                <?php else: ?>
                <option value="">— None (general payment) —</option>
                <?php endif; ?>
            </select>
            <div class="form-hint">Only this customer's unpaid/partial/overdue invoices are listed.</div>
        </div>

        <div class="form-group">
            <label class="form-label" for="amount">Amount (KES) *</label>
            <input type="number" id="amount" name="amount" class="form-control" step="0.01" min="0.01"
                   value="<?= $presetInvoice ? htmlspecialchars((string) $presetInvoice['balance'], ENT_QUOTES) : '' ?>"
                   data-validate="required" data-label="Amount" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="method">Payment Method *</label>
            <select id="method" name="method" class="form-control" required>
                <option value="cash">Cash</option>
                <option value="bank">Bank Transfer</option>
                <option value="mpesa">M-Pesa (manual entry)</option>
                <option value="airtel_money">Airtel Money</option>
                <option value="card">Card</option>
                <option value="paypal">PayPal</option>
                <option value="stripe">Stripe</option>
                <option value="manual">Other / Manual</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="reference">Reference / Transaction Code</label>
            <input type="text" id="reference" name="reference" class="form-control" placeholder="e.g. M-Pesa code, bank slip #">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="notes">Notes</label>
            <input type="text" id="notes" name="notes" class="form-control">
        </div>

        <div class="form-group" style="grid-column: 1 / -1; display:flex; gap:10px;">
            <button type="submit" class="btn btn-primary" id="paymentSubmit">
                <span id="paymentSubmitText">Record Payment</span>
            </button>
            <button type="button" class="btn btn-outline" id="cancelPaymentBtn">Cancel</button>
        </div>
    </form>
</div>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" placeholder="Receipt #, customer, account #" value="<?= htmlspecialchars($keyword, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Method</label>
        <select name="method" class="form-control">
            <option value="">All methods</option>
            <?php foreach (['cash', 'bank', 'card', 'paypal', 'stripe', 'mpesa', 'airtel_money', 'manual'] as $m): ?>
            <option value="<?= $m ?>" <?= $method === $m ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $m)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <?php foreach (['completed', 'pending', 'failed', 'reversed'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to, ENT_QUOTES) ?>">
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
    <div style="flex:1;"></div>
    <button type="button" class="btn btn-primary" id="showRecordPaymentBtn">
        <i class="fa-solid fa-plus"></i> Record Payment
    </button>
</form>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Receipt #</th>
                <th>Customer</th>
                <th>Invoice</th>
                <th>Method</th>
                <th class="text-right">Amount</th>
                <th>Date</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="8" class="text-muted" style="padding:20px;">No payments found.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $p): ?>
            <tr>
                <td class="mono"><a href="<?= APP_URL ?>/billing/receipts.php?id=<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['receipt_number'], ENT_QUOTES) ?></a></td>
                <td>
                    <?= htmlspecialchars($p['full_name'], ENT_QUOTES) ?>
                    <div class="text-muted mono" style="font-size:11.5px;"><?= htmlspecialchars($p['account_number'], ENT_QUOTES) ?></div>
                </td>
                <td class="mono"><?= htmlspecialchars($p['invoice_number'] ?? '—', ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $p['method'])), ENT_QUOTES) ?></td>
                <td class="text-right mono">KES <?= number_format((float) $p['amount'], 2) ?></td>
                <td class="text-muted"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($p['created_at'])), ENT_QUOTES) ?></td>
                <td><span class="badge badge-<?= $p['status'] === 'completed' ? 'active' : ($p['status'] === 'reversed' ? 'expired' : 'pending') ?>"><?= htmlspecialchars($p['status'], ENT_QUOTES) ?></span></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= APP_URL ?>/billing/receipts.php?id=<?= (int) $p['id'] ?>" title="View Receipt"><i class="fa-solid fa-receipt"></i></a>
                        <?php if (Auth::hasRole(['super_admin', 'administrator']) && $p['status'] === 'completed'): ?>
                        <button type="button" class="danger void-payment" data-id="<?= (int) $p['id'] ?>" data-receipt="<?= htmlspecialchars($p['receipt_number'], ENT_QUOTES) ?>" title="Void">
                            <i class="fa-solid fa-rotate-left"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <?php if ($p === $page): ?>
            <span class="active"><?= $p ?></span>
            <?php else: ?>
            <a href="<?= payQs(['page' => $p]) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div style="margin-top:10px; font-size:12.5px; color:var(--color-text-muted);">
    <?= number_format($result['total']) ?> payment<?= $result['total'] === 1 ? '' : 's' ?> total
</div>

<script>
document.querySelectorAll('.void-payment').forEach(function (btn) {
    btn.addEventListener('click', function () {
        Swal.fire({
            title: 'Void payment ' + btn.dataset.receipt + '?',
            text: 'This reverses the payment and adjusts the linked invoice balance. This cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Void Payment',
            confirmButtonColor: '#D64545',
        }).then(async function (result) {
            if (!result.isConfirmed) return;
            const res = await apiRequest(window.APP_URL + '/api/payment.php', {
                method: 'POST',
                body: { action: 'void', id: btn.dataset.id },
            });
            if (res.success) {
                showToast('Payment voided.', 'success');
                setTimeout(function () { window.location.reload(); }, 500);
            } else {
                Swal.fire('Error', res.message || 'Could not void this payment.', 'error');
            }
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
