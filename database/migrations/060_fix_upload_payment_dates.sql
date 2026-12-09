-- =====================================================================
--  Migration 060: one-time fix of payment dates from the statement upload of 06-Nov-2026.
--  The uploaded statements had no payment dates, so the "paid up to" date (06-Nov-2026) was saved on every bill.
--  Those bills now get their own invoice date as the payment date, so each payment falls in its right fiscal year.
--  Only bills with payment date 06-Nov-2026 that the audit log shows came from the statement upload are changed,
--  and only when the invoice date is between 01-Jul-2023 and 06-Nov-2026 (bills with no / wrong invoice date stay as they are).
--  Every change is written to the audit log. Nothing is deleted.
-- =====================================================================
CREATE TEMPORARY TABLE tmp_fix060 AS
  SELECT b.id, b.invoice_date FROM bills b
  WHERE b.payment_date = '2026-11-06' AND b.invoice_date BETWEEN '2023-07-01' AND '2026-11-06'
    AND EXISTS (SELECT 1 FROM audit_log a WHERE a.entity = 'bill' AND a.entity_id = b.id AND a.created_at >= '2026-11-06'
                AND (a.field_name LIKE 'last payment upload%' OR (a.field_name = 'payment_date' AND a.new_value = '2026-11-06')));
INSERT INTO audit_log (user_id, entity, entity_id, action, field_name, old_value, new_value, created_at)
  SELECT NULL, 'bill', id, 'update', 'payment_date (fix 060: = invoice date)', '2026-11-06', invoice_date, NOW() FROM tmp_fix060;
UPDATE bills b JOIN tmp_fix060 t ON t.id = b.id SET b.payment_date = t.invoice_date;
DROP TEMPORARY TABLE tmp_fix060;
