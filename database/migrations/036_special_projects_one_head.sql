-- =====================================================================
--  Migration 036: all earlier Special Projects entries go under ONE "Special Projects" head (per year), as consultancy bills already paid.
--  Each separate entry's bill is moved to the head-only project and keeps its ERP No., amount, consultant, PR No. and its own name as the Campus.
--  The old separate entries are not deleted: they are marked merged and no longer listed or counted. One-time.
-- =====================================================================
ALTER TABLE maint_projects ADD COLUMN merged_into INT UNSIGNED NULL;
INSERT INTO maint_projects (budget_category, budget_group, financial_year, manual_campus, campus, is_fund)
  SELECT DISTINCT p.budget_category, p.budget_group, p.financial_year, CONCAT(p.budget_category, ' (head)'), CONCAT(p.budget_category, ' (head)'), 1
    FROM maint_projects p
   WHERE p.is_fund = 0 AND p.financial_year IS NOT NULL AND LOWER(p.budget_category) LIKE '%special%'
     AND NOT EXISTS (SELECT 1 FROM maint_projects f WHERE f.is_fund = 1 AND f.budget_category = p.budget_category AND f.financial_year = p.financial_year);
INSERT INTO maint_bills (maint_project_id, bill_type, seq_no, bill_ref, supplier_name, invoice_date, ho_receiving_date, handover_date, submission_date, payment_date, workdone_amount)
  SELECT p.id, 'consultancy', 1, 'CB 01', p.contractor_name, '2026-09-30', '2026-09-30', '2026-09-30', '2026-09-30', '2026-09-30', p.award_total
    FROM maint_projects p
   WHERE p.is_fund = 0 AND p.financial_year IS NOT NULL AND LOWER(p.budget_category) LIKE '%special%' AND IFNULL(p.award_total,0) > 0
     AND NOT EXISTS (SELECT 1 FROM maint_bills b WHERE b.maint_project_id = p.id);
UPDATE maint_bills b JOIN (
    SELECT b2.id, f.id AS fid, p2.campus, p2.unit_ids, p2.school_ids, p2.pr_no, p2.contractor_name,
           (SELECT IFNULL(MAX(x.seq_no),0) FROM maint_bills x WHERE x.maint_project_id = f.id AND x.bill_type = 'consultancy') AS base,
           (SELECT COUNT(*) FROM maint_bills b3 JOIN maint_projects p3 ON p3.id = b3.maint_project_id
             WHERE p3.is_fund = 0 AND p3.financial_year = p2.financial_year AND p3.budget_category = p2.budget_category AND b3.id <= b2.id) AS rk
      FROM maint_bills b2 JOIN maint_projects p2 ON p2.id = b2.maint_project_id
      JOIN maint_projects f ON f.is_fund = 1 AND f.budget_category = p2.budget_category AND f.financial_year = p2.financial_year
     WHERE p2.is_fund = 0 AND p2.financial_year IS NOT NULL AND LOWER(p2.budget_category) LIKE '%special%'
  ) t ON t.id = b.id
   SET b.maint_project_id = t.fid, b.bill_type = 'consultancy', b.seq_no = t.base + t.rk, b.bill_ref = CONCAT('CB ', LPAD(t.base + t.rk, 2, '0')),
       b.bill_campus = COALESCE(NULLIF(b.bill_campus,''), LEFT(t.campus, 200)), b.bill_unit_id = COALESCE(NULLIF(b.bill_unit_id,''), LEFT(t.unit_ids, 40)),
       b.bill_school_id = COALESCE(NULLIF(b.bill_school_id,''), LEFT(t.school_ids, 40)), b.pr_no = COALESCE(NULLIF(b.pr_no,''), t.pr_no),
       b.supplier_name = COALESCE(NULLIF(b.supplier_name,''), t.contractor_name), b.payment_date = COALESCE(b.payment_date, '2026-09-30');
UPDATE maint_projects p JOIN maint_projects f ON f.is_fund = 1 AND f.budget_category = p.budget_category AND f.financial_year = p.financial_year
   SET p.merged_into = f.id
 WHERE p.is_fund = 0 AND p.financial_year IS NOT NULL AND LOWER(p.budget_category) LIKE '%special%';
UPDATE maint_projects f SET f.award_wo_tax = (SELECT NULLIF(IFNULL(SUM(IFNULL(b.total_amount, b.workdone_amount)),0),0) FROM maint_bills b WHERE b.maint_project_id = f.id), f.award_tax = NULL
 WHERE f.is_fund = 1 AND LOWER(f.budget_category) LIKE '%special%';
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_maint_projects AS
SELECT x.*,
  CASE WHEN x.final_paid = 1 THEN 'Closed' WHEN x.bill_stages > 0 THEN 'In Progress'
       WHEN IFNULL(x.award_total,0) > 0 THEN 'Awarded' ELSE 'Not Awarded' END AS status,
  CASE WHEN x.final_paid = 1 THEN x.bills_total ELSE NULL END AS closed_actual,
  CASE WHEN x.final_paid = 1 THEN x.bills_total WHEN IFNULL(x.award_total,0) > 0 THEN x.award_total ELSE 0 END AS le_amount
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
