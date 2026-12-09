-- =====================================================================
--  Migration 037: School Building R&M. Nothing is deleted.
--  1. PR Amount (with all taxes) on an R&M project. It counts in the L.E until the project is awarded:
--     L.E = actual when closed, else the awarded amount, else the PR amount.
--  2. An LOA No. does not start with 0: leading zeros are taken off the numbers already entered.
-- =====================================================================
ALTER TABLE maint_projects ADD COLUMN pr_amount DECIMAL(15,2) NULL AFTER pr_no;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_d','maint_project','pr_amount');
UPDATE maint_projects SET loa_no = NULLIF(TRIM(LEADING '0' FROM TRIM(loa_no)), '') WHERE TRIM(loa_no) LIKE '0%';
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_maint_projects AS
SELECT x.*,
  CASE WHEN x.final_paid = 1 THEN 'Closed' WHEN x.bill_stages > 0 THEN 'In Progress'
       WHEN IFNULL(x.award_total,0) > 0 THEN 'Awarded' ELSE 'Not Awarded' END AS status,
  CASE WHEN x.final_paid = 1 THEN x.bills_total ELSE NULL END AS closed_actual,
  CASE WHEN x.final_paid = 1 THEN x.bills_total WHEN IFNULL(x.award_total,0) > 0 THEN x.award_total ELSE IFNULL(x.pr_amount,0) END AS le_amount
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
