<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$routerModel = new Router();
$routers = $routerModel->all();

$pageTitle = 'Routers';
$currentPage = 'routers';
$extraCss = ['customers.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];
$extraJs = ['router-actions.js'];

include __DIR__ . '/../includes/header.php';
?>

<?= Auth::csrfField() ?>

<div class="list-toolbar">
    <div style="flex:1;"></div>
    <a href="<?= APP_URL ?>/routers/add_router.php" class="btn btn-primary">
        <i class="fa-solid fa-plus"></i> Add Router
    </a>
</div>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>IP Address</th>
                <th>Location</th>
                <th>Customers</th>
                <th>Status</th>
                <th>Last Seen</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($routers)): ?>
            <tr><td colspan="7" class="text-muted" style="padding:20px;">No routers added yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($routers as $r): ?>
            <tr>
                <td><a href="<?= APP_URL ?>/routers/router_view.php?id=<?= (int) $r['id'] ?>"><strong><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></strong></a></td>
                <td class="mono"><?= htmlspecialchars($r['ip_address'], ENT_QUOTES) ?>:<?= (int) $r['api_port'] ?></td>
                <td><?= htmlspecialchars((string) ($r['location'] ?: '—'), ENT_QUOTES) ?></td>
                <td class="mono"><?= (int) $r['customer_count'] ?></td>
                <td><span class="badge badge-<?= $r['status'] === 'online' ? 'active' : ($r['status'] === 'offline' ? 'expired' : 'pending') ?>"><?= htmlspecialchars($r['status'], ENT_QUOTES) ?></span></td>
                <td class="text-muted"><?= $r['last_seen_at'] ? htmlspecialchars(date('M j, g:i A', strtotime($r['last_seen_at'])), ENT_QUOTES) : 'Never' ?></td>
                <td>
                    <div class="row-actions">
                        <button type="button" class="test-connection-btn" data-id="<?= (int) $r['id'] ?>" title="Test Connection"><i class="fa-solid fa-plug"></i></button>
                        <a href="<?= APP_URL ?>/routers/edit_router.php?id=<?= (int) $r['id'] ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                        <button type="button" class="danger delete-router-btn" data-id="<?= (int) $r['id'] ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>" title="Delete"><i class="fa-solid fa-trash"></i></button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
