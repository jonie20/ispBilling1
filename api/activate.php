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

// Updates the status field, then pushes the enable to the customer's
// router (if one is assigned). The router push is best-effort — a
// router being offline never blocks the status change itself.
$customer = new Customer();
$user = Auth::user();
$ok = $customer->updateStatus($id, 'active', $user['id']);

if (!$ok) {
    echo json_encode(['success' => false, 'message' => 'Could not activate this customer.']);
    exit;
}

$response = ['success' => true];

$freshCustomer = $customer->find($id);
if ($freshCustomer) {
    $router = new Router();
    $syncResult = $router->syncCustomerAccount($freshCustomer);
    if (!$syncResult['success']) {
        $response['router_warning'] = 'Customer activated, but the router update failed: ' . $syncResult['message'];
    } elseif (empty($syncResult['skipped'])) {
        $response['router_message'] = $syncResult['message'];
    }

    try {
        (new SMS())->sendActivation($freshCustomer);
    } catch (Throwable $e) {
        error_log('activate.php — activation SMS failed: ' . $e->getMessage());
    }

    try {
        (new Email())->sendActivation($freshCustomer);
    } catch (Throwable $e) {
        error_log('activate.php — activation email failed: ' . $e->getMessage());
    }
}

echo json_encode($response);
