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

$user = Auth::user();
$result = $routerModel->testConnection($id);

$pageTitle = 'Test Connection — ' . $r['name'];
$currentPage = 'routers';
$extraCss = ['customers.css'];

include __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/routers/router_view.php?id=<?= (int) $r['id'] ?>" style="font-size:13px;">&larr; Back to <?= htmlspecialchars($r['name'], ENT_QUOTES) ?></a>
</div>

<div class="card">
    <div class="card-header">Connection Test — <?= htmlspecialchars($r['name'], ENT_QUOTES) ?> (<?= htmlspecialchars($r['ip_address'], ENT_QUOTES) ?>:<?= (int) $r['api_port'] ?>)</div>
    <div class="card-body">
        <?php if ($result['success']): ?>
        <div class="alert alert-success">Connected successfully.</div>
        <div class="detail-grid">
            <div class="detail-item"><div class="label">Identity</div><div class="value"><?= htmlspecialchars($result['identity'], ENT_QUOTES) ?></div></div>
            <div class="detail-item"><div class="label">RouterOS Version</div><div class="value"><?= htmlspecialchars((string) $result['version'], ENT_QUOTES) ?></div></div>
            <div class="detail-item"><div class="label">Uptime</div><div class="value"><?= htmlspecialchars((string) $result['uptime'], ENT_QUOTES) ?></div></div>
            <div class="detail-item"><div class="label">Latency</div><div class="value"><?= (int) $result['latency_ms'] ?>ms</div></div>
        </div>
        <?php else: ?>
        <div class="alert alert-error"><?= htmlspecialchars($result['message'], ENT_QUOTES) ?></div>
        <p class="text-muted" style="font-size:13px;">
            Common causes: wrong IP/port, the API service is disabled on the router
            (<span class="mono">/ip service</span> — enable <span class="mono">api</span> or
            <span class="mono">api-ssl</span>), a firewall blocking the port, or an incorrect
            username/password.
        </p>
        <?php endif; ?>

        <a href="<?= APP_URL ?>/routers/test_connection.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline" style="margin-top:10px;">
            <i class="fa-solid fa-arrows-rotate"></i> Test Again
        </a>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
