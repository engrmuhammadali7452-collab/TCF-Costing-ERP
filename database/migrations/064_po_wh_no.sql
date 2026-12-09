-- =====================================================================
--  Migration 064: W.H # (warehouse number) on each P.O line of a bill (bill_po). Printed on the IPC and the Statement of Account.
-- =====================================================================
ALTER TABLE bill_po ADD COLUMN wh_no VARCHAR(40) NULL AFTER po_no;
