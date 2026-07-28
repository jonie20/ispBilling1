<?php

declare(strict_types=1);

/**
 * Aggregate stats for the admin dashboard. Chart-level breakdowns
 * (revenue trend, customer growth, packages, router traffic) are added
 * in the Dashboard & Reports module — this covers the summary cards.
 */
class Dashboard
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function summaryCounts(): array
    {
        $defaults = [
            'total_customers' => 0,
            'active_users' => 0,
            'suspended_users' => 0,
            'expired_users' => 0,
            'today_revenue' => 0,
            'monthly_revenue' => 0,
            'routers_connected' => 0,
        ];

        try {
            $stmt = $this->db->query('CALL sp_customer_dashboard_counts()');
            $row = $stmt->fetch();
            return $row ? array_merge($defaults, $row) : $defaults;
        } catch (Throwable $e) {
            // Tables may not exist yet on a fresh install before the SQL
            // schema is imported — fail soft with zeros rather than a 500.
            error_log('Dashboard::summaryCounts failed: ' . $e->getMessage());
            return $defaults;
        }
    }

    public function onlineOfflineSessions(): array
    {
        try {
            $stmt = $this->db->query(
                'SELECT
                    SUM(CASE WHEN ended_at IS NULL AND session_type = "pppoe" THEN 1 ELSE 0 END) AS pppoe_online,
                    SUM(CASE WHEN ended_at IS NULL AND session_type = "hotspot" THEN 1 ELSE 0 END) AS hotspot_online
                 FROM sessions_log'
            );
            $row = $stmt->fetch();
            return [
                'pppoe_online' => (int) ($row['pppoe_online'] ?? 0),
                'hotspot_online' => (int) ($row['hotspot_online'] ?? 0),
            ];
        } catch (Throwable $e) {
            return ['pppoe_online' => 0, 'hotspot_online' => 0];
        }
    }
}
