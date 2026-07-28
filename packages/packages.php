<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$keyword = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$packageModel = new Package();
$result = $packageModel->search($keyword, $status, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'Packages';
$currentPage = 'packages';
$extraCss = ['customers.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];

include __DIR__ . '/../includes/header.php';

function pkgQs(array $overrides = []): string
{
    return htmlspecialchars('?' . http_build_query(array_merge($_GET, $overrides)), ENT_QUOTES);
}
?>

<?= Auth::csrfField() ?>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" placeholder="Package name or description"
               value="<?= htmlspecialchars($keyword, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
    <div style="flex:1;"></div>
    <?php if (Auth::hasRole(['super_admin', 'administrator'])): ?>
    <a href="<?= APP_URL ?>/packages/add_package.php" class="btn btn-primary">
        <i class="fa-solid fa-plus"></i> Add Package
    </a>
    <?php endif; ?>
</form>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Type</th>
                <th>Speed (Down/Up)</th>
                <th>Data Limit</th>
                <th>Validity</th>
                <th class="text-right">Price</th>
                <th>Customers</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="9" class="text-muted" style="padding:20px;">No packages found.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $p): ?>
            <tr>
                <td><strong><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></strong></td>
                <td><?= htmlspecialchars(ucfirst($p['type']), ENT_QUOTES) ?></td>
                <td class="mono"><?= (int) $p['download_speed'] ?>/<?= (int) $p['upload_speed'] ?> Mbps</td>
                <td class="mono"><?= $p['data_limit_gb'] ? number_format((int) $p['data_limit_gb']) . ' GB' : 'Unlimited' ?></td>
                <td><?= (int) $p['validity_days'] ?> days</td>
                <td class="text-right mono">KES <?= number_format((float) $p['price'], 2) ?></td>
                <td class="mono"><?= (int) $p['customer_count'] ?></td>
                <td>
                    <span class="badge badge-<?= $p['status'] === 'active' ? 'active' : 'pending' ?>"><?= htmlspecialchars($p['status'], ENT_QUOTES) ?></span>
                </td>
                <td>
                    <div class="row-actions">
                        <?php if (Auth::hasRole(['super_admin', 'administrator'])): ?>
                        <a href="<?= APP_URL ?>/packages/edit_package.php?id=<?= (int) $p['id'] ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                        <button type="button" class="toggle-package" data-id="<?= (int) $p['id'] ?>" title="<?= $p['status'] === 'active' ? 'Deactivate' : 'Activate' ?>">
                            <i class="fa-solid fa-power-off"></i>
                        </button>
                        <button type="button" class="danger delete-package" data-id="<?= (int) $p['id'] ?>" data-name="<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>" title="Delete">
                            <i class="fa-solid fa-trash"></i>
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
            <a href="<?= pkgQs(['page' => $p]) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div style="margin-top:10px; font-size:12.5px; color:var(--color-text-muted);">
    <?= number_format($result['total']) ?> package<?= $result['total'] === 1 ? '' : 's' ?> total
</div>

<script>
function packagePost(action, id) {
    return apiRequest(window.APP_URL + '/api/package.php', {
        method: 'POST',
        body: { action: action, id: id },
    });
}

document.querySelectorAll('.toggle-package').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        const res = await packagePost('toggle', btn.dataset.id);
        if (res.success) {
            showToast('Package status updated.', 'success');
            setTimeout(function () { window.location.reload(); }, 500);
        } else {
            Swal.fire('Error', res.message || 'Could not update this package.', 'error');
        }
    });
});

document.querySelectorAll('.delete-package').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const name = btn.dataset.name;
        Swal.fire({
            title: 'Delete ' + name + '?',
            text: 'This permanently removes the package. This cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            confirmButtonColor: '#D64545',
        }).then(async function (result) {
            if (!result.isConfirmed) return;
            const res = await packagePost('delete', btn.dataset.id);
            if (res.success) {
                showToast('Package deleted.', 'success');
                setTimeout(function () { window.location.reload(); }, 500);
            } else {
                Swal.fire('Cannot delete', res.message || 'Could not delete this package.', 'error');
            }
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
