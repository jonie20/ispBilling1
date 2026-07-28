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
$payment = new Payment();
$user = Auth::user();

switch ($action) {
    case 'create':
        $result = $payment->create($input, $user['id']);
        if ($result['success'] && !empty($result['id'])) {
            $freshPayment = $payment->find((int) $result['id']);
            if ($freshPayment) {
                try {
                    (new SMS())->sendPaymentConfirmation($freshPayment, $freshPayment);
                } catch (Throwable $e) {
                    error_log('payment.php — payment confirmation SMS failed: ' . $e->getMessage());
                }
                try {
                    (new Email())->sendReceipt($freshPayment, $freshPayment);
                } catch (Throwable $e) {
                    error_log('payment.php — receipt email failed: ' . $e->getMessage());
                }
            }
        }
        echo json_encode($result);
        break;

    case 'void':
        Auth::requireRole(['super_admin', 'administrator']);
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing payment id.']);
            break;
        }
        echo json_encode($payment->void($id, $user['id']));
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
