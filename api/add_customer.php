<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'cashier']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please refresh the page and try again.']);
    exit;
}

$data = $_POST;

if (!empty($_FILES['photo']['name'])) {
    $upload = FileUpload::handleImage($_FILES['photo'], 'customers');
    if (!$upload['success']) {
        echo json_encode(['success' => false, 'errors' => ['photo' => $upload['message']]]);
        exit;
    }
    $data['photo'] = $upload['path'];
}

$customer = new Customer();
$user = Auth::user();
$result = $customer->create($data, $user['id']);

if ($result['success'] && !empty($result['id'])) {
    $freshCustomer = $customer->find((int) $result['id']);
    if ($freshCustomer) {
        $router = new Router();
        $syncResult = $router->syncCustomerAccount($freshCustomer);
        if (!$syncResult['success']) {
            $result['router_warning'] = 'Customer saved, but the router update failed: ' . $syncResult['message'];
        }

        try {
            (new SMS())->sendWelcome($freshCustomer);
        } catch (Throwable $e) {
            error_log('add_customer.php — welcome SMS failed: ' . $e->getMessage());
        }

        try {
            (new Email())->sendWelcome($freshCustomer);
        } catch (Throwable $e) {
            error_log('add_customer.php — welcome email failed: ' . $e->getMessage());
        }
    }
}

echo json_encode($result);
