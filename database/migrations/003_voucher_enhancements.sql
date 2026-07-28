-- Migration 003: links hotspot vouchers to whoever purchased them
-- (customer_id, payment_id) and records how long each voucher is valid
-- for. Needed by the Hotspot Voucher / Captive Portal Purchase feature.
--
-- Run this ONLY if you already imported database/isp.sql before this
-- feature. Fresh installs get these columns automatically from isp.sql.
--
--   mysql -u root -p isp_billing < database/migrations/003_voucher_enhancements.sql

ALTER TABLE `hotspot_vouchers`
    ADD COLUMN IF NOT EXISTS `customer_id` INT UNSIGNED DEFAULT NULL AFTER `router_id`,
    ADD COLUMN IF NOT EXISTS `payment_id` INT UNSIGNED DEFAULT NULL AFTER `customer_id`,
    ADD COLUMN IF NOT EXISTS `validity_days` INT UNSIGNED DEFAULT NULL AFTER `payment_id`;

SET @fk_customer_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'hotspot_vouchers' AND CONSTRAINT_NAME = 'fk_voucher_customer'
);
SET @fk_payment_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'hotspot_vouchers' AND CONSTRAINT_NAME = 'fk_voucher_payment'
);

SET @add_fk_customer = IF(@fk_customer_exists = 0,
    'ALTER TABLE `hotspot_vouchers` ADD CONSTRAINT `fk_voucher_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @add_fk_customer;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_fk_payment = IF(@fk_payment_exists = 0,
    'ALTER TABLE `hotspot_vouchers` ADD CONSTRAINT `fk_voucher_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @add_fk_payment;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
