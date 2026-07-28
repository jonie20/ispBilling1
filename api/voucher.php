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
$voucher = new Voucher();
$user = Auth::user();

switch ($action) {
    case 'generate_batch':
        $packageId = (int) ($input['package_id'] ?? 0);
        $routerId = (int) ($input['router_id'] ?? 0);
        $quantity = (int) ($input['quantity'] ?? 0);
        if ($packageId <= 0 || $routerId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Select a package and a router.']);
            break;
        }
        echo json_encode($voucher->generateBatch($packageId, $routerId, $quantity, $user['id']));
        break;

    case 'refresh_status':
        Auth::requireRole(['super_admin', 'administrator']);
        $routerId = (int) ($input['router_id'] ?? 0);
        if ($routerId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($voucher->refreshStatusFromRouter($routerId));
        break;

    case 'delete':
        Auth::requireRole(['super_admin', 'administrator']);
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing voucher id.']);
            break;
        }
        echo json_encode($voucher->delete($id, $user['id']));
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
