-- =====================================================================
--  Migration 023: Material bills (New Projects) — memo-style details + advance
--  1. New typed fields on material bills (Section B — Irfan): GRN Amount, De-Escalation, Invoice Amount Material,
--     Invoice Amount Transportation, GST %, Escalation / Savings adjustment, GST withheld %, Tax % on material, Tax % on transportation,
--     Advance Recovery %
--  2. Auto-calculated per bill: GST, Invoice with GST (= Workdone), Advance deduction, Amount Payable, GST withheld, taxes, Net Amount
--  3. Material advance (mobilization on material) per project — recovered by Recovery % on each material bill
--  Nothing is deleted. Old material bills (typed Workdone only) stay exactly as they are.
-- =====================================================================
ALTER TABLE advances MODIFY advance_type ENUM('mobilization','solar','material') NOT NULL;
ALTER TABLE bills ADD COLUMN mat_grn_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_deesc_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_material_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_transport_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_gst_pct DECIMAL(7,4) NULL;
ALTER TABLE bills ADD COLUMN mat_esc_adj DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_gst_wh_pct DECIMAL(7,4) NULL;
ALTER TABLE bills ADD COLUMN mat_tax_pct DECIMAL(7,4) NULL;
ALTER TABLE bills ADD COLUMN mat_trans_tax_pct DECIMAL(7,4) NULL;
ALTER TABLE bills ADD COLUMN mat_gst_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_payable DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_gst_wh_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_tax_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_trans_tax_amount DECIMAL(15,2) NULL;
ALTER TABLE bills ADD COLUMN mat_net_amount DECIMAL(15,2) NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_b','mat_bill','mat_grn_amount'),('section_b','mat_bill','mat_deesc_amount'),
 ('section_b','mat_bill','mat_material_amount'),('section_b','mat_bill','mat_transport_amount'),
 ('section_b','mat_bill','mat_gst_pct'),('section_b','mat_bill','mat_esc_adj'),
 ('section_b','mat_bill','mat_gst_wh_pct'),('section_b','mat_bill','mat_tax_pct'),
 ('section_b','mat_bill','mat_trans_tax_pct'),('section_b','mat_bill','recovery_pct');
