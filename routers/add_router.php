<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$pageTitle = 'Add Router';
$currentPage = 'routers';
$extraCss = ['customers.css'];
$extraJs = ['router-form.js'];

include __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/routers/routers.php" style="font-size:13px;">&larr; Back to Routers</a>
</div>

<div id="formAlert" class="alert alert-error" style="display:none;"></div>

<form id="routerForm" class="card" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="action" value="create">

    <div class="card-header">Router Details</div>
    <div class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="name">Router Name *</label>
            <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Main Office CCR" data-validate="required" data-label="Router name" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="ip_address">IP Address *</label>
            <input type="text" id="ip_address" name="ip_address" class="form-control" placeholder="192.168.88.1" data-validate="required" data-label="IP address" required>
        </div>

        <div class="form-group">
            <label class="form-label" for="api_port">API Port</label>
            <input type="number" id="api_port" name="api_port" class="form-control" placeholder="8728 (or 8729 for SSL)">
        </div>
        <div class="form-group">
            <label class="form-label" for="use_ssl">Use SSL (API-SSL)</label>
            <select id="use_ssl" name="use_ssl" class="form-control">
                <option value="0">No — plain API (port 8728)</option>
                <option value="1">Yes — API-SSL (port 8729)</option>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label" for="username">API Username *</label>
            <input type="text" id="username" name="username" class="form-control" data-validate="required" data-label="Username" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="password">API Password *</label>
            <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" data-validate="required" data-label="Password" required>
            <div class="form-hint">Stored encrypted (AES-256). Use a dedicated API user on the router, not the full admin account, if possible.</div>
        </div>

        <div class="form-group">
            <label class="form-label" for="location">Location</label>
            <input type="text" id="location" name="location" class="form-control" placeholder="e.g. Kapsabet Tower Site">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="description">Description</label>
            <textarea id="description" name="description" class="form-control" rows="3"></textarea>
        </div>
    </div>

    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary" id="routerSubmit">
            <span id="routerSubmitText">Save Router</span>
        </button>
        <a href="<?= APP_URL ?>/routers/routers.php" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
