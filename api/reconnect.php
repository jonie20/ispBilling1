<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

if (!Auth::verifyCsrf($input['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please refresh the page and try again.']);
    exit;
}

$id = (int) ($input['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing customer id.']);
    exit;
}

// Distinct entry point from activate.php so the automatic "payment received
// -> reconnect" flow (Automatic Service Control module) can be wired here
// without touching manual activation logic.
$customer = new Customer();
$user = Auth::user();
$ok = $customer->updateStatus($id, 'active', $user['id']);

if (!$ok) {
    echo json_encode(['success' => false, 'message' => 'Could not reconnect this customer.']);
    exit;
}

$response = ['success' => true];

$freshCustomer = $customer->find($id);
if ($freshCustomer) {
    $router = new Router();
    $syncResult = $router->syncCustomerAccount($freshCustomer);

    // Reconnect specifically also kicks any stale active session so the
    // customer's equipment redials immediately rather than waiting for
    // its own retry timer.
    if ($syncResult['success'] && empty($syncResult['skipped']) && !empty($freshCustomer['router_id'])) {
        if ($freshCustomer['connection_type'] === 'pppoe' && !empty($freshCustomer['pppoe_username'])) {
            $router->disconnectPppoeSession((int) $freshCustomer['router_id'], $freshCustomer['pppoe_username']);
        }
    }

    if (!$syncResult['success']) {
        $response['router_warning'] = 'Customer reconnected, but the router update failed: ' . $syncResult['message'];
    } elseif (empty($syncResult['skipped'])) {
        $response['router_message'] = $syncResult['message'];
    }
}

echo json_encode($response);
