-- =====================================================================
--  Migration 025: Special Projects already entered = consultancy bills already paid (opening, 30 Sep 2026). One-time. Nothing is deleted.
--  1. School Building R&M: every Special Projects entry that has an awarded amount and no bill yet gets one Consultancy bill
--     for the awarded amount, paid on 30 Sep 2026.
--  2. New Projects Non-budgeted (Pitchlist): consultancy bills already entered and not paid are marked paid on 30 Sep 2026;
--     an entry with a consultancy amount and no bill gets one paid Consultancy bill for that amount.
-- =====================================================================
INSERT INTO maint_bills (maint_project_id, bill_type, seq_no, bill_ref, supplier_name, invoice_date, ho_receiving_date, handover_date, submission_date, payment_date, workdone_amount)
  SELECT p.id, 'consultancy', 1, 'CB 01', p.contractor_name, '2026-09-30', '2026-09-30', '2026-09-30', '2026-09-30', '2026-09-30', p.award_total
    FROM maint_projects p
   WHERE LOWER(p.budget_category) LIKE '%special%' AND IFNULL(p.award_total,0) > 0
     AND NOT EXISTS (SELECT 1 FROM maint_bills b WHERE b.maint_project_id = p.id);
UPDATE bills b JOIN projects p ON p.id = b.project_id
   SET b.workdone_amount = COALESCE(b.workdone_amount, p.award_consultancy, p.budget_consultancy),
       b.invoice_date = COALESCE(b.invoice_date, '2026-09-30'), b.payment_date = '2026-09-30'
 WHERE p.non_budgeted = 1 AND b.bill_type = 'consultancy' AND b.payment_date IS NULL;
INSERT INTO bills (project_id, bill_type, seq_no, bill_ref, supplier_name, invoice_date, ho_receiving_date, handover_date, submission_date, payment_date, workdone_amount)
  SELECT p.id, 'consultancy', 1, 'Structural Design Bill', p.contractor_name, '2026-09-30', '2026-09-30', '2026-09-30', '2026-09-30', '2026-09-30', COALESCE(p.award_consultancy, p.budget_consultancy)
    FROM projects p
   WHERE p.non_budgeted = 1 AND IFNULL(COALESCE(p.award_consultancy, p.budget_consultancy),0) > 0
     AND NOT EXISTS (SELECT 1 FROM bills b WHERE b.project_id = p.id AND b.bill_type = 'consultancy');
