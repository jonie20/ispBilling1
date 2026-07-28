<?php

declare(strict_types=1);

/**
 * Payment recording. This module treats Cash/Bank/Card/PayPal/Stripe as
 * "record what was received" — the cashier confirms funds landed (in
 * hand, in the bank, or in an external gateway dashboard) and logs it
 * here; there's no live checkout flow for card/PayPal/Stripe in this
 * module. M-Pesa gets a dedicated STK Push + callback flow in the M-Pesa
 * Daraja Integration module — the `mpesa`/`airtel_money` methods here are
 * for manually logging a till/paybill payment a customer already made.
 *
 * invoices.amount_paid / invoices.status update automatically via the
 * trg_invoice_status_after_payment trigger (database/isp.sql) whenever a
 * completed payment is inserted — this class does not touch those columns
 * on create(). void() is the exception: since the trigger only fires on
 * INSERT, reversing a payment has to unwind those columns by hand.
 */
class Payment
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @return array{success: bool, id?: int, errors?: array<string,string>}
     */
    public function create(array $data, ?int $receivedBy): array
    {
        $errors = $this->validate($data);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $customerId = (int) $data['customer_id'];
        $invoiceId = !empty($data['invoice_id']) ? (int) $data['invoice_id'] : null;
        $amount = (float) $data['amount'];

        if ($invoiceId !== null) {
            $stmt = $this->db->prepare('SELECT customer_id, status FROM invoices WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $invoiceId]);
            $invoice = $stmt->fetch();
            if (!$invoice) {
                return ['success' => false, 'errors' => ['invoice_id' => 'Invoice not found.']];
            }
            if ((int) $invoice['customer_id'] !== $customerId) {
                return ['success' => false, 'errors' => ['invoice_id' => 'This invoice does not belong to the selected customer.']];
            }
            if ($invoice['status'] === 'cancelled') {
                return ['success' => false, 'errors' => ['invoice_id' => 'This invoice has been cancelled.']];
            }
        }

        $receiptNumber = $this->generateReceiptNumber();

        $stmt = $this->db->prepare(
            'INSERT INTO payments
                (receipt_number, invoice_id, customer_id, amount, method, reference, status, received_by, notes)
             VALUES
                (:receipt_number, :invoice_id, :customer_id, :amount, :method, :reference, :status, :received_by, :notes)'
        );
        $stmt->execute([
            'receipt_number' => $receiptNumber,
            'invoice_id' => $invoiceId,
            'customer_id' => $customerId,
            'amount' => $amount,
            'method' => $data['method'],
            'reference' => $data['reference'] ?: null,
            'status' => 'completed',
            'received_by' => $receivedBy,
            'notes' => $data['notes'] ?: null,
        ]);

        $id = (int) $this->db->lastInsertId();

        Logger::log($receivedBy, 'payment_recorded', 'billing', "Recorded payment $receiptNumber for customer #$customerId");

        // If this payment fully settles the invoice and the customer was
        // suspended/expired (presumably for non-payment), bring them back
        // to active. This only updates the status field here — actually
        // re-enabling the PPPoE/Hotspot session on the router happens once
        // the MikroTik Router Integration module is connected.
        if ($invoiceId !== null) {
            $this->maybeReconnectCustomer($invoiceId, $customerId, $receivedBy);
        }

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array{success: bool, message?: string}
     */
    public function void(int $id, ?int $voidedBy): array
    {
        $payment = $this->find($id);
        if (!$payment) {
            return ['success' => false, 'message' => 'Payment not found.'];
        }
        if ($payment['status'] !== 'completed') {
            return ['success' => false, 'message' => 'Only a completed payment can be voided.'];
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('UPDATE payments SET status = "reversed" WHERE id = :id');
            $stmt->execute(['id' => $id]);

            if ($payment['invoice_id'] !== null) {
                $stmt = $this->db->prepare(
                    'UPDATE invoices SET amount_paid = GREATEST(0, amount_paid - :amount) WHERE id = :id'
                );
                $stmt->execute(['amount' => $payment['amount'], 'id' => $payment['invoice_id']]);

                $stmt = $this->db->prepare('SELECT total, amount_paid FROM invoices WHERE id = :id');
                $stmt->execute(['id' => $payment['invoice_id']]);
                $inv = $stmt->fetch();

                $newStatus = 'unpaid';
                if ($inv) {
                    if ((float) $inv['amount_paid'] >= (float) $inv['total'] && (float) $inv['total'] > 0) {
                        $newStatus = 'paid';
                    } elseif ((float) $inv['amount_paid'] > 0) {
                        $newStatus = 'partial';
                    }
                }
                $stmt = $this->db->prepare('UPDATE invoices SET status = :status WHERE id = :id');
                $stmt->execute(['status' => $newStatus, 'id' => $payment['invoice_id']]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            error_log('Payment::void failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Could not void this payment. Please try again.'];
        }

        Logger::log($voidedBy, 'payment_voided', 'billing', "Voided payment {$payment['receipt_number']}");

        return ['success' => true];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, c.full_name, c.account_number, c.phone, c.email, c.address,
                    i.invoice_number
             FROM payments p
             INNER JOIN customers c ON c.id = p.customer_id
             LEFT JOIN invoices i ON i.id = p.invoice_id
             WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array{rows: array, total: int}
     */
    public function search(
        string $keyword = '',
        string $method = '',
        string $status = '',
        string $from = '',
        string $to = '',
        int $page = 1,
        int $perPage = 20
    ): array {
        $conditions = [];
        $params = [];

        if ($keyword !== '') {
            $conditions[] = '(p.receipt_number LIKE :kw1 OR c.full_name LIKE :kw2 OR c.account_number LIKE :kw3)';
            $like = '%' . $keyword . '%';
            $params['kw1'] = $like;
            $params['kw2'] = $like;
            $params['kw3'] = $like;
        }
        if ($method !== '') {
            $conditions[] = 'p.method = :method';
            $params['method'] = $method;
        }
        if ($status !== '') {
            $conditions[] = 'p.status = :status';
            $params['status'] = $status;
        }
        if ($from !== '') {
            $conditions[] = 'DATE(p.created_at) >= :from_date';
            $params['from_date'] = $from;
        }
        if ($to !== '') {
            $conditions[] = 'DATE(p.created_at) <= :to_date';
            $params['to_date'] = $to;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $offset = max(0, ($page - 1) * $perPage);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM payments p INNER JOIN customers c ON c.id = p.customer_id $where"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT p.id, p.receipt_number, p.amount, p.method, p.status, p.created_at,
                       c.full_name, c.account_number, i.invoice_number
                FROM payments p
                INNER JOIN customers c ON c.id = p.customer_id
                LEFT JOIN invoices i ON i.id = p.invoice_id
                $where
                ORDER BY p.created_at DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total];
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    private function maybeReconnectCustomer(int $invoiceId, int $customerId, ?int $actorId): void
    {
        try {
            $stmt = $this->db->prepare('SELECT status FROM invoices WHERE id = :id');
            $stmt->execute(['id' => $invoiceId]);
            $invoiceStatus = $stmt->fetchColumn();

            if ($invoiceStatus !== 'paid') {
                return;
            }

            $stmt = $this->db->prepare('SELECT status FROM customers WHERE id = :id');
            $stmt->execute(['id' => $customerId]);
            $customerStatus = $stmt->fetchColumn();

            if (in_array($customerStatus, ['suspended', 'expired'], true)) {
                (new Customer())->updateStatus($customerId, 'active', $actorId);
            }
        } catch (Throwable $e) {
            error_log('Payment::maybeReconnectCustomer failed: ' . $e->getMessage());
        }
    }

    private function generateReceiptNumber(): string
    {
        $prefix = $this->settingValue('receipt_prefix', 'RCT-');
        do {
            $candidate = $prefix . date('ymd') . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $stmt = $this->db->prepare('SELECT id FROM payments WHERE receipt_number = :n LIMIT 1');
            $stmt->execute(['n' => $candidate]);
        } while ($stmt->fetch());

        return $candidate;
    }

    private function settingValue(string $key, string $default): string
    {
        try {
            $stmt = $this->db->prepare('SELECT setting_value FROM settings WHERE setting_key = :k LIMIT 1');
            $stmt->execute(['k' => $key]);
            $value = $stmt->fetchColumn();
            return $value !== false && $value !== '' ? (string) $value : $default;
        } catch (Throwable $e) {
            return $default;
        }
    }

    /**
     * @return array<string,string>
     */
    private function validate(array $data): array
    {
        $errors = [];

        if (empty($data['customer_id'])) {
            $errors['customer_id'] = 'Select a customer.';
        }
        if (!isset($data['amount']) || (float) $data['amount'] <= 0) {
            $errors['amount'] = 'Enter an amount greater than 0.';
        }
        $validMethods = ['cash', 'bank', 'card', 'paypal', 'stripe', 'mpesa', 'airtel_money', 'manual'];
        if (empty($data['method']) || !in_array($data['method'], $validMethods, true)) {
            $errors['method'] = 'Select a valid payment method.';
        }

        return $errors;
    }
}
