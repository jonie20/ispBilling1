<?php

declare(strict_types=1);

/**
 * Hotspot voucher/PIN management. Two distinct paths into the same
 * table:
 *  - generateBatch(): admin pre-prints a stack of codes for cash sale by
 *    an agent/shop counter — no customer or payment attached.
 *  - generateForPurchase(): one code issued automatically after a
 *    successful self-service M-Pesa payment on the public captive-portal
 *    purchase page (hotspot/portal.php) — linked to the buyer's customer
 *    record and the payment that paid for it.
 *
 * Either way, the actual authentication is handled by the MikroTik
 * router itself once the Hotspot user account exists there — this class
 * and its `hotspot_vouchers` table are the ISP's bookkeeping on top of
 * that, not a second authentication system.
 */
class Voucher
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @return array{success: bool, codes?: string[], router_errors?: string[], message?: string}
     */
    public function generateBatch(int $packageId, int $routerId, int $quantity, ?int $createdBy): array
    {
        if ($quantity < 1 || $quantity > 500) {
            return ['success' => false, 'message' => 'Quantity must be between 1 and 500.'];
        }

        $package = $this->packageFor($packageId);
        if (!$package) {
            return ['success' => false, 'message' => 'Package not found.'];
        }
        if (!in_array($package['type'], ['hotspot', 'both'], true)) {
            return ['success' => false, 'message' => 'This package is not a Hotspot (or Hotspot+PPPoE) package.'];
        }

        $router = new Router();
        $codes = [];
        $routerErrors = [];

        for ($i = 0; $i < $quantity; $i++) {
            $code = $this->generateCode();
            $profile = $package['mikrotik_profile'] ?: $this->slugify($package['name']);

            $stmt = $this->db->prepare(
                'INSERT INTO hotspot_vouchers (code, package_id, router_id, validity_days, status, created_by)
                 VALUES (:code, :package_id, :router_id, :validity_days, "unused", :created_by)'
            );
            $stmt->execute([
                'code' => $code,
                'package_id' => $packageId,
                'router_id' => $routerId,
                'validity_days' => $package['validity_days'],
                'created_by' => $createdBy,
            ]);

            $result = $router->createHotspotVoucherUser($routerId, $code, $profile, (int) $package['validity_days']);
            if (!$result['success']) {
                $routerErrors[] = "$code: {$result['message']}";
            }

            $codes[] = $code;
        }

        Logger::log($createdBy, 'vouchers_generated', 'hotspot', "Generated $quantity voucher(s) for package #$packageId on router #$routerId");

        return ['success' => true, 'codes' => $codes, 'router_errors' => $routerErrors];
    }

    /**
     * Issues exactly one voucher as part of the self-service purchase
     * flow (see Mpesa::finalizeTransaction()'s hotspot-portal hook),
     * linked to the customer and payment that paid for it.
     *
     * @return array{success: bool, code?: string, message?: string}
     */
    public function generateForPurchase(int $packageId, int $routerId, int $customerId, ?int $paymentId): array
    {
        $package = $this->packageFor($packageId);
        if (!$package) {
            return ['success' => false, 'message' => 'Package not found.'];
        }

        $code = $this->generateCode();
        $profile = $package['mikrotik_profile'] ?: $this->slugify($package['name']);

        $stmt = $this->db->prepare(
            'INSERT INTO hotspot_vouchers (code, package_id, router_id, customer_id, payment_id, validity_days, status)
             VALUES (:code, :package_id, :router_id, :customer_id, :payment_id, :validity_days, "unused")'
        );
        $stmt->execute([
            'code' => $code,
            'package_id' => $packageId,
            'router_id' => $routerId,
            'customer_id' => $customerId,
            'payment_id' => $paymentId,
            'validity_days' => $package['validity_days'],
        ]);

        $result = (new Router())->createHotspotVoucherUser($routerId, $code, $profile, (int) $package['validity_days']);
        if (!$result['success']) {
            error_log("Voucher::generateForPurchase — router user creation failed for $code: {$result['message']}");
            return ['success' => false, 'message' => 'Payment succeeded, but the router did not accept the voucher: ' . $result['message']];
        }

        return ['success' => true, 'code' => $code];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT v.*, p.name AS package_name, r.name AS router_name
             FROM hotspot_vouchers v
             INNER JOIN packages p ON p.id = v.package_id
             INNER JOIN routers r ON r.id = v.router_id
             WHERE v.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findLatestForCustomer(int $customerId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM hotspot_vouchers WHERE customer_id = :cid ORDER BY created_at DESC LIMIT 1'
        );
        $stmt->execute(['cid' => $customerId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array{rows: array, total: int}
     */
    public function search(int $packageId = 0, int $routerId = 0, string $status = '', int $page = 1, int $perPage = 25): array
    {
        $conditions = [];
        $params = [];

        if ($packageId > 0) {
            $conditions[] = 'v.package_id = :package_id';
            $params['package_id'] = $packageId;
        }
        if ($routerId > 0) {
            $conditions[] = 'v.router_id = :router_id';
            $params['router_id'] = $routerId;
        }
        if ($status !== '') {
            $conditions[] = 'v.status = :status';
            $params['status'] = $status;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $offset = max(0, ($page - 1) * $perPage);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM hotspot_vouchers v $where");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT v.*, p.name AS package_name, r.name AS router_name
                FROM hotspot_vouchers v
                INNER JOIN packages p ON p.id = v.package_id
                INNER JOIN routers r ON r.id = v.router_id
                $where
                ORDER BY v.created_at DESC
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

    /**
     * Reconciles local unused/used status against what the router
     * actually reports for a batch of vouchers on one router (bounded to
     * currently-unused ones, so this doesn't get slower forever as more
     * vouchers accumulate).
     *
     * @return array{success: bool, checked: int, updated: int, message?: string}
     */
    public function refreshStatusFromRouter(int $routerId, int $limit = 200): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, code FROM hotspot_vouchers WHERE router_id = :rid AND status = "unused" ORDER BY created_at DESC LIMIT :lim'
        );
        $stmt->bindValue('rid', $routerId, PDO::PARAM_INT);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $candidates = $stmt->fetchAll();

        if (empty($candidates)) {
            return ['success' => true, 'checked' => 0, 'updated' => 0];
        }

        $router = new Router();
        $updated = 0;

        foreach ($candidates as $voucher) {
            $result = $router->checkHotspotUserUsage($routerId, $voucher['code']);
            if ($result['success'] && !empty($result['ever_used'])) {
                $update = $this->db->prepare(
                    'UPDATE hotspot_vouchers SET status = "used", used_at = NOW() WHERE id = :id'
                );
                $update->execute(['id' => $voucher['id']]);
                $updated++;
            }
        }

        return ['success' => true, 'checked' => count($candidates), 'updated' => $updated];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function delete(int $id, ?int $deletedBy): array
    {
        $voucher = $this->find($id);
        if (!$voucher) {
            return ['success' => false, 'message' => 'Voucher not found.'];
        }

        (new Router())->deleteHotspotUser((int) $voucher['router_id'], $voucher['code']);

        $stmt = $this->db->prepare('DELETE FROM hotspot_vouchers WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Logger::log($deletedBy, 'voucher_deleted', 'hotspot', "Deleted voucher {$voucher['code']}");

        return ['success' => true, 'message' => 'Voucher deleted.'];
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    private function packageFor(int $packageId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, type, price, validity_days, mikrotik_profile FROM packages WHERE id = :id AND status = "active" LIMIT 1'
        );
        $stmt->execute(['id' => $packageId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function generateCode(): string
    {
        // Deliberately avoids visually-ambiguous characters (0/O, 1/I/l)
        // since these get read off a printed ticket or typed on a phone
        // keypad-style hotspot login box.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $stmt = $this->db->prepare('SELECT id FROM hotspot_vouchers WHERE code = :c LIMIT 1');
            $stmt->execute(['c' => $code]);
        } while ($stmt->fetch());

        return $code;
    }

    private function slugify(string $text): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $text) ?? $text, '-'));
        return $slug !== '' ? $slug : 'package';
    }
}
