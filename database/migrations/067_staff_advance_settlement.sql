-- =====================================================================
--  Migration 067 (v2.67.0): Employee claims & advances — claim category, Advance Code, settlement, refund.
--  ADDITIVE ONLY: new columns on opex_claims and opex_advances, one new table (opex_claim_lines), new field rights.
--  No claim, advance or amount is deleted or changed. Every existing claim stays a Self Expense Claim ('reimb').
--  The OPEX budget formula is not changed: a claim still counts (its verified Amount) when its payment date is entered.
--  A settlement claim with nothing to pay gets its "Payment / settled date" from Section E, so it counts the same way.
-- =====================================================================

-- Claims: category, link to the advance being settled, amount the employee submitted, receipts, leftover choice
ALTER TABLE opex_claims ADD COLUMN claim_type VARCHAR(10) NOT NULL DEFAULT 'reimb';
ALTER TABLE opex_claims ADD COLUMN advance_id INT UNSIGNED NULL;
ALTER TABLE opex_claims ADD COLUMN claimed_amount DECIMAL(15,2) NULL;
ALTER TABLE opex_claims ADD COLUMN docs_count SMALLINT NULL;
ALTER TABLE opex_claims ADD COLUMN settle_final TINYINT(1) NULL;
ALTER TABLE opex_claims ADD KEY idx_claim_adv (advance_id);

-- Advances: request details from Section C, Finance Advance Code, cancel instead of delete
ALTER TABLE opex_advances ADD COLUMN adv_code VARCHAR(40) NULL;
ALTER TABLE opex_advances ADD UNIQUE KEY uq_adv_code (adv_code);
ALTER TABLE opex_advances ADD COLUMN request_date DATE NULL;
ALTER TABLE opex_advances ADD COLUMN requested_amount DECIMAL(15,2) NULL;
ALTER TABLE opex_advances ADD COLUMN purpose VARCHAR(255) NULL;
ALTER TABLE opex_advances ADD COLUMN ho_receiving_date DATE NULL;
ALTER TABLE opex_advances ADD COLUMN cancelled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE opex_advances ADD COLUMN cancel_reason VARCHAR(255) NULL;
ALTER TABLE opex_advances ADD COLUMN cancelled_by INT UNSIGNED NULL;
ALTER TABLE opex_advances ADD COLUMN cancelled_at DATETIME NULL;

-- Expense breakdown under a claim (Section C: date, description, claimed; Section E: verified)
CREATE TABLE IF NOT EXISTS opex_claim_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  line_date DATE NULL,
  description VARCHAR(255) NULL,
  claimed DECIMAL(15,2) NULL,
  verified DECIMAL(15,2) NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  KEY idx_ocl_claim (claim_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Field rights. Abbas (C): category, claim date / details (had no owner before), claimed amount, receipts, advance link, request fields.
-- Ammad (E): advance link (to correct), leftover choice, Advance Code, refund.
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_c','opex_claim','claim_type'),('section_c','opex_claim','advance_id'),('section_c','opex_claim','claimed_amount'),
 ('section_c','opex_claim','docs_count'),('section_c','opex_claim','claim_date'),('section_c','opex_claim','claim_details'),
 ('section_c','opex_claim','line_claimed'),
 ('section_e','opex_claim','claim_type'),('section_e','opex_claim','advance_id'),('section_e','opex_claim','settle_final'),('section_e','opex_claim','line_verified'),
 ('section_c','opex_advance','request_date'),('section_c','opex_advance','requested_amount'),('section_c','opex_advance','purpose'),('section_c','opex_advance','ho_receiving_date'),
 ('section_e','opex_advance','adv_code'),('section_e','opex_advance','refund_date'),('section_e','opex_advance','refund_amount');
