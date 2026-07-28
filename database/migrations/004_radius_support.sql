-- Migration 004: adds RADIUS support — acct_session_id on sessions_log
-- (to correlate Start/Interim-Update/Stop accounting packets) and a new
-- radius_auth_logs table for visibility into auth decisions.
--
-- Run this ONLY if you already imported database/isp.sql before this
-- feature. Fresh installs get these automatically from isp.sql.
--
--   mysql -u root -p isp_billing < database/migrations/004_radius_support.sql

ALTER TABLE `sessions_log`
    ADD COLUMN IF NOT EXISTS `acct_session_id` VARCHAR(64) DEFAULT NULL AFTER `session_type`,
    ADD INDEX IF NOT EXISTS `idx_sessions_acct` (`acct_session_id`);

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
