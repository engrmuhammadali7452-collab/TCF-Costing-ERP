-- =====================================================================
--  Migration 063: SRB / PRA sales tax calculation on contractor bills (New Projects Running / Escalation / Final, R&M Running / Final).
--  Each bill keeps its own treatment: authority, registration, method (Straight / Reverse), rate, gross typed (Reverse),
--  share of the tax withheld by TCF, the suggested method, and Admin's approval. Bills without a treatment work as before.
--  Contractor List: tax registration status and "active-taxpayer company" (PRA: no withholding from active companies).
--  Settings (Admin): rates, withheld shares, regions of each authority. Nothing in the existing bills is changed.
-- =====================================================================
ALTER TABLE contractors ADD COLUMN tax_status VARCHAR(8) NULL, ADD COLUMN active_company TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE bills ADD COLUMN st_auth VARCHAR(5) NULL, ADD COLUMN st_reg CHAR(1) NULL, ADD COLUMN st_method CHAR(1) NULL, ADD COLUMN st_rate DECIMAL(9,5) NULL, ADD COLUMN st_gross DECIMAL(15,2) NULL,
  ADD COLUMN st_wh_pct DECIMAL(9,5) NULL, ADD COLUMN st_suggested CHAR(1) NULL, ADD COLUMN st_ok_by INT UNSIGNED NULL, ADD COLUMN st_ok_at DATETIME NULL;
ALTER TABLE maint_bills ADD COLUMN st_auth VARCHAR(5) NULL, ADD COLUMN st_reg CHAR(1) NULL, ADD COLUMN st_method CHAR(1) NULL, ADD COLUMN st_rate DECIMAL(9,5) NULL, ADD COLUMN st_gross DECIMAL(15,2) NULL,
  ADD COLUMN st_wh_pct DECIMAL(9,5) NULL, ADD COLUMN st_suggested CHAR(1) NULL, ADD COLUMN st_ok_by INT UNSIGNED NULL, ADD COLUMN st_ok_at DATETIME NULL;
INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
  ('st_rate_srb', '8', 'Sales tax: SRB (Sindh) rate % on contractor bills'),
  ('st_rate_pra', '16', 'Sales tax: PRA (Punjab) rate % on contractor bills'),
  ('st_wh_srb_reg', '20', 'Sales tax: % of the SRB withheld by TCF - SRB-registered contractor (1/5 = 20)'),
  ('st_wh_srb_unreg', '100', 'Sales tax: % of the SRB withheld by TCF - unregistered contractor (whole = 100)'),
  ('st_wh_pra_reg', '100', 'Sales tax: % of the PRA withheld by TCF - PRA-registered contractor'),
  ('st_wh_pra_unreg', '100', 'Sales tax: % of the PRA withheld by TCF - unregistered contractor'),
  ('st_wh_pra_company', '0', 'Sales tax: % of the PRA withheld by TCF - PRA-registered active-taxpayer company (ticked in the Contractor List)'),
  ('st_regions_srb', 'Lower Sindh, Upper Sindh, South, PS-South, South-west, South West', 'Sales tax: regions under SRB (comma separated) - default authority on a bill'),
  ('st_regions_pra', 'North Punjab, GP Northern Punjab, GP Central Punjab, South Punjab', 'Sales tax: regions under PRA (comma separated) - default authority on a bill'),
  ('st_regions_na', '', 'Sales tax: regions with no SRB / PRA (comma separated); other regions: chosen on the bill (North, North-west and Central mix provinces)');
