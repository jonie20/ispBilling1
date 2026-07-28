<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$checkoutId = trim((string) ($_GET['checkout_request_id'] ?? ''));
if ($checkoutId === '') {
    echo json_encode(['success' => false, 'message' => 'Missing checkout_request_id.']);
    exit;
}

$mpesa = new Mpesa();
$transaction = $mpesa->findByCheckoutId($checkoutId);

if (!$transaction) {
    echo json_encode(['success' => false, 'message' => 'Transaction not found.']);
    exit;
}

echo json_encode([
    'success' => true,
    'status' => $transaction['status'],
    'message' => $transaction['result_desc'],
    'payment_id' => $transaction['payment_id'],
]);
