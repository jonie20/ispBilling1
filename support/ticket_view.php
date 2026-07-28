<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'technician', 'cashier']);

$id = (int) ($_GET['id'] ?? 0);
$ticketModel = new SupportTicket();
$ticket = $id ? $ticketModel->find($id) : null;

if (!$ticket) {
    http_response_code(404);
    die('Ticket not found.');
}

// Technicians may only view tickets assigned to them.
$user = Auth::user();
if ($user['role_slug'] === 'technician' && (int) ($ticket['assigned_technician_id'] ?? 0) !== (int) $user['id']) {
    http_response_code(403);
    die('403 — This ticket is not assigned to you.');
}

$replies = $ticketModel->replies($id);

$db = Database::getInstance();
$technicians = $db->query(
    "SELECT u.id, u.full_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.slug = 'technician' AND u.status = 'active' ORDER BY u.full_name"
)->fetchAll();

$statusBadge = ['open' => 'pending', 'in_progress' => 'suspended', 'resolved' => 'active', 'closed' => 'expired'];

$pageTitle = $ticket['ticket_number'];
$currentPage = 'tickets';
$extraCss = ['customers.css'];

include __DIR__ . '/../includes/header.php';
?>

<?= Auth::csrfField() ?>

<div style="margin-bottom:16px;">
    <a href="<?= APP_URL ?>/support/tickets.php" style="font-size:13px;">&larr; Back to Tickets</a>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <span class="mono"><?= htmlspecialchars($ticket['ticket_number'], ENT_QUOTES) ?></span>
            — <?= htmlspecialchars($ticket['subject'], ENT_QUOTES) ?>
        </div>
        <span class="badge badge-<?= $statusBadge[$ticket['status']] ?? 'pending' ?>"><?= htmlspecialchars(str_replace('_', ' ', $ticket['status']), ENT_QUOTES) ?></span>
    </div>
    <div class="card-body">
        <div class="detail-grid" style="margin-bottom:18px;">
            <div class="detail-item">
                <div class="label">Customer</div>
                <div class="value"><a href="<?= APP_URL ?>/customer/profile.php?id=<?= (int) $ticket['customer_id'] ?>"><?= htmlspecialchars($ticket['full_name'], ENT_QUOTES) ?></a></div>
            </div>
            <div class="detail-item">
                <div class="label">Category</div>
                <div class="value"><?= htmlspecialchars(ucfirst($ticket['category']), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Priority</div>
                <div class="value"><?= htmlspecialchars(ucfirst($ticket['priority']), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Technician</div>
                <div class="value"><?= htmlspecialchars((string) ($ticket['technician_name'] ?? 'Unassigned'), ENT_QUOTES) ?></div>
            </div>
            <div class="detail-item">
                <div class="label">Opened</div>
                <div class="value"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($ticket['created_at'])), ENT_QUOTES) ?></div>
            </div>
            <?php if ($ticket['gps_lat'] && $ticket['gps_lng']): ?>
            <div class="detail-item">
                <div class="label">Location</div>
                <div class="value">
                    <a href="https://www.google.com/maps?q=<?= urlencode((string) $ticket['gps_lat']) ?>,<?= urlencode((string) $ticket['gps_lng']) ?>" target="_blank" rel="noopener">View on map</a>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="detail-item" style="margin-bottom:16px;">
            <div class="label">Description</div>
            <div class="value" style="font-weight:400;"><?= nl2br(htmlspecialchars($ticket['description'], ENT_QUOTES)) ?></div>
        </div>

        <?php if ($ticket['screenshot']): ?>
        <div class="detail-item" style="margin-bottom:16px;">
            <div class="label">Screenshot</div>
            <a href="<?= APP_URL ?>/uploads/<?= htmlspecialchars($ticket['screenshot'], ENT_QUOTES) ?>" target="_blank" rel="noopener">
                <img src="<?= APP_URL ?>/uploads/<?= htmlspecialchars($ticket['screenshot'], ENT_QUOTES) ?>" style="max-width:220px; border-radius:8px; border:1px solid var(--color-border);" alt="">
            </a>
        </div>
        <?php endif; ?>

        <?php if ($ticket['completion_notes']): ?>
        <div class="detail-item">
            <div class="label">Completion Notes</div>
            <div class="value" style="font-weight:400;"><?= nl2br(htmlspecialchars($ticket['completion_notes'], ENT_QUOTES)) ?></div>
        </div>
        <?php endif; ?>
    </div>

    <?php if (Auth::hasRole(['super_admin', 'administrator', 'technician'])): ?>
    <div class="card-body" style="border-top:1px solid var(--color-border); display:flex; gap:10px; flex-wrap:wrap;">
        <?php foreach (['open' => 'Reopen', 'in_progress' => 'Start Work', 'resolved' => 'Mark Resolved', 'closed' => 'Close Ticket'] as $s => $label): ?>
        <button type="button" class="btn btn-outline status-btn" data-status="<?= $s ?>" <?= $ticket['status'] === $s ? 'disabled' : '' ?>><?= $label ?></button>
        <?php endforeach; ?>

        <?php if (Auth::hasRole(['super_admin', 'administrator'])): ?>
        <select id="technicianSelect" class="form-control" style="max-width:220px; margin-left:auto;">
            <option value="">— Unassigned —</option>
            <?php foreach ($technicians as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= (int) $ticket['assigned_technician_id'] === (int) $t['id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['full_name'], ENT_QUOTES) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-outline" id="assignBtn">Assign</button>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if (Auth::hasRole(['super_admin', 'administrator', 'technician'])): ?>
<div class="card" style="margin-bottom:16px;">
    <div class="card-header">Completion Notes (Technician)</div>
    <form id="completionForm" class="card-body form-grid">
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" class="form-control" rows="3"><?= htmlspecialchars((string) $ticket['completion_notes'], ENT_QUOTES) ?></textarea>
        </div>
        <div class="form-group">
            <button type="button" class="btn btn-outline" id="useCompletionLocationBtn">
                <i class="fa-solid fa-location-crosshairs"></i> Attach my current location
            </button>
            <input type="hidden" id="completion_gps_lat" name="gps_lat" value="<?= htmlspecialchars((string) $ticket['gps_lat'], ENT_QUOTES) ?>">
            <input type="hidden" id="completion_gps_lng" name="gps_lng" value="<?= htmlspecialchars((string) $ticket['gps_lng'], ENT_QUOTES) ?>">
            <div class="form-hint" id="completionGpsStatus"></div>
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <button type="submit" class="btn btn-primary">Save Completion Notes</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Conversation</div>
    <div class="card-body" style="display:flex; flex-direction:column; gap:14px;">
        <?php if (empty($replies)): ?>
        <p class="text-muted" style="font-size:13px;">No replies yet.</p>
        <?php endif; ?>
        <?php foreach ($replies as $r): ?>
        <div style="padding:12px 14px; border-radius:8px; background:<?= $r['author_type'] === 'staff' ? 'var(--color-signal-soft)' : 'var(--color-bg)' ?>;">
            <div style="font-size:12.5px; font-weight:600; margin-bottom:4px;">
                <?= htmlspecialchars((string) ($r['author_name'] ?? 'Unknown'), ENT_QUOTES) ?>
                <span class="text-muted" style="font-weight:400;"> · <?= htmlspecialchars(date('M j, g:i A', strtotime($r['created_at'])), ENT_QUOTES) ?></span>
            </div>
            <div style="font-size:13.5px;"><?= nl2br(htmlspecialchars($r['message'], ENT_QUOTES)) ?></div>
            <?php if ($r['attachment']): ?>
            <a href="<?= APP_URL ?>/uploads/<?= htmlspecialchars($r['attachment'], ENT_QUOTES) ?>" target="_blank" rel="noopener" style="font-size:12px;">View attachment</a>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <form id="replyForm" class="card-body form-grid" style="border-top:1px solid var(--color-border);" enctype="multipart/form-data">
        <div class="form-group" style="grid-column: 1 / -1;">
            <label class="form-label" for="message">Reply</label>
            <textarea id="message" name="message" class="form-control" rows="3" required></textarea>
        </div>
        <div class="form-group">
            <label class="form-label" for="attachment">Attachment (optional)</label>
            <input type="file" id="attachment" name="attachment" class="form-control" accept="image/*">
        </div>
        <div class="form-group" style="align-self:flex-end;">
            <button type="submit" class="btn btn-primary">Send Reply</button>
        </div>
    </form>
</div>

<script>
const ticketId = <?= (int) $ticket['id'] ?>;

function ticketPost(formData) {
    return apiRequest(window.APP_URL + '/api/ticket.php', { method: 'POST', body: formData });
}

document.querySelectorAll('.status-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        btn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'update_status');
        fd.append('id', ticketId);
        fd.append('status', btn.dataset.status);
        fd.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
        const res = await ticketPost(fd);
        if (res.success) {
            showToast('Ticket status updated.', 'success');
            setTimeout(function () { window.location.reload(); }, 500);
        } else {
            showToast(res.message || 'Could not update status.', 'error');
            btn.disabled = false;
        }
    });
});

