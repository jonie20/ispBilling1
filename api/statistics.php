<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'cashier', 'technician']);

$type = $_GET['type'] ?? '';
$reports = new Reports();

$response = match ($type) {
    'revenue' => $reports->revenueTrend((int) ($_GET['days'] ?? 14)),
    'growth' => $reports->customerGrowth((int) ($_GET['months'] ?? 6)),
    'payments' => $reports->paymentsByMethod(),
    'packages' => $reports->packageDistribution(),
    'routers' => $reports->routerStatus(),
    'traffic' => $reports->routerTraffic((int) ($_GET['top'] ?? 5)),
    default => null,
};

if ($response === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown statistics type.']);
    exit;
}

echo json_encode(['success' => true, 'data' => $response]);
