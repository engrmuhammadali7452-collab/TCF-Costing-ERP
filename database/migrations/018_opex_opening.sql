-- Migration 018: Departmental Opex "Paid till Sep 2026" — opening amount per budget head (head-wise, not person-wise), entered by Section E.
-- Counts in Opex consumption (budget, dashboards, reports) like a paid claim dated 30-Sep-2026.
ALTER TABLE budget_heads ADD COLUMN opening_paid DECIMAL(15,2) NULL AFTER amount;
