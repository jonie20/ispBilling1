<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'technician']);

$user = Auth::user();
$status = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

// Technicians only ever see their own jobs; admins can use this page to
// preview any technician's queue by passing ?technician_id=.
$technicianId = Auth::hasRole(['super_admin', 'administrator']) && !empty($_GET['technician_id'])
    ? (int) $_GET['technician_id']
    : (int) $user['id'];

$ticketModel = new SupportTicket();
$result = $ticketModel->search('', $status, '', $technicianId, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'My Assigned Jobs';
$currentPage = 'my_jobs';
$extraCss = ['customers.css', 'reports.css'];

include __DIR__ . '/../includes/header.php';

$statusBadge = ['open' => 'pending', 'in_progress' => 'suspended', 'resolved' => 'active', 'closed' => 'expired'];
?>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All open jobs</option>
            <?php foreach (['open', 'in_progress', 'resolved', 'closed'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
</form>

<div class="report-summary">
    <div class="stat-card">
        <div class="value mono"><?= number_format($result['total']) ?></div>
        <div class="label">Total Assigned</div>
    </div>
</div>

<div class="card">
    <table class="data-table">
        <thead>
            <tr><th>Ticket #</th><th>Customer</th><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th><th>Opened</th></tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="7" class="text-muted" style="padding:20px;">No jobs assigned right now.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $t): ?>
            <tr>
                <td class="mono"><a href="<?= APP_URL ?>/support/ticket_view.php?id=<?= (int) $t['id'] ?>"><?= htmlspecialchars($t['ticket_number'], ENT_QUOTES) ?></a></td>
                <td><?= htmlspecialchars($t['full_name'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars($t['subject'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucfirst($t['category']), ENT_QUOTES) ?></td>
                <td><span class="badge badge-<?= in_array($t['priority'], ['urgent', 'high'], true) ? 'expired' : 'pending' ?>"><?= htmlspecialchars($t['priority'], ENT_QUOTES) ?></span></td>
                <td><span class="badge badge-<?= $statusBadge[$t['status']] ?? 'pending' ?>"><?= htmlspecialchars(str_replace('_', ' ', $t['status']), ENT_QUOTES) ?></span></td>
                <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($t['created_at'])), ENT_QUOTES) ?></td>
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
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
