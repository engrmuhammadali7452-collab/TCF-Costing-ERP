-- =====================================================================
--  Migration 061: New Projects bills - several P.O's per bill, material lines on material bills,
--  and contract additions (Additional Work / Escalation / CRF) that revise the contract amount.
--  1) bill_po: any number of P.O's on one bill (P.O #, date, amount). Shown on the Statement of Account and the IPC.
--  2) bill_mat_items: what was supplied with a material bill (description, unit, quantity, rate, amount), typed by Section B.
--     Printed on the Material IPC and the Material Statement instead of the stages (stipulation).
--  3) np_contract_adds: additions to the Services or the Material Supply contract. Revised contract = original + additions.
--     An addition shows on the sheet of the bill it was added on, on every later bill, and on every bill not yet paid.
--  Nothing is deleted or changed in the bills: the amounts of the bills stay as they are.
-- =====================================================================
CREATE TABLE IF NOT EXISTS bill_po (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_id INT UNSIGNED NOT NULL,
  sort_no SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  po_no VARCHAR(60) NOT NULL,
  po_date DATE NULL,
  amount DECIMAL(15,2) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bpo_bill (bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bill_mat_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_id INT UNSIGNED NOT NULL,
  sort_no SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  description VARCHAR(250) NOT NULL,
  unit VARCHAR(30) NULL,
  qty DECIMAL(15,3) NULL,
  rate DECIMAL(15,2) NULL,
  amount DECIMAL(15,2) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bmi_bill (bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_contract_adds (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  part ENUM('services','material') NOT NULL DEFAULT 'services',
  add_type VARCHAR(30) NOT NULL DEFAULT 'CRF',
  description VARCHAR(250) NULL,
  ref_no VARCHAR(60) NULL,
  add_date DATE NULL,
  amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  from_bill_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_nca_project (project_id, part)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
