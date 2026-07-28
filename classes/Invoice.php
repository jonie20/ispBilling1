<?php

declare(strict_types=1);

/**
 * Invoice generation and lifecycle. Invoices are treated as financial
 * records once created — there's no hard delete, only cancel(), and
 * update() is only allowed while an invoice has zero payments recorded
 * against it. Payment status transitions (unpaid -> partial -> paid) are
 * handled automatically by the trg_invoice_status_after_payment trigger
 * in database/isp.sql whenever a completed payment is inserted — this
 * class does not set `status` directly except for issuing/cancelling.
 */
class Invoice
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -------------------------------------------------------------
    // Create
    // -------------------------------------------------------------

    /**
     * Manual invoice, created by staff from billing/add_invoice.php.
     * @return array{success: bool, id?: int, errors?: array<string,string>}
     */
    public function createManual(array $data, ?int $createdBy): array
    {
        $errors = $this->validate($data);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $subtotal = (float) $data['subtotal'];
        $vatPercent = (float) ($data['vat_percent'] ?? 0);
        $vatAmount = round($subtotal * $vatPercent / 100, 2);
        $lateFee = (float) ($data['late_fee'] ?? 0);
        $total = round($subtotal + $vatAmount + $lateFee, 2);

        $id = $this->insert([
            'invoice_number' => $this->generateInvoiceNumber(),
            'customer_id' => (int) $data['customer_id'],
            'package_id' => $data['package_id'] ?: null,
            'subtotal' => $subtotal,
            'vat_amount' => $vatAmount,
            'late_fee' => $lateFee,
            'total' => $total,
            'type' => 'manual',
            'status' => 'unpaid',
            'issue_date' => $data['issue_date'] ?: date('Y-m-d'),
            'due_date' => $data['due_date'],
            'notes' => $data['notes'] ?: null,
            'created_by' => $createdBy,
        ]);

        Logger::log($createdBy, 'invoice_created', 'billing', "Created manual invoice for customer #{$data['customer_id']}");

        return ['success' => true, 'id' => $id];
    }

    /**
     * Recurring invoice for one customer, based on their assigned package.
     * Used by the "Generate Monthly Invoices" action here, and later by
     * the Scheduler/Cron module for fully automatic billing.
     */
    public function createRecurringForCustomer(array $customer, ?int $createdBy): ?int
    {
        if (empty($customer['package_id']) || empty($customer['package_price'])) {
            return null;
        }

        // Skip if this customer already has an open (unpaid/partial) invoice.
        $stmt = $this->db->prepare(
            "SELECT id FROM invoices WHERE customer_id = :cid AND status IN ('unpaid','partial') LIMIT 1"
        );
        $stmt->execute(['cid' => $customer['id']]);
        if ($stmt->fetch()) {
            return null;
        }

        $subtotal = (float) $customer['package_price'];
        $vatPercent = (float) ($customer['vat_percent'] ?? 16);
        $vatAmount = round($subtotal * $vatPercent / 100, 2);
        $total = round($subtotal + $vatAmount, 2);
        $validityDays = (int) ($customer['validity_days'] ?? 30);

        $id = $this->insert([
            'invoice_number' => $this->generateInvoiceNumber(),
            'customer_id' => (int) $customer['id'],
            'package_id' => (int) $customer['package_id'],
            'subtotal' => $subtotal,
            'vat_amount' => $vatAmount,
            'late_fee' => 0,
            'total' => $total,
            'type' => 'recurring',
            'status' => 'unpaid',
            'issue_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime("+$validityDays days")),
            'notes' => null,
            'created_by' => $createdBy,
        ]);

        return $id;
    }

    /**
     * Generates recurring invoices for every active customer that doesn't
     * already have an open invoice. Returns how many were created.
     */
    public function generateRecurringForAllActive(?int $createdBy): int
    {
        $stmt = $this->db->query(
            "SELECT c.id, c.package_id, p.price AS package_price, p.vat_percent, p.validity_days
             FROM customers c
             INNER JOIN packages p ON p.id = c.package_id
             WHERE c.status = 'active' AND c.package_id IS NOT NULL"
        );

        $created = 0;
        foreach ($stmt->fetchAll() as $customer) {
            if ($this->createRecurringForCustomer($customer, $createdBy) !== null) {
                $created++;
            }
        }

        Logger::log($createdBy, 'invoices_bulk_generated', 'billing', "Generated $created recurring invoice(s)");

        return $created;
    }

    // -------------------------------------------------------------
    // Update / cancel
    // -------------------------------------------------------------

    /**
     * @return array{success: bool, errors?: array<string,string>}
     */
    public function update(int $id, array $data, ?int $updatedBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'errors' => ['general' => 'Invoice not found.']];
        }
        if ((float) $existing['amount_paid'] > 0) {
            return ['success' => false, 'errors' => ['general' => 'This invoice already has payments recorded and can no longer be edited. Cancel it and create a new one instead.']];
        }

        $errors = $this->validate($data);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $subtotal = (float) $data['subtotal'];
        $vatPercent = (float) ($data['vat_percent'] ?? 0);
        $vatAmount = round($subtotal * $vatPercent / 100, 2);
        $lateFee = (float) ($data['late_fee'] ?? 0);
        $total = round($subtotal + $vatAmount + $lateFee, 2);

        $stmt = $this->db->prepare(
            'UPDATE invoices SET customer_id = :customer_id, package_id = :package_id,
                subtotal = :subtotal, vat_amount = :vat_amount, late_fee = :late_fee,
                total = :total, due_date = :due_date, notes = :notes
             WHERE id = :id'
        );
        $stmt->execute([
            'customer_id' => (int) $data['customer_id'],
            'package_id' => $data['package_id'] ?: null,
            'subtotal' => $subtotal,
            'vat_amount' => $vatAmount,
            'late_fee' => $lateFee,
            'total' => $total,
            'due_date' => $data['due_date'],
            'notes' => $data['notes'] ?: null,
            'id' => $id,
        ]);

        Logger::log($updatedBy, 'invoice_updated', 'billing', "Updated invoice {$existing['invoice_number']}");

        return ['success' => true];
    }

    /**
     * @return array{success: bool, message?: string}
     */
    public function cancel(int $id, ?int $cancelledBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Invoice not found.'];
        }
        if ($existing['status'] === 'paid') {
            return ['success' => false, 'message' => 'A fully paid invoice cannot be cancelled.'];
        }

        $stmt = $this->db->prepare('UPDATE invoices SET status = "cancelled" WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Logger::log($cancelledBy, 'invoice_cancelled', 'billing', "Cancelled invoice {$existing['invoice_number']}");

        return ['success' => true];
    }

    /** Flips unpaid invoices past their due date to "overdue". Run by the scheduler (Module 9); safe to call anytime. */
    public function markOverdue(): int
    {
        $stmt = $this->db->prepare(
            "UPDATE invoices SET status = 'overdue'
             WHERE status IN ('unpaid','partial') AND due_date < CURDATE()"
        );
        $stmt->execute();
        return $stmt->rowCount();
    }

    // -------------------------------------------------------------
    // Read
    // -------------------------------------------------------------

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT i.*, c.full_name, c.account_number, c.phone, c.email, c.address,
                    p.name AS package_name
             FROM invoices i
             INNER JOIN customers c ON c.id = i.customer_id
             LEFT JOIN packages p ON p.id = i.package_id
             WHERE i.id = :id LIMIT 1'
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
        string $status = '',
        string $from = '',
        string $to = '',
        int $page = 1,
        int $perPage = 20
    ): array {
        $conditions = [];
        $params = [];

        if ($keyword !== '') {
            $conditions[] = '(i.invoice_number LIKE :kw1 OR c.full_name LIKE :kw2 OR c.account_number LIKE :kw3)';
            $like = '%' . $keyword . '%';
            $params['kw1'] = $like;
            $params['kw2'] = $like;
            $params['kw3'] = $like;
        }
        if ($status !== '') {
            $conditions[] = 'i.status = :status';
            $params['status'] = $status;
        }
        if ($from !== '') {
            $conditions[] = 'i.issue_date >= :from_date';
            $params['from_date'] = $from;
        }
        if ($to !== '') {
            $conditions[] = 'i.issue_date <= :to_date';
            $params['to_date'] = $to;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $offset = max(0, ($page - 1) * $perPage);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM invoices i INNER JOIN customers c ON c.id = i.customer_id $where"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT i.id, i.invoice_number, i.total, i.amount_paid, i.status, i.type,
                       i.issue_date, i.due_date, c.full_name, c.account_number
                FROM invoices i
                INNER JOIN customers c ON c.id = i.customer_id
                $where
                ORDER BY i.created_at DESC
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

    private function insert(array $fields): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO invoices
                (invoice_number, customer_id, package_id, subtotal, vat_amount, late_fee,
                 total, type, status, issue_date, due_date, notes, created_by)
             VALUES
                (:invoice_number, :customer_id, :package_id, :subtotal, :vat_amount, :late_fee,
                 :total, :type, :status, :issue_date, :due_date, :notes, :created_by)'
        );
        $stmt->execute($fields);
        return (int) $this->db->lastInsertId();
    }

    private function generateInvoiceNumber(): string
    {
        $prefix = $this->settingValue('invoice_prefix', 'INV-');
        do {
            $candidate = $prefix . date('ymd') . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $stmt = $this->db->prepare('SELECT id FROM invoices WHERE invoice_number = :n LIMIT 1');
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
        if (!isset($data['subtotal']) || (float) $data['subtotal'] <= 0) {
            $errors['subtotal'] = 'Enter an amount greater than 0.';
        }
        if (empty($data['due_date'])) {
            $errors['due_date'] = 'Due date is required.';
        }

        return $errors;
    }
}
