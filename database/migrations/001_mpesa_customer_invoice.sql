-- Migration 001: link M-Pesa transactions back to the customer/invoice
-- that initiated the STK Push. Needed for the M-Pesa Daraja Integration
-- module (Module 7) — the Safaricom callback only gives us phone/amount/
-- receipt, so we need to have already stored which customer and invoice
-- the push was for at the time we requested it.
--
-- Run this ONLY if you already imported database/isp.sql before Module 7.
-- Fresh installs get these columns automatically from isp.sql and should
-- NOT run this file (it will error on the duplicate columns).
--
--   mysql -u root -p isp_billing < database/migrations/001_mpesa_customer_invoice.sql

ALTER TABLE `mpesa_transactions`
    ADD COLUMN IF NOT EXISTS `customer_id` INT UNSIGNED DEFAULT NULL AFTER `payment_id`,
    ADD COLUMN IF NOT EXISTS `invoice_id` INT UNSIGNED DEFAULT NULL AFTER `customer_id`;

-- Adding a foreign key has no IF NOT EXISTS equivalent, so guard it with a
-- quick existence check instead — re-running this file won't error if the
-- constraint is already there.
SET @fk_customer_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'mpesa_transactions' AND CONSTRAINT_NAME = 'fk_mpesa_customer'
);
SET @fk_invoice_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'mpesa_transactions' AND CONSTRAINT_NAME = 'fk_mpesa_invoice'
);

SET @add_fk_customer = IF(@fk_customer_exists = 0,
    'ALTER TABLE `mpesa_transactions` ADD CONSTRAINT `fk_mpesa_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @add_fk_customer;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_fk_invoice = IF(@fk_invoice_exists = 0,
    'ALTER TABLE `mpesa_transactions` ADD CONSTRAINT `fk_mpesa_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @add_fk_invoice;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
