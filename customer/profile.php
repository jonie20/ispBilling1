<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier', 'technician']);

$id = (int) ($_GET['id'] ?? 0);
$customerModel = new Customer();
$customer = $id ? $customerModel->find($id) : null;

if (!$customer) {
    http_response_code(404);
    die('Customer not found.');
}

$initials = strtoupper(substr($customer['full_name'], 0, 1));

$pageTitle = $customer['full_name'];
$currentPage = 'customers';
$extraCss = ['customers.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];

include __DIR__ . '/../includes/header.php';
?>

<?= Auth::csrfField() ?>

<div style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center;">
    <a href="<?= APP_URL ?>/customer/customers.php" style="font-size:13px;">&larr; Back to Customers</a>
    <div style="display:flex; gap:10px;">
        <?php if (Auth::hasRole(['administrator', 'cashier'])): ?>
        <a href="<?= APP_URL ?>/customer/edit_customer.php?id=<?= (int) $customer['id'] ?>" class="btn btn-outline">
            <i class="fa-solid fa-pen"></i> Edit
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="profile-header">
        <?php if ($customer['photo']): ?>
        <img src="<?= APP_URL ?>/uploads/<?= htmlspecialchars($customer['photo'], ENT_QUOTES) ?>" class="profile-photo" alt="">
        <?php else: ?>
        <div class="profile-photo-placeholder"><?= htmlspecialchars($initials, ENT_QUOTES) ?></div>
        <?php endif; ?>
        <div style="flex:1;">
            <div style="font-size:18px; font-weight:700;"><?= htmlspecialchars($customer['full_name'], ENT_QUOTES) ?></div>
            <div class="mono text-muted" style="font-size:13px;">#<?= htmlspecialchars($customer['account_number'], ENT_QUOTES) ?></div>
        </div>
        <span class="badge badge-<?= $customer['status'] ?>" style="font-size:13px; padding:6px 14px;"><?= htmlspecialchars($customer['status'], ENT_QUOTES) ?></span>
    </div>

    <?php if (Auth::hasRole(['administrator', 'cashier'])): ?>
    <div class="card-body" style="display:flex; gap:10px; border-bottom:1px solid var(--color-border);">
        <button type="button" class="btn btn-outline status-btn" data-action="activate" <?= $customer['status'] === 'active' ? 'disabled' : '' ?>>
            <i class="fa-solid fa-play"></i> Activate
        </button>
        <button type="button" class="btn btn-outline status-btn" data-action="suspend" <?= $customer['status'] === 'suspended' ? 'disabled' : '' ?>>
            <i class="fa-solid fa-pause"></i> Suspend
        </button>
        <button type="button" class="btn btn-outline status-btn" data-action="reconnect" <?= $customer['status'] === 'active' ? 'disabled' : '' ?>>
            <i class="fa-solid fa-rotate"></i> Reconnect
        </button>
    </div>
    <div class="form-hint" style="padding:0 20px 16px;">
        Updates the customer's status here and pushes the enable/disable to
        their assigned router's PPPoE secret or Hotspot user, if one is
        assigned. If the router is unreachable, the status still updates —
        you'll see a warning toast and can retry once the router is back up.
    </div>
    <?php endif; ?>

    <div class="card-body">
        <div class="detail-grid">
            <div class="detail-item">
                <div class="label">Phone</div>
                <div class="value mono"><?= htmlspecialchars($customer['phone'], ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Alternate Phone</div>
                <div class="value mono"><?= htmlspecialchars((string) ($customer['alt_phone'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Email</div>
                <div class="value"><?= htmlspecialchars((string) ($customer['email'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">National ID</div>
                <div class="value"><?= htmlspecialchars((string) ($customer['national_id'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Address</div>
                <div class="value"><?= htmlspecialchars((string) ($customer['address'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">GPS Location</div>
                <div class="value">
                    <?php if ($customer['gps_lat'] && $customer['gps_lng']): ?>
                    <a href="https://www.google.com/maps?q=<?= urlencode((string) $customer['gps_lat']) ?>,<?= urlencode((string) $customer['gps_lng']) ?>" target="_blank" rel="noopener">
                        <?= htmlspecialchars((string) $customer['gps_lat'], ENT_QUOTES) ?>, <?= htmlspecialchars((string) $customer['gps_lng'], ENT_QUOTES) ?>
                    </a>
                    <?php else: ?>—<?php endif; ?>
                </div>
            </div>
            <div class="detail-item">
                <div class="label">Package</div>
                <div class="value"><?= htmlspecialchars((string) ($customer['package_name'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Router</div>
                <div class="value"><?= htmlspecialchars((string) ($customer['router_name'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Connection Type</div>
                <div class="value"><?= htmlspecialchars(ucfirst($customer['connection_type']), ENT_QUOTES) ?></div>
            </div>
            <?php if ($customer['connection_type'] === 'pppoe'): ?>
            <div class="detail-item">
                <div class="label">PPPoE Username</div>
                <div class="value mono"><?= htmlspecialchars((string) ($customer['pppoe_username'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <?php else: ?>
            <div class="detail-item">
                <div class="label">MAC Address</div>
                <div class="value mono"><?= htmlspecialchars((string) ($customer['mac_address'] ?: '—'), ENT_QUOTES) ?></div>
            </div>
            <?php endif; ?>
            <div class="detail-item">
                <div class="label">Installation Date</div>
                <div class="value"><?= $customer['installation_date'] ? htmlspecialchars(date('M j, Y', strtotime($customer['installation_date'])), ENT_QUOTES) : '—' ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Expiry Date</div>
                <div class="value"><?= $customer['expiry_date'] ? htmlspecialchars(date('M j, Y', strtotime($customer['expiry_date'])), ENT_QUOTES) : '—' ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Balance</div>
                <div class="value mono">KES <?= number_format((float) $customer['balance'], 2) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Registered</div>
                <div class="value"><?= htmlspecialchars(date('M j, Y', strtotime($customer['created_at'])), ENT_QUOTES) ?></div>
            </div>
        </div>

        <?php if (!empty($customer['notes'])): ?>
        <div style="margin-top:20px;">
            <div class="detail-item">
                <div class="label">Notes</div>
                <div class="value" style="font-weight:400;"><?= nl2br(htmlspecialchars($customer['notes'], ENT_QUOTES)) ?></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">Billing History</div>
    <div class="card-body">
        <p class="text-muted" style="font-size:13.5px;">
            Invoices and payment history for this customer will appear here once the
            Billing &amp; Invoicing module is added.
        </p>
    </div>
</div>

<script>
document.querySelectorAll('.status-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        const action = btn.dataset.action;
        const res = await apiRequest(window.APP_URL + '/api/' + action + '.php', {
            method: 'POST',
            body: { id: <?= (int) $customer['id'] ?> },
        });
        if (res.success) {
            showToast(res.router_message || 'Customer status updated.', 'success');
            if (res.router_warning) {
                setTimeout(function () { showToast(res.router_warning, 'error'); }, 300);
            }
            setTimeout(function () { window.location.reload(); }, res.router_warning ? 1800 : 500);
        } else {
            Swal.fire('Error', res.message || 'Could not update status.', 'error');
        }
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
