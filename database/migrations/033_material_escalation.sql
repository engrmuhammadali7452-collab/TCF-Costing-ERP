-- =====================================================================
--  Migration 033: Material bills - Escalation of this bill (beside De-Escalation). Nothing is deleted.
--  The Material IPC shows Escalation / De-Escalation of this bill and, by itself, the totals of the previous bills.
-- =====================================================================
ALTER TABLE bills ADD COLUMN mat_esc_amount DECIMAL(15,2) NULL AFTER mat_deesc_amount;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_b','mat_bill','mat_esc_amount');
