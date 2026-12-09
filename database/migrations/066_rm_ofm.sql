-- =====================================================================
--  Migration 066 (v2.66.0): OFM material on School Building R&M projects.
--  ADDITIVE: one new table (maint_ofm), two new columns on maint_bills (ofm_deduct, ofm_note), new field rights.
--  The R&M project view now nets the OFM recovered from contractor bills out of the project cost, so OFM material
--  is not counted twice (once in the supplier's OFM bill and again in the contractor's full bill).
--  No bill, project or amount is deleted.
-- =====================================================================
CREATE TABLE IF NOT EXISTS maint_ofm (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  maint_project_id INT UNSIGNED NOT NULL,
  material VARCHAR(60) NOT NULL,
  supplier VARCHAR(160) NULL,
  dc_no VARCHAR(60) NULL,
  qty DECIMAL(14,3) NULL,
  unit VARCHAR(20) NULL,
  value DECIMAL(15,2) NULL,
  issue_date DATE NULL,
  remarks VARCHAR(300) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  cancel_reason VARCHAR(300) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  cancelled_by INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  KEY idx_ofm_project (maint_project_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE maint_bills ADD COLUMN ofm_deduct DECIMAL(15,2) NULL;
ALTER TABLE maint_bills ADD COLUMN ofm_note VARCHAR(200) NULL;

-- Ammad (Section E) enters / changes the OFM deduction on R&M running and final bills
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_e', 'maint_bill', 'ofm_deduct'), ('section_e', 'maint_bill', 'ofm_note');

-- Two earlier IPCs carried "Paint Deduction <amount>" as wording only. As instructed, they are taken as deducted; marked "please confirm".
UPDATE maint_bills b JOIN bill_docs d ON d.entity = 'rm_bill' AND d.ref_id = b.id
   SET b.ofm_deduct = CAST(REPLACE(SUBSTRING_INDEX(TRIM(JSON_UNQUOTE(JSON_EXTRACT(d.data, '$.ipc_lbl."C|deduction"'))), ' ', -1), ',', '') AS DECIMAL(15,2)),
       b.ofm_note = 'From the IPC wording "Paint Deduction" - please confirm'
 WHERE b.ofm_deduct IS NULL AND b.bill_type IN ('running', 'final')
   AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(d.data, '$.ipc_lbl."C|deduction"')))) LIKE 'paint deduction %'
   AND SUBSTRING_INDEX(TRIM(JSON_UNQUOTE(JSON_EXTRACT(d.data, '$.ipc_lbl."C|deduction"'))), ' ', -1) REGEXP '^[0-9][0-9,]*$';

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
      IFNULL(SUM(mb.total_amount),0) - IFNULL(SUM(mb.ofm_deduct),0)          AS bills_total,
      IFNULL(SUM(CASE WHEN mb.payment_date IS NOT NULL THEN mb.total_amount - IFNULL(mb.ofm_deduct,0) ELSE 0 END),0) AS paid_to_date,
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
