-- v2.71.0 — Solar PO bills follow the New Construction way of working:
-- Abbas receives the bill at HO and tags it to the PO -> Amanullah adds the PO item details -> Irfan makes the sheets, submits and pays.
-- Only ADDS: four columns on po_links (state of the item details) and one table for bills received before their PO is in the ERP.
ALTER TABLE po_links ADD COLUMN det_state VARCHAR(12) NULL AFTER amount;
ALTER TABLE po_links ADD COLUMN det_note VARCHAR(400) NULL AFTER det_state;
ALTER TABLE po_links ADD COLUMN det_by INT UNSIGNED NULL AFTER det_note;
ALTER TABLE po_links ADD COLUMN det_at DATETIME NULL AFTER det_by;
CREATE TABLE IF NOT EXISTS po_bill_wait (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier VARCHAR(200) NOT NULL,
  invoice_ref VARCHAR(60) NULL,
  invoice_date DATE NULL,
  amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  ho_receiving_date DATE NULL,
  note VARCHAR(400) NULL,
  doc_id INT UNSIGNED NULL,
  bill_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tagged_by INT UNSIGNED NULL,
  tagged_at DATETIME NULL,
  KEY idx_pbw_open (bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