const assignBtn = document.getElementById('assignBtn');
if (assignBtn) {
    assignBtn.addEventListener('click', async function () {
        assignBtn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'assign');
        fd.append('id', ticketId);
        fd.append('technician_id', document.getElementById('technicianSelect').value);
        fd.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
        const res = await ticketPost(fd);
        showToast(res.success ? 'Technician assigned.' : (res.message || 'Could not assign.'), res.success ? 'success' : 'error');
        if (res.success) setTimeout(function () { window.location.reload(); }, 500);
        assignBtn.disabled = false;
    });
}

const useCompletionLocationBtn = document.getElementById('useCompletionLocationBtn');
if (useCompletionLocationBtn) {
    useCompletionLocationBtn.addEventListener('click', function () {
        const statusEl = document.getElementById('completionGpsStatus');
        if (!navigator.geolocation) { statusEl.textContent = 'Geolocation not supported.'; return; }
        useCompletionLocationBtn.disabled = true;
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('completion_gps_lat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('completion_gps_lng').value = pos.coords.longitude.toFixed(7);
            statusEl.textContent = 'Location attached: ' + pos.coords.latitude.toFixed(5) + ', ' + pos.coords.longitude.toFixed(5);
            useCompletionLocationBtn.disabled = false;
        }, function () {
            statusEl.textContent = 'Could not get your location.';
            useCompletionLocationBtn.disabled = false;
        });
    });
}

const completionForm = document.getElementById('completionForm');
if (completionForm) {
    completionForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(completionForm);
        fd.append('action', 'set_completion');
        fd.append('id', ticketId);
        fd.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
        const res = await ticketPost(fd);
        showToast(res.success ? 'Completion notes saved.' : (res.message || 'Could not save.'), res.success ? 'success' : 'error');
    });
}

document.getElementById('replyForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = e.target;
    const fd = new FormData(form);
    fd.append('action', 'add_reply');
    fd.append('id', ticketId);
    fd.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

    const res = await ticketPost(fd);
    if (res.success) {
        showToast('Reply sent.', 'success');
        setTimeout(function () { window.location.reload(); }, 400);
    } else {
        showToast((res.errors && Object.values(res.errors)[0]) || res.message || 'Could not send reply.', 'error');
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
