-- =====================================================================
--  Migration 006: Section F (pink) — all solar entries that were with Section A or C
-- =====================================================================
ALTER TABLE users MODIFY role ENUM('admin','section_a','section_b','section_c','section_d','section_e','section_f','viewer') NOT NULL DEFAULT 'viewer';
ALTER TABLE field_permissions MODIFY role ENUM('section_a','section_b','section_c','section_d','section_e','section_f') NOT NULL;
DELETE FROM field_permissions WHERE role = 'section_a' AND entity = 'project' AND field_name IN ('solar_build_year_id','solar_requisition','solar_awarded');
DELETE FROM field_permissions WHERE role IN ('section_a','section_c') AND entity IN ('solar_project','solar_bill');
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_f','project','solar_build_year_id'),('section_f','project','solar_requisition'),('section_f','project','solar_awarded'),
 ('section_f','solar_bill','supplier_name'),('section_f','solar_bill','ho_receiving_date'),('section_f','solar_bill','handover_date'),
 ('section_f','solar_project','unit_id'),('section_f','solar_project','name'),('section_f','solar_project','contractor_name'),
 ('section_f','solar_project','solar_build_year'),('section_f','solar_project','region'),('section_f','solar_project','programme'),
 ('section_f','solar_project','unit_config'),('section_f','solar_project','solar_requisition'),('section_f','solar_project','solar_awarded');
DELETE FROM field_permissions WHERE role = 'section_b' AND entity = 'solar_bill' AND field_name = 'supplier_name';
