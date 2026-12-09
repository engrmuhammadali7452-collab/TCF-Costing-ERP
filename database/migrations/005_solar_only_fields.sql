-- =====================================================================
--  Migration 005: Solar Only projects — same project details as the Excel sheet
--  Unit ID, Programme, Unit Configuration. One Contractor / Supplier name (project level),
--  one year column (Build Year = the year used for the Solar budget).
-- =====================================================================
ALTER TABLE solar_projects ADD COLUMN unit_id VARCHAR(60) NULL AFTER id;
ALTER TABLE solar_projects ADD COLUMN programme VARCHAR(80) NULL AFTER region;
ALTER TABLE solar_projects ADD COLUMN unit_config VARCHAR(80) NULL AFTER programme;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_a','solar_project','unit_id'),('section_a','solar_project','programme'),('section_a','solar_project','unit_config');
DELETE FROM field_permissions WHERE entity = 'solar_bill' AND field_name = 'supplier_name';
