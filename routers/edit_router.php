<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$id = (int) ($_GET['id'] ?? 0);
$routerModel = new Router();
$r = $id ? $routerModel->find($id) : null;

if (!$r) {
    http_response_code(404);
    die('Router not found.');
}

$pageTitle = 'Edit Router';
$currentPage = 'routers';
$extraCss = ['customers.css'];
$extraJs = ['router-form.js'];

include __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/routers/router_view.php?id=<?= (int) $r['id'] ?>" style="font-size:13px;">&larr; Back to Router</a>
</div>

<div id="formAlert" class="alert alert-error" style="display:none;"></div>

<form id="routerForm" class="card" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">

    <div class="card-header">Editing <?= htmlspecialchars($r['name'], ENT_QUOTES) ?></div>
    <div class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="name">Router Name *</label>
            <input type="text" id="name" name="name" class="form-control" value="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>" data-validate="required" data-label="Router name" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="ip_address">IP Address *</label>
            <input type="text" id="ip_address" name="ip_address" class="form-control" value="<?= htmlspecialchars($r['ip_address'], ENT_QUOTES) ?>" data-validate="required" data-label="IP address" required>
        </div>

        <div class="form-group">
            <label class="form-label" for="api_port">API Port</label>
            <input type="number" id="api_port" name="api_port" class="form-control" value="<?= (int) $r['api_port'] ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="use_ssl">Use SSL (API-SSL)</label>
            <select id="use_ssl" name="use_ssl" class="form-control">
                <option value="0" <?= (int) $r['use_ssl'] === 0 ? 'selected' : '' ?>>No — plain API (port 8728)</option>
                <option value="1" <?= (int) $r['use_ssl'] === 1 ? 'selected' : '' ?>>Yes — API-SSL (port 8729)</option>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label" for="username">API Username *</label>
            <input type="text" id="username" name="username" class="form-control" value="<?= htmlspecialchars($r['username'], ENT_QUOTES) ?>" data-validate="required" data-label="Username" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="password">API Password</label>
            <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" placeholder="Leave blank to keep current password">
        </div>

        <div class="form-group">
            <label class="form-label" for="location">Location</label>
            <input type="text" id="location" name="location" class="form-control" value="<?= htmlspecialchars((string) $r['location'], ENT_QUOTES) ?>">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="description">Description</label>
            <textarea id="description" name="description" class="form-control" rows="3"><?= htmlspecialchars((string) $r['description'], ENT_QUOTES) ?></textarea>
        </div>
    </div>

    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary" id="routerSubmit">
            <span id="routerSubmitText">Save Changes</span>
        </button>
        <a href="<?= APP_URL ?>/routers/router_view.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
