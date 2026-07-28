-- =====================================================================
-- ISP Billing and Network Management System
-- Database Schema
-- Engine: InnoDB | Charset: utf8mb4
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `isp_billing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `isp_billing`;

-- =====================================================================
-- ROLES & PERMISSIONS (RBAC)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `slug` VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `permissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `module` VARCHAR(50) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `role_permissions` (
    `role_id` INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- USERS (staff accounts: Super Admin, Administrator, Cashier, Technician)
-- Customer portal logins are kept separately in `customers` to keep
-- staff and customer authentication domains isolated.
-- =====================================================================

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_id` INT UNSIGNED NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `phone` VARCHAR(20) DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `avatar` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
    `remember_token` VARCHAR(100) DEFAULT NULL,
    `password_reset_token` VARCHAR(100) DEFAULT NULL,
    `password_reset_expires` DATETIME DEFAULT NULL,
    `last_login_at` DATETIME DEFAULT NULL,
    `last_login_ip` VARCHAR(45) DEFAULT NULL,
    `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE RESTRICT,
    INDEX `idx_users_role` (`role_id`),
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `user_sessions` (
    `id` VARCHAR(128) PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `payload` TEXT,
    `last_activity` INT UNSIGNED NOT NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_sessions_user` (`user_id`)
) ENGINE=InnoDB;

-- =====================================================================
-- PACKAGES
-- =====================================================================

CREATE TABLE IF NOT EXISTS `packages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `type` ENUM('pppoe','hotspot','both') NOT NULL DEFAULT 'pppoe',
    `download_speed` INT UNSIGNED NOT NULL COMMENT 'Mbps',
    `upload_speed` INT UNSIGNED NOT NULL COMMENT 'Mbps',
    `burst_download` INT UNSIGNED DEFAULT NULL COMMENT 'Mbps',
    `burst_upload` INT UNSIGNED DEFAULT NULL COMMENT 'Mbps',
    `data_limit_gb` INT UNSIGNED DEFAULT NULL COMMENT 'NULL = unlimited',
    `fup_speed_mbps` INT UNSIGNED DEFAULT NULL COMMENT 'throttled speed after FUP',
    `validity_days` INT UNSIGNED NOT NULL DEFAULT 30,
    `price` DECIMAL(10,2) NOT NULL,
    `vat_percent` DECIMAL(5,2) NOT NULL DEFAULT 16.00,
    `mikrotik_profile` VARCHAR(100) DEFAULT NULL,
    `description` TEXT,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================================
-- ROUTERS (MikroTik)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `routers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `api_port` INT UNSIGNED NOT NULL DEFAULT 8728,
    `username` VARCHAR(100) NOT NULL,
    `password_encrypted` VARCHAR(255) NOT NULL,
    `use_ssl` TINYINT(1) NOT NULL DEFAULT 0,
    `location` VARCHAR(150) DEFAULT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('online','offline','unknown') NOT NULL DEFAULT 'unknown',
    `last_seen_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `router_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `router_id` INT UNSIGNED NOT NULL,
    `action` VARCHAR(100) NOT NULL,
    `message` TEXT,
    `status` ENUM('success','failed') NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`router_id`) REFERENCES `routers`(`id`) ON DELETE CASCADE,
    INDEX `idx_router_logs_router` (`router_id`)
) ENGINE=InnoDB;

-- =====================================================================
-- CUSTOMERS
-- =====================================================================

CREATE TABLE IF NOT EXISTS `customers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `account_number` VARCHAR(20) NOT NULL UNIQUE,
    `full_name` VARCHAR(150) NOT NULL,
    `national_id` VARCHAR(30) DEFAULT NULL,
    `email` VARCHAR(150) DEFAULT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `alt_phone` VARCHAR(20) DEFAULT NULL,
    `address` VARCHAR(255) DEFAULT NULL,
    `gps_lat` DECIMAL(10,7) DEFAULT NULL,
    `gps_lng` DECIMAL(10,7) DEFAULT NULL,
    `photo` VARCHAR(255) DEFAULT NULL,
    `package_id` INT UNSIGNED DEFAULT NULL,
    `router_id` INT UNSIGNED DEFAULT NULL,
    `connection_type` ENUM('pppoe','hotspot') NOT NULL DEFAULT 'pppoe',
    `pppoe_username` VARCHAR(100) DEFAULT NULL,
    `pppoe_password_encrypted` VARCHAR(255) DEFAULT NULL,
    `mac_address` VARCHAR(20) DEFAULT NULL,
    `installation_date` DATE DEFAULT NULL,
    `expiry_date` DATE DEFAULT NULL,
    `balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('active','suspended','pending','expired') NOT NULL DEFAULT 'pending',
    `portal_password_hash` VARCHAR(255) DEFAULT NULL,
    `notes` TEXT,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`package_id`) REFERENCES `packages`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`router_id`) REFERENCES `routers`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_customers_status` (`status`),
    INDEX `idx_customers_expiry` (`expiry_date`),
    INDEX `idx_customers_phone` (`phone`)
) ENGINE=InnoDB;

-- =====================================================================
-- INVOICES & PAYMENTS
-- =====================================================================

CREATE TABLE IF NOT EXISTS `invoices` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `invoice_number` VARCHAR(30) NOT NULL UNIQUE,
    `customer_id` INT UNSIGNED NOT NULL,
    `package_id` INT UNSIGNED DEFAULT NULL,
    `subtotal` DECIMAL(10,2) NOT NULL,
    `vat_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `late_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `total` DECIMAL(10,2) NOT NULL,
    `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `type` ENUM('recurring','manual') NOT NULL DEFAULT 'recurring',
    `status` ENUM('unpaid','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid',
    `issue_date` DATE NOT NULL,
    `due_date` DATE NOT NULL,
    `notes` TEXT,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`package_id`) REFERENCES `packages`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_invoices_customer` (`customer_id`),
    INDEX `idx_invoices_status` (`status`),
    INDEX `idx_invoices_due` (`due_date`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `payments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `receipt_number` VARCHAR(30) NOT NULL UNIQUE,
    `invoice_id` INT UNSIGNED DEFAULT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `method` ENUM('cash','bank','card','paypal','stripe','mpesa','airtel_money','manual') NOT NULL,
    `reference` VARCHAR(150) DEFAULT NULL COMMENT 'gateway transaction id / mpesa receipt',
    `status` ENUM('pending','completed','failed','reversed') NOT NULL DEFAULT 'pending',
    `received_by` INT UNSIGNED DEFAULT NULL,
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`received_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_payments_customer` (`customer_id`),
    INDEX `idx_payments_method` (`method`),
    INDEX `idx_payments_status` (`status`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mpesa_transactions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `payment_id` INT UNSIGNED DEFAULT NULL,
    `customer_id` INT UNSIGNED DEFAULT NULL,
    `invoice_id` INT UNSIGNED DEFAULT NULL,
    `checkout_request_id` VARCHAR(100) NOT NULL UNIQUE,
    `merchant_request_id` VARCHAR(100) DEFAULT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `mpesa_receipt` VARCHAR(30) DEFAULT NULL,
    `result_code` INT DEFAULT NULL,
    `result_desc` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
    `raw_callback` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE SET NULL,
    INDEX `idx_mpesa_status` (`status`)
) ENGINE=InnoDB;

-- =====================================================================
-- PPPoE / HOTSPOT SESSION TRACKING
-- =====================================================================

CREATE TABLE IF NOT EXISTS `sessions_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED NOT NULL,
    `router_id` INT UNSIGNED NOT NULL,
    `session_type` ENUM('pppoe','hotspot') NOT NULL,
    `acct_session_id` VARCHAR(64) DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `mac_address` VARCHAR(20) DEFAULT NULL,
    `uptime_seconds` INT UNSIGNED DEFAULT NULL,
    `bytes_in` BIGINT UNSIGNED DEFAULT NULL,
    `bytes_out` BIGINT UNSIGNED DEFAULT NULL,
    `started_at` DATETIME NOT NULL,
    `ended_at` DATETIME DEFAULT NULL,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`router_id`) REFERENCES `routers`(`id`) ON DELETE CASCADE,
    INDEX `idx_sessions_customer` (`customer_id`),
    INDEX `idx_sessions_active` (`ended_at`),
    INDEX `idx_sessions_acct` (`acct_session_id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `hotspot_vouchers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(20) NOT NULL UNIQUE,
    `package_id` INT UNSIGNED NOT NULL,
    `router_id` INT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED DEFAULT NULL,
    `payment_id` INT UNSIGNED DEFAULT NULL,
    `validity_days` INT UNSIGNED DEFAULT NULL,
    `status` ENUM('unused','used','expired') NOT NULL DEFAULT 'unused',
    `used_by_mac` VARCHAR(20) DEFAULT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`package_id`) REFERENCES `packages`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`router_id`) REFERENCES `routers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_voucher_status` (`status`)
) ENGINE=InnoDB;

