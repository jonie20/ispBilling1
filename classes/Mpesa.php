<?php

declare(strict_types=1);

/**
 * M-Pesa Daraja API client (STK Push / Lipa Na M-Pesa Online).
 *
 * Two hard-won lessons baked in on purpose:
 *  1. Safaricom cannot reach a localhost/private callback URL. If
 *     MPESA_CALLBACK_URL isn't a publicly reachable HTTPS URL, stkPush()
 *     still fires — Safaricom will just never be able to deliver the
 *     result, and the transaction will sit "pending" until someone
 *     re-queries it. requery() (backed by the STK Query API) exists
 *     specifically so a stuck sandbox/ngrok setup isn't a dead end.
 *  2. A "still processing" response from STK Query (error code
 *     500.001.1001) is NOT a failure — it means the user hasn't
 *     approved/declined the prompt yet. This class treats that as
 *     "pending", never "failed". Only an explicit non-zero ResultCode
 *     from a completed transaction is a failure.
 */
class Mpesa
{
    private PDO $db;
    private array $config;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->config = require ROOT_PATH . '/config/mpesa.php';
    }

    // -------------------------------------------------------------
    // OAuth token (cached to disk — tokens are valid ~1 hour, no need
    // to request a fresh one on every STK push)
    // -------------------------------------------------------------

    public function getAccessToken(): ?string
    {
        $cacheFile = $this->config['token_cache_file'];

        if (is_file($cacheFile)) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($cached) && ($cached['expires_at'] ?? 0) > time() + 30) {
                return $cached['token'];
            }
        }

        if ($this->config['consumer_key'] === '' || $this->config['consumer_secret'] === '') {
            error_log('Mpesa::getAccessToken — MPESA_CONSUMER_KEY/SECRET not configured.');
            return null;
        }

        $url = $this->config['base_url'] . '/oauth/v1/generate?grant_type=client_credentials';
        $credentials = base64_encode($this->config['consumer_key'] . ':' . $this->config['consumer_secret']);

        [$status, $body] = $this->httpGet($url, ['Authorization: Basic ' . $credentials]);

        $data = json_decode($body, true);
        if ($status !== 200 || empty($data['access_token'])) {
            error_log('Mpesa::getAccessToken failed: HTTP ' . $status . ' — ' . $body);
            return null;
        }

        $expiresIn = (int) ($data['expires_in'] ?? 3599);
        @file_put_contents($cacheFile, json_encode([
            'token' => $data['access_token'],
            'expires_at' => time() + $expiresIn,
        ]));
        @chmod($cacheFile, 0600);

        return $data['access_token'];
    }

    // -------------------------------------------------------------
    // STK Push
    // -------------------------------------------------------------

    /**
     * @return array{success: bool, checkout_request_id?: string, message: string}
     */
    public function stkPush(int $customerId, ?int $invoiceId, string $phone, float $amount, string $accountReference, string $description): array
    {
        if ($this->config['shortcode'] === '' || $this->config['passkey'] === '') {
            return ['success' => false, 'message' => 'M-Pesa is not configured yet — set MPESA_SHORTCODE and MPESA_PASSKEY in .env.'];
        }

        $normalizedPhone = self::normalizePhone($phone);
        if ($normalizedPhone === null) {
            return ['success' => false, 'message' => 'Enter a valid Safaricom number, e.g. 07XXXXXXXX.'];
        }

        if ($this->config['callback_url'] === '' || !str_starts_with($this->config['callback_url'], 'https://')) {
            error_log('Mpesa::stkPush — MPESA_CALLBACK_URL is not set to a public HTTPS URL; Safaricom will not be able to deliver the callback.');
        }

        $token = $this->getAccessToken();
        if ($token === null) {
            return ['success' => false, 'message' => 'Could not authenticate with M-Pesa. Check your Daraja credentials in .env.'];
        }

        $timestamp = date('YmdHis');
        $password = base64_encode($this->config['shortcode'] . $this->config['passkey'] . $timestamp);

        $payload = [
            'BusinessShortCode' => $this->config['shortcode'],
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => $this->config['transaction_type'],
            'Amount' => (int) round($amount),
            'PartyA' => $normalizedPhone,
            'PartyB' => $this->config['shortcode'],
            'PhoneNumber' => $normalizedPhone,
            'CallBackURL' => $this->config['callback_url'],
            'AccountReference' => substr($accountReference, 0, 12),
            'TransactionDesc' => substr($description, 0, 13),
        ];

        [$status, $body] = $this->httpPostJson(
            $this->config['base_url'] . '/mpesa/stkpush/v1/processrequest',
            $payload,
            ['Authorization: Bearer ' . $token]
        );

        $data = json_decode($body, true);

        if ($status !== 200 || empty($data['CheckoutRequestID'])) {
            $message = $data['errorMessage'] ?? $data['ResponseDescription'] ?? 'M-Pesa did not accept this request.';
            Logger::log(Auth::user()['id'] ?? null, 'mpesa_stk_push_failed', 'mpesa', "$message (customer #$customerId)");
            return ['success' => false, 'message' => $message];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO mpesa_transactions
                (customer_id, invoice_id, checkout_request_id, merchant_request_id, phone, amount, status)
             VALUES
                (:customer_id, :invoice_id, :checkout_request_id, :merchant_request_id, :phone, :amount, "pending")'
        );
        $stmt->execute([
            'customer_id' => $customerId,
            'invoice_id' => $invoiceId,
            'checkout_request_id' => $data['CheckoutRequestID'],
            'merchant_request_id' => $data['MerchantRequestID'] ?? null,
            'phone' => $normalizedPhone,
            'amount' => $amount,
        ]);

        Logger::log(Auth::user()['id'] ?? null, 'mpesa_stk_push_sent', 'mpesa', "STK push sent to $normalizedPhone for customer #$customerId");

        return [
            'success' => true,
            'checkout_request_id' => $data['CheckoutRequestID'],
            'message' => 'Prompt sent — ask the customer to check their phone and enter their M-Pesa PIN.',
        ];
    }

    // -------------------------------------------------------------
    // STK Query (manual re-check for a stuck/pending transaction)
    // -------------------------------------------------------------

    /**
     * @return array{success: bool, status: string, message: string}
     */
    public function requery(string $checkoutRequestId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM mpesa_transactions WHERE checkout_request_id = :id LIMIT 1');
        $stmt->execute(['id' => $checkoutRequestId]);
        $transaction = $stmt->fetch();

        if (!$transaction) {
            return ['success' => false, 'status' => 'unknown', 'message' => 'Transaction not found.'];
        }
        if ($transaction['status'] !== 'pending') {
            return ['success' => true, 'status' => $transaction['status'], 'message' => $transaction['result_desc'] ?? ''];
        }

        $token = $this->getAccessToken();
        if ($token === null) {
            return ['success' => false, 'status' => 'pending', 'message' => 'Could not reach M-Pesa to check status.'];
        }

        $timestamp = date('YmdHis');
        $password = base64_encode($this->config['shortcode'] . $this->config['passkey'] . $timestamp);

        [$status, $body] = $this->httpPostJson(
            $this->config['base_url'] . '/mpesa/stkpushquery/v1/query',
            [
                'BusinessShortCode' => $this->config['shortcode'],
                'Password' => $password,
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkoutRequestId,
            ],
            ['Authorization: Bearer ' . $token]
        );

        $data = json_decode($body, true);

        // "Transaction is being processed" (error 500.001.1001) means the
        // customer hasn't responded to the prompt yet — still pending, not
        // a failure. Same for a plain HTTP/network hiccup on our side.
        if ($status !== 200 || !isset($data['ResultCode'])) {
            $errorCode = $data['errorCode'] ?? '';
            if ($errorCode === '500.001.1001') {
                return ['success' => true, 'status' => 'pending', 'message' => 'Still waiting for the customer to respond on their phone.'];
            }
            return ['success' => true, 'status' => 'pending', 'message' => 'Status not available yet — try again shortly.'];
        }

        $resultCode = (int) $data['ResultCode'];
        if ($resultCode === 0) {
            // Success confirmed via query, but we still don't have the
            // M-Pesa receipt number from this endpoint — leave the
            // transaction pending for the callback to fill in the receipt
            // and finalize it, unless the callback already beat us to it.
            return ['success' => true, 'status' => 'pending', 'message' => 'Payment confirmed — finalizing…'];
        }

        // Any other ResultCode on a *completed* query is a real, final
        // failure (cancelled, insufficient funds, wrong PIN, timeout, etc).
        $this->finalizeTransaction($checkoutRequestId, 'failed', $resultCode, (string) ($data['ResultDesc'] ?? 'Payment failed.'), null, $body);

        return ['success' => true, 'status' => 'failed', 'message' => (string) ($data['ResultDesc'] ?? 'Payment failed.')];
    }

    // -------------------------------------------------------------
    // Callback (Safaricom -> api/mpesa_callback.php -> here)
    // -------------------------------------------------------------

    /**
     * Always returns a well-formed ack array for the callback endpoint to
     * echo back to Safaricom, regardless of what happened internally —
     * Safaricom will retry the callback if it doesn't get a 200 + valid
     * JSON ack, which would otherwise cause duplicate processing.
     */
    public function handleCallback(array $payload): array
    {
        $ack = ['ResultCode' => 0, 'ResultDesc' => 'Accepted'];

        $callback = $payload['Body']['stkCallback'] ?? null;
        if (!is_array($callback) || empty($callback['CheckoutRequestID'])) {
            error_log('Mpesa::handleCallback — malformed payload: ' . json_encode($payload));
            return $ack;
        }

        $checkoutRequestId = $callback['CheckoutRequestID'];
        $resultCode = (int) ($callback['ResultCode'] ?? 1);
        $resultDesc = (string) ($callback['ResultDesc'] ?? '');

        $mpesaReceipt = null;
        if ($resultCode === 0 && !empty($callback['CallbackMetadata']['Item'])) {
            foreach ($callback['CallbackMetadata']['Item'] as $item) {
                if (($item['Name'] ?? '') === 'MpesaReceiptNumber') {
                    $mpesaReceipt = (string) ($item['Value'] ?? '');
                }
            }
        }

        $this->finalizeTransaction(
            $checkoutRequestId,
            $resultCode === 0 ? 'success' : 'failed',
            $resultCode,
            $resultDesc,
            $mpesaReceipt,
            json_encode($payload)
        );

        return $ack;
    }

    /**
     * Idempotent: if the transaction is no longer "pending" (already
     * finalized by an earlier callback delivery or a requery), this is a
     * no-op — Safaricom is known to retry callbacks, so this must be safe
     * to call more than once for the same CheckoutRequestID.
     */
    private function finalizeTransaction(
        string $checkoutRequestId,
        string $status,
        int $resultCode,
        string $resultDesc,
        ?string $mpesaReceipt,
        ?string $rawPayload
    ): void {
        $stmt = $this->db->prepare('SELECT * FROM mpesa_transactions WHERE checkout_request_id = :id LIMIT 1');
        $stmt->execute(['id' => $checkoutRequestId]);
        $transaction = $stmt->fetch();

        if (!$transaction || $transaction['status'] !== 'pending') {
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE mpesa_transactions
             SET status = :status, result_code = :result_code, result_desc = :result_desc,
                 mpesa_receipt = :mpesa_receipt, raw_callback = :raw_callback
             WHERE checkout_request_id = :id'
        );
        $stmt->execute([
            'status' => $status,
            'result_code' => $resultCode,
            'result_desc' => $resultDesc,
            'mpesa_receipt' => $mpesaReceipt,
            'raw_callback' => $rawPayload,
            'id' => $checkoutRequestId,
        ]);

        if ($status !== 'success' || !$transaction['customer_id']) {
            return;
        }

        // Turn the confirmed M-Pesa payment into a real Payment record,
        // which in turn (via Payment::create()) updates the invoice and
        // may reconnect the customer if this fully settles their bill.
        $payment = new Payment();
        $result = $payment->create([
            'customer_id' => $transaction['customer_id'],
            'invoice_id' => $transaction['invoice_id'],
            'amount' => $transaction['amount'],
            'method' => 'mpesa',
            'reference' => $mpesaReceipt,
            'notes' => 'Auto-recorded from M-Pesa STK Push callback.',
        ], null);

        if ($result['success']) {
            $stmt = $this->db->prepare('UPDATE mpesa_transactions SET payment_id = :pid WHERE checkout_request_id = :id');
            $stmt->execute(['pid' => $result['id'], 'id' => $checkoutRequestId]);

            $this->maybeIssueHotspotVoucher((int) $transaction['customer_id'], (int) $result['id']);
        } else {
            error_log('Mpesa::finalizeTransaction — Payment::create failed for ' . $checkoutRequestId . ': ' . json_encode($result));
        }
    }

    /**
     * If this payment was for a self-service Hotspot voucher purchase
     * (hotspot/portal.php) — identified by the customer record being a
     * freshly created, still-`pending` Hotspot customer with a package
     * assigned — issues the voucher and activates the customer. Ordinary
     * PPPoE/existing-customer payments never match this (they're not
     * `pending` with no prior invoice history in this shape), so this
     * never fires for the normal billing flow.
     */
    private function maybeIssueHotspotVoucher(int $customerId, int $paymentId): void
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT id, status, connection_type, package_id, router_id
                 FROM customers WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $customerId]);
            $customer = $stmt->fetch();

            if (!$customer || $customer['status'] !== 'pending' || $customer['connection_type'] !== 'hotspot'
                || empty($customer['package_id']) || empty($customer['router_id'])
            ) {
                return;
            }

            $voucher = new Voucher();
            $result = $voucher->generateForPurchase(
                (int) $customer['package_id'],
                (int) $customer['router_id'],
                $customerId,
                $paymentId
            );

            if ($result['success']) {
                $stmt = $this->db->prepare('UPDATE customers SET status = "active" WHERE id = :id');
                $stmt->execute(['id' => $customerId]);
            } else {
                error_log("Mpesa::maybeIssueHotspotVoucher — voucher issuance failed for customer #$customerId: " . ($result['message'] ?? ''));
            }
        } catch (Throwable $e) {
            error_log('Mpesa::maybeIssueHotspotVoucher failed: ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------------
    // Read
    // -------------------------------------------------------------

    public function findByCheckoutId(string $checkoutRequestId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM mpesa_transactions WHERE checkout_request_id = :id LIMIT 1');
        $stmt->execute(['id' => $checkoutRequestId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function recent(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.*, c.full_name, c.account_number, i.invoice_number
             FROM mpesa_transactions m
             LEFT JOIN customers c ON c.id = m.customer_id
             LEFT JOIN invoices i ON i.id = m.invoice_id
             ORDER BY m.created_at DESC
             LIMIT ' . (int) $limit
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    /**
     * Accepts 07XXXXXXXX, 7XXXXXXXX, 2547XXXXXXXX, or +2547XXXXXXXX and
     * normalizes to 2547XXXXXXXX (or 2541XXXXXXXX for newer Safaricom
     * ranges) as Daraja requires. Returns null if it doesn't look valid.
     */
    public static function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return $digits;
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '254' . substr($digits, 1);
        }
        if (strlen($digits) === 9 && in_array($digits[0], ['7', '1'], true)) {
            return '254' . $digits;
        }

        return null;
    }

    /**
     * @return array{0: int, 1: string} [http_status, response_body]
     */
    private function httpGet(string $url, array $headers): array
    {
        return $this->curl($url, 'GET', null, $headers);
    }

    /**
     * @return array{0: int, 1: string} [http_status, response_body]
     */
    private function httpPostJson(string $url, array $payload, array $headers): array
    {
        $headers[] = 'Content-Type: application/json';
        return $this->curl($url, 'POST', json_encode($payload), $headers);
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function curl(string $url, string $method, ?string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            error_log("Mpesa HTTP $method $url failed: $error");
            return [0, json_encode(['errorMessage' => $error])];
        }

        curl_close($ch);
        return [$status, $response];
    }
}
