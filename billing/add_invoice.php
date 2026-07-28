<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$db = Database::getInstance();
$customers = $db->query(
    'SELECT id, account_number, full_name FROM customers ORDER BY full_name LIMIT 2000'
)->fetchAll();
$packages = $db->query('SELECT id, name, price, vat_percent FROM packages ORDER BY name')->fetchAll();

$preselectedCustomer = (int) ($_GET['customer_id'] ?? 0);

$pageTitle = 'Add Invoice';
$currentPage = 'invoices';
$extraCss = ['customers.css'];
$extraJs = ['invoice-form.js'];

include __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/billing/invoices.php" style="font-size:13px;">&larr; Back to Invoices</a>
</div>

<div id="formAlert" class="alert alert-error" style="display:none;"></div>

<form id="invoiceForm" class="card" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="action" value="create">

    <div class="card-header">New Invoice</div>
    <div class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="customer_id">Customer *</label>
            <select id="customer_id" name="customer_id" class="form-control" data-validate="required" data-label="Customer" required>
                <option value="">— Select customer —</option>
                <?php foreach ($customers as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $preselectedCustomer === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['account_number'] . ' — ' . $c['full_name'], ENT_QUOTES) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="package_id">Package (optional)</label>
            <select id="package_id" name="package_id" class="form-control">
                <option value="">— None / custom amount —</option>
                <?php foreach ($packages as $p): ?>
                <option value="<?= (int) $p['id'] ?>" data-price="<?= htmlspecialchars((string) $p['price'], ENT_QUOTES) ?>" data-vat="<?= htmlspecialchars((string) $p['vat_percent'], ENT_QUOTES) ?>">
                    <?= htmlspecialchars($p['name'], ENT_QUOTES) ?> (KES <?= number_format((float) $p['price'], 2) ?>)
                </option>
                <?php endforeach; ?>
            </select>
            <div class="form-hint">Selecting a package fills in the amount and VAT below — you can still adjust them.</div>
        </div>

        <div class="form-group">
            <label class="form-label" for="subtotal">Amount (KES) *</label>
            <input type="number" id="subtotal" name="subtotal" class="form-control" step="0.01" min="0.01" data-validate="required" data-label="Amount" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="vat_percent">VAT (%)</label>
            <input type="number" id="vat_percent" name="vat_percent" class="form-control" step="0.01" value="16">
        </div>
        <div class="form-group">
            <label class="form-label" for="late_fee">Late Fee (KES)</label>
            <input type="number" id="late_fee" name="late_fee" class="form-control" step="0.01" min="0" value="0">
        </div>
        <div class="form-group">
            <label class="form-label">Total</label>
            <input type="text" id="totalPreview" class="form-control" value="KES 0.00" disabled>
        </div>

        <div class="form-group">
            <label class="form-label" for="issue_date">Issue Date</label>
            <input type="date" id="issue_date" name="issue_date" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="due_date">Due Date *</label>
            <input type="date" id="due_date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" data-validate="required" data-label="Due date" required>
        </div>

        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" class="form-control" rows="3"></textarea>
        </div>
    </div>

    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary" id="invoiceSubmit">
            <span id="invoiceSubmitText">Create Invoice</span>
        </button>
        <a href="<?= APP_URL ?>/billing/invoices.php" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
