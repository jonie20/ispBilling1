<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();
Auth::requireRole(['super_admin', 'administrator', 'technician', 'cashier']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// This endpoint accepts multipart (screenshot/attachment uploads on
// create/add_reply/set_completion) so read from $_POST, not raw JSON.
$input = $_POST;

if (!Auth::verifyCsrf($input['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please refresh the page and try again.']);
    exit;
}

$action = $input['action'] ?? '';
$ticket = new SupportTicket();
$user = Auth::user();

switch ($action) {
    case 'create':
        Auth::requireRole(['super_admin', 'administrator', 'cashier']);
        if (!empty($_FILES['screenshot']['name'])) {
            $upload = FileUpload::handleImage($_FILES['screenshot'], 'tickets');
            if (!$upload['success']) {
                echo json_encode(['success' => false, 'errors' => ['screenshot' => $upload['message']]]);
                break;
            }
            $input['screenshot'] = $upload['path'];
        }
        echo json_encode($ticket->create($input, $user['id']));
        break;

    case 'assign':
        Auth::requireRole(['super_admin', 'administrator']);
        $id = (int) ($input['id'] ?? 0);
        $techId = !empty($input['technician_id']) ? (int) $input['technician_id'] : null;
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing ticket id.']);
            break;
        }
        echo json_encode(['success' => $ticket->assign($id, $techId, $user['id'])]);
        break;

    case 'update_status':
        $id = (int) ($input['id'] ?? 0);
        $status = (string) ($input['status'] ?? '');
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing ticket id.']);
            break;
        }
        echo json_encode($ticket->updateStatus($id, $status, $user['id']));
        break;

    case 'add_reply':
        $id = (int) ($input['id'] ?? 0);
        $message = (string) ($input['message'] ?? '');
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing ticket id.']);
            break;
        }
        $attachment = null;
        if (!empty($_FILES['attachment']['name'])) {
            $upload = FileUpload::handleImage($_FILES['attachment'], 'tickets');
            if ($upload['success']) {
                $attachment = $upload['path'];
            }
        }
        echo json_encode($ticket->addReply($id, 'staff', (int) $user['id'], $message, $attachment, $user['id']));
        break;

    case 'set_completion':
        Auth::requireRole(['super_admin', 'administrator', 'technician']);
        $id = (int) ($input['id'] ?? 0);
        $notes = (string) ($input['notes'] ?? '');
        $lat = !empty($input['gps_lat']) ? (float) $input['gps_lat'] : null;
        $lng = !empty($input['gps_lng']) ? (float) $input['gps_lng'] : null;
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing ticket id.']);
            break;
        }
        echo json_encode($ticket->setCompletion($id, $notes, $lat, $lng, $user['id']));
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
