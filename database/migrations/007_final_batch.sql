-- =====================================================================
--  Migration 007: final batch before go-live
--  * Opex advance recovery by % on each claim (blank = 0)
--  * New Projects Material / OFM bills: HO Receiving + Handover by Section D
--  * Import only selected parts of the workbook (options per import)
-- =====================================================================
ALTER TABLE opex_claims ADD COLUMN recovery_pct DECIMAL(7,4) NULL AFTER amount;
ALTER TABLE import_batches ADD COLUMN options_json TEXT NULL AFTER summary_json;
ALTER TABLE field_permissions MODIFY entity ENUM('project','bill','advance','maint_project','maint_bill','opex_claim','opex_advance','opex_staff','solar_project','solar_bill','mat_bill') NOT NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_e','opex_claim','recovery_pct'),
 ('section_d','mat_bill','ho_receiving_date'),('section_d','mat_bill','handover_date'),
 ('section_b','mat_bill','supplier_name'),('section_b','mat_bill','invoice_date'),('section_b','mat_bill','invoice_ref'),
 ('section_b','mat_bill','submission_date'),('section_b','mat_bill','payment_date'),('section_b','mat_bill','workdone_amount'),
 ('section_b','mat_bill','remarks');
