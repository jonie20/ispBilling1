<?php

declare(strict_types=1);

/**
 * Provider-agnostic SMS sending. Every send — success or failure — is
 * logged to sms_logs so delivery problems are visible in one place
 * regardless of which provider is configured.
 *
 * IMPORTANT: the four driver methods below (Africa's Talking, Twilio,
 * Beem, TextSMS) are built against each provider's publicly documented
 * REST API as of this writing. Provider APIs do change — test against
 * your provider's sandbox/test credentials before relying on this in
 * production, and check their current docs if a send starts failing with
 * an auth or endpoint error.
 */
class SMS
{
    private PDO $db;
    private array $config;
    private string $provider;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->config = require ROOT_PATH . '/config/sms.php';
        $this->provider = $this->config['provider'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function send(string $phone, string $message, string $type, ?int $customerId = null): array
    {
        $normalizedPhone = self::normalizePhone($phone);
        if ($normalizedPhone === null) {
            return $this->logResult($customerId, $phone, $message, $type, 'failed', 'Invalid phone number.');
        }

        [$success, $providerResponse] = match ($this->provider) {
            'twilio' => $this->sendViaTwilio($normalizedPhone, $message),
            'beem' => $this->sendViaBeem($normalizedPhone, $message),
            'textsms' => $this->sendViaTextSms($normalizedPhone, $message),
            default => $this->sendViaAfricasTalking($normalizedPhone, $message),
        };

        return $this->logResult(
            $customerId,
            $normalizedPhone,
            $message,
            $type,
            $success ? 'sent' : 'failed',
            $providerResponse
        );
    }

    // -------------------------------------------------------------
    // Message templates for the standard notification events
    // -------------------------------------------------------------

    public function sendWelcome(array $customer): array
    {
        $message = "Welcome to " . $this->companyName() . ", {$customer['full_name']}! "
            . "Your account number is {$customer['account_number']}. Thank you for choosing us.";
        return $this->send($customer['phone'], $message, 'welcome', (int) $customer['id']);
    }

    public function sendActivation(array $customer): array
    {
        $message = "Hi {$customer['full_name']}, your " . $this->companyName() . " connection is now ACTIVE. Enjoy!";
        return $this->send($customer['phone'], $message, 'activation', (int) $customer['id']);
    }

    public function sendSuspension(array $customer): array
    {
        $message = "Hi {$customer['full_name']}, your " . $this->companyName() . " connection has been suspended. "
            . "Please make payment to restore your service.";
        return $this->send($customer['phone'], $message, 'suspension', (int) $customer['id']);
    }

    public function sendInvoiceNotice(array $customer, array $invoice): array
    {
        $message = "Hi {$customer['full_name']}, invoice {$invoice['invoice_number']} for KES "
            . number_format((float) $invoice['total'], 2) . " is due " . date('M j, Y', strtotime($invoice['due_date']))
            . ". — " . $this->companyName();
        return $this->send($customer['phone'], $message, 'invoice', (int) $customer['id']);
    }

    public function sendPaymentConfirmation(array $customer, array $payment): array
    {
        $message = "Hi {$customer['full_name']}, we received your payment of KES "
            . number_format((float) $payment['amount'], 2) . " (Receipt {$payment['receipt_number']}). Thank you!";
        return $this->send($customer['phone'], $message, 'payment', (int) $customer['id']);
    }

    public function sendReminder(array $customer, array $invoice): array
    {
        $message = "Hi {$customer['full_name']}, this is a reminder that invoice {$invoice['invoice_number']} "
            . "for KES " . number_format((float) $invoice['balance'], 2) . " is due "
            . date('M j, Y', strtotime($invoice['due_date'])) . ". — " . $this->companyName();
        return $this->send($customer['phone'], $message, 'reminder', (int) $customer['id']);
    }

    public function sendTicketUpdate(array $customer, array $ticket): array
    {
        $message = "Hi {$customer['full_name']}, your support ticket {$ticket['ticket_number']} "
            . "is now " . str_replace('_', ' ', $ticket['status']) . ". — " . $this->companyName();
        return $this->send($customer['phone'], $message, 'ticket_update', (int) $customer['id']);
    }

    // -------------------------------------------------------------
    // Provider drivers
    // -------------------------------------------------------------

    /**
     * @return array{0: bool, 1: string}
     */
    private function sendViaAfricasTalking(string $phone, string $message): array
    {
        $cfg = $this->config['africastalking'];
        if ($cfg['api_key'] === '') {
            return [false, 'AT_API_KEY is not configured.'];
        }

        $payload = [
            'username' => $cfg['username'],
            'to' => '+' . $phone,
            'message' => $message,
        ];
        if ($cfg['sender_id'] !== '') {
            $payload['from'] = $cfg['sender_id'];
        }

        [$status, $body] = Http::postForm($cfg['base_url'], $payload, [
            'apiKey: ' . $cfg['api_key'],
            'Accept: application/json',
        ]);

        $data = json_decode($body, true);
        $recipientStatus = $data['SMSMessageData']['Recipients'][0]['status'] ?? null;
        $success = $status === 200 || $status === 201;
        $success = $success && ($recipientStatus === null || strtolower((string) $recipientStatus) === 'success');

        return [$success, $body];
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function sendViaTwilio(string $phone, string $message): array
    {
        $cfg = $this->config['twilio'];
        if ($cfg['account_sid'] === '' || $cfg['auth_token'] === '') {
            return [false, 'TWILIO_ACCOUNT_SID/AUTH_TOKEN are not configured.'];
        }

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$cfg['account_sid']}/Messages.json";
        $payload = [
            'To' => '+' . $phone,
            'From' => $cfg['from_number'],
            'Body' => $message,
        ];

        [$status, $body] = Http::postForm($url, $payload, [
            'Authorization: Basic ' . base64_encode($cfg['account_sid'] . ':' . $cfg['auth_token']),
        ]);

        return [$status === 200 || $status === 201, $body];
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function sendViaBeem(string $phone, string $message): array
    {
        $cfg = $this->config['beem'];
        if ($cfg['api_key'] === '' || $cfg['secret_key'] === '') {
            return [false, 'BEEM_API_KEY/SECRET_KEY are not configured.'];
        }

        $payload = [
            'source_addr' => $cfg['sender_id'] ?: 'INFO',
            'encoding' => 0,
            'message' => $message,
            'recipients' => [
                ['recipient_id' => 1, 'dest_addr' => $phone],
            ],
        ];

        [$status, $body] = Http::postJson('https://apisms.beem.africa/v1/send', $payload, [
            'Authorization: Basic ' . base64_encode($cfg['api_key'] . ':' . $cfg['secret_key']),
        ]);

        return [$status === 200 || $status === 201, $body];
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function sendViaTextSms(string $phone, string $message): array
    {
        $cfg = $this->config['textsms'];
        if ($cfg['api_key'] === '' || $cfg['partner_id'] === '') {
            return [false, 'TEXTSMS_API_KEY/PARTNER_ID are not configured.'];
        }

        $payload = [
            'apikey' => $cfg['api_key'],
            'partnerID' => $cfg['partner_id'],
            'message' => $message,
            'shortcode' => $cfg['shortcode'],
            'mobile' => $phone,
        ];

        [$status, $body] = Http::postJson('https://sms.textsms.co.ke/api/services/sendsms/', $payload);

        $data = json_decode($body, true);
        $responseCode = $data['responses'][0]['response-code'] ?? null;
        $success = $status === 200 && ($responseCode === null || (int) $responseCode === 200);

        return [$success, $body];
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    /**
     * Accepts 07XXXXXXXX, 7XXXXXXXX, 2547XXXXXXXX, or +2547XXXXXXXX and
     * normalizes to 2547XXXXXXXX (no leading +) for consistency across
     * providers, which each expect the + added back differently.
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

    private function companyName(): string
    {
        try {
            $stmt = $this->db->prepare('SELECT setting_value FROM settings WHERE setting_key = "company_name" LIMIT 1');
            $stmt->execute();
            $value = $stmt->fetchColumn();
            return $value !== false && $value !== '' ? (string) $value : APP_NAME;
        } catch (Throwable $e) {
            return APP_NAME;
        }
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function logResult(?int $customerId, string $phone, string $message, string $type, string $status, string $providerResponse): array
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO sms_logs (customer_id, phone, message, type, provider, status, provider_response)
                 VALUES (:customer_id, :phone, :message, :type, :provider, :status, :provider_response)'
            );
            $stmt->execute([
                'customer_id' => $customerId,
                'phone' => $phone,
                'message' => $message,
                'type' => $type,
                'provider' => $this->provider,
                'status' => $status,
                'provider_response' => $providerResponse,
            ]);
        } catch (Throwable $e) {
            error_log('SMS::logResult failed to write sms_logs: ' . $e->getMessage());
        }

        return [
            'success' => $status === 'sent',
            'message' => $status === 'sent' ? 'SMS sent.' : 'SMS failed: ' . $providerResponse,
        ];
    }
}
