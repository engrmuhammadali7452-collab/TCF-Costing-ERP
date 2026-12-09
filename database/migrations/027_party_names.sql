-- =====================================================================
--  Migration 027: who is paid on which bill. Nothing is deleted.
--    Contractor Name       -> building works (Running and Final bills)
--    Material Supplier     -> Material bills
--    OFM Supplier (new)    -> OFM bills
--    Consultant (new)      -> Consultancy bills
--    Solar Contractor (new)-> Solar bills
--  New name boxes on New Projects and R&M projects; filled from the names already typed on the bills.
-- =====================================================================
ALTER TABLE projects ADD COLUMN ofm_supplier_name VARCHAR(160) NULL AFTER supplier_name;
ALTER TABLE projects ADD COLUMN consultant_name VARCHAR(160) NULL AFTER ofm_supplier_name;
ALTER TABLE projects ADD COLUMN solar_contractor_name VARCHAR(160) NULL AFTER consultant_name;
ALTER TABLE maint_projects ADD COLUMN ofm_supplier_name VARCHAR(160) NULL;
ALTER TABLE maint_projects ADD COLUMN consultant_name VARCHAR(160) NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_a','project','ofm_supplier_name'),('section_a','project','consultant_name'),('section_f','project','solar_contractor_name'),
 ('section_d','maint_project','ofm_supplier_name'),('section_d','maint_project','consultant_name');
UPDATE projects SET consultant_name = contractor_name, contractor_name = NULL WHERE non_budgeted = 1 AND consultant_name IS NULL AND contractor_name IS NOT NULL;
UPDATE projects p SET p.ofm_supplier_name = (SELECT b.supplier_name FROM bills b WHERE b.project_id = p.id AND b.bill_type = 'ofm' AND b.supplier_name IS NOT NULL AND b.supplier_name <> '' ORDER BY b.seq_no DESC LIMIT 1) WHERE p.ofm_supplier_name IS NULL;
UPDATE projects p SET p.consultant_name = (SELECT b.supplier_name FROM bills b WHERE b.project_id = p.id AND b.bill_type = 'consultancy' AND b.supplier_name IS NOT NULL AND b.supplier_name <> '' ORDER BY b.seq_no DESC LIMIT 1) WHERE p.consultant_name IS NULL;
UPDATE projects p SET p.solar_contractor_name = (SELECT b.supplier_name FROM bills b WHERE b.project_id = p.id AND b.bill_type IN ('solar','solar_final') AND b.supplier_name IS NOT NULL AND b.supplier_name <> '' ORDER BY b.id DESC LIMIT 1) WHERE p.solar_contractor_name IS NULL;
UPDATE maint_projects p SET p.ofm_supplier_name = (SELECT b.supplier_name FROM maint_bills b WHERE b.maint_project_id = p.id AND b.bill_type = 'ofm' AND b.supplier_name IS NOT NULL AND b.supplier_name <> '' ORDER BY b.seq_no DESC LIMIT 1) WHERE p.ofm_supplier_name IS NULL;
UPDATE maint_projects p SET p.consultant_name = (SELECT b.supplier_name FROM maint_bills b WHERE b.maint_project_id = p.id AND b.bill_type = 'consultancy' AND b.supplier_name IS NOT NULL AND b.supplier_name <> '' ORDER BY b.seq_no DESC LIMIT 1) WHERE p.consultant_name IS NULL;
