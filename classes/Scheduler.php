<?php

declare(strict_types=1);

/**
 * Orchestrates every automated task the system needs to run
 * unattended. Thin cron/*.php scripts call into here — this is where the
 * actual logic lives so it stays testable and callable from a web
 * request too (see cron/README for the URL-trigger fallback).
 *
 * Every method returns a summary array and logs to activity_logs with
 * module = 'scheduler', so a "did cron actually run?" question can
 * always be answered by looking at that log — see
 * reports/scheduler_status.php.
 */
class Scheduler
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -------------------------------------------------------------
    // Hourly tasks
    // -------------------------------------------------------------

    /**
     * @return array{mpesa_requeried: int, mpesa_resolved: int}
     */
    public function runHourly(): array
    {
        $mpesa = $this->requeryStaleMpesaTransactions();

        $summary = [
            'mpesa_requeried' => $mpesa['checked'],
            'mpesa_resolved' => $mpesa['resolved'],
        ];

        Logger::log(null, 'scheduler_hourly', 'scheduler', json_encode($summary));

        return $summary;
    }

    /**
     * Re-checks any M-Pesa STK Push still "pending" after a few minutes —
     * covers the case where Safaricom's callback never arrived (network
     * blip, misconfigured callback URL, etc). Anything younger than the
     * grace period is left alone; the customer may still be looking at
     * their phone.
     *
     * @return array{checked: int, resolved: int}
     */
    public function requeryStaleMpesaTransactions(int $graceMinutes = 3, int $maxAgeHours = 6): array
    {
        $stmt = $this->db->prepare(
            "SELECT checkout_request_id FROM mpesa_transactions
             WHERE status = 'pending'
               AND created_at <= (NOW() - INTERVAL :grace MINUTE)
               AND created_at >= (NOW() - INTERVAL :max_age HOUR)"
        );
        $stmt->execute(['grace' => $graceMinutes, 'max_age' => $maxAgeHours]);
        $pending = $stmt->fetchAll();

        $mpesa = new Mpesa();
        $resolved = 0;

        foreach ($pending as $row) {
            $result = $mpesa->requery($row['checkout_request_id']);
            if ($result['success'] && $result['status'] !== 'pending') {
                $resolved++;
            }
        }

        // Anything older than $maxAgeHours and still pending almost
        // certainly means the customer never completed the prompt and
        // Safaricom's own session for it has expired — mark it failed so
        // it stops cluttering the pending list, rather than requerying
        // forever.
        $stmt = $this->db->prepare(
            "UPDATE mpesa_transactions
             SET status = 'failed', result_desc = 'No response — timed out after $maxAgeHours hours.'
             WHERE status = 'pending' AND created_at < (NOW() - INTERVAL :max_age HOUR)"
        );
        $stmt->execute(['max_age' => $maxAgeHours]);

        return ['checked' => count($pending), 'resolved' => $resolved];
    }

    // -------------------------------------------------------------
    // Daily tasks
    // -------------------------------------------------------------

    /**
     * @return array{invoices_generated: int, invoices_marked_overdue: int,
     *   customers_auto_suspended: int, sessions_cleaned: int, reminders_sent: int, reminders_failed: int}
     */
    public function runDaily(): array
    {
        $reminders = $this->sendPaymentReminders();

        $summary = [
            'invoices_generated' => (new Invoice())->generateRecurringForAllActive(null),
            'invoices_marked_overdue' => (new Invoice())->markOverdue(),
            'customers_auto_suspended' => $this->autoSuspendExpiredCustomers(),
            'sessions_cleaned' => $this->cleanupOldSessions(),
            'reminders_sent' => $reminders['sent'],
            'reminders_failed' => $reminders['failed'],
        ];

        Logger::log(null, 'scheduler_daily', 'scheduler', json_encode($summary));

        return $summary;
    }

    /**
     * Sends a reminder SMS for every customer with an invoice due within
     * the grace window. One SMS failure never stops the rest of the batch.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendPaymentReminders(int $withinDays = 3): array
    {
        $due = $this->customersNeedingReminder($withinDays);
        if (empty($due)) {
            return ['sent' => 0, 'failed' => 0];
        }

        $sms = new SMS();
        $email = new Email();
        $sent = 0;
        $failed = 0;

        foreach ($due as $row) {
            try {
                $result = $sms->sendReminder($row, $row);
                $result['success'] ? $sent++ : $failed++;
            } catch (Throwable $e) {
                error_log('Scheduler::sendPaymentReminders SMS failed for customer #' . $row['id'] . ': ' . $e->getMessage());
                $failed++;
            }

            try {
                $email->sendReminder($row, $row);
            } catch (Throwable $e) {
                error_log('Scheduler::sendPaymentReminders email failed for customer #' . $row['id'] . ': ' . $e->getMessage());
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Finds active customers whose expiry_date has passed, suspends them
     * (Customer::updateStatus), and pushes the disable to their router if
     * one is assigned — same as api/suspend.php, just system-initiated.
     */
    public function autoSuspendExpiredCustomers(): int
    {
        $stmt = $this->db->query(
            "SELECT id FROM customers WHERE status = 'active' AND expiry_date IS NOT NULL AND expiry_date < CURDATE()"
        );
        $expiredIds = array_column($stmt->fetchAll(), 'id');

        if (empty($expiredIds)) {
            return 0;
        }

        $customerModel = new Customer();
        $router = new Router();
        $count = 0;

        foreach ($expiredIds as $id) {
            if ($customerModel->updateStatus((int) $id, 'expired', null)) {
                $count++;
                $fresh = $customerModel->find((int) $id);
                if ($fresh) {
                    // Best-effort — an unreachable router must never stop
                    // the rest of the batch from processing.
                    try {
                        $router->syncCustomerAccount($fresh);
                    } catch (Throwable $e) {
                        error_log('Scheduler::autoSuspendExpiredCustomers router sync failed for customer #' . $id . ': ' . $e->getMessage());
                    }
                }
            }
        }

        return $count;
    }

    /**
     * Deletes finished session_log rows older than $days — these are raw
     * connection-history rows, not billing records, so pruning them is
     * safe once they're old enough that no report will need them.
     */
    public function cleanupOldSessions(int $days = 90): int
    {
        $stmt = $this->db->prepare(
            'DELETE FROM sessions_log WHERE ended_at IS NOT NULL AND ended_at < (NOW() - INTERVAL :days DAY)'
        );
        $stmt->execute(['days' => $days]);
        return $stmt->rowCount();
    }

    /**
     * Customers with an unpaid/partial/overdue invoice due within the
     * next $withinDays days. This is the selection logic for payment
     * reminders — actually sending them is wired up once the SMS/Email
     * Integration modules exist; for now this just identifies who needs
     * one, so nothing here silently fails to notify anyone once sending
     * is added — it'll have this list ready to use.
     */
    public function customersNeedingReminder(int $withinDays = 3): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT c.id, c.full_name, c.phone, c.email, i.invoice_number, i.due_date, (i.total - i.amount_paid) AS balance
             FROM invoices i
             INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.status IN ('unpaid', 'partial', 'overdue')
               AND i.due_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL :days DAY)"
        );
        $stmt->execute(['days' => $withinDays]);
        return $stmt->fetchAll();
    }

    // -------------------------------------------------------------
    // Backup tasks (run separately — typically nightly, off-peak)
    // -------------------------------------------------------------

    /**
     * @return array{database: array{success: bool, message: string}, routers: array{attempted: int, succeeded: int}}
     */
    public function runBackups(): array
    {
        $database = $this->backupDatabase();
        $routers = $this->backupAllRouters();

        Logger::log(null, 'scheduler_backup', 'scheduler', json_encode([
            'database_success' => $database['success'],
            'routers_attempted' => $routers['attempted'],
            'routers_succeeded' => $routers['succeeded'],
        ]));

        return ['database' => $database, 'routers' => $routers];
    }

    /**
     * Runs mysqldump via shell_exec if available. Shared hosts vary a lot
     * in whether exec()-family functions are enabled — this fails soft
     * with a clear message rather than fataling if they're disabled.
     *
     * @return array{success: bool, message: string, file?: string}
     */
    public function backupDatabase(): array
    {
        if (!function_exists('shell_exec') || !function_exists('exec')) {
            return ['success' => false, 'message' => 'shell_exec()/exec() are disabled on this host — database backups need to be taken another way (e.g. cPanel\'s own backup tool, or phpMyAdmin export).'];
        }

        $dbConfig = require ROOT_PATH . '/config/database.php';
        $backupDir = ROOT_PATH . '/backups';

        if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
            return ['success' => false, 'message' => 'Could not create the backups directory.'];
        }

        $filename = 'db-' . date('Ymd-His') . '.sql';
        $filepath = $backupDir . '/' . $filename;

        // Password via a temp option file rather than the command line, so
        // it never shows up in `ps aux` or shell history.
        $optionFile = tempnam(sys_get_temp_dir(), 'isp_db_');
        file_put_contents($optionFile, sprintf(
            "[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n",
            $dbConfig['user'],
            $dbConfig['pass'],
            $dbConfig['host'],
            $dbConfig['port']
        ));
        chmod($optionFile, 0600);

        $command = sprintf(
            'mysqldump --defaults-extra-file=%s %s > %s 2>&1',
            escapeshellarg($optionFile),
            escapeshellarg($dbConfig['name']),
            escapeshellarg($filepath)
        );

        exec($command, $outputLines, $exitCode);
        @unlink($optionFile);

        if ($exitCode !== 0 || !is_file($filepath) || filesize($filepath) === 0) {
            @unlink($filepath);
            return ['success' => false, 'message' => 'mysqldump failed: ' . implode(' ', $outputLines)];
        }

        $fileSize = filesize($filepath);

        $stmt = $this->db->prepare(
            'INSERT INTO backups (type, file_path, file_size, status) VALUES ("database", :path, :size, "success")'
        );
        $stmt->execute(['path' => 'backups/' . $filename, 'size' => $fileSize]);

        return ['success' => true, 'message' => "Database backed up to backups/$filename.", 'file' => $filename];
    }

    /**
     * Triggers a config backup (Router::triggerBackup — saved on the
     * router itself, see the Module 8 notes on why this doesn't also
     * download the file automatically) for every router in the system.
     *
     * @return array{attempted: int, succeeded: int}
     */
    public function backupAllRouters(): array
    {
        $routerModel = new Router();
        $routers = $routerModel->all();

        $succeeded = 0;
        foreach ($routers as $router) {
            $result = $routerModel->triggerBackup((int) $router['id']);
            if ($result['success']) {
                $succeeded++;
                $stmt = $this->db->prepare(
                    'INSERT INTO backups (type, router_id, file_path, status) VALUES ("router_config", :router_id, :path, "success")'
                );
                $stmt->execute(['router_id' => $router['id'], 'path' => $result['filename'] ?? '']);
            } else {
                $stmt = $this->db->prepare(
                    'INSERT INTO backups (type, router_id, file_path, status) VALUES ("router_config", :router_id, "", "failed")'
                );
                $stmt->execute(['router_id' => $router['id']]);
            }
        }

        return ['attempted' => count($routers), 'succeeded' => $succeeded];
    }
}
