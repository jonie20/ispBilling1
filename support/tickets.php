<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'technician', 'cashier']);

$keyword = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$priority = (string) ($_GET['priority'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$ticketModel = new SupportTicket();
$result = $ticketModel->search($keyword, $status, $priority, 0, $page, $perPage);
$totalPages = (int) ceil($result['total'] / $perPage);

$pageTitle = 'Support Tickets';
$currentPage = 'tickets';
$extraCss = ['customers.css', 'reports.css'];

include __DIR__ . '/../includes/header.php';

function ticketQs(array $overrides = []): string
{
    return htmlspecialchars('?' . http_build_query(array_merge($_GET, $overrides)), ENT_QUOTES);
}

$statusBadge = ['open' => 'pending', 'in_progress' => 'suspended', 'resolved' => 'active', 'closed' => 'expired'];
?>

<form class="list-toolbar" method="get">
    <div class="form-group">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" placeholder="Ticket #, subject, customer" value="<?= htmlspecialchars($keyword, ENT_QUOTES) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <?php foreach (['open', 'in_progress', 'resolved', 'closed'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">Priority</label>
        <select name="priority" class="form-control">
            <option value="">All priorities</option>
            <?php foreach (['urgent', 'high', 'medium', 'low'] as $p): ?>
            <option value="<?= $p ?>" <?= $priority === $p ? 'selected' : '' ?>><?= ucfirst($p) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-outline">Filter</button>
    <div style="flex:1;"></div>
    <?php if (Auth::hasRole(['super_admin', 'administrator', 'cashier'])): ?>
    <a href="<?= APP_URL ?>/support/add_ticket.php" class="btn btn-primary">
        <i class="fa-solid fa-plus"></i> New Ticket
    </a>
    <?php endif; ?>
</form>

<div class="card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Ticket #</th><th>Customer</th><th>Subject</th><th>Category</th>
                <th>Priority</th><th>Technician</th><th>Status</th><th>Opened</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="8" class="text-muted" style="padding:20px;">No tickets found.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $t): ?>
            <tr>
                <td class="mono"><a href="<?= APP_URL ?>/support/ticket_view.php?id=<?= (int) $t['id'] ?>"><?= htmlspecialchars($t['ticket_number'], ENT_QUOTES) ?></a></td>
                <td><?= htmlspecialchars($t['full_name'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars($t['subject'], ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucfirst($t['category']), ENT_QUOTES) ?></td>
                <td><span class="badge badge-<?= in_array($t['priority'], ['urgent', 'high'], true) ? 'expired' : 'pending' ?>"><?= htmlspecialchars($t['priority'], ENT_QUOTES) ?></span></td>
                <td><?= htmlspecialchars((string) ($t['technician_name'] ?? '—'), ENT_QUOTES) ?></td>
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
            <a href="<?= ticketQs(['page' => $p]) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
