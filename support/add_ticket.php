<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$db = Database::getInstance();
$customers = $db->query('SELECT id, account_number, full_name FROM customers ORDER BY full_name LIMIT 2000')->fetchAll();
$technicians = $db->query(
    "SELECT u.id, u.full_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.slug = 'technician' AND u.status = 'active' ORDER BY u.full_name"
)->fetchAll();

$preselectedCustomer = (int) ($_GET['customer_id'] ?? 0);

$pageTitle = 'New Support Ticket';
$currentPage = 'tickets';
$extraCss = ['customers.css'];
$extraJs = ['support-ticket-form.js'];

include __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/support/tickets.php" style="font-size:13px;">&larr; Back to Tickets</a>
</div>

<div id="formAlert" class="alert alert-error" style="display:none;"></div>

<form id="ticketForm" class="card" enctype="multipart/form-data" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="action" value="create">

    <div class="card-header">New Support Ticket</div>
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
            <label class="form-label" for="assigned_technician_id">Assign Technician</label>
            <select id="assigned_technician_id" name="assigned_technician_id" class="form-control">
                <option value="">— Unassigned —</option>
                <?php foreach ($technicians as $t): ?>
                <option value="<?= (int) $t['id'] ?>"><?= htmlspecialchars($t['full_name'], ENT_QUOTES) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label" for="category">Category</label>
            <select id="category" name="category" class="form-control">
                <option value="installation">Installation</option>
                <option value="repair">Repair / Fault</option>
                <option value="maintenance">Maintenance</option>
                <option value="other" selected>Other</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="priority">Priority</label>
            <select id="priority" name="priority" class="form-control">
                <option value="low">Low</option>
                <option value="medium" selected>Medium</option>
                <option value="high">High</option>
                <option value="urgent">Urgent</option>
            </select>
        </div>

        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="subject">Subject *</label>
            <input type="text" id="subject" name="subject" class="form-control" data-validate="required" data-label="Subject" required>
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="description">Description *</label>
            <textarea id="description" name="description" class="form-control" rows="4" data-validate="required" data-label="Description" required></textarea>
        </div>

        <div class="form-group">
            <label class="form-label" for="screenshot">Screenshot / Photo</label>
            <input type="file" id="screenshot" name="screenshot" class="form-control" accept="image/*">
        </div>
        <div class="form-group">
            <button type="button" class="btn btn-outline" id="useLocationBtn">
                <i class="fa-solid fa-location-crosshairs"></i> Attach my current location
            </button>
            <input type="hidden" id="gps_lat" name="gps_lat">
            <input type="hidden" id="gps_lng" name="gps_lng">
            <div class="form-hint" id="gpsStatus"></div>
        </div>
    </div>

    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary" id="ticketSubmit">
            <span id="ticketSubmitText">Create Ticket</span>
        </button>
        <a href="<?= APP_URL ?>/support/tickets.php" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
