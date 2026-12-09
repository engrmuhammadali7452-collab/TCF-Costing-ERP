-- =====================================================================
--  Migration 059: R&M L.E - a project is Closed when its Final Bill is With Accounts, In Process with Finance
--  (with its amount typed) or Paid. Its bills are then its actual cost (Closed Actual) and replace the PR amount in the L.E.
--  final_paid (Final Bill actually paid) stays; final_closed is the new test. Nothing is deleted.
-- =====================================================================
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_maint_projects AS
SELECT z.*,
  CASE WHEN z.final_closed = 1 OR (z.status = 'Closed' AND z.bills_total > 0) THEN z.bills_total ELSE NULL END AS closed_actual,
  CASE WHEN z.final_closed = 1 OR (z.status = 'Closed' AND z.bills_total > 0) THEN z.bills_total WHEN z.is_fund = 1 THEN IFNULL(z.award_total,0) ELSE IFNULL(z.pr_amount,0) END AS le_amount
FROM (
SELECT x.*,
  CASE WHEN x.final_closed = 1 THEN 'Closed'
       WHEN NULLIF(x.status_manual, '') IS NULL THEN x.status_auto
       WHEN x.status_manual IN ('On Hold', 'Cancelled') THEN x.status_manual
       WHEN FIELD(x.status_auto, 'Not Awarded', 'Awarded', 'In Progress', 'Closed') > FIELD(x.status_manual, 'Not Awarded', 'Awarded', 'In Progress', 'Closed') THEN x.status_auto
       ELSE x.status_manual END AS status
FROM (
  SELECT y.*,
    CASE WHEN y.final_closed = 1 THEN 'Closed' WHEN y.bill_stages > 0 THEN 'In Progress'
         WHEN IFNULL(y.award_total,0) > 0 THEN 'Awarded' ELSE 'Not Awarded' END AS status_auto
  FROM (
    SELECT mp.*,
      IFNULL(SUM(mb.total_amount),0)                                         AS bills_total,
      IFNULL(SUM(CASE WHEN mb.payment_date IS NOT NULL THEN mb.total_amount ELSE 0 END),0) AS paid_to_date,
      MAX(mb.payment_date)                                                   AS last_payment_date,
      SUM(CASE WHEN mb.stage IS NOT NULL THEN 1 ELSE 0 END)                  AS bill_stages,
      SUM(CASE WHEN mb.stage IS NOT NULL AND mb.stage <> 'Paid' THEN 1 ELSE 0 END) AS pending_bills,
      MAX(CASE WHEN mb.bill_type = 'final' AND mb.payment_date IS NOT NULL THEN 1 ELSE 0 END) AS final_paid,
      MAX(CASE WHEN mb.bill_type = 'final' AND (mb.payment_date IS NOT NULL OR (mb.stage IN ('With Accounts', 'In Process with Finance') AND IFNULL(mb.total_amount,0) > 0)) THEN 1 ELSE 0 END) AS final_closed
    FROM maint_projects mp LEFT JOIN maint_bills mb ON mb.maint_project_id = mp.id
    WHERE mp.merged_into IS NULL
    GROUP BY mp.id
  ) y
) x
) z;
