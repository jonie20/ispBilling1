<?php

declare(strict_types=1);

/**
 * Internet package / plan management. `mikrotik_profile` maps a package to
 * a RouterOS PPPoE/Hotspot profile name — actually creating that profile
 * on the router happens in the MikroTik Router Integration module; here
 * it's just stored so that module has something to read.
 */
class Package
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @return array{success: bool, id?: int, errors?: array<string,string>}
     */
    public function create(array $data, ?int $createdBy): array
    {
        $errors = $this->validate($data, null);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO packages
                (name, type, download_speed, upload_speed, burst_download, burst_upload,
                 data_limit_gb, fup_speed_mbps, validity_days, price, vat_percent,
                 mikrotik_profile, description, status)
             VALUES
                (:name, :type, :download_speed, :upload_speed, :burst_download, :burst_upload,
                 :data_limit_gb, :fup_speed_mbps, :validity_days, :price, :vat_percent,
                 :mikrotik_profile, :description, :status)'
        );
        $stmt->execute($this->bindParams($data));

        $id = (int) $this->db->lastInsertId();
        Logger::log($createdBy, 'package_created', 'packages', "Created package \"{$data['name']}\"");

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array{success: bool, errors?: array<string,string>}
     */
    public function update(int $id, array $data, ?int $updatedBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'errors' => ['general' => 'Package not found.']];
        }

        $errors = $this->validate($data, $id);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $stmt = $this->db->prepare(
            'UPDATE packages SET
                name = :name, type = :type, download_speed = :download_speed,
                upload_speed = :upload_speed, burst_download = :burst_download,
                burst_upload = :burst_upload, data_limit_gb = :data_limit_gb,
                fup_speed_mbps = :fup_speed_mbps, validity_days = :validity_days,
                price = :price, vat_percent = :vat_percent, mikrotik_profile = :mikrotik_profile,
                description = :description, status = :status
             WHERE id = :id'
        );
        $params = $this->bindParams($data);
        $params['id'] = $id;
        $stmt->execute($params);

        Logger::log($updatedBy, 'package_updated', 'packages', "Updated package \"{$data['name']}\"");

        return ['success' => true];
    }

    public function toggleStatus(int $id, ?int $updatedBy): bool
    {
        $existing = $this->find($id);
        if (!$existing) {
            return false;
        }

        $newStatus = $existing['status'] === 'active' ? 'inactive' : 'active';
        $stmt = $this->db->prepare('UPDATE packages SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $newStatus, 'id' => $id]);

        Logger::log($updatedBy, 'package_status_changed', 'packages', "Package #$id set to $newStatus");

        return true;
    }

    /**
     * @return array{success: bool, message?: string}
     */
    public function delete(int $id, ?int $deletedBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Package not found.'];
        }

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM customers WHERE package_id = :id');
        $stmt->execute(['id' => $id]);
        $customerCount = (int) $stmt->fetchColumn();

        if ($customerCount > 0) {
            return [
                'success' => false,
                'message' => "This package has $customerCount customer(s) assigned to it. "
                    . 'Deactivate it instead of deleting, or reassign those customers first.',
            ];
        }

        $stmt = $this->db->prepare('DELETE FROM packages WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Logger::log($deletedBy, 'package_deleted', 'packages', "Deleted package \"{$existing['name']}\"");

        return ['success' => true];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM packages WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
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
            $conditions[] = '(name LIKE :kw1 OR description LIKE :kw2)';
            $like = '%' . $keyword . '%';
            $params['kw1'] = $like;
            $params['kw2'] = $like;
        }
        if ($status !== '') {
            $conditions[] = 'status = :status';
            $params['status'] = $status;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $offset = max(0, ($page - 1) * $perPage);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM packages $where");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT p.*,
                       (SELECT COUNT(*) FROM customers c WHERE c.package_id = p.id) AS customer_count
                FROM packages p
                $where
                ORDER BY p.name ASC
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

    public function allActive(): array
    {
        return $this->db->query('SELECT id, name, price FROM packages WHERE status = "active" ORDER BY name')->fetchAll();
    }

    /**
     * Fields needed to sync each package as a rate-limited profile on a
     * router (Router::syncPackageProfiles()) — type decides whether it
     * becomes a PPP profile, a Hotspot user profile, or both.
     */
    public function allActiveForRouterSync(): array
    {
        return $this->db->query(
            'SELECT id, name, type, download_speed, upload_speed, mikrotik_profile
             FROM packages WHERE status = "active" ORDER BY name'
        )->fetchAll();
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    private function bindParams(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'type' => $data['type'],
            'download_speed' => (int) $data['download_speed'],
            'upload_speed' => (int) $data['upload_speed'],
            'burst_download' => $data['burst_download'] !== '' ? (int) $data['burst_download'] : null,
            'burst_upload' => $data['burst_upload'] !== '' ? (int) $data['burst_upload'] : null,
            'data_limit_gb' => $data['data_limit_gb'] !== '' ? (int) $data['data_limit_gb'] : null,
            'fup_speed_mbps' => $data['fup_speed_mbps'] !== '' ? (int) $data['fup_speed_mbps'] : null,
            'validity_days' => (int) ($data['validity_days'] ?: 30),
            'price' => (float) $data['price'],
            'vat_percent' => (float) ($data['vat_percent'] ?: 16),
            'mikrotik_profile' => $data['mikrotik_profile'] ?: null,
            'description' => $data['description'] ?: null,
            'status' => $data['status'] ?? 'active',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function validate(array $data, ?int $ignoreId): array
    {
        $errors = [];

        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Package name is required.';
        } else {
            $sql = 'SELECT id FROM packages WHERE name = :name';
            $params = ['name' => trim($data['name'])];
            if ($ignoreId !== null) {
                $sql .= ' AND id != :id';
                $params['id'] = $ignoreId;
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            if ($stmt->fetch()) {
                $errors['name'] = 'A package with this name already exists.';
            }
        }

        if (empty($data['type']) || !in_array($data['type'], ['pppoe', 'hotspot', 'both'], true)) {
            $errors['type'] = 'Select a valid package type.';
        }

        if (!isset($data['download_speed']) || (int) $data['download_speed'] <= 0) {
            $errors['download_speed'] = 'Download speed must be greater than 0.';
        }
        if (!isset($data['upload_speed']) || (int) $data['upload_speed'] <= 0) {
            $errors['upload_speed'] = 'Upload speed must be greater than 0.';
        }
        if (!isset($data['price']) || (float) $data['price'] < 0) {
            $errors['price'] = 'Enter a valid price.';
        }
        if (isset($data['validity_days']) && (int) $data['validity_days'] <= 0) {
            $errors['validity_days'] = 'Validity must be at least 1 day.';
        }

        return $errors;
    }
}