-- =====================================================================
-- SUPPORT TICKETS
-- =====================================================================

CREATE TABLE IF NOT EXISTS `support_tickets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_number` VARCHAR(20) NOT NULL UNIQUE,
    `customer_id` INT UNSIGNED NOT NULL,
    `assigned_technician_id` INT UNSIGNED DEFAULT NULL,
    `category` ENUM('installation','repair','maintenance','other') NOT NULL DEFAULT 'other',
    `subject` VARCHAR(200) NOT NULL,
    `description` TEXT NOT NULL,
    `screenshot` VARCHAR(255) DEFAULT NULL,
    `priority` ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    `status` ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
    `gps_lat` DECIMAL(10,7) DEFAULT NULL,
    `gps_lng` DECIMAL(10,7) DEFAULT NULL,
    `completion_notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`assigned_technician_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_tickets_status` (`status`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `ticket_replies` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `author_type` ENUM('customer','staff') NOT NULL,
    `author_id` INT UNSIGNED NOT NULL,
    `message` TEXT NOT NULL,
    `attachment` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- NOTIFICATIONS, SMS & EMAIL LOGS
-- =====================================================================

CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `customer_id` INT UNSIGNED DEFAULT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` VARCHAR(500) NOT NULL,
    `type` VARCHAR(50) DEFAULT 'general',
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    INDEX `idx_notifications_user` (`user_id`, `is_read`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `sms_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED DEFAULT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `message` VARCHAR(500) NOT NULL,
    `type` VARCHAR(50) NOT NULL COMMENT 'invoice, payment, reminder, welcome, suspension, activation',
    `provider` VARCHAR(50) DEFAULT NULL,
    `status` ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
    `provider_response` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
    INDEX `idx_sms_status` (`status`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `email_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED DEFAULT NULL,
    `to_email` VARCHAR(150) NOT NULL,
    `subject` VARCHAR(200) NOT NULL,
    `type` VARCHAR(50) NOT NULL COMMENT 'invoice, receipt, activation, reminder, welcome, forgot_password',
    `status` ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
    `error_message` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
    INDEX `idx_email_status` (`status`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `radius_auth_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL,
    `result` ENUM('accept','reject') NOT NULL,
    `reason` VARCHAR(255) DEFAULT NULL,
    `nas_ip` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_radius_username` (`username`),
    INDEX `idx_radius_result` (`result`)
) ENGINE=InnoDB;

-- =====================================================================
-- ACTIVITY / AUDIT LOGS
-- =====================================================================

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `module` VARCHAR(50) NOT NULL,
    `description` VARCHAR(500) DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_activity_user` (`user_id`),
    INDEX `idx_activity_module` (`module`)
) ENGINE=InnoDB;

-- =====================================================================
-- SETTINGS & BACKUPS
-- =====================================================================

CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT,
    `group_name` VARCHAR(50) NOT NULL DEFAULT 'general',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `backups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `type` ENUM('database','router_config') NOT NULL,
    `router_id` INT UNSIGNED DEFAULT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `file_size` BIGINT UNSIGNED DEFAULT NULL,
    `status` ENUM('success','failed') NOT NULL DEFAULT 'success',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`router_id`) REFERENCES `routers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- VIEWS
-- =====================================================================

CREATE OR REPLACE VIEW `v_customer_overview` AS
SELECT
    c.id, c.account_number, c.full_name, c.phone, c.status, c.expiry_date,
    p.name AS package_name, p.price AS package_price,
    r.name AS router_name
FROM customers c
LEFT JOIN packages p ON p.id = c.package_id
LEFT JOIN routers r ON r.id = c.router_id;

CREATE OR REPLACE VIEW `v_revenue_daily` AS
SELECT DATE(created_at) AS payment_date, method, SUM(amount) AS total_amount, COUNT(*) AS payment_count
FROM payments
WHERE status = 'completed'
GROUP BY DATE(created_at), method;

-- =====================================================================
-- TRIGGERS
-- =====================================================================

DROP TRIGGER IF EXISTS `trg_invoice_status_after_payment`;

DELIMITER $$

CREATE TRIGGER `trg_invoice_status_after_payment`
AFTER INSERT ON `payments`
FOR EACH ROW
BEGIN
    IF NEW.status = 'completed' AND NEW.invoice_id IS NOT NULL THEN
        UPDATE invoices
        SET amount_paid = amount_paid + NEW.amount,
            status = CASE
                WHEN (amount_paid + NEW.amount) >= total THEN 'paid'
                WHEN (amount_paid + NEW.amount) > 0 THEN 'partial'
                ELSE status
            END
        WHERE id = NEW.invoice_id;
    END IF;
END$$

DELIMITER ;

-- =====================================================================
-- STORED PROCEDURES
-- =====================================================================

DROP PROCEDURE IF EXISTS `sp_suspend_expired_customers`;
DROP PROCEDURE IF EXISTS `sp_customer_dashboard_counts`;

DELIMITER $$

CREATE PROCEDURE `sp_suspend_expired_customers`()
BEGIN
    UPDATE customers
    SET status = 'expired'
    WHERE status = 'active' AND expiry_date IS NOT NULL AND expiry_date < CURDATE();
END$$

CREATE PROCEDURE `sp_customer_dashboard_counts`()
BEGIN
    SELECT
        (SELECT COUNT(*) FROM customers) AS total_customers,
        (SELECT COUNT(*) FROM customers WHERE status = 'active') AS active_users,
        (SELECT COUNT(*) FROM customers WHERE status = 'suspended') AS suspended_users,
        (SELECT COUNT(*) FROM customers WHERE status = 'expired') AS expired_users,
        (SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed' AND DATE(created_at) = CURDATE()) AS today_revenue,
        (SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())) AS monthly_revenue,
        (SELECT COUNT(*) FROM routers WHERE status = 'online') AS routers_connected;
END$$

DELIMITER ;

-- =====================================================================
-- SEED DATA: Roles & Permissions
-- =====================================================================

INSERT IGNORE INTO `roles` (`name`, `slug`, `description`) VALUES
('Super Admin', 'super_admin', 'Full unrestricted access to the system'),
('Administrator', 'administrator', 'Manage customers, billing, routers and reports'),
('Cashier', 'cashier', 'Manage payments, invoices and receipts'),
('Technician', 'technician', 'Handle installations and support tickets'),
('Customer', 'customer', 'Customer self-service portal access');

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `group_name`) VALUES
('company_name', 'Your ISP Name', 'company'),
('company_logo', '', 'company'),
('currency', 'KES', 'company'),
('timezone', 'Africa/Nairobi', 'company'),
('invoice_prefix', 'INV-', 'billing'),
('receipt_prefix', 'RCT-', 'billing'),
('vat_percent', '16', 'billing'),
('theme_mode', 'light', 'ui');

SET FOREIGN_KEY_CHECKS = 1;
