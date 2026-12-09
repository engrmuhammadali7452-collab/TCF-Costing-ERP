-- =====================================================================
--  Migration 068 (v2.68.0): Purchase Orders (OFM + Solar from PR), PO Register, LOA for New Construction and Solar,
--  PO / LOA templates, Data Check marks.
--  ADDITIVE ONLY: four new tables and a few new settings. No existing table, column, bill, project or amount is changed or deleted.
--  The templates are kept in bill_docs (entity tpl_po / tpl_loa_nc / tpl_loa_solar, ref_id 0), the same way as the R&M LOA standard wording.
-- =====================================================================

-- One row per Purchase Order or Letter of Award made in the ERP. Everything printed on it is in `data` (JSON), so a later
-- change of the template never changes an issued document. A change after saving makes a new revision (erp_doc_revisions).
CREATE TABLE IF NOT EXISTS erp_docs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doc_type VARCHAR(20) NOT NULL,              -- po_ofm | po_solar | loa_nc | loa_solar
  doc_no VARCHAR(60) NOT NULL,
  rev SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  doc_date DATE NULL,
  project_id INT UNSIGNED NULL,               -- New Construction project (OFM PO, NC LOA)
  pr_no VARCHAR(60) NULL,
  party VARCHAR(255) NULL,                    -- supplier (PO) or contractor (LOA)
  amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  budget_class VARCHAR(5) NULL,               -- CAPEX | OPEX
  material VARCHAR(120) NULL,                 -- main material(s) of a PO: Steel, Cement ...
  status VARCHAR(12) NOT NULL DEFAULT 'issued',  -- issued | closed | cancelled
  closed_note VARCHAR(255) NULL,
  tpl_ver SMALLINT UNSIGNED NULL,
  data MEDIUMTEXT NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  KEY idx_doc_type (doc_type),
  KEY idx_doc_project (project_id),
  KEY idx_doc_no (doc_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Previous versions of a document (kept when it is changed after saving).
CREATE TABLE IF NOT EXISTS erp_doc_revisions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doc_id INT UNSIGNED NOT NULL,
  rev SMALLINT UNSIGNED NOT NULL,
  doc_no VARCHAR(60) NOT NULL,
  amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  data MEDIUMTEXT NOT NULL,
  saved_by INT UNSIGNED NULL,
  saved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rev_doc (doc_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A supplier's bill linked to its PO (by Abbas). The bill itself is not changed.
-- bill_src: np = New Construction bill (bills), sp = Solar Only / existing-school solar bill (solar_project_bills), rm = R&M bill (maint_bills)
CREATE TABLE IF NOT EXISTS po_links (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doc_id INT UNSIGNED NOT NULL,
  bill_src VARCHAR(4) NOT NULL,
  bill_id INT UNSIGNED NOT NULL,
  amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_po_bill (doc_id, bill_src, bill_id),
  KEY idx_link_bill (bill_src, bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data Check: items the Admin has looked at and decided to keep / mark OK (so they are no longer highlighted).
CREATE TABLE IF NOT EXISTS data_check_marks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  check_key VARCHAR(30) NOT NULL,
  item_key VARCHAR(190) NOT NULL,
  decision VARCHAR(12) NOT NULL,
  note VARCHAR(255) NULL,
  marked_by INT UNSIGNED NULL,
  marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mark (check_key, item_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Next PO serial: your last offline PO was 073-2026-Engineering, so the ERP starts at 074 (changeable in Settings).
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('po_next_no', '74');
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('po_no_suffix', 'Engineering');

-- The Audit Log records the new documents too: three new names are added to its list (the existing ones stay exactly as they are).
ALTER TABLE audit_log MODIFY entity ENUM('project','bill','advance','accrual','capex','settings','user','lookup','maint_project','maint_bill','maint_campus','opex_staff','opex_claim','opex_advance','budget_head','solar_project','solar_bill','contractor','solar_school','erp_doc','template','data_check') NOT NULL;
