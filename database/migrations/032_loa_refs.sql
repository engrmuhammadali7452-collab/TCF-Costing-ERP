-- =====================================================================
--  Migration 032: New Projects award - LOA reference for each of the two awards (2 LOA): Services and Material Supply. Nothing is deleted.
-- =====================================================================
ALTER TABLE projects ADD COLUMN loa_no_services VARCHAR(80) NULL;
ALTER TABLE projects ADD COLUMN loa_date_services DATE NULL;
ALTER TABLE projects ADD COLUMN loa_no_material VARCHAR(80) NULL;
ALTER TABLE projects ADD COLUMN loa_date_material DATE NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_a','project','loa_no_services'),('section_a','project','loa_date_services'),('section_a','project','loa_no_material'),('section_a','project','loa_date_material');
