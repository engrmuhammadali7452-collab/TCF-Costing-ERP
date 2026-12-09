-- =====================================================================
--  Migration 035: R&M head-only projects (Special Projects, Solar R&M, Regional funds) - each bill carries its own
--  Campus name, Unit ID, School ID and PR No., because the project itself is only the head. Nothing is deleted.
-- =====================================================================
ALTER TABLE maint_bills ADD COLUMN bill_campus VARCHAR(200) NULL;
ALTER TABLE maint_bills ADD COLUMN bill_unit_id VARCHAR(40) NULL;
ALTER TABLE maint_bills ADD COLUMN bill_school_id VARCHAR(40) NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_c','maint_bill','bill_campus'),('section_c','maint_bill','bill_unit_id'),('section_c','maint_bill','bill_school_id'),('section_c','maint_bill','pr_no'),
 ('section_e','maint_bill','bill_campus'),('section_e','maint_bill','bill_unit_id'),('section_e','maint_bill','bill_school_id'),('section_e','maint_bill','pr_no');
