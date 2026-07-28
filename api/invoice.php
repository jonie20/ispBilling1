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
$invoice = new Invoice();
$user = Auth::user();

switch ($action) {
    case 'create':
        $result = $invoice->createManual($input, $user['id']);
        if ($result['success'] && !empty($result['id'])) {
            $freshInvoice = $invoice->find((int) $result['id']);
            if ($freshInvoice) {
                try {
                    (new SMS())->sendInvoiceNotice($freshInvoice, $freshInvoice);
                } catch (Throwable $e) {
                    error_log('invoice.php — invoice notice SMS failed: ' . $e->getMessage());
                }
                try {
                    (new Email())->sendInvoice($freshInvoice, $freshInvoice);
                } catch (Throwable $e) {
                    error_log('invoice.php — invoice email failed: ' . $e->getMessage());
                }
            }
        }
        echo json_encode($result);
        break;

    case 'update':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing invoice id.']);
            break;
        }
        echo json_encode($invoice->update($id, $input, $user['id']));
        break;

    case 'cancel':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing invoice id.']);
            break;
        }
        echo json_encode($invoice->cancel($id, $user['id']));
        break;

    case 'generate_recurring':
        Auth::requireRole(['super_admin', 'administrator']);
        $count = $invoice->generateRecurringForAllActive($user['id']);
        echo json_encode(['success' => true, 'count' => $count]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
