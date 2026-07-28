<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator']);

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
$package = new Package();
$user = Auth::user();

switch ($action) {
    case 'create':
        echo json_encode($package->create($input, $user['id']));
        break;

    case 'update':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing package id.']);
            break;
        }
        echo json_encode($package->update($id, $input, $user['id']));
        break;

    case 'delete':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing package id.']);
            break;
        }
        echo json_encode($package->delete($id, $user['id']));
        break;

    case 'toggle':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing package id.']);
            break;
        }
        $ok = $package->toggleStatus($id, $user['id']);
        echo json_encode($ok ? ['success' => true] : ['success' => false, 'message' => 'Package not found.']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
