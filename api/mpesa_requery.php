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

$checkoutId = trim((string) ($input['checkout_request_id'] ?? ''));
if ($checkoutId === '') {
    echo json_encode(['success' => false, 'message' => 'Missing checkout_request_id.']);
    exit;
}

$mpesa = new Mpesa();
echo json_encode($mpesa->requery($checkoutId));
