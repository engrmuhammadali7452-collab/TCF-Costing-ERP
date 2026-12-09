-- =====================================================================
--  Migration 022:
--  1. Abbas (Section C) receives every bill: HO Receiving / Handover on Material, OFM and Solar bills move from D / F to C
--  2. PR No. on New Projects consultancy bills (Section B)
--  3. Scan ID after Submission in Finance (B: New Projects / Solar / Solar Only; E: R&M and Opex claims)
--  4. ERP No. on every bill: FY-Section-Type-Serial, e.g. 2627-NP-RB-00045 (serial runs across all bills of the year)
-- =====================================================================
DELETE FROM field_permissions WHERE role = 'section_d' AND entity = 'mat_bill' AND field_name IN ('ho_receiving_date','handover_date');
DELETE FROM field_permissions WHERE role = 'section_f' AND entity = 'solar_bill' AND field_name IN ('ho_receiving_date','handover_date');
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_c','mat_bill','ho_receiving_date'),('section_c','mat_bill','handover_date'),
 ('section_c','solar_bill','ho_receiving_date'),('section_c','solar_bill','handover_date'),
 ('section_b','bill','pr_no'),
 ('section_b','bill','scan_id'),('section_b','mat_bill','scan_id'),('section_b','solar_bill','scan_id'),
 ('section_e','maint_bill','scan_id'),('section_e','opex_claim','scan_id');
ALTER TABLE bills ADD COLUMN pr_no VARCHAR(60) NULL AFTER invoice_ref;
ALTER TABLE bills ADD COLUMN scan_id VARCHAR(60) NULL AFTER submission_date;
ALTER TABLE maint_bills ADD COLUMN scan_id VARCHAR(60) NULL AFTER submission_date;
ALTER TABLE solar_project_bills ADD COLUMN scan_id VARCHAR(60) NULL AFTER submission_date;
ALTER TABLE opex_claims ADD COLUMN scan_id VARCHAR(60) NULL AFTER submission_date;
ALTER TABLE bills ADD COLUMN erp_no VARCHAR(30) NULL, ADD UNIQUE KEY uq_bill_erp (erp_no);
ALTER TABLE maint_bills ADD COLUMN erp_no VARCHAR(30) NULL, ADD UNIQUE KEY uq_mbill_erp (erp_no);
ALTER TABLE solar_project_bills ADD COLUMN erp_no VARCHAR(30) NULL, ADD UNIQUE KEY uq_sbill_erp (erp_no);
ALTER TABLE opex_claims ADD COLUMN erp_no VARCHAR(30) NULL, ADD UNIQUE KEY uq_claim_erp (erp_no);
CREATE TABLE IF NOT EXISTS erp_counters (fy CHAR(4) NOT NULL PRIMARY KEY, last_no INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB;
INSERT IGNORE INTO erp_counters (fy, last_no) VALUES ('2627', 0);
SET @n := (SELECT last_no FROM erp_counters WHERE fy = '2627');
UPDATE bills SET erp_no = CONCAT('2627-NP-', ELT(FIELD(bill_type,'running','final','material','ofm','consultancy','retention'),'RB','FB','MB','OF','CB','RT'), '-', LPAD(@n := @n + 1, 5, '0')) WHERE erp_no IS NULL AND bill_type NOT IN ('solar','solar_final') ORDER BY id;
UPDATE bills SET erp_no = CONCAT('2627-SL-', IF(bill_type = 'solar', 'SB', 'SF'), '-', LPAD(@n := @n + 1, 5, '0')) WHERE erp_no IS NULL AND bill_type IN ('solar','solar_final') ORDER BY id;
UPDATE solar_project_bills SET erp_no = CONCAT('2627-SL-', IF(bill_type = 'solar', 'SB', 'SF'), '-', LPAD(@n := @n + 1, 5, '0')) WHERE erp_no IS NULL ORDER BY id;
UPDATE maint_bills SET erp_no = CONCAT('2627-RM-', ELT(FIELD(bill_type,'running','final','material','ofm','consultancy','solar_maint'),'RB','FB','MB','OF','CB','SM'), '-', LPAD(@n := @n + 1, 5, '0')) WHERE erp_no IS NULL ORDER BY id;
UPDATE opex_claims SET erp_no = CONCAT('2627-OX-CL-', LPAD(@n := @n + 1, 5, '0')) WHERE erp_no IS NULL ORDER BY id;
UPDATE erp_counters SET last_no = @n WHERE fy = '2627';
