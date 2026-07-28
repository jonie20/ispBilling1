<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$db = Database::getInstance();
$packages = $db->query(
    "SELECT id, name, price, validity_days FROM packages WHERE status = 'active' AND type IN ('hotspot','both') ORDER BY name"
)->fetchAll();
$routers = $db->query('SELECT id, name FROM routers ORDER BY name')->fetchAll();

$packageFilter = (int) ($_GET['package_id'] ?? 0);
$routerFilter = (int) ($_GET['router_id'] ?? 0);
$statusFilter = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$voucherModel = new Voucher();
$result = $voucherModel->search($packageFilter, $routerFilter, $statusFilter, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'Hotspot Vouchers';
$currentPage = 'vouchers';
$extraCss = ['customers.css', 'reports.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];
$extraJs = ['voucher.js'];

include __DIR__ . '/../includes/header.php';

function voucherQs(array $overrides = []): string
{
    return htmlspecialchars('?' . http_build_query(array_merge($_GET, $overrides)), ENT_QUOTES);
}
?>

<?= Auth::csrfField() ?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header">Generate Vouchers</div>
    <div id="generateAlert" class="alert alert-error" style="display:none; margin:16px 20px 0;"></div>
    <form id="generateForm" class="card-body form-grid">
        <div class="form-group">
            <label class="form-label" for="package_id">Package *</label>
            <select id="package_id" name="package_id" class="form-control" required>
                <option value="">— Select package —</option>
                <?php foreach ($packages as $p): ?>
                <option value="<?= (int) $p['id'] ?>">
                    <?= htmlspecialchars($p['name'], ENT_QUOTES) ?> (KES <?= number_format((float) $p['price'], 2) ?>, <?= (int) $p['validity_days'] ?>d)
                </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($packages)): ?>
            <div class="form-hint">No Hotspot-type packages yet — add one under Packages first.</div>
            <?php endif; ?>
        </div>
        <div class="form-group">
            <label class="form-label" for="router_id">Router *</label>
            <select id="router_id" name="router_id" class="form-control" required>
                <option value="">— Select router —</option>
                <?php foreach ($routers as $r): ?>
                <option value="<?= (int) $r['id'] ?>"><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="quantity">Quantity *</label>
            <input type="number" id="quantity" name="quantity" class="form-control" value="10" min="1" max="500" required>
        </div>
        <div class="form-group" style="align-self:flex-end;">
            <button type="submit" class="btn btn-primary" id="generateSubmit">
                <span id="generateSubmitText">Generate</span>
            </button>
        </div>
    </form>
</div>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Package</label>
        <select name="package_id" class="form-control">
            <option value="">All packages</option>
            <?php foreach ($packages as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $packageFilter === (int) $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">Router</label>
        <select name="router_id" class="form-control">
            <option value="">All routers</option>
            <?php foreach ($routers as $r): ?>
            <option value="<?= (int) $r['id'] ?>" <?= $routerFilter === (int) $r['id'] ? 'selected' : '' ?>><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <?php foreach (['unused', 'used', 'expired'] as $s): ?>
            <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
    <div style="flex:1;"></div>
    <?php if ($routerFilter > 0): ?>
    <button type="button" class="btn btn-outline" id="refreshStatusBtn" data-router-id="<?= $routerFilter ?>">
        <i class="fa-solid fa-arrows-rotate"></i> Refresh Status From Router
    </button>
    <?php endif; ?>
</form>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th><input type="checkbox" id="selectAllVouchers"></th>
                <th>Code</th><th>Package</th><th>Router</th><th>Validity</th><th>Status</th><th>Created</th><th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="8" class="text-muted" style="padding:20px;">No vouchers found.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $v): ?>
            <tr>
                <td><input type="checkbox" class="voucher-checkbox" value="<?= (int) $v['id'] ?>"></td>
                <td class="mono"><?= htmlspecialchars($v['code'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars($v['package_name'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars($v['router_name'], ENT_QUOTES) ?></td>
                <td><?= (int) $v['validity_days'] ?>d</td>
                <td><span class="badge badge-<?= $v['status'] === 'unused' ? 'active' : ($v['status'] === 'used' ? 'pending' : 'expired') ?>"><?= htmlspecialchars($v['status'], ENT_QUOTES) ?></span></td>
                <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($v['created_at'])), ENT_QUOTES) ?></td>
                <td>
                    <div class="row-actions">
                        <?php if (Auth::hasRole(['super_admin', 'administrator'])): ?>
                        <button type="button" class="danger delete-voucher-btn" data-id="<?= (int) $v['id'] ?>" data-code="<?= htmlspecialchars($v['code'], ENT_QUOTES) ?>" title="Delete"><i class="fa-solid fa-trash"></i></button>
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
            <?php if ($p === $page): ?><span class="active"><?= $p ?></span><?php else: ?><a href="<?= voucherQs(['page' => $p]) ?>"><?= $p ?></a><?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div style="margin-top:12px; display:flex; justify-content:space-between; align-items:center;">
    <div style="font-size:12.5px; color:var(--color-text-muted);"><?= number_format($result['total']) ?> voucher(s) total</div>
    <button type="button" class="btn btn-outline" id="printSelectedBtn"><i class="fa-solid fa-print"></i> Print Selected</button>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
