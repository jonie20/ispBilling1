<?php
/**
 * Public webhook — Safaricom posts the STK Push result here. No session,
 * no CSRF (Safaricom isn't a logged-in browser), no login required. This
 * is the URL you set as MPESA_CALLBACK_URL / register with Daraja, and it
 * must be a publicly reachable HTTPS URL — Safaricom cannot reach
 * localhost or a private IP.
 *
 * Always responds 200 with a well-formed JSON ack, even on a malformed
 * payload or an internal error, so Safaricom doesn't endlessly retry.
 */
require_once dirname(__DIR__) . '/config/config.php';

json_response_mode();

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (!is_array($payload)) {
    error_log('mpesa_callback.php received non-JSON body: ' . substr((string) $raw, 0, 500));
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

try {
    $mpesa = new Mpesa();
    $ack = $mpesa->handleCallback($payload);
} catch (Throwable $e) {
    error_log('mpesa_callback.php error: ' . $e->getMessage());
    $ack = ['ResultCode' => 0, 'ResultDesc' => 'Accepted'];
}

echo json_encode($ack);
