<?php

declare(strict_types=1);

/**
 * Router record CRUD (routers table) plus the ISP-facing operations that
 * actually talk to MikroTik hardware: connection testing, PPPoE/Hotspot
 * account management, active session control, reboot, backup trigger,
 * logs, and a bandwidth snapshot.
 *
 * Every live operation is wrapped so a router being offline or slow never
 * throws past this class uncaught — callers get a
 * ['success' => bool, 'message' => string, ...] shape and router_logs
 * gets an audit row either way. Customer/package CRUD must never fail
 * just because a router is unreachable; see Customer/edit_customer.php's
 * use of Router::syncCustomerAccount() for how that's kept non-blocking.
 */
class Router
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -------------------------------------------------------------
    // Router record CRUD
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

        $stmt = $this->db->prepare(
            'INSERT INTO routers
                (name, ip_address, api_port, username, password_encrypted, use_ssl, location, description, status)
             VALUES
                (:name, :ip_address, :api_port, :username, :password_encrypted, :use_ssl, :location, :description, "unknown")'
        );
        $stmt->execute([
            'name' => trim($data['name']),
            'ip_address' => trim($data['ip_address']),
            'api_port' => (int) ($data['api_port'] ?: ($data['use_ssl'] ? 8729 : 8728)),
            'username' => trim($data['username']),
            'password_encrypted' => Crypto::encrypt($data['password']),
            'use_ssl' => !empty($data['use_ssl']) ? 1 : 0,
            'location' => $data['location'] ?: null,
            'description' => $data['description'] ?: null,
        ]);

        $id = (int) $this->db->lastInsertId();
        Logger::log($createdBy, 'router_created', 'routers', "Added router \"{$data['name']}\"");

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array{success: bool, errors?: array<string,string>}
     */
    public function update(int $id, array $data, ?int $updatedBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'errors' => ['general' => 'Router not found.']];
        }

        $errors = $this->validate($data, $id);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $passwordEncrypted = $existing['password_encrypted'];
        if (!empty($data['password'])) {
            $passwordEncrypted = Crypto::encrypt($data['password']);
        }

        $stmt = $this->db->prepare(
            'UPDATE routers SET name = :name, ip_address = :ip_address, api_port = :api_port,
                username = :username, password_encrypted = :password_encrypted, use_ssl = :use_ssl,
                location = :location, description = :description
             WHERE id = :id'
        );
        $stmt->execute([
            'name' => trim($data['name']),
            'ip_address' => trim($data['ip_address']),
            'api_port' => (int) ($data['api_port'] ?: ($data['use_ssl'] ? 8729 : 8728)),
            'username' => trim($data['username']),
            'password_encrypted' => $passwordEncrypted,
            'use_ssl' => !empty($data['use_ssl']) ? 1 : 0,
            'location' => $data['location'] ?: null,
            'description' => $data['description'] ?: null,
            'id' => $id,
        ]);

        Logger::log($updatedBy, 'router_updated', 'routers', "Updated router \"{$data['name']}\"");

        return ['success' => true];
    }

    /**
     * @return array{success: bool, message?: string}
     */
    public function delete(int $id, ?int $deletedBy): array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM customers WHERE router_id = :id');
        $stmt->execute(['id' => $id]);
        $customerCount = (int) $stmt->fetchColumn();

        if ($customerCount > 0) {
            return [
                'success' => false,
                'message' => "This router has $customerCount customer(s) assigned to it. Reassign them before deleting.",
            ];
        }

        $stmt = $this->db->prepare('DELETE FROM routers WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Logger::log($deletedBy, 'router_deleted', 'routers', "Deleted router \"{$existing['name']}\"");

        return ['success' => true];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM routers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT r.*, (SELECT COUNT(*) FROM customers c WHERE c.router_id = r.id) AS customer_count
             FROM routers r ORDER BY r.name'
        )->fetchAll();
    }

    public function recentLogs(int $routerId, int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM router_logs WHERE router_id = :id ORDER BY created_at DESC LIMIT ' . (int) $limit
        );
        $stmt->execute(['id' => $routerId]);
        return $stmt->fetchAll();
    }

    // -------------------------------------------------------------
    // Live operations
    // -------------------------------------------------------------

    /**
     * @return array{success: bool, message: string, identity?: string, uptime?: string, version?: string, latency_ms?: int}
     */
    public function testConnection(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        $start = microtime(true);

        try {
            $api = $this->openConnection($router);
            $identity = $api->command('/system/identity/print');
            $resource = $api->command('/system/resource/print');
            $api->close();

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            $this->markStatus($routerId, 'online');
            $this->log($routerId, 'test_connection', "Connected successfully ({$latencyMs}ms)", 'success');

            return [
                'success' => true,
                'message' => 'Connected successfully.',
                'identity' => $identity[0]['name'] ?? $router['name'],
                'uptime' => $resource[0]['uptime'] ?? null,
                'version' => $resource[0]['version'] ?? null,
                'latency_ms' => $latencyMs,
            ];
        } catch (Throwable $e) {
            $this->markStatus($routerId, 'offline');
            $this->log($routerId, 'test_connection', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{success: bool, active_pppoe?: int, active_hotspot?: int, message?: string}
     */
    public function getActiveCounts(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $pppoe = $api->command('/ppp/active/print');
            $hotspot = $api->command('/ip/hotspot/active/print');
            $api->close();

            return ['success' => true, 'active_pppoe' => count($pppoe), 'active_hotspot' => count($hotspot)];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function listActivePppoe(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return [];
        }
        try {
            $api = $this->openConnection($router);
            $rows = $api->command('/ppp/active/print');
            $api->close();
            return $rows;
        } catch (Throwable $e) {
            $this->log($routerId, 'list_active_pppoe', $e->getMessage(), 'failed');
            return [];
        }
    }

    public function listActiveHotspot(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return [];
        }
        try {
            $api = $this->openConnection($router);
            $rows = $api->command('/ip/hotspot/active/print');
            $api->close();
            return $rows;
        } catch (Throwable $e) {
            $this->log($routerId, 'list_active_hotspot', $e->getMessage(), 'failed');
            return [];
        }
    }

    /**
     * Creates or updates the PPPoE secret for a customer and sets its
     * enabled/disabled state to match. Idempotent — safe to call on every
     * activate/suspend/reconnect.
     *
     * @return array{success: bool, message: string}
     */
    public function syncPppoeSecret(int $routerId, string $username, string $password, ?string $profile, bool $enabled): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);

            $existing = $api->command('/ppp/secret/print', ['?name' => $username]);

            $params = [
                'name' => $username,
                'password' => $password,
                'service' => 'pppoe',
                'disabled' => $enabled ? 'no' : 'yes',
            ];
            if ($profile) {
                $params['profile'] = $profile;
            }

            if (!empty($existing)) {
                $api->command('/ppp/secret/set', array_merge(['numbers' => $existing[0]['.id']], $params));
                $action = 'updated';
            } else {
                $api->command('/ppp/secret/add', $params);
                $action = 'created';
            }

            if (!$enabled) {
                // Disabling the secret stops future logins, but an already
                // -connected session stays up until it drops on its own —
                // force it off now.
                $this->disconnectPppoeSessionOnConnection($api, $username);
            }

            $api->close();

            $this->log($routerId, 'sync_pppoe_secret', "PPPoE secret $action for $username (" . ($enabled ? 'enabled' : 'disabled') . ')', 'success');

            return ['success' => true, 'message' => "PPPoE secret $action."];
        } catch (Throwable $e) {
            $this->log($routerId, 'sync_pppoe_secret', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function deletePppoeSecret(int $routerId, string $username): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $existing = $api->command('/ppp/secret/print', ['?name' => $username]);
            if (!empty($existing)) {
                $api->command('/ppp/secret/remove', ['numbers' => $existing[0]['.id']]);
            }
            $api->close();

            $this->log($routerId, 'delete_pppoe_secret', "Removed PPPoE secret for $username", 'success');
            return ['success' => true, 'message' => 'PPPoE secret removed.'];
        } catch (Throwable $e) {
            $this->log($routerId, 'delete_pppoe_secret', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function disconnectPppoeSession(int $routerId, string $username): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $disconnected = $this->disconnectPppoeSessionOnConnection($api, $username);
            $api->close();

            $this->log($routerId, 'disconnect_pppoe', "Disconnected $username", $disconnected ? 'success' : 'success');
            return ['success' => true, 'message' => $disconnected ? 'Session disconnected.' : 'No active session found (already offline).'];
        } catch (Throwable $e) {
            $this->log($routerId, 'disconnect_pppoe', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function disconnectPppoeSessionOnConnection(RouterosApiClient $api, string $username): bool
    {
        $active = $api->command('/ppp/active/print', ['?name' => $username]);
        if (empty($active)) {
            return false;
        }
        $api->command('/ppp/active/remove', ['numbers' => $active[0]['.id']]);
        return true;
    }

    /**
     * Creates or updates a Hotspot user and sets enabled/disabled to match.
     */
    public function syncHotspotUser(int $routerId, string $username, string $password, ?string $profile, bool $enabled): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);

            $existing = $api->command('/ip/hotspot/user/print', ['?name' => $username]);

            $params = [
                'name' => $username,
                'password' => $password,
                'disabled' => $enabled ? 'no' : 'yes',
            ];
            if ($profile) {
                $params['profile'] = $profile;
            }

            if (!empty($existing)) {
                $api->command('/ip/hotspot/user/set', array_merge(['numbers' => $existing[0]['.id']], $params));
                $action = 'updated';
            } else {
                $api->command('/ip/hotspot/user/add', $params);
                $action = 'created';
            }

            if (!$enabled) {
                $active = $api->command('/ip/hotspot/active/print', ['?user' => $username]);
                if (!empty($active)) {
                    $api->command('/ip/hotspot/active/remove', ['numbers' => $active[0]['.id']]);
                }
            }

            $api->close();

            $this->log($routerId, 'sync_hotspot_user', "Hotspot user $action for $username (" . ($enabled ? 'enabled' : 'disabled') . ')', 'success');

            return ['success' => true, 'message' => "Hotspot user $action."];
        } catch (Throwable $e) {
            $this->log($routerId, 'sync_hotspot_user', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function deleteHotspotUser(int $routerId, string $username): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $existing = $api->command('/ip/hotspot/user/print', ['?name' => $username]);
            if (!empty($existing)) {
                $api->command('/ip/hotspot/user/remove', ['numbers' => $existing[0]['.id']]);
            }
            $api->close();

            $this->log($routerId, 'delete_hotspot_user', "Removed hotspot user $username", 'success');
            return ['success' => true, 'message' => 'Hotspot user removed.'];
        } catch (Throwable $e) {
            $this->log($routerId, 'delete_hotspot_user', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Creates a single anonymous, self-contained Hotspot login for a
     * voucher: username and password are both the voucher code (so the
     * captive portal login page only needs one input box — see the
     * login.html template), bound to the package's rate-limit profile,
     * with a total connected-time cap of $validityDays days. Unlike
     * syncCustomerAccount()'s Hotspot path (MAC-bound, no time limit,
     * for known monthly customers), this is for anonymous walk-up/
     * self-service buyers.
     *
     * @return array{success: bool, message: string}
     */
    public function createHotspotVoucherUser(int $routerId, string $code, ?string $profile, int $validityDays): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);

            $existing = $api->command('/ip/hotspot/user/print', ['?name' => $code]);
            $params = [
                'name' => $code,
                'password' => $code,
                'limit-uptime' => ($validityDays * 24) . 'h',
                'disabled' => 'no',
            ];
            if ($profile) {
                $params['profile'] = $profile;
            }

            if (!empty($existing)) {
                $api->command('/ip/hotspot/user/set', array_merge(['numbers' => $existing[0]['.id']], $params));
            } else {
                $api->command('/ip/hotspot/user/add', $params);
            }

            $api->close();

            $this->log($routerId, 'create_voucher', "Created voucher hotspot user $code (valid {$validityDays}d)", 'success');
            return ['success' => true, 'message' => 'Voucher created on router.'];
        } catch (Throwable $e) {
            $this->log($routerId, 'create_voucher', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Checks whether a voucher's Hotspot user has ever actually been used
     * (RouterOS keeps a cumulative "uptime" on the user object itself,
     * separate from any currently-active session) — used by
     * Voucher::refreshStatusFromRouter() to reconcile our local
     * unused/used bookkeeping with what the router has actually seen.
     *
     * @return array{success: bool, ever_used?: bool, mac?: ?string, message?: string}
     */
    public function checkHotspotUserUsage(int $routerId, string $username): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $existing = $api->command('/ip/hotspot/user/print', ['?name' => $username]);
            $api->close();

            if (empty($existing)) {
                return ['success' => false, 'message' => 'Voucher not found on router.'];
            }

            $uptime = $existing[0]['uptime'] ?? '0s';
            $everUsed = $uptime !== '0s' && $uptime !== '0s000ms' && $uptime !== '';

            // The MAC that redeemed a voucher is only visible while the
            // session is active (Router::listActiveHotspot()) — RouterOS
            // doesn't keep it on the user object itself once the session
            // ends, so this only reports whether it's ever been used.
            return ['success' => true, 'ever_used' => $everUsed];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Disconnects an active Hotspot session by username (or MAC address,
     * for MAC-bound setups where the "user" field is the MAC itself).
     */
    public function disconnectHotspotSession(int $routerId, string $identifier): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $active = $api->command('/ip/hotspot/active/print', ['?user' => $identifier]);
            $disconnected = false;
            if (!empty($active)) {
                $api->command('/ip/hotspot/active/remove', ['numbers' => $active[0]['.id']]);
                $disconnected = true;
            }
            $api->close();

            $this->log($routerId, 'disconnect_hotspot', "Disconnected $identifier", 'success');
            return ['success' => true, 'message' => $disconnected ? 'Session disconnected.' : 'No active session found (already offline).'];
        } catch (Throwable $e) {
            $this->log($routerId, 'disconnect_hotspot', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Given a customer record (as returned by Customer::find()), pushes
     * their current status/credentials to the router they're assigned
     * to. Safe to call after any create/update/activate/suspend/reconnect
     * — does nothing (returns success=true, skipped=true) if the customer
     * has no router or no PPPoE/Hotspot username set yet.
     */
    public function syncCustomerAccount(array $customer): array
    {
        if (empty($customer['router_id'])) {
            return ['success' => true, 'skipped' => true, 'message' => 'No router assigned to this customer.'];
        }

        $enabled = $customer['status'] === 'active';
        $profile = $customer['mikrotik_profile'] ?? null;

        if ($customer['connection_type'] === 'pppoe') {
            if (empty($customer['pppoe_username'])) {
                return ['success' => true, 'skipped' => true, 'message' => 'No PPPoE username set for this customer.'];
            }
            $password = null;
            if (!empty($customer['pppoe_password_encrypted'])) {
                try {
                    $password = Crypto::decrypt($customer['pppoe_password_encrypted']);
                } catch (Throwable $e) {
                    return ['success' => false, 'message' => 'Could not decrypt this customer\'s PPPoE password.'];
                }
            }
            if ($password === null) {
                return ['success' => true, 'skipped' => true, 'message' => 'No PPPoE password set for this customer.'];
            }

            return $this->syncPppoeSecret((int) $customer['router_id'], $customer['pppoe_username'], $password, $profile, $enabled);
        }

        if ($customer['connection_type'] === 'hotspot') {
            if (empty($customer['mac_address'])) {
                return ['success' => true, 'skipped' => true, 'message' => 'No MAC address set for this hotspot customer.'];
            }
            // Hotspot users are keyed by the MAC as the username with a
            // blank/known password in the common MAC-binding setup ISPs use.
            return $this->syncHotspotUser((int) $customer['router_id'], $customer['mac_address'], $customer['mac_address'], $profile, $enabled);
        }

        return ['success' => true, 'skipped' => true, 'message' => 'Unknown connection type.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function reboot(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $api->command('/system/reboot');
            $api->close();

            $this->log($routerId, 'reboot', 'Reboot command sent', 'success');
            return ['success' => true, 'message' => 'Reboot command sent. The router will be unreachable for a minute or two.'];
        } catch (Throwable $e) {
            $this->log($routerId, 'reboot', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Triggers RouterOS to save a backup file on its own storage
     * (/system/backup/save). Downloading that file automatically requires
     * FTP/SFTP file transfer, which isn't wired up in this module — for
     * now, retrieve the .backup file from the router via WinBox or FTP
     * using the filename this returns.
     *
     * @return array{success: bool, message: string, filename?: string}
     */
    public function triggerBackup(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        $filename = 'backup-' . date('Ymd-His');

        try {
            $api = $this->openConnection($router);
            $api->command('/system/backup/save', ['name' => $filename]);
            $api->close();

            $this->log($routerId, 'backup', "Backup saved on router as $filename.backup", 'success');
            return ['success' => true, 'message' => "Backup saved on the router as $filename.backup.", 'filename' => $filename . '.backup'];
        } catch (Throwable $e) {
            $this->log($routerId, 'backup', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{success: bool, message: string, avg_ms?: float, packet_loss_percent?: float}
     */
    public function ping(int $routerId, string $target, int $count = 4): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $rows = $api->command('/ping', ['address' => $target, 'count' => (string) $count]);
            $api->close();

            $times = [];
            $sent = count($rows);
            $received = 0;
            foreach ($rows as $row) {
                if (isset($row['time'])) {
                    $received++;
                    $times[] = (float) rtrim($row['time'], 'ms');
                }
            }

            $avg = $times ? array_sum($times) / count($times) : 0.0;
            $lossPercent = $sent > 0 ? round((($sent - $received) / $sent) * 100, 1) : 100.0;

            $this->log($routerId, 'ping', "Pinged $target — avg {$avg}ms, {$lossPercent}% loss", 'success');

            return ['success' => true, 'message' => 'Ping complete.', 'avg_ms' => $avg, 'packet_loss_percent' => $lossPercent];
        } catch (Throwable $e) {
            $this->log($routerId, 'ping', $e->getMessage(), 'failed');
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Single-snapshot bandwidth reading for an interface (not a
     * continuous monitor — RouterOS's monitor-traffic normally streams,
     * this takes one reading via the `once` flag).
     *
     * @return array{success: bool, message?: string, rx_bps?: int, tx_bps?: int}
     */
    public function bandwidthSnapshot(int $routerId, string $interface): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'message' => 'Router not found.'];
        }

        try {
            $api = $this->openConnection($router);
            $rows = $api->command('/interface/monitor-traffic', ['interface' => $interface, 'once' => '']);
            $api->close();

            if (empty($rows)) {
                return ['success' => false, 'message' => 'No data returned for this interface.'];
            }

            return [
                'success' => true,
                'rx_bps' => (int) ($rows[0]['rx-bits-per-second'] ?? 0),
                'tx_bps' => (int) ($rows[0]['tx-bits-per-second'] ?? 0),
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function recentRouterLogEntries(int $routerId, int $limit = 20): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return [];
        }

        try {
            $api = $this->openConnection($router);
            $rows = $api->command('/log/print');
            $api->close();

            return array_slice(array_reverse($rows), 0, $limit);
        } catch (Throwable $e) {
            $this->log($routerId, 'view_logs', $e->getMessage(), 'failed');
            return [];
        }
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    /**
     * One-click provisioning: builds a Hotspot network on one bridge and a
     * PPPoE network on another, each with its own /21 IP pool (2046 usable
     * addresses — 2048 total in a /21, minus network and broadcast; the
     * gateway takes one more, leaving 2045 actually assignable in the pool
     * itself). Every step first checks whether that piece of config already
     * exists before creating it, so this is safe to run more than once —
     * re-running it "fixes" anything that's missing rather than erroring
     * out or duplicating config.
     *
     * This is a genuinely impactful operation (it touches live interfaces,
     * bridges, and IP addressing), so every step is executed and reported
     * individually rather than as one all-or-nothing transaction — if
     * step 3 fails, you see exactly that in the result log, and steps that
     * depend on it are marked skipped rather than attempted blindly.
     *
     * @param array{
     *   hotspot_bridge: string, hotspot_ports: string[], hotspot_network: string,
     *   pppoe_bridge: string, pppoe_ports: string[], pppoe_network: string
     * } $config
     * @return array{success: bool, steps: array<int, array{step: string, status: string, message: string}>}
     */
    public function autoConfigure(int $routerId, array $config): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'steps' => [['step' => 'Connect', 'status' => 'failed', 'message' => 'Router not found.']]];
        }

        $steps = [];
        $ok = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'ok', 'message' => $message];
        };
        $failed = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'failed', 'message' => $message];
        };
        $skipped = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'skipped', 'message' => $message];
        };

        try {
            $api = $this->openConnection($router);
        } catch (Throwable $e) {
            $failed('Connect', $e->getMessage());
            return ['success' => false, 'steps' => $steps];
        }

        $hotspotNet = $this->networkDetails($config['hotspot_network']);
        $pppoeNet = $this->networkDetails($config['pppoe_network']);

        if ($hotspotNet === null || $pppoeNet === null) {
            $failed('Validate networks', 'Hotspot/PPPoE network must be valid CIDR, e.g. 10.10.0.0/21.');
            $api->close();
            return ['success' => false, 'steps' => $steps];
        }

        // ---- 1. Hotspot bridge + ports ----
        $hotspotBridgeOk = $this->ensureBridge($api, $config['hotspot_bridge'], $ok, $failed);
        if ($hotspotBridgeOk) {
            foreach ($config['hotspot_ports'] as $port) {
                $this->ensureBridgePort($api, $port, $config['hotspot_bridge'], $ok, $failed, $skipped);
            }
        } else {
            $skipped('Hotspot bridge ports', 'Skipped — bridge creation failed.');
        }

        // ---- 2. PPPoE bridge + ports ----
        $pppoeBridgeOk = $this->ensureBridge($api, $config['pppoe_bridge'], $ok, $failed);
        if ($pppoeBridgeOk) {
            foreach ($config['pppoe_ports'] as $port) {
                $this->ensureBridgePort($api, $port, $config['pppoe_bridge'], $ok, $failed, $skipped);
            }
        } else {
            $skipped('PPPoE bridge ports', 'Skipped — bridge creation failed.');
        }

        // ---- 3. Hotspot IP address + pool + DHCP + hotspot server ----
        if ($hotspotBridgeOk) {
            $this->ensureInterfaceAddress($api, $config['hotspot_bridge'], $hotspotNet['gateway'], $hotspotNet['prefix'], $ok, $failed);
            $this->ensurePool($api, 'hotspot-pool', $hotspotNet['pool_start'], $hotspotNet['pool_end'], $ok, $failed);
            $this->ensureDhcpServer($api, 'dhcp-hotspot', $config['hotspot_bridge'], 'hotspot-pool', $hotspotNet, $ok, $failed);
            $this->ensureHotspotServer($api, $config['hotspot_bridge'], 'hotspot-pool', $ok, $failed);
        } else {
            $skipped('Hotspot IP/pool/DHCP/server', 'Skipped — bridge creation failed.');
        }

        // ---- 4. PPPoE IP address + pool + PPP profile + PPPoE server ----
        if ($pppoeBridgeOk) {
            $this->ensureInterfaceAddress($api, $config['pppoe_bridge'], $pppoeNet['gateway'], $pppoeNet['prefix'], $ok, $failed);
            $this->ensurePool($api, 'pppoe-pool', $pppoeNet['pool_start'], $pppoeNet['pool_end'], $ok, $failed);
            $this->ensurePppProfile($api, 'pppoe-profile', $pppoeNet['gateway'], 'pppoe-pool', $ok, $failed);
            $this->ensurePppoeServer($api, $config['pppoe_bridge'], 'pppoe-profile', $ok, $failed);
        } else {
            $skipped('PPPoE IP/pool/profile/server', 'Skipped — bridge creation failed.');
        }

        $api->close();

        $anyFailed = (bool) array_filter($steps, fn($s) => $s['status'] === 'failed');
        $summary = $anyFailed
            ? implode('; ', array_map(fn($s) => "{$s['step']}: {$s['message']}", array_filter($steps, fn($s) => $s['status'] === 'failed')))
            : "Hotspot on {$config['hotspot_bridge']} and PPPoE on {$config['pppoe_bridge']} configured.";
        $this->log($routerId, 'auto_configure', $summary, $anyFailed ? 'failed' : 'success');

        return ['success' => !$anyFailed, 'steps' => $steps];
    }

    private function ensureBridge(RouterosApiClient $api, string $name, callable $ok, callable $failed): bool
    {
        try {
            $existing = $api->command('/interface/bridge/print', ['?name' => $name]);
            if (!empty($existing)) {
                $ok("Bridge $name", 'Already exists — left as-is.');
                return true;
            }
            $api->command('/interface/bridge/add', ['name' => $name]);
            $ok("Bridge $name", 'Created.');
            return true;
        } catch (Throwable $e) {
            $failed("Bridge $name", $e->getMessage());
            return false;
        }
    }

    private function ensureBridgePort(RouterosApiClient $api, string $port, string $bridge, callable $ok, callable $failed, callable $skipped): void
    {
        try {
            $existingPort = $api->command('/interface/bridge/port/print', ['?interface' => $port]);

            if (!empty($existingPort)) {
                if (($existingPort[0]['bridge'] ?? '') === $bridge) {
                    $ok("Port $port -> $bridge", 'Already a member — left as-is.');
                } else {
                    $skipped("Port $port -> $bridge", 'Already assigned to bridge "' . $existingPort[0]['bridge'] . '" — not reassigning automatically to avoid disrupting that network. Remove it from that bridge first if you want it moved.');
                }
                return;
            }

            $api->command('/interface/bridge/port/add', ['bridge' => $bridge, 'interface' => $port]);
            $ok("Port $port -> $bridge", 'Added as bridge port.');
        } catch (Throwable $e) {
            $failed("Port $port -> $bridge", $e->getMessage());
        }
    }

    private function ensureInterfaceAddress(RouterosApiClient $api, string $interface, string $gatewayIp, int $prefix, callable $ok, callable $failed): void
    {
        try {
            $cidr = "$gatewayIp/$prefix";
            $existing = $api->command('/ip/address/print', ['?interface' => $interface]);
            if (!empty($existing)) {
                $ok("IP address on $interface", 'Interface already has an address (' . $existing[0]['address'] . ') — left as-is.');
                return;
            }
            $api->command('/ip/address/add', ['address' => $cidr, 'interface' => $interface]);
            $ok("IP address on $interface", "Assigned $cidr.");
        } catch (Throwable $e) {
            $failed("IP address on $interface", $e->getMessage());
        }
    }

    private function ensurePool(RouterosApiClient $api, string $name, string $start, string $end, callable $ok, callable $failed): void
    {
        try {
            $range = "$start-$end";
            $existing = $api->command('/ip/pool/print', ['?name' => $name]);
            if (!empty($existing)) {
                $api->command('/ip/pool/set', ['numbers' => $existing[0]['.id'], 'ranges' => $range]);
                $ok("IP pool $name", "Already existed — range set to $range.");
                return;
            }
            $api->command('/ip/pool/add', ['name' => $name, 'ranges' => $range]);
            $ok("IP pool $name", "Created with range $range (" . (self::ipToLong($end) - self::ipToLong($start) + 1) . ' addresses).');
        } catch (Throwable $e) {
            $failed("IP pool $name", $e->getMessage());
        }
    }

    private function ensureDhcpServer(RouterosApiClient $api, string $name, string $interface, string $poolName, array $net, callable $ok, callable $failed): void
    {
        try {
            $existingServer = $api->command('/ip/dhcp-server/print', ['?name' => $name]);
            if (empty($existingServer)) {
                $api->command('/ip/dhcp-server/add', [
                    'name' => $name,
                    'interface' => $interface,
                    'address-pool' => $poolName,
                    'lease-time' => '1h',
                    'disabled' => 'no',
                ]);
                $ok("DHCP server $name", 'Created.');
            } else {
                $ok("DHCP server $name", 'Already exists — left as-is.');
            }

            $existingNetwork = $api->command('/ip/dhcp-server/network/print', ['?address' => $net['network'] . '/' . $net['prefix']]);
            if (empty($existingNetwork)) {
                $api->command('/ip/dhcp-server/network/add', [
                    'address' => $net['network'] . '/' . $net['prefix'],
                    'gateway' => $net['gateway'],
                    'dns-server' => $net['gateway'],
                ]);
                $ok("DHCP network {$net['network']}/{$net['prefix']}", 'Created.');
            } else {
                $ok("DHCP network {$net['network']}/{$net['prefix']}", 'Already exists — left as-is.');
            }
        } catch (Throwable $e) {
            $failed("DHCP server $name", $e->getMessage());
        }
    }

    private function ensureHotspotServer(RouterosApiClient $api, string $interface, string $poolName, callable $ok, callable $failed): void
    {
        try {
            $profileName = 'hotspot-profile';
            $existingProfile = $api->command('/ip/hotspot/profile/print', ['?name' => $profileName]);
            if (empty($existingProfile)) {
                $api->command('/ip/hotspot/profile/add', ['name' => $profileName, 'hotspot-address' => '0.0.0.0']);
                $ok('Hotspot profile', 'Created.');
            } else {
                $ok('Hotspot profile', 'Already exists — left as-is.');
            }

            $existingServer = $api->command('/ip/hotspot/print', ['?interface' => $interface]);
            if (empty($existingServer)) {
                $api->command('/ip/hotspot/add', [
                    'name' => 'hotspot-' . $interface,
                    'interface' => $interface,
                    'address-pool' => $poolName,
                    'profile' => $profileName,
                    'disabled' => 'no',
                ]);
                $ok('Hotspot server', "Created on $interface.");
            } else {
                $ok('Hotspot server', 'Already exists on this interface — left as-is.');
            }
        } catch (Throwable $e) {
            $failed('Hotspot server', $e->getMessage());
        }
    }

    private function ensurePppProfile(RouterosApiClient $api, string $name, string $localAddress, string $poolName, callable $ok, callable $failed): void
    {
        try {
            $existing = $api->command('/ppp/profile/print', ['?name' => $name]);
            $params = ['local-address' => $localAddress, 'remote-address' => $poolName];
            if (!empty($existing)) {
                $api->command('/ppp/profile/set', array_merge(['numbers' => $existing[0]['.id']], $params));
                $ok("PPP profile $name", 'Already existed — addresses updated.');
                return;
            }
            $api->command('/ppp/profile/add', array_merge(['name' => $name], $params));
            $ok("PPP profile $name", 'Created.');
        } catch (Throwable $e) {
            $failed("PPP profile $name", $e->getMessage());
        }
    }

    private function ensurePppoeServer(RouterosApiClient $api, string $interface, string $profileName, callable $ok, callable $failed): void
    {
        try {
            $existing = $api->command('/interface/pppoe-server/server/print', ['?interface' => $interface]);
            if (!empty($existing)) {
                $ok('PPPoE server', 'Already exists on this interface — left as-is.');
                return;
            }
            $api->command('/interface/pppoe-server/server/add', [
                'service-name' => 'pppoe-' . $interface,
                'interface' => $interface,
                'default-profile' => $profileName,
                'disabled' => 'no',
                'one-session-per-host' => 'yes',
            ]);
            $ok('PPPoE server', "Created on $interface.");
        } catch (Throwable $e) {
            $failed('PPPoE server', $e->getMessage());
        }
    }

    /**
     * @return array{network: string, broadcast: string, gateway: string, pool_start: string, pool_end: string, prefix: int, usable_count: int}|null
     */
    private function networkDetails(string $cidr): ?array
    {
        if (!str_contains($cidr, '/')) {
            return null;
        }
        [$base, $prefixStr] = explode('/', $cidr, 2);
        $prefix = (int) $prefixStr;

        if (!filter_var($base, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $prefix < 8 || $prefix > 30) {
            return null;
        }

        $baseLong = self::ipToLong($base);
        $maskLong = -1 << (32 - $prefix);
        $networkLong = $baseLong & $maskLong;
        $broadcastLong = $networkLong | (~$maskLong & 0xFFFFFFFF);

        return [
            'network' => long2ip($networkLong),
            'broadcast' => long2ip($broadcastLong),
            'gateway' => long2ip($networkLong + 1),
            'pool_start' => long2ip($networkLong + 2),
            'pool_end' => long2ip($broadcastLong - 1),
            'prefix' => $prefix,
            'usable_count' => ($broadcastLong - $networkLong - 1),
        ];
    }

    private static function ipToLong(string $ip): int
    {
        return (int) sprintf('%u', ip2long($ip));
    }

    // =================================================================
    // Network Setup — the broader "configure the whole router" wizard:
    // API services, LAN, WAN, DNS, NAT, firewall baseline, RADIUS. This
    // is deliberately a *separate* entry point from autoConfigure()
    // (Hotspot + PPPoE) rather than folding everything into one giant
    // function — that one is already tested and working; this extends
    // the feature set without risking it.
    //
    // Every section is independently toggled by the caller and reported
    // the same way autoConfigure() reports its steps: one row per action,
    // ok/failed/skipped, so a partial run is fully visible rather than
    // an opaque bulk operation.
    // =================================================================

    /**
     * @param array{
     *   api_services: bool,
     *   lan: bool, lan_bridge?: string, lan_ports?: string[],
     *   wan: bool, wan_interface?: string, wan_mode?: string, wan_static_address?: string,
     *   dns: bool, dns_servers?: string,
     *   nat: bool, nat_interface?: string,
     *   firewall: bool, firewall_admin_port?: int,
     *   radius: bool, radius_address?: string, radius_secret?: string
     * } $config
     * @return array{success: bool, steps: array<int, array{step: string, status: string, message: string}>}
     */
    public function networkSetup(int $routerId, array $config): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'steps' => [['step' => 'Connect', 'status' => 'failed', 'message' => 'Router not found.']]];
        }

        $steps = [];
        $ok = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'ok', 'message' => $message];
        };
        $failed = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'failed', 'message' => $message];
        };
        $skipped = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'skipped', 'message' => $message];
        };

        try {
            $api = $this->openConnection($router);
        } catch (Throwable $e) {
            $failed('Connect', $e->getMessage());
            return ['success' => false, 'steps' => $steps];
        }

        if (!empty($config['api_services'])) {
            $this->ensureApiServices($api, $ok, $failed);
        }

        if (!empty($config['lan'])) {
            $lanBridgeOk = $this->ensureBridge($api, $config['lan_bridge'] ?: 'bridge-LAN', $ok, $failed);
            if ($lanBridgeOk) {
                foreach (($config['lan_ports'] ?? []) as $port) {
                    $this->ensureBridgePort($api, $port, $config['lan_bridge'] ?: 'bridge-LAN', $ok, $failed, $skipped);
                }
            } else {
                $skipped('LAN bridge ports', 'Skipped — bridge creation failed.');
            }
        }

        $wanInterface = $config['wan_interface'] ?: 'ether1';

        if (!empty($config['wan'])) {
            $this->ensureWan($api, $wanInterface, $config['wan_mode'] ?? 'dhcp', $config['wan_static_address'] ?? '', $ok, $failed);
        }

        if (!empty($config['dns'])) {
            $this->ensureDns($api, $config['dns_servers'] ?: '8.8.8.8,1.1.1.1', $ok, $failed);
        }

        if (!empty($config['nat'])) {
            $this->ensureNat($api, $config['nat_interface'] ?: $wanInterface, $ok, $failed);
        }

        if (!empty($config['firewall'])) {
            $this->ensureFirewallBaseline($api, (int) ($config['firewall_admin_port'] ?? 8291), $wanInterface, $ok, $failed);
        }

        if (!empty($config['radius'])) {
            if (empty($config['radius_address']) || empty($config['radius_secret'])) {
                $skipped('RADIUS', 'Skipped — server address and secret are both required.');
            } else {
                $this->ensureRadius($api, $config['radius_address'], $config['radius_secret'], $ok, $failed);
            }
        }

        $api->close();

        $anyFailed = (bool) array_filter($steps, fn($s) => $s['status'] === 'failed');
        $summary = $anyFailed
            ? implode('; ', array_map(fn($s) => "{$s['step']}: {$s['message']}", array_filter($steps, fn($s) => $s['status'] === 'failed')))
            : 'Network setup steps completed.';
        $this->log($routerId, 'network_setup', $summary, $anyFailed ? 'failed' : 'success');

        return ['success' => !$anyFailed, 'steps' => $steps];
    }

    private function ensureApiServices(RouterosApiClient $api, callable $ok, callable $failed): void
    {
        foreach (['api', 'api-ssl'] as $serviceName) {
            try {
                $existing = $api->command('/ip/service/print', ['?name' => $serviceName]);
                if (empty($existing)) {
                    $failed("Enable $serviceName", 'Service not found on this RouterOS version.');
                    continue;
                }
                if (($existing[0]['disabled'] ?? 'true') === 'false') {
                    $ok("Enable $serviceName", 'Already enabled — left as-is.');
                    continue;
                }
                $api->command('/ip/service/set', ['numbers' => $existing[0]['.id'], 'disabled' => 'no']);
                $ok("Enable $serviceName", 'Enabled.');
            } catch (Throwable $e) {
                $failed("Enable $serviceName", $e->getMessage());
            }
        }
    }

    private function ensureWan(RouterosApiClient $api, string $interface, string $mode, string $staticAddress, callable $ok, callable $failed): void
    {
        try {
            if ($mode === 'static') {
                if ($staticAddress === '') {
                    $failed('WAN (static)', 'A static address (e.g. 192.168.1.2/24) is required for static mode.');
                    return;
                }
                $existing = $api->command('/ip/address/print', ['?interface' => $interface]);
                if (!empty($existing)) {
                    $ok('WAN (static)', "$interface already has an address (" . $existing[0]['address'] . ') — left as-is.');
                    return;
                }
                $api->command('/ip/address/add', ['address' => $staticAddress, 'interface' => $interface]);
                $ok('WAN (static)', "Assigned $staticAddress to $interface.");
                return;
            }

            $existing = $api->command('/ip/dhcp-client/print', ['?interface' => $interface]);
            if (!empty($existing)) {
                $ok('WAN (DHCP client)', "Already configured on $interface — left as-is.");
                return;
            }
            $api->command('/ip/dhcp-client/add', ['interface' => $interface, 'disabled' => 'no']);
            $ok('WAN (DHCP client)', "Added on $interface.");
        } catch (Throwable $e) {
            $failed('WAN', $e->getMessage());
        }
    }

    private function ensureDns(RouterosApiClient $api, string $servers, callable $ok, callable $failed): void
    {
        try {
            // A single configuration object, not a list — "set" is always
            // safe/idempotent here, no existence check needed.
            $api->command('/ip/dns/set', ['servers' => $servers, 'allow-remote-requests' => 'yes']);
            $ok('DNS', "Servers set to $servers.");
        } catch (Throwable $e) {
            $failed('DNS', $e->getMessage());
        }
    }

    private function ensureNat(RouterosApiClient $api, string $wanInterface, callable $ok, callable $failed): void
    {
        try {
            $comment = 'isp-billing-auto-nat';
            $existing = $api->command('/ip/firewall/nat/print', ['?comment' => $comment]);
            if (!empty($existing)) {
                $ok('NAT (masquerade)', 'Already configured — left as-is.');
                return;
            }
            $api->command('/ip/firewall/nat/add', [
                'chain' => 'srcnat',
                'action' => 'masquerade',
                'out-interface' => $wanInterface,
                'comment' => $comment,
            ]);
            $ok('NAT (masquerade)', "Added for outbound traffic via $wanInterface.");
        } catch (Throwable $e) {
            $failed('NAT (masquerade)', $e->getMessage());
        }
    }

    /**
     * Safe, conservative firewall baseline — every rule is comment-tagged
     * so re-running this never duplicates rules. Deliberately narrow in
     * scope: only touches the INPUT chain (traffic *to* the router
     * itself). It never touches FORWARD (customer traffic passing
     * through the router), so it can't accidentally cut off customer
     * internet access. The "protect router" rule only drops *new*
     * connection attempts arriving from the WAN interface specifically —
     * LAN-side management access is never affected.
     */
    private function ensureFirewallBaseline(RouterosApiClient $api, int $adminPort, string $wanInterface, callable $ok, callable $failed): void
    {
        $rules = [
            [
                'comment' => 'isp-billing-accept-established',
                'label' => 'Accept established/related',
                'params' => ['chain' => 'input', 'connection-state' => 'established,related', 'action' => 'accept'],
            ],
            [
                'comment' => 'isp-billing-drop-invalid',
                'label' => 'Drop invalid',
                'params' => ['chain' => 'input', 'connection-state' => 'invalid', 'action' => 'drop'],
            ],
            // Classic 4-stage brute-force protection for the admin port
            // (Winbox 8291 by default, or the API port if you use that
            // for remote admin instead): three attempts within a minute
            // each escalate the offending source IP through stage lists,
            // and the fourth gets it dropped for a day.
            [
                'comment' => 'isp-billing-bruteforce-stage1',
                'label' => 'Brute-force stage 1',
                'params' => [
                    'chain' => 'input', 'protocol' => 'tcp', 'dst-port' => (string) $adminPort,
                    'connection-state' => 'new', 'src-address-list' => 'isp-billing-stage1',
                    'action' => 'add-src-to-address-list', 'address-list' => 'isp-billing-stage2', 'address-list-timeout' => '1m',
                ],
            ],
            [
                'comment' => 'isp-billing-bruteforce-stage2',
                'label' => 'Brute-force stage 2',
                'params' => [
                    'chain' => 'input', 'protocol' => 'tcp', 'dst-port' => (string) $adminPort,
                    'connection-state' => 'new', 'src-address-list' => 'isp-billing-stage2',
                    'action' => 'add-src-to-address-list', 'address-list' => 'isp-billing-stage3', 'address-list-timeout' => '1m',
                ],
            ],
            [
                'comment' => 'isp-billing-bruteforce-stage3',
                'label' => 'Brute-force stage 3',
                'params' => [
                    'chain' => 'input', 'protocol' => 'tcp', 'dst-port' => (string) $adminPort,
                    'connection-state' => 'new', 'src-address-list' => 'isp-billing-stage3',
                    'action' => 'add-src-to-address-list', 'address-list' => 'isp-billing-blacklist', 'address-list-timeout' => '1d',
                ],
            ],
            [
                'comment' => 'isp-billing-bruteforce-blacklist-drop',
                'label' => 'Brute-force blacklist (drop)',
                'params' => [
                    'chain' => 'input', 'protocol' => 'tcp', 'dst-port' => (string) $adminPort,
                    'src-address-list' => 'isp-billing-blacklist', 'action' => 'drop',
                ],
            ],
            [
                'comment' => 'isp-billing-bruteforce-track',
                'label' => 'Brute-force tracking (new attempts)',
                'params' => [
                    'chain' => 'input', 'protocol' => 'tcp', 'dst-port' => (string) $adminPort,
                    'connection-state' => 'new', 'action' => 'add-src-to-address-list',
                    'address-list' => 'isp-billing-stage1', 'address-list-timeout' => '1m',
                ],
            ],
            [
                'comment' => 'isp-billing-protect-router-wan',
                'label' => 'Protect router (drop new from WAN)',
                'params' => ['chain' => 'input', 'in-interface' => $wanInterface, 'connection-state' => 'new', 'action' => 'drop'],
            ],
        ];

        foreach ($rules as $rule) {
            try {
                $existing = $api->command('/ip/firewall/filter/print', ['?comment' => $rule['comment']]);
                if (!empty($existing)) {
                    $ok($rule['label'], 'Already exists — left as-is.');
                    continue;
                }
                $api->command('/ip/firewall/filter/add', array_merge($rule['params'], ['comment' => $rule['comment']]));
                $ok($rule['label'], 'Added.');
            } catch (Throwable $e) {
                $failed($rule['label'], $e->getMessage());
            }
        }
    }

    private function ensureRadius(RouterosApiClient $api, string $address, string $secret, callable $ok, callable $failed): void
    {
        try {
            $comment = 'isp-billing-radius';
            $existing = $api->command('/radius/print', ['?comment' => $comment]);
            if (empty($existing)) {
                $api->command('/radius/add', [
                    'service' => 'ppp',
                    'address' => $address,
                    'secret' => $secret,
                    'comment' => $comment,
                ]);
                $ok('RADIUS server', "Added ($address).");
            } else {
                $api->command('/radius/set', ['numbers' => $existing[0]['.id'], 'address' => $address, 'secret' => $secret]);
                $ok('RADIUS server', 'Already existed — address/secret updated.');
            }

            $api->command('/ppp/aaa/set', ['use-radius' => 'yes']);
            $ok('PPP AAA', 'use-radius enabled.');
        } catch (Throwable $e) {
            $failed('RADIUS', $e->getMessage());
        }
    }

    // =================================================================
    // Package -> router profile sync ("User Profiles" — Bronze/Silver/
    // Gold in the spec's example). Rather than hardcoding example tiers,
    // this reads your actual Packages (Module 4) and ensures a matching
    // rate-limited PPP profile and/or Hotspot user profile exists for
    // each active one — so adding a package in this system is also how
    // you add a tier on the router, instead of maintaining the two
    // separately. Rate-limit format follows RouterOS's own convention:
    // "upload/download" (rx-rate/tx-rate, measured from the client's
    // perspective) — not simple queues or PCQ, since PPPoE/Hotspot users
    // in this system are already shaped via their profile, which is the
    // standard approach for profile-authenticated users.
    // =================================================================

    /**
     * @return array{success: bool, steps: array<int, array{step: string, status: string, message: string}>}
     */
    public function syncPackageProfiles(int $routerId): array
    {
        $router = $this->find($routerId);
        if (!$router) {
            return ['success' => false, 'steps' => [['step' => 'Connect', 'status' => 'failed', 'message' => 'Router not found.']]];
        }

        $steps = [];
        $ok = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'ok', 'message' => $message];
        };
        $failed = function (string $step, string $message) use (&$steps): void {
            $steps[] = ['step' => $step, 'status' => 'failed', 'message' => $message];
        };

        try {
            $api = $this->openConnection($router);
        } catch (Throwable $e) {
            $failed('Connect', $e->getMessage());
            return ['success' => false, 'steps' => $steps];
        }

        $packages = (new Package())->allActiveForRouterSync();

        if (empty($packages)) {
            $api->close();
            return ['success' => true, 'steps' => [['step' => 'Package profiles', 'status' => 'skipped', 'message' => 'No active packages to sync.']]];
        }

        foreach ($packages as $pkg) {
            $profileName = $pkg['mikrotik_profile'] ?: $this->slugify($pkg['name']);
            $rateLimit = $pkg['upload_speed'] . 'M/' . $pkg['download_speed'] . 'M';

            if (in_array($pkg['type'], ['pppoe', 'both'], true)) {
                try {
                    $existing = $api->command('/ppp/profile/print', ['?name' => $profileName]);
                    if (!empty($existing)) {
                        $api->command('/ppp/profile/set', ['numbers' => $existing[0]['.id'], 'rate-limit' => $rateLimit]);
                        $ok("PPP profile: {$pkg['name']}", "Already existed as \"$profileName\" — rate-limit set to $rateLimit.");
                    } else {
                        $api->command('/ppp/profile/add', ['name' => $profileName, 'rate-limit' => $rateLimit]);
                        $ok("PPP profile: {$pkg['name']}", "Created \"$profileName\" with rate-limit $rateLimit.");
                    }
                } catch (Throwable $e) {
                    $failed("PPP profile: {$pkg['name']}", $e->getMessage());
                }
            }

            if (in_array($pkg['type'], ['hotspot', 'both'], true)) {
                try {
                    $existing = $api->command('/ip/hotspot/user/profile/print', ['?name' => $profileName]);
                    if (!empty($existing)) {
                        $api->command('/ip/hotspot/user/profile/set', ['numbers' => $existing[0]['.id'], 'rate-limit' => $rateLimit]);
                        $ok("Hotspot profile: {$pkg['name']}", "Already existed as \"$profileName\" — rate-limit set to $rateLimit.");
                    } else {
                        $api->command('/ip/hotspot/user/profile/add', ['name' => $profileName, 'rate-limit' => $rateLimit]);
                        $ok("Hotspot profile: {$pkg['name']}", "Created \"$profileName\" with rate-limit $rateLimit.");
                    }
                } catch (Throwable $e) {
                    $failed("Hotspot profile: {$pkg['name']}", $e->getMessage());
                }
            }
        }

        $api->close();

        $anyFailed = (bool) array_filter($steps, fn($s) => $s['status'] === 'failed');
        $this->log($routerId, 'sync_package_profiles', $anyFailed ? 'Some profiles failed to sync.' : 'Synced ' . count($packages) . ' package profile(s).', $anyFailed ? 'failed' : 'success');

        return ['success' => !$anyFailed, 'steps' => $steps];
    }

    private function slugify(string $text): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $text) ?? $text, '-'));
        return $slug !== '' ? $slug : 'package';
    }

    private function openConnection(array $router): RouterosApiClient
    {
        $api = new RouterosApiClient();
        $password = Crypto::decrypt($router['password_encrypted']);
        if ($password === null) {
            throw new RuntimeException('Could not decrypt the stored router password.');
        }

        if ((int) $router['use_ssl'] === 1) {
            $api->connectTls($router['ip_address'], (int) $router['api_port']);
        } else {
            $api->connect($router['ip_address'], (int) $router['api_port']);
        }

        $api->login($router['username'], $password);

        return $api;
    }

    private function markStatus(int $routerId, string $status): void
    {
        $stmt = $this->db->prepare('UPDATE routers SET status = :status, last_seen_at = NOW() WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $routerId]);
    }

    private function log(int $routerId, string $action, string $message, string $status): void
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO router_logs (router_id, action, message, status) VALUES (:router_id, :action, :message, :status)'
            );
            $stmt->execute(['router_id' => $routerId, 'action' => $action, 'message' => $message, 'status' => $status]);
        } catch (Throwable $e) {
            error_log('Router::log failed: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string,string>
     */
    private function validate(array $data, ?int $ignoreId): array
    {
        $errors = [];

        if (!empty($data['password']) && !Crypto::isConfigured()) {
            $errors['general'] = 'Server encryption key is not configured (ENCRYPTION_KEY missing in .env). Set it and restart the web server before saving router credentials.';
            return $errors;
        }

        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Router name is required.';
        }
        if (empty(trim($data['ip_address'] ?? ''))) {
            $errors['ip_address'] = 'IP address is required.';
        } elseif (!filter_var($data['ip_address'], FILTER_VALIDATE_IP)) {
            $errors['ip_address'] = 'Enter a valid IP address.';
        }
        if (empty(trim($data['username'] ?? ''))) {
            $errors['username'] = 'API username is required.';
        }
        if ($ignoreId === null && empty($data['password'])) {
            $errors['password'] = 'Password is required.';
        }

        return $errors;
    }
}
