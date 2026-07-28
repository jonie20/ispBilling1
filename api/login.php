<?php
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

if (!Auth::verifyCsrf($input['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please refresh the page and try again.']);
    exit;
}

$login = trim((string) ($input['login'] ?? ''));
$password = (string) ($input['password'] ?? '');
$remember = !empty($input['remember']);

if ($login === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Username/email and password are required.']);
    exit;
}

// Basic rate limiting per IP, independent of the per-account lockout in
// Auth, to slow down credential-stuffing sweeps across accounts.
$rateKey = 'login_attempts_' . hash('sha256', Logger::clientIp());
$_SESSION[$rateKey] = $_SESSION[$rateKey] ?? [];
$_SESSION[$rateKey] = array_filter($_SESSION[$rateKey], fn($t) => $t > time() - 60);

if (count($_SESSION[$rateKey]) >= 10) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many attempts. Please wait a minute and try again.']);
    exit;
}
$_SESSION[$rateKey][] = time();

$auth = new Auth();
$result = $auth->attemptLogin($login, $password, $remember);

echo json_encode($result);
