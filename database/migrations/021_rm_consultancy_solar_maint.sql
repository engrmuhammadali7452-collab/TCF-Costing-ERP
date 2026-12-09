-- Migration 021: School Building R&M — Consultancy bills (Special Projects, with PR No.) and Solar Maintenance bills (Solar maintenance head, like running bills)
ALTER TABLE maint_bills MODIFY bill_type ENUM('running','final','material','ofm','consultancy','solar_maint') NOT NULL;
ALTER TABLE maint_bills ADD COLUMN pr_no VARCHAR(60) NULL AFTER invoice_ref;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_e','maint_bill','pr_no');
