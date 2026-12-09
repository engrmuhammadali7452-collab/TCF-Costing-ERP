-- =====================================================================
--  Migration 053: R&M projects - Status can be set by hand (Section D / Naveed and Admin).
--  Blank = automatic (Not Awarded / Awarded / In Progress / Closed from the award and bills). Nothing is deleted.
-- =====================================================================
ALTER TABLE maint_projects ADD COLUMN status_manual VARCHAR(30) NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_d', 'maint_project', 'status_manual');
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_maint_projects AS
SELECT x.*,
  COALESCE(NULLIF(x.status_manual, ''), x.status_auto) AS status,
  CASE WHEN x.final_paid = 1 THEN x.bills_total ELSE NULL END AS closed_actual,
  CASE WHEN x.final_paid = 1 THEN x.bills_total WHEN x.is_fund = 1 THEN IFNULL(x.award_total,0) ELSE IFNULL(x.pr_amount,0) END AS le_amount
FROM (
  SELECT y.*,
    CASE WHEN y.final_paid = 1 THEN 'Closed' WHEN y.bill_stages > 0 THEN 'In Progress'
         WHEN IFNULL(y.award_total,0) > 0 THEN 'Awarded' ELSE 'Not Awarded' END AS status_auto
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
  ) y
) x;
