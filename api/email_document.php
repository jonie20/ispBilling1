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

$action = $input['action'] ?? '';
$email = new Email();

switch ($action) {
    case 'send_invoice':
        $id = (int) ($input['id'] ?? 0);
        $invoice = (new Invoice())->find($id);
        if (!$invoice) {
            echo json_encode(['success' => false, 'message' => 'Invoice not found.']);
            break;
        }
        echo json_encode($email->sendInvoice($invoice, $invoice));
        break;

    case 'send_receipt':
        $id = (int) ($input['id'] ?? 0);
        $payment = (new Payment())->find($id);
        if (!$payment) {
            echo json_encode(['success' => false, 'message' => 'Payment not found.']);
            break;
        }
        echo json_encode($email->sendReceipt($payment, $payment));
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
