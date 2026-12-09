-- =====================================================================
--  Migration 010: Management role (4 dashboards only), Additional Donor Amount Received
-- =====================================================================
ALTER TABLE users MODIFY role ENUM('admin','section_a','section_b','section_c','section_d','section_e','section_f','viewer','management') NOT NULL DEFAULT 'viewer';
ALTER TABLE projects ADD COLUMN additional_donor_received DECIMAL(15,2) NULL AFTER donor_commitment;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_a','project','additional_donor_received');
