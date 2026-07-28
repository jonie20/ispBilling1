<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$id = (int) ($_GET['id'] ?? 0);
$customerModel = new Customer();
$customer = $id ? $customerModel->find($id) : null;

if (!$customer) {
    http_response_code(404);
    die('Customer not found.');
}

$db = Database::getInstance();
$packages = $db->query('SELECT id, name, price FROM packages WHERE status = "active" ORDER BY name')->fetchAll();
$routers = $db->query('SELECT id, name FROM routers ORDER BY name')->fetchAll();
$pppoePassword = $customerModel->decryptPppoePassword($customer);

$pageTitle = 'Edit Customer';
$currentPage = 'customers';
$extraCss = ['customers.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];
$extraJs = ['customer-form.js'];

include __DIR__ . '/../includes/header.php';

function sel(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/customer/profile.php?id=<?= (int) $customer['id'] ?>" style="font-size:13px;">&larr; Back to Profile</a>
</div>

<div id="formAlert" class="alert alert-error" style="display:none;"></div>

<form id="customerForm" class="card" enctype="multipart/form-data" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int) $customer['id'] ?>">

    <div class="card-header">
        Editing <?= htmlspecialchars($customer['full_name'], ENT_QUOTES) ?>
        <span class="mono text-muted" style="font-weight:400; font-size:12.5px;">#<?= htmlspecialchars($customer['account_number'], ENT_QUOTES) ?></span>
    </div>
    <div class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="full_name">Full Name *</label>
            <input type="text" id="full_name" name="full_name" class="form-control" value="<?= htmlspecialchars($customer['full_name'], ENT_QUOTES) ?>" data-validate="required" data-label="Full name" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="national_id">National ID</label>
            <input type="text" id="national_id" name="national_id" class="form-control" value="<?= htmlspecialchars((string) $customer['national_id'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="phone">Phone *</label>
            <input type="text" id="phone" name="phone" class="form-control" value="<?= htmlspecialchars($customer['phone'], ENT_QUOTES) ?>" data-validate="required|phone" data-label="Phone" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="alt_phone">Alternate Phone</label>
            <input type="text" id="alt_phone" name="alt_phone" class="form-control" value="<?= htmlspecialchars((string) $customer['alt_phone'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="email">Email</label>
            <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars((string) $customer['email'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="photo">Photo</label>
            <input type="file" id="photo" name="photo" class="form-control" accept="image/*">
            <?php if ($customer['photo']): ?>
            <div class="form-hint">Current photo is on file — upload a new one to replace it.</div>
            <?php endif; ?>
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="address">Address</label>
            <input type="text" id="address" name="address" class="form-control" value="<?= htmlspecialchars((string) $customer['address'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="gps_lat">GPS Latitude</label>
            <input type="text" id="gps_lat" name="gps_lat" class="form-control" value="<?= htmlspecialchars((string) $customer['gps_lat'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="gps_lng">GPS Longitude</label>
            <input type="text" id="gps_lng" name="gps_lng" class="form-control" value="<?= htmlspecialchars((string) $customer['gps_lng'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <button type="button" class="btn btn-outline" id="useLocationBtn">
                <i class="fa-solid fa-location-crosshairs"></i> Use my current location
            </button>
        </div>
    </div>

    <div class="card-header">Service Details</div>
    <div class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="package_id">Package</label>
            <select id="package_id" name="package_id" class="form-control">
                <option value="">— Select package —</option>
                <?php foreach ($packages as $pkg): ?>
                <option value="<?= (int) $pkg['id'] ?>" <?= sel($customer['package_id'], $pkg['id']) ?>><?= htmlspecialchars($pkg['name'], ENT_QUOTES) ?> (KES <?= number_format((float) $pkg['price'], 2) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="router_id">Router</label>
            <select id="router_id" name="router_id" class="form-control">
                <option value="">— Select router —</option>
                <?php foreach ($routers as $r): ?>
                <option value="<?= (int) $r['id'] ?>" <?= sel($customer['router_id'], $r['id']) ?>><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="connection_type">Connection Type *</label>
            <select id="connection_type" name="connection_type" class="form-control" required>
                <option value="pppoe" <?= sel($customer['connection_type'], 'pppoe') ?>>PPPoE</option>
                <option value="hotspot" <?= sel($customer['connection_type'], 'hotspot') ?>>Hotspot</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Status</label>
            <input type="text" class="form-control" value="<?= htmlspecialchars(ucfirst($customer['status']), ENT_QUOTES) ?>" disabled>
            <div class="form-hint">Change status from the customer profile page.</div>
        </div>

        <div class="form-group pppoe-field">
            <label class="form-label" for="pppoe_username">PPPoE Username</label>
            <input type="text" id="pppoe_username" name="pppoe_username" class="form-control" value="<?= htmlspecialchars((string) $customer['pppoe_username'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group pppoe-field">
            <label class="form-label" for="pppoe_password">PPPoE Password</label>
            <input type="password" id="pppoe_password" name="pppoe_password" class="form-control" autocomplete="new-password" placeholder="<?= $pppoePassword ? 'Leave blank to keep current password' : '' ?>">
        </div>
        <div class="form-group hotspot-field" style="display:none;">
            <label class="form-label" for="mac_address">MAC Address</label>
            <input type="text" id="mac_address" name="mac_address" class="form-control" value="<?= htmlspecialchars((string) $customer['mac_address'], ENT_QUOTES) ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="installation_date">Installation Date</label>
            <input type="date" id="installation_date" name="installation_date" class="form-control" value="<?= htmlspecialchars((string) $customer['installation_date'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="expiry_date">Expiry Date</label>
            <input type="date" id="expiry_date" name="expiry_date" class="form-control" value="<?= htmlspecialchars((string) $customer['expiry_date'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" class="form-control" rows="3"><?= htmlspecialchars((string) $customer['notes'], ENT_QUOTES) ?></textarea>
        </div>
    </div>

    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary" id="customerSubmit">
            <span id="customerSubmitText">Save Changes</span>
        </button>
        <a href="<?= APP_URL ?>/customer/profile.php?id=<?= (int) $customer['id'] ?>" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
