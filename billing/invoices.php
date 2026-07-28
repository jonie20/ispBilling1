<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$keyword = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$invoiceModel = new Invoice();
$result = $invoiceModel->search($keyword, $status, $from, $to, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'Invoices';
$currentPage = 'invoices';
$extraCss = ['customers.css', 'reports.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];

include __DIR__ . '/../includes/header.php';

function invQs(array $overrides = []): string
{
    return htmlspecialchars('?' . http_build_query(array_merge($_GET, $overrides)), ENT_QUOTES);
}

$statusBadge = ['unpaid' => 'pending', 'partial' => 'suspended', 'paid' => 'active', 'overdue' => 'expired', 'cancelled' => 'pending'];
?>

<?= Auth::csrfField() ?>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" placeholder="Invoice #, customer, account #"
               value="<?= htmlspecialchars($keyword, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <?php foreach (['unpaid', 'partial', 'paid', 'overdue', 'cancelled'] as $s): ?>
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
    <?php if (Auth::hasRole(['super_admin', 'administrator'])): ?>
    <button type="button" class="btn btn-outline" id="generateRecurringBtn">
        <i class="fa-solid fa-rotate"></i> Generate Monthly Invoices
    </button>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/billing/add_invoice.php" class="btn btn-primary">
        <i class="fa-solid fa-plus"></i> Add Invoice
    </a>
</form>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Invoice #</th>
                <th>Customer</th>
                <th>Type</th>
                <th>Issue Date</th>
                <th>Due Date</th>
                <th class="text-right">Total</th>
                <th class="text-right">Paid</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="9" class="text-muted" style="padding:20px;">No invoices found.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $inv): ?>
            <tr>
                <td class="mono"><a href="<?= APP_URL ?>/billing/invoice_view.php?id=<?= (int) $inv['id'] ?>"><?= htmlspecialchars($inv['invoice_number'], ENT_QUOTES) ?></a></td>
                <td>
                    <?= htmlspecialchars($inv['full_name'], ENT_QUOTES) ?>
                    <div class="text-muted mono" style="font-size:11.5px;"><?= htmlspecialchars($inv['account_number'], ENT_QUOTES) ?></div>
                </td>
                <td><?= htmlspecialchars(ucfirst($inv['type']), ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(date('M j, Y', strtotime($inv['issue_date'])), ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(date('M j, Y', strtotime($inv['due_date'])), ENT_QUOTES) ?></td>
                <td class="text-right mono">KES <?= number_format((float) $inv['total'], 2) ?></td>
                <td class="text-right mono">KES <?= number_format((float) $inv['amount_paid'], 2) ?></td>
                <td><span class="badge badge-<?= $statusBadge[$inv['status']] ?? 'pending' ?>"><?= htmlspecialchars($inv['status'], ENT_QUOTES) ?></span></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= APP_URL ?>/billing/invoice_view.php?id=<?= (int) $inv['id'] ?>" title="View / Print"><i class="fa-solid fa-eye"></i></a>
                        <?php if (Auth::hasRole(['super_admin', 'administrator']) && !in_array($inv['status'], ['paid', 'cancelled'], true)): ?>
                        <button type="button" class="danger cancel-invoice" data-id="<?= (int) $inv['id'] ?>" data-number="<?= htmlspecialchars($inv['invoice_number'], ENT_QUOTES) ?>" title="Cancel">
                            <i class="fa-solid fa-ban"></i>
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
            <a href="<?= invQs(['page' => $p]) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div style="margin-top:10px; font-size:12.5px; color:var(--color-text-muted);">
    <?= number_format($result['total']) ?> invoice<?= $result['total'] === 1 ? '' : 's' ?> total
</div>

<script>
const genBtn = document.getElementById('generateRecurringBtn');
if (genBtn) {
    genBtn.addEventListener('click', function () {
        Swal.fire({
            title: 'Generate monthly invoices?',
            text: 'Creates a new invoice for every active customer on a package who doesn\'t already have one open.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Generate',
        }).then(async function (result) {
            if (!result.isConfirmed) return;
            const res = await apiRequest(window.APP_URL + '/api/invoice.php', {
                method: 'POST',
                body: { action: 'generate_recurring' },
            });
            if (res.success) {
                Swal.fire('Done', res.count + ' invoice(s) generated.', 'success').then(function () {
                    window.location.reload();
                });
            } else {
                Swal.fire('Error', res.message || 'Could not generate invoices.', 'error');
            }
        });
    });
}

document.querySelectorAll('.cancel-invoice').forEach(function (btn) {
    btn.addEventListener('click', function () {
        Swal.fire({
            title: 'Cancel invoice ' + btn.dataset.number + '?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Cancel Invoice',
            confirmButtonColor: '#D64545',
        }).then(async function (result) {
            if (!result.isConfirmed) return;
            const res = await apiRequest(window.APP_URL + '/api/invoice.php', {
                method: 'POST',
                body: { action: 'cancel', id: btn.dataset.id },
            });
            if (res.success) {
                showToast('Invoice cancelled.', 'success');
                setTimeout(function () { window.location.reload(); }, 500);
            } else {
                Swal.fire('Error', res.message || 'Could not cancel this invoice.', 'error');
            }
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
