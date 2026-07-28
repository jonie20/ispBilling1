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
$router = new Router();
$user = Auth::user();

switch ($action) {
    case 'create':
        echo json_encode($router->create($input, $user['id']));
        break;

    case 'update':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($router->update($id, $input, $user['id']));
        break;

    case 'delete':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($router->delete($id, $user['id']));
        break;

    case 'test_connection':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($router->testConnection($id));
        break;

    case 'reboot':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($router->reboot($id));
        break;

    case 'backup':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($router->triggerBackup($id));
        break;

    case 'ping':
        $id = (int) ($input['id'] ?? 0);
        $target = trim((string) ($input['target'] ?? ''));
        if ($id <= 0 || $target === '') {
            echo json_encode(['success' => false, 'message' => 'Missing router id or target address.']);
            break;
        }
        echo json_encode($router->ping($id, $target));
        break;

    case 'disconnect_pppoe':
        $id = (int) ($input['id'] ?? 0);
        $username = trim((string) ($input['username'] ?? ''));
        if ($id <= 0 || $username === '') {
            echo json_encode(['success' => false, 'message' => 'Missing router id or username.']);
            break;
        }
        echo json_encode($router->disconnectPppoeSession($id, $username));
        break;

    case 'disconnect_hotspot':
        Auth::requireRole(['super_admin', 'administrator', 'cashier']);
        $id = (int) ($input['id'] ?? 0);
        $username = trim((string) ($input['username'] ?? ''));
        if ($id <= 0 || $username === '') {
            echo json_encode(['success' => false, 'message' => 'Missing router id or username.']);
            break;
        }
        echo json_encode($router->disconnectHotspotSession($id, $username));
        break;

    case 'get_active_sessions':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode([
            'success' => true,
            'pppoe' => $router->listActivePppoe($id),
            'hotspot' => $router->listActiveHotspot($id),
        ]);
        break;

    case 'get_live_logs':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode(['success' => true, 'logs' => $router->recentRouterLogEntries($id, 30)]);
        break;

    case 'auto_configure':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }

        $hotspotPorts = array_filter(array_map('trim', explode(',', (string) ($input['hotspot_ports'] ?? ''))));
        $pppoePorts = array_filter(array_map('trim', explode(',', (string) ($input['pppoe_ports'] ?? ''))));

        if (empty($input['hotspot_bridge']) || empty($input['pppoe_bridge']) || empty($hotspotPorts) || empty($pppoePorts)
            || empty($input['hotspot_network']) || empty($input['pppoe_network'])
        ) {
            echo json_encode(['success' => false, 'message' => 'All fields are required.']);
            break;
        }

        $result = $router->autoConfigure($id, [
            'hotspot_bridge' => trim($input['hotspot_bridge']),
            'hotspot_ports' => array_values($hotspotPorts),
            'hotspot_network' => trim($input['hotspot_network']),
            'pppoe_bridge' => trim($input['pppoe_bridge']),
            'pppoe_ports' => array_values($pppoePorts),
            'pppoe_network' => trim($input['pppoe_network']),
        ]);
        echo json_encode($result);
        break;

    case 'network_setup':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }

        $lanPorts = array_values(array_filter(array_map('trim', explode(',', (string) ($input['lan_ports'] ?? '')))));

        $result = $router->networkSetup($id, [
            'api_services' => !empty($input['api_services']),
            'lan' => !empty($input['lan']),
            'lan_bridge' => trim((string) ($input['lan_bridge'] ?? '')),
            'lan_ports' => $lanPorts,
            'wan' => !empty($input['wan']),
            'wan_interface' => trim((string) ($input['wan_interface'] ?? '')),
            'wan_mode' => (string) ($input['wan_mode'] ?? 'dhcp'),
            'wan_static_address' => trim((string) ($input['wan_static_address'] ?? '')),
            'dns' => !empty($input['dns']),
            'dns_servers' => trim((string) ($input['dns_servers'] ?? '')),
            'nat' => !empty($input['nat']),
            'nat_interface' => trim((string) ($input['nat_interface'] ?? '')),
            'firewall' => !empty($input['firewall']),
            'firewall_admin_port' => (int) ($input['firewall_admin_port'] ?? 8291),
            'radius' => !empty($input['radius']),
            'radius_address' => trim((string) ($input['radius_address'] ?? '')),
            'radius_secret' => trim((string) ($input['radius_secret'] ?? '')),
        ]);
        echo json_encode($result);
        break;

    case 'sync_package_profiles':
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Missing router id.']);
            break;
        }
        echo json_encode($router->syncPackageProfiles($id));
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
