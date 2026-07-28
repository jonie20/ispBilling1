<?php

declare(strict_types=1);

/**
 * Customer registration, profile management, and status transitions.
 * PPPoE/Hotspot provisioning on the actual router happens in the
 * MikroTik Router Integration module — this class only persists the
 * customer record and the credentials the router module will need.
 */
class Customer
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -------------------------------------------------------------
    // Create / update
    // -------------------------------------------------------------

    /**
     * @return array{success: bool, id?: int, errors?: array<string,string>}
     */
    public function create(array $data, ?int $createdBy): array
    {
        $errors = $this->validate($data, null);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $accountNumber = $this->generateAccountNumber();

        $stmt = $this->db->prepare(
            'INSERT INTO customers
                (account_number, full_name, national_id, email, phone, alt_phone, address,
                 gps_lat, gps_lng, photo, package_id, router_id, connection_type,
                 pppoe_username, pppoe_password_encrypted, mac_address,
                 installation_date, expiry_date, status, notes, created_by)
             VALUES
                (:account_number, :full_name, :national_id, :email, :phone, :alt_phone, :address,
                 :gps_lat, :gps_lng, :photo, :package_id, :router_id, :connection_type,
                 :pppoe_username, :pppoe_password_encrypted, :mac_address,
                 :installation_date, :expiry_date, :status, :notes, :created_by)'
        );

        $stmt->execute([
            'account_number' => $accountNumber,
            'full_name' => $data['full_name'],
            'national_id' => $data['national_id'] ?: null,
            'email' => $data['email'] ?: null,
            'phone' => $data['phone'],
            'alt_phone' => $data['alt_phone'] ?: null,
            'address' => $data['address'] ?: null,
            'gps_lat' => $data['gps_lat'] !== '' ? $data['gps_lat'] : null,
            'gps_lng' => $data['gps_lng'] !== '' ? $data['gps_lng'] : null,
            'photo' => $data['photo'] ?? null,
            'package_id' => $data['package_id'] ?: null,
            'router_id' => $data['router_id'] ?: null,
            'connection_type' => $data['connection_type'],
            'pppoe_username' => $data['pppoe_username'] ?: null,
            'pppoe_password_encrypted' => !empty($data['pppoe_password'])
                ? Crypto::encrypt($data['pppoe_password']) : null,
            'mac_address' => $data['mac_address'] ?: null,
            'installation_date' => $data['installation_date'] ?: null,
            'expiry_date' => $data['expiry_date'] ?: null,
            'status' => $data['status'] ?? 'pending',
            'notes' => $data['notes'] ?: null,
            'created_by' => $createdBy,
        ]);

        $id = (int) $this->db->lastInsertId();

        Logger::log($createdBy, 'customer_created', 'customers', "Registered customer #$accountNumber");

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array{success: bool, errors?: array<string,string>}
     */
    public function update(int $id, array $data, ?int $updatedBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'errors' => ['general' => 'Customer not found.']];
        }

        $errors = $this->validate($data, $id);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $photo = $data['photo'] ?? $existing['photo'];

        $pppoePasswordEncrypted = $existing['pppoe_password_encrypted'];
        if (!empty($data['pppoe_password'])) {
            $pppoePasswordEncrypted = Crypto::encrypt($data['pppoe_password']);
        }

        $stmt = $this->db->prepare(
            'UPDATE customers SET
                full_name = :full_name, national_id = :national_id, email = :email,
                phone = :phone, alt_phone = :alt_phone, address = :address,
                gps_lat = :gps_lat, gps_lng = :gps_lng, photo = :photo,
                package_id = :package_id, router_id = :router_id, connection_type = :connection_type,
                pppoe_username = :pppoe_username, pppoe_password_encrypted = :pppoe_password_encrypted,
                mac_address = :mac_address, installation_date = :installation_date,
                expiry_date = :expiry_date, notes = :notes
             WHERE id = :id'
        );

        $stmt->execute([
            'full_name' => $data['full_name'],
            'national_id' => $data['national_id'] ?: null,
            'email' => $data['email'] ?: null,
            'phone' => $data['phone'],
            'alt_phone' => $data['alt_phone'] ?: null,
            'address' => $data['address'] ?: null,
            'gps_lat' => $data['gps_lat'] !== '' ? $data['gps_lat'] : null,
            'gps_lng' => $data['gps_lng'] !== '' ? $data['gps_lng'] : null,
            'photo' => $photo,
            'package_id' => $data['package_id'] ?: null,
            'router_id' => $data['router_id'] ?: null,
            'connection_type' => $data['connection_type'],
            'pppoe_username' => $data['pppoe_username'] ?: null,
            'pppoe_password_encrypted' => $pppoePasswordEncrypted,
            'mac_address' => $data['mac_address'] ?: null,
            'installation_date' => $data['installation_date'] ?: null,
            'expiry_date' => $data['expiry_date'] ?: null,
            'notes' => $data['notes'] ?: null,
            'id' => $id,
        ]);

        if (isset($data['photo']) && $existing['photo'] && $existing['photo'] !== $data['photo']) {
            FileUpload::delete($existing['photo']);
        }

        Logger::log($updatedBy, 'customer_updated', 'customers', "Updated customer #{$existing['account_number']}");

        return ['success' => true];
    }

    public function updateStatus(int $id, string $status, ?int $updatedBy): bool
    {
        if (!in_array($status, ['active', 'suspended', 'pending', 'expired'], true)) {
            return false;
        }

        $stmt = $this->db->prepare('UPDATE customers SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);

        Logger::log($updatedBy, 'customer_status_changed', 'customers', "Customer #$id set to $status");

        return true;
    }

    public function delete(int $id, ?int $deletedBy): bool
    {
        $existing = $this->find($id);
        if (!$existing) {
            return false;
        }

        $stmt = $this->db->prepare('DELETE FROM customers WHERE id = :id');
        $stmt->execute(['id' => $id]);

        FileUpload::delete($existing['photo']);

        Logger::log($deletedBy, 'customer_deleted', 'customers', "Deleted customer #{$existing['account_number']}");

        return true;
    }

    // -------------------------------------------------------------
    // Read
    // -------------------------------------------------------------

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, p.name AS package_name, p.price AS package_price, p.mikrotik_profile, r.name AS router_name
             FROM customers c
             LEFT JOIN packages p ON p.id = c.package_id
             LEFT JOIN routers r ON r.id = c.router_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Used by the self-service Hotspot purchase portal to reuse a
     * returning walk-up buyer's record instead of creating a fresh one
     * on every purchase.
     */
    public function findByPhone(string $phone): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM customers WHERE phone = :phone ORDER BY created_at DESC LIMIT 1');
        $stmt->execute(['phone' => $phone]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array{rows: array, total: int}
     */
    public function search(string $keyword = '', string $status = '', int $page = 1, int $perPage = 20): array
    {
        $conditions = [];
        $params = [];

        if ($keyword !== '') {
            $conditions[] = '(c.full_name LIKE :kw1 OR c.account_number LIKE :kw2 OR c.phone LIKE :kw3 OR c.email LIKE :kw4)';
            $like = '%' . $keyword . '%';
            $params['kw1'] = $like;
            $params['kw2'] = $like;
            $params['kw3'] = $like;
            $params['kw4'] = $like;
        }
        if ($status !== '') {
            $conditions[] = 'c.status = :status';
            $params['status'] = $status;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $offset = max(0, ($page - 1) * $perPage);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM customers c $where");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT c.id, c.account_number, c.full_name, c.phone, c.email, c.status,
                        c.connection_type, c.expiry_date, c.created_at,
                        p.name AS package_name
                 FROM customers c
                 LEFT JOIN packages p ON p.id = c.package_id
                 $where
                 ORDER BY c.created_at DESC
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

    public function decryptPppoePassword(array $customer): ?string
    {
        if (empty($customer['pppoe_password_encrypted'])) {
            return null;
        }
        try {
            return Crypto::decrypt($customer['pppoe_password_encrypted']);
        } catch (Throwable $e) {
            error_log('Customer::decryptPppoePassword failed: ' . $e->getMessage());
            return null;
        }
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    private function generateAccountNumber(): string
    {
        do {
            $candidate = 'CUST' . date('y') . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $stmt = $this->db->prepare('SELECT id FROM customers WHERE account_number = :a LIMIT 1');
            $stmt->execute(['a' => $candidate]);
        } while ($stmt->fetch());

        return $candidate;
    }

    /**
     * @return array<string,string> field => error message
     */
    private function validate(array $data, ?int $ignoreId): array
    {
        $errors = [];

        if (empty(trim($data['full_name'] ?? ''))) {
            $errors['full_name'] = 'Full name is required.';
        }

        $phone = trim($data['phone'] ?? '');
        if ($phone === '') {
            $errors['phone'] = 'Phone number is required.';
        } elseif (!preg_match('/^\+?\d{9,15}$/', preg_replace('/\s+/', '', $phone))) {
            $errors['phone'] = 'Enter a valid phone number.';
        }

        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (empty($data['connection_type']) || !in_array($data['connection_type'], ['pppoe', 'hotspot'], true)) {
            $errors['connection_type'] = 'Select a valid connection type.';
        }

        if (!empty($data['pppoe_username'])) {
            $sql = 'SELECT id FROM customers WHERE pppoe_username = :u';
            $params = ['u' => $data['pppoe_username']];
            if ($ignoreId !== null) {
                $sql .= ' AND id != :id';
                $params['id'] = $ignoreId;
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            if ($stmt->fetch()) {
                $errors['pppoe_username'] = 'This PPPoE username is already in use.';
            }
        }

        return $errors;
    }
}
