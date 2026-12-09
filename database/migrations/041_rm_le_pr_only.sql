-- =====================================================================
--  Migration 041: R&M L.E = PR Amount (0 when no PR Amount is typed); the actual bills once the Final Bill is paid.
--  Head-only projects (Special / Solar R&M / Regional funds) keep following their bills.
--  Receiving (Section C) no longer shares the R&M bill details of Section E. Nothing is deleted.
-- =====================================================================
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_maint_projects AS
SELECT x.*,
  CASE WHEN x.final_paid = 1 THEN 'Closed' WHEN x.bill_stages > 0 THEN 'In Progress'
       WHEN IFNULL(x.award_total,0) > 0 THEN 'Awarded' ELSE 'Not Awarded' END AS status,
  CASE WHEN x.final_paid = 1 THEN x.bills_total ELSE NULL END AS closed_actual,
  CASE WHEN x.final_paid = 1 THEN x.bills_total WHEN x.is_fund = 1 THEN IFNULL(x.award_total,0) ELSE IFNULL(x.pr_amount,0) END AS le_amount
FROM (
  SELECT mp.*,
    IFNULL(SUM(mb.total_amount),0)                                         AS bills_total,
    IFNULL(SUM(CASE WHEN mb.payment_date IS NOT NULL THEN mb.total_amount ELSE 0 END),0) AS paid_to_date,
    MAX(mb.payment_date)                                                   AS last_payment_date,
    SUM(CASE WHEN mb.stage IS NOT NULL THEN 1 ELSE 0 END)                  AS bill_stages,
    SUM(CASE WHEN mb.stage IS NOT NULL AND mb.stage <> 'Paid' THEN 1 ELSE 0 END) AS pending_bills,
    MAX(CASE WHEN mb.bill_type = 'final' AND mb.payment_date IS NOT NULL THEN 1 ELSE 0 END) AS final_paid
  FROM maint_projects mp LEFT JOIN maint_bills mb ON mb.maint_project_id = mp.id
  WHERE mp.merged_into IS NULL
  GROUP BY mp.id
) x;
DELETE FROM field_permissions WHERE role = 'section_c' AND entity = 'maint_bill' AND field_name IN ('pr_no','bill_campus','bill_unit_id','bill_school_id');
