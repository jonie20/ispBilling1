<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$keyword = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$customerModel = new Customer();
$result = $customerModel->search($keyword, $status, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'Customers';
$currentPage = 'customers';
$extraCss = ['customers.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];

include __DIR__ . '/../includes/header.php';

function qs(array $overrides = []): string
{
    return htmlspecialchars('?' . http_build_query(array_merge($_GET, $overrides)), ENT_QUOTES);
}
?>

<?= Auth::csrfField() ?>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" placeholder="Name, account #, phone, email"
               value="<?= htmlspecialchars($keyword, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <?php foreach (['active', 'suspended', 'pending', 'expired'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
    <div style="flex:1;"></div>
    <a href="<?= APP_URL ?>/customer/add_customer.php" class="btn btn-primary">
        <i class="fa-solid fa-plus"></i> Add Customer
    </a>
</form>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Account #</th>
                <th>Name</th>
                <th>Phone</th>
                <th>Package</th>
                <th>Connection</th>
                <th>Status</th>
                <th>Registered</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="8" class="text-muted" style="padding:20px;">No customers found.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $c): ?>
            <tr>
                <td class="mono"><?= htmlspecialchars($c['account_number'], ENT_QUOTES) ?></td>
                <td><a href="<?= APP_URL ?>/customer/profile.php?id=<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['full_name'], ENT_QUOTES) ?></a></td>
                <td class="mono"><?= htmlspecialchars($c['phone'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars($c['package_name'] ?? '—', ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucfirst($c['connection_type']), ENT_QUOTES) ?></td>
                <td><span class="badge badge-<?= $c['status'] ?>"><?= htmlspecialchars($c['status'], ENT_QUOTES) ?></span></td>
                <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($c['created_at'])), ENT_QUOTES) ?></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= APP_URL ?>/customer/profile.php?id=<?= (int) $c['id'] ?>" title="View"><i class="fa-solid fa-eye"></i></a>
                        <a href="<?= APP_URL ?>/customer/edit_customer.php?id=<?= (int) $c['id'] ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                        <?php if (Auth::hasRole(['super_admin', 'administrator'])): ?>
                        <button type="button" class="danger delete-customer" data-id="<?= (int) $c['id'] ?>" data-name="<?= htmlspecialchars($c['full_name'], ENT_QUOTES) ?>" title="Delete">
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
            <a href="<?= qs(['page' => $p]) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div style="margin-top:10px; font-size:12.5px; color:var(--color-text-muted);">
    <?= number_format($result['total']) ?> customer<?= $result['total'] === 1 ? '' : 's' ?> total
</div>

<script>
document.querySelectorAll('.delete-customer').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const id = btn.dataset.id;
        const name = btn.dataset.name;

        Swal.fire({
            title: 'Delete ' + name + '?',
            text: 'This permanently removes the customer record. This cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            confirmButtonColor: '#D64545',
        }).then(async function (result) {
            if (!result.isConfirmed) return;

            const res = await apiRequest(window.APP_URL + '/api/delete_customer.php', {
                method: 'POST',
                body: { id: id },
            });

            if (res.success) {
                showToast('Customer deleted.', 'success');
                setTimeout(function () { window.location.reload(); }, 500);
            } else {
                Swal.fire('Error', res.message || 'Could not delete this customer.', 'error');
            }
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
