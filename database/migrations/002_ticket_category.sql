-- Migration 002: adds a `category` column to support_tickets
-- (installation/repair/maintenance/other), used by the Support Ticket
-- System / Technician Portal module (Module 12) for job triage.
--
-- Run this ONLY if you already imported database/isp.sql before Module 12.
-- Fresh installs get this column automatically from isp.sql.
--
--   mysql -u root -p isp_billing < database/migrations/002_ticket_category.sql

ALTER TABLE `support_tickets`
    ADD COLUMN IF NOT EXISTS `category` ENUM('installation','repair','maintenance','other') NOT NULL DEFAULT 'other' AFTER `assigned_technician_id`;
