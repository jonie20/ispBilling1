<?php
/**
 * Public endpoint backing hotspot/portal.php — the self-service captive
 * portal purchase page. Deliberately NOT behind Auth::requireLogin():
 * this is what an anonymous Hotspot customer's phone hits before they
 * have any credentials at all. Still CSRF-protected on the
 * state-changing action (purchase) via a page-level token, same as every
 * other form in this app — the token just comes from a public page
 * instead of an authenticated one.
 */
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'list_packages') {
    $routerId = (int) ($_GET['router_id'] ?? 0);
    $db = Database::getInstance();

    if ($routerId <= 0) {
        $routerId = (int) $db->query('SELECT id FROM routers ORDER BY id LIMIT 1')->fetchColumn();
    }

    $stmt = $db->prepare(
        "SELECT id, name, download_speed, upload_speed, data_limit_gb, validity_days, price
         FROM packages
         WHERE status = 'active' AND type IN ('hotspot','both')
         ORDER BY price ASC"
    );
    $stmt->execute();

    echo json_encode(['success' => true, 'router_id' => $routerId, 'packages' => $stmt->fetchAll()]);
    exit;
}

if ($action === 'purchase') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    if (!Auth::verifyCsrf($input['csrf_token'] ?? null)) {
        http_response_code(419);
        echo json_encode(['success' => false, 'message' => 'Your session expired — please reload the page and try again.']);
        exit;
    }

    $packageId = (int) ($input['package_id'] ?? 0);
    $routerId = (int) ($input['router_id'] ?? 0);
    $phone = trim((string) ($input['phone'] ?? ''));
    $fullName = trim((string) ($input['full_name'] ?? '')) ?: 'Hotspot Guest';

    if ($packageId <= 0 || $routerId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Select a package.']);
        exit;
    }
    if ($phone === '') {
        echo json_encode(['success' => false, 'message' => 'Enter your M-Pesa phone number.']);
        exit;
    }

    $db = Database::getInstance();
    $stmt = $db->prepare('SELECT id, name, price FROM packages WHERE id = :id AND status = "active" AND type IN ("hotspot","both") LIMIT 1');
    $stmt->execute(['id' => $packageId]);
    $package = $stmt->fetch();
    if (!$package) {
        echo json_encode(['success' => false, 'message' => 'This package is not available.']);
        exit;
    }

    $customerModel = new Customer();
    $normalizedPhone = Mpesa::normalizePhone($phone);
    if ($normalizedPhone === null) {
        echo json_encode(['success' => false, 'message' => 'Enter a valid Safaricom number, e.g. 07XXXXXXXX.']);
        exit;
    }

    // Reuse a returning walk-up buyer's record (matched by phone) instead
    // of creating a fresh customer on every single purchase.
    $existing = $customerModel->findByPhone($phone);

    if ($existing) {
        $customerId = (int) $existing['id'];
        $updateStmt = $db->prepare(
            'UPDATE customers SET package_id = :pkg, router_id = :rtr, status = "pending", connection_type = "hotspot" WHERE id = :id'
        );
        $updateStmt->execute(['pkg' => $packageId, 'rtr' => $routerId, 'id' => $customerId]);
    } else {
        $result = $customerModel->create([
            'full_name' => $fullName,
            'national_id' => '',
            'email' => '',
            'phone' => $phone,
            'alt_phone' => '',
            'address' => '',
            'gps_lat' => '',
            'gps_lng' => '',
            'photo' => null,
            'package_id' => $packageId,
            'router_id' => $routerId,
            'connection_type' => 'hotspot',
            'pppoe_username' => '',
            'pppoe_password' => '',
            'mac_address' => '',
            'installation_date' => null,
            'expiry_date' => null,
            'status' => 'pending',
            'notes' => 'Self-service Hotspot voucher purchase.',
        ], null);

        if (!$result['success']) {
            $firstError = $result['errors'] ? array_values($result['errors'])[0] : 'Could not process your details.';
            echo json_encode(['success' => false, 'message' => $firstError]);
            exit;
        }
        $customerId = (int) $result['id'];
    }

    $mpesa = new Mpesa();
    $stkResult = $mpesa->stkPush(
        $customerId,
        null,
        $normalizedPhone,
        (float) $package['price'],
        'Hotspot-' . $customerId,
        substr($package['name'], 0, 13)
    );

    echo json_encode($stkResult);
    exit;
}

if ($action === 'status') {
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

    $response = ['success' => true, 'status' => $transaction['status'], 'message' => $transaction['result_desc']];

    if ($transaction['status'] === 'success' && $transaction['customer_id']) {
        $voucher = (new Voucher())->findLatestForCustomer((int) $transaction['customer_id']);
        if ($voucher) {
            $response['voucher_code'] = $voucher['code'];
            $response['validity_days'] = $voucher['validity_days'];
        }
    }

    echo json_encode($response);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
