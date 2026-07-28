<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'cashier']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

if (!Auth::verifyCsrf($input['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please refresh the page and try again.']);
    exit;
}

$customerId = (int) ($input['customer_id'] ?? 0);
$invoiceId = !empty($input['invoice_id']) ? (int) $input['invoice_id'] : null;
$phone = trim((string) ($input['phone'] ?? ''));
$amount = (float) ($input['amount'] ?? 0);

if ($customerId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing customer id.']);
    exit;
}
if ($amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Enter an amount greater than 0.']);
    exit;
}

$db = Database::getInstance();
$stmt = $db->prepare('SELECT account_number, phone FROM customers WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $customerId]);
$customer = $stmt->fetch();

if (!$customer) {
    echo json_encode(['success' => false, 'message' => 'Customer not found.']);
    exit;
}

if ($phone === '') {
    $phone = $customer['phone'];
}

$mpesa = new Mpesa();
$result = $mpesa->stkPush(
    $customerId,
    $invoiceId,
    $phone,
    $amount,
    $customer['account_number'],
    'ISP Payment'
);

echo json_encode($result);
