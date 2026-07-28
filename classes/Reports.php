<?php

declare(strict_types=1);

/**
 * Query layer for the dashboard charts and the standalone report pages
 * (reports/revenue.php, subscriptions.php, overdue.php). Every method
 * fails soft (returns an empty-but-valid shape) so a fresh install with
 * no data yet — or tables not migrated — never throws a 500.
 */
class Reports
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Daily revenue for the last $days days, from completed payments.
     * @return array{labels: string[], values: float[]}
     */
    public function revenueTrend(int $days = 14): array
    {
        $labels = [];
        $byDate = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $labels[] = date('M j', strtotime($d));
            $byDate[$d] = 0.0;
        }

        try {
            $stmt = $this->db->prepare(
                'SELECT DATE(created_at) AS d, SUM(amount) AS total
                 FROM payments
                 WHERE status = "completed" AND created_at >= :start
                 GROUP BY DATE(created_at)'
            );
            $stmt->execute(['start' => date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'))]);
            foreach ($stmt->fetchAll() as $row) {
                if (isset($byDate[$row['d']])) {
                    $byDate[$row['d']] = (float) $row['total'];
                }
            }
        } catch (Throwable $e) {
            error_log('Reports::revenueTrend failed: ' . $e->getMessage());
        }

        return ['labels' => $labels, 'values' => array_values($byDate)];
    }

    /**
     * New customer signups per month for the last $months months.
     * @return array{labels: string[], values: int[]}
     */
    public function customerGrowth(int $months = 6): array
    {
        $labels = [];
        $byMonth = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $key = date('Y-m', strtotime("-$i months"));
            $labels[] = date('M Y', strtotime("-$i months"));
            $byMonth[$key] = 0;
        }

        try {
            $stmt = $this->db->prepare(
                'SELECT DATE_FORMAT(created_at, "%Y-%m") AS ym, COUNT(*) AS total
                 FROM customers
                 WHERE created_at >= :start
                 GROUP BY DATE_FORMAT(created_at, "%Y-%m")'
            );
            $stmt->execute(['start' => date('Y-m-01 00:00:00', strtotime('-' . ($months - 1) . ' months'))]);
            foreach ($stmt->fetchAll() as $row) {
                if (isset($byMonth[$row['ym']])) {
                    $byMonth[$row['ym']] = (int) $row['total'];
                }
            }
        } catch (Throwable $e) {
            error_log('Reports::customerGrowth failed: ' . $e->getMessage());
        }

        return ['labels' => $labels, 'values' => array_values($byMonth)];
    }

    /**
     * Completed payment totals broken down by method.
     * @return array{labels: string[], values: float[]}
     */
    public function paymentsByMethod(): array
    {
        $methods = ['cash', 'bank', 'card', 'paypal', 'stripe', 'mpesa', 'airtel_money', 'manual'];
        $totals = array_fill_keys($methods, 0.0);

        try {
            $stmt = $this->db->query(
                'SELECT method, SUM(amount) AS total FROM payments WHERE status = "completed" GROUP BY method'
            );
            foreach ($stmt->fetchAll() as $row) {
                if (isset($totals[$row['method']])) {
                    $totals[$row['method']] = (float) $row['total'];
                }
            }
        } catch (Throwable $e) {
            error_log('Reports::paymentsByMethod failed: ' . $e->getMessage());
        }

        // Drop methods with zero activity so the chart isn't cluttered.
        $totals = array_filter($totals, fn($v) => $v > 0) ?: $totals;

        return [
            'labels' => array_map(fn($k) => ucwords(str_replace('_', ' ', $k)), array_keys($totals)),
            'values' => array_values($totals),
        ];
    }

    /**
     * Active customer count per package.
     * @return array{labels: string[], values: int[]}
     */
    public function packageDistribution(): array
    {
        $labels = [];
        $values = [];

        try {
            $stmt = $this->db->query(
                'SELECT p.name, COUNT(c.id) AS total
                 FROM packages p
                 LEFT JOIN customers c ON c.package_id = p.id AND c.status = "active"
                 GROUP BY p.id, p.name
                 ORDER BY total DESC
                 LIMIT 8'
            );
            foreach ($stmt->fetchAll() as $row) {
                $labels[] = $row['name'];
                $values[] = (int) $row['total'];
            }
        } catch (Throwable $e) {
            error_log('Reports::packageDistribution failed: ' . $e->getMessage());
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Router status breakdown (online/offline/unknown) for a donut chart.
     * @return array{labels: string[], values: int[]}
     */
    public function routerStatus(): array
    {
        $statuses = ['online' => 0, 'offline' => 0, 'unknown' => 0];

        try {
            $stmt = $this->db->query('SELECT status, COUNT(*) AS total FROM routers GROUP BY status');
            foreach ($stmt->fetchAll() as $row) {
                if (isset($statuses[$row['status']])) {
                    $statuses[$row['status']] = (int) $row['total'];
                }
            }
        } catch (Throwable $e) {
            error_log('Reports::routerStatus failed: ' . $e->getMessage());
        }

        return [
            'labels' => array_map('ucfirst', array_keys($statuses)),
            'values' => array_values($statuses),
        ];
    }

    /**
     * Bandwidth (bytes in/out) per router over the last 7 days, from
     * sessions_log. Populated once the MikroTik Router Integration module
     * is writing session data.
     * @return array{labels: string[], in: float[], out: float[]}
     */
    public function routerTraffic(int $topN = 5): array
    {
        $labels = [];
        $in = [];
        $out = [];

        try {
            $stmt = $this->db->query(
                'SELECT r.name,
                        COALESCE(SUM(s.bytes_in), 0) AS bytes_in,
                        COALESCE(SUM(s.bytes_out), 0) AS bytes_out
                 FROM routers r
                 LEFT JOIN sessions_log s ON s.router_id = r.id AND s.started_at >= (NOW() - INTERVAL 7 DAY)
                 GROUP BY r.id, r.name
                 ORDER BY (bytes_in + bytes_out) DESC
                 LIMIT ' . (int) $topN
            );
            foreach ($stmt->fetchAll() as $row) {
                $labels[] = $row['name'];
                $in[] = round(((float) $row['bytes_in']) / (1024 ** 3), 2); // GB
                $out[] = round(((float) $row['bytes_out']) / (1024 ** 3), 2); // GB
            }
        } catch (Throwable $e) {
            error_log('Reports::routerTraffic failed: ' . $e->getMessage());
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out];
    }

    // -------------------------------------------------------------
    // Standalone report pages (reports/*.php)
    // -------------------------------------------------------------

    public function revenueReport(string $from, string $to): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT p.receipt_number, p.created_at, c.full_name, c.account_number,
                        p.method, p.amount, p.status
                 FROM payments p
                 INNER JOIN customers c ON c.id = p.customer_id
                 WHERE DATE(p.created_at) BETWEEN :from AND :to
                 ORDER BY p.created_at DESC'
            );
            $stmt->execute(['from' => $from, 'to' => $to]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Reports::revenueReport failed: ' . $e->getMessage());
            return [];
        }
    }

    public function subscriptionsReport(): array
    {
        try {
            $stmt = $this->db->query(
                'SELECT p.name AS package_name, p.price,
                        COUNT(c.id) AS total_customers,
                        SUM(CASE WHEN c.status = "active" THEN 1 ELSE 0 END) AS active_customers,
                        SUM(CASE WHEN c.status = "suspended" THEN 1 ELSE 0 END) AS suspended_customers,
                        SUM(CASE WHEN c.status = "expired" THEN 1 ELSE 0 END) AS expired_customers
                 FROM packages p
                 LEFT JOIN customers c ON c.package_id = p.id
                 GROUP BY p.id, p.name, p.price
                 ORDER BY total_customers DESC'
            );
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Reports::subscriptionsReport failed: ' . $e->getMessage());
            return [];
        }
    }

    public function overdueReport(): array
    {
        try {
            $stmt = $this->db->query(
                'SELECT i.invoice_number, i.due_date, i.total, i.amount_paid,
                        (i.total - i.amount_paid) AS balance,
                        DATEDIFF(CURDATE(), i.due_date) AS days_overdue,
                        c.full_name, c.account_number, c.phone, c.status AS customer_status
                 FROM invoices i
                 INNER JOIN customers c ON c.id = i.customer_id
                 WHERE i.status IN ("unpaid", "partial", "overdue") AND i.due_date < CURDATE()
                 ORDER BY days_overdue DESC'
            );
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Reports::overdueReport failed: ' . $e->getMessage());
            return [];
        }
    }
}
