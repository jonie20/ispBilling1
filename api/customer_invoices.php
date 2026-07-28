<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$customerId = (int) ($_GET['customer_id'] ?? 0);
if ($customerId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing customer id.']);
    exit;
}

$db = Database::getInstance();
$stmt = $db->prepare(
    "SELECT id, invoice_number, total, amount_paid, (total - amount_paid) AS balance, due_date
     FROM invoices
     WHERE customer_id = :cid AND status IN ('unpaid','partial','overdue')
     ORDER BY due_date ASC"
);
$stmt->execute(['cid' => $customerId]);

echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
