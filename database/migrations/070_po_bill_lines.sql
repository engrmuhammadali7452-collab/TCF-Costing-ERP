-- v2.70.0 — a PO can be billed many times, item by item.
-- Each bill made from a PO keeps which PO lines (and how much quantity) it covers, so the PO knows what is
-- billed, what is still open and which items are paid. Only a new table — no old data is changed.
CREATE TABLE IF NOT EXISTS po_bill_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doc_id INT UNSIGNED NOT NULL,
  line_key VARCHAR(20) NOT NULL,
  bill_src VARCHAR(4) NOT NULL,
  bill_id INT UNSIGNED NOT NULL,
  qty DECIMAL(16,4) NOT NULL DEFAULT 0,
  rate DECIMAL(15,4) NOT NULL DEFAULT 0,
  amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pbl_doc (doc_id, line_key),
  KEY idx_pbl_bill (bill_src, bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
