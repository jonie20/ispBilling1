<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$id = (int) ($_GET['id'] ?? 0);
$packageModel = new Package();
$pkg = $id ? $packageModel->find($id) : null;

if (!$pkg) {
    http_response_code(404);
    die('Package not found.');
}

$pageTitle = 'Edit Package';
$currentPage = 'packages';
$extraCss = ['customers.css'];
$extraJs = ['package-form.js'];

include __DIR__ . '/../includes/header.php';

function pkgSel(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/packages/packages.php" style="font-size:13px;">&larr; Back to Packages</a>
</div>

<div id="formAlert" class="alert alert-error" style="display:none;"></div>

<form id="packageForm" class="card" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int) $pkg['id'] ?>">

    <div class="card-header">Editing <?= htmlspecialchars($pkg['name'], ENT_QUOTES) ?></div>
    <div class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="name">Package Name *</label>
            <input type="text" id="name" name="name" class="form-control" value="<?= htmlspecialchars($pkg['name'], ENT_QUOTES) ?>" data-validate="required" data-label="Package name" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="type">Type *</label>
            <select id="type" name="type" class="form-control" required>
                <option value="pppoe" <?= pkgSel($pkg['type'], 'pppoe') ?>>PPPoE</option>
                <option value="hotspot" <?= pkgSel($pkg['type'], 'hotspot') ?>>Hotspot</option>
                <option value="both" <?= pkgSel($pkg['type'], 'both') ?>>Both</option>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label" for="download_speed">Download Speed (Mbps) *</label>
            <input type="number" id="download_speed" name="download_speed" class="form-control" min="1" value="<?= (int) $pkg['download_speed'] ?>" data-validate="required" data-label="Download speed" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="upload_speed">Upload Speed (Mbps) *</label>
            <input type="number" id="upload_speed" name="upload_speed" class="form-control" min="1" value="<?= (int) $pkg['upload_speed'] ?>" data-validate="required" data-label="Upload speed" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="burst_download">Burst Download (Mbps)</label>
            <input type="number" id="burst_download" name="burst_download" class="form-control" min="0" value="<?= htmlspecialchars((string) $pkg['burst_download'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="burst_upload">Burst Upload (Mbps)</label>
            <input type="number" id="burst_upload" name="burst_upload" class="form-control" min="0" value="<?= htmlspecialchars((string) $pkg['burst_upload'], ENT_QUOTES) ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="data_limit_gb">Data Limit (GB)</label>
            <input type="number" id="data_limit_gb" name="data_limit_gb" class="form-control" min="0" value="<?= htmlspecialchars((string) $pkg['data_limit_gb'], ENT_QUOTES) ?>">
            <div class="form-hint">Leave blank for unlimited.</div>
        </div>
        <div class="form-group">
            <label class="form-label" for="fup_speed_mbps">Fair Usage Policy — Throttled Speed (Mbps)</label>
            <input type="number" id="fup_speed_mbps" name="fup_speed_mbps" class="form-control" min="0" value="<?= htmlspecialchars((string) $pkg['fup_speed_mbps'], ENT_QUOTES) ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="validity_days">Validity (days) *</label>
            <input type="number" id="validity_days" name="validity_days" class="form-control" min="1" value="<?= (int) $pkg['validity_days'] ?>" data-validate="required" data-label="Validity" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="mikrotik_profile">MikroTik Profile Name</label>
            <input type="text" id="mikrotik_profile" name="mikrotik_profile" class="form-control" value="<?= htmlspecialchars((string) $pkg['mikrotik_profile'], ENT_QUOTES) ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="price">Price (KES) *</label>
            <input type="number" id="price" name="price" class="form-control" step="0.01" min="0" value="<?= htmlspecialchars((string) $pkg['price'], ENT_QUOTES) ?>" data-validate="required" data-label="Price" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="vat_percent">VAT (%)</label>
            <input type="number" id="vat_percent" name="vat_percent" class="form-control" step="0.01" value="<?= htmlspecialchars((string) $pkg['vat_percent'], ENT_QUOTES) ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="status">Status</label>
            <select id="status" name="status" class="form-control">
                <option value="active" <?= pkgSel($pkg['status'], 'active') ?>>Active</option>
                <option value="inactive" <?= pkgSel($pkg['status'], 'inactive') ?>>Inactive</option>
            </select>
        </div>

        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="description">Description</label>
            <textarea id="description" name="description" class="form-control" rows="3"><?= htmlspecialchars((string) $pkg['description'], ENT_QUOTES) ?></textarea>
        </div>
    </div>

    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary" id="packageSubmit">
            <span id="packageSubmitText">Save Changes</span>
        </button>
        <a href="<?= APP_URL ?>/packages/packages.php" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
