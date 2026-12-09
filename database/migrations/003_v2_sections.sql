-- =====================================================================
--  Migration 003: ERP v2.0 — four sections
--  New Projects (advance recovery %, net payable), Solar (Solar Build Year,
--  solar advance recovery), Maintenance (projects, bills, campus list),
--  Departmental Opex (staff, claims, advances), Budget heads, roles C / D / E.
--  Existing construction data is kept; only new columns / tables are added.
-- =====================================================================

-- ---------- roles ------------------------------------------------------
ALTER TABLE users MODIFY role ENUM('admin','section_a','section_b','section_c','section_d','section_e','viewer') NOT NULL DEFAULT 'viewer';
ALTER TABLE field_permissions MODIFY role ENUM('section_a','section_b','section_c','section_d','section_e') NOT NULL;
ALTER TABLE field_permissions MODIFY entity ENUM('project','bill','advance','maint_project','maint_bill','opex_claim','opex_advance','opex_staff') NOT NULL;
ALTER TABLE audit_log MODIFY entity ENUM('project','bill','advance','accrual','capex','settings','user','lookup',
  'maint_project','maint_bill','maint_campus','opex_staff','opex_claim','opex_advance','budget_head') NOT NULL;

-- ---------- New Projects / Solar ------------------------------------------
ALTER TABLE projects ADD COLUMN solar_build_year_id INT UNSIGNED NULL AFTER solar_awarded;
ALTER TABLE projects ADD CONSTRAINT fk_proj_solar_fy FOREIGN KEY (solar_build_year_id) REFERENCES lookups(id);
ALTER TABLE bills ADD COLUMN recovery_pct DECIMAL(7,4) NULL AFTER tax_amount;
ALTER TABLE bills ADD COLUMN adv_deduction DECIMAL(15,2) NULL AFTER recovery_pct;
ALTER TABLE advances ADD COLUMN invoice_date DATE NULL AFTER advance_type;
ALTER TABLE advances ADD COLUMN submission_date DATE NULL AFTER invoice_date;
ALTER TABLE advances ADD COLUMN opening_recovered DECIMAL(15,2) NULL AFTER amount;
UPDATE advances SET opening_recovered = recovered_amount WHERE opening_recovered IS NULL AND recovered_amount <> 0;

-- ---------- Budget heads (replaces accrual as the budget reference) --------
CREATE TABLE budget_heads (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  financial_year VARCHAR(7)   NOT NULL,
  grp            ENUM('new_projects','solar','maintenance','opex') NOT NULL,
  subgroup       VARCHAR(120) NULL,
  code           VARCHAR(40)  NULL,
  name           VARCHAR(160) NOT NULL,
  tracked_as     VARCHAR(80)  NULL,            -- Flagship / Partnership / Covered Parking / Solar / Engineering / Regional / category
  nos            INT          NULL,
  avg_cost       DECIMAL(15,2) NULL,
  amount         DECIMAL(15,2) NOT NULL DEFAULT 0,
  sort_order     SMALLINT     NOT NULL DEFAULT 0,
  import_batch_id INT UNSIGNED NULL,
  UNIQUE KEY uq_budget_head (financial_year, grp, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Maintenance ------------------------------------------------
CREATE TABLE maint_campuses (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  unit_id              INT UNSIGNED NULL,
  school_id            INT UNSIGNED NULL,
  region               VARCHAR(80)  NULL,
  e_compound           VARCHAR(80)  NULL,
  campus               VARCHAR(255) NULL,
  last_maintained_year VARCHAR(20)  NULL,
  school_est_year      VARCHAR(20)  NULL,
  data_json            TEXT NULL,
  import_batch_id      INT UNSIGNED NULL,
  KEY idx_mc_unit (unit_id),
  KEY idx_mc_school (school_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE maint_projects (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  serial_no            INT UNSIGNED NULL,
  budget_category      VARCHAR(160) NULL,          -- [D] one of the maintenance budget heads
  budget_group         VARCHAR(20)  NULL,          -- Engineering / Regional (auto)
  school_ids           VARCHAR(120) NULL,          -- [D] e.g. "6481 & 6482"
  unit_ids             VARCHAR(120) NULL,          -- [D]
  region               VARCHAR(80)  NULL,          -- auto from campus list (or manual)
  campus               VARCHAR(400) NULL,          -- auto from campus list (or manual)
  last_maintained_year VARCHAR(20)  NULL,
  school_est_year      VARCHAR(20)  NULL,
  financial_year       VARCHAR(7)   NULL,          -- [D] current maintenance FY
  contractor_name      VARCHAR(160) NULL,          -- [D]
  supplier_name        VARCHAR(160) NULL,          -- [D]
  pr_date              DATE NULL,                  -- [D]
  pr_no                VARCHAR(60)  NULL,          -- [D]
  loa_date             DATE NULL,                  -- [D]
  loa_no               VARCHAR(60)  NULL,          -- [D]
  award_wo_tax         DECIMAL(15,2) NULL,         -- [D]
  award_tax            DECIMAL(15,2) NULL,         -- [D]
  award_total          DECIMAL(15,2) AS (CASE WHEN award_wo_tax IS NULL AND award_tax IS NULL THEN NULL ELSE IFNULL(award_wo_tax,0) + IFNULL(award_tax,0) END) STORED,
  manual_campus        VARCHAR(400) NULL,          -- [D] used when the ID is not in the campus list
  manual_region        VARCHAR(80)  NULL,          -- [D]
  remarks              VARCHAR(500) NULL,          -- [D]
  import_batch_id      INT UNSIGNED NULL,
  created_by           INT UNSIGNED NULL,
  updated_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_mp_fy (financial_year),
  KEY idx_mp_cat (budget_category),
  KEY idx_mp_pr (pr_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE maint_bills (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  maint_project_id   INT UNSIGNED NOT NULL,
  bill_type          ENUM('running','final','material','ofm') NOT NULL,
  seq_no             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  bill_ref           VARCHAR(40) NOT NULL,
  supplier_name      VARCHAR(160) NULL,          -- [E] OFM only
  ho_receiving_date  DATE NULL,                  -- [C]
  handover_date      DATE NULL,                  -- [C]
  invoice_date       DATE NULL,                  -- [E]
  invoice_ref        VARCHAR(60) NULL,           -- [E]
  submission_date    DATE NULL,                  -- [E]
  payment_date       DATE NULL,                  -- [E]
  workdone_amount    DECIMAL(15,2) NULL,         -- [E]
  tax_amount         DECIMAL(15,2) NULL,         -- [E]
  total_amount       DECIMAL(15,2) AS (IFNULL(workdone_amount,0) + IFNULL(tax_amount,0)) STORED,
  stage              VARCHAR(30) AS (
                       CASE
                         WHEN payment_date      IS NOT NULL THEN 'Paid'
                         WHEN submission_date   IS NOT NULL THEN 'In Process with Finance'
                         WHEN handover_date     IS NOT NULL THEN 'With Accounts'
                         WHEN ho_receiving_date IS NOT NULL THEN 'In Queue at HO'
                         WHEN invoice_date      IS NOT NULL THEN 'Invoice Received'
                         ELSE NULL
                       END) STORED,
  import_batch_id    INT UNSIGNED NULL,
  created_by         INT UNSIGNED NULL,
  updated_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mbill (maint_project_id, bill_type, seq_no),
  KEY idx_mbill_stage (stage),
  KEY idx_mbill_payment (payment_date),
  KEY idx_mbill_invoice (invoice_date),
  CONSTRAINT fk_mbill_project FOREIGN KEY (maint_project_id) REFERENCES maint_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Departmental Opex -----------------------------------------------
CREATE TABLE opex_staff (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,             -- [D]
  designation  VARCHAR(120) NULL,                 -- [D]
  department   VARCHAR(120) NULL,                 -- [D]
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  import_batch_id INT UNSIGNED NULL,
  UNIQUE KEY uq_staff_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- one row per person x budget head x month (Jul-Sep opening = one "lump" row, counted as paid)
CREATE TABLE opex_claims (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_name         VARCHAR(120) NULL,          -- [D]
  head_name          VARCHAR(160) NOT NULL,      -- [D] opex budget head
  financial_year     VARCHAR(7)   NOT NULL,      -- [D]
  period_month       DATE NOT NULL,              -- first day of the claim month (Jul-Sep lump = 1-Jul)
  is_lump            TINYINT(1) NOT NULL DEFAULT 0,
  ho_receiving_date  DATE NULL,                  -- [C]
  handover_date      DATE NULL,                  -- [C]
  submission_date    DATE NULL,                  -- [E]
  payment_date       DATE NULL,                  -- [E]
  amount             DECIMAL(15,2) NULL,         -- [E]
  adv_adjusted       DECIMAL(15,2) NULL,         -- auto (oldest advance first)
  stage              VARCHAR(30) AS (
                       CASE
                         WHEN is_lump = 1 OR payment_date IS NOT NULL THEN 'Paid'
                         WHEN submission_date   IS NOT NULL THEN 'In Finance'
                         WHEN handover_date     IS NOT NULL THEN 'With Accounts'
                         WHEN ho_receiving_date IS NOT NULL THEN 'At HO'
                         WHEN amount IS NOT NULL THEN 'Claim entered'
                         ELSE NULL
                       END) STORED,
  paid_amount        DECIMAL(15,2) AS (CASE WHEN is_lump = 1 OR payment_date IS NOT NULL THEN IFNULL(amount,0) ELSE 0 END) STORED,
  import_batch_id    INT UNSIGNED NULL,
  created_by         INT UNSIGNED NULL,
  updated_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_claim (staff_name, head_name, financial_year, period_month),
  KEY idx_claim_pay (payment_date),
  KEY idx_claim_head (head_name, financial_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE opex_advances (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_name       VARCHAR(120) NOT NULL,        -- [D]
  head_name        VARCHAR(160) NOT NULL,        -- [D]
  submission_date  DATE NULL,                    -- [E]
  paid_date        DATE NULL,                    -- [E]
  amount           DECIMAL(15,2) NULL,           -- [E]
  refund_date      DATE NULL,                    -- [E]
  refund_amount    DECIMAL(15,2) NULL,           -- [E]
  adjusted_amount  DECIMAL(15,2) NULL,           -- auto
  balance          DECIMAL(15,2) AS (CASE WHEN paid_date IS NULL THEN 0 ELSE IFNULL(amount,0) - IFNULL(refund_amount,0) - IFNULL(adjusted_amount,0) END) STORED,   -- refund columns kept but no longer used
  import_batch_id  INT UNSIGNED NULL,
  created_by       INT UNSIGNED NULL,
  updated_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_oadv_key (staff_name, head_name),
  KEY idx_oadv_paid (paid_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- paid value rule (advance is never a payment) --------------------
--  Running / Final bill counts as Workdone - retention % + Tax; other bills as Workdone + Tax.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bill_paid AS
SELECT b.id, b.project_id, b.bill_type, b.stage, b.payment_date,
  CASE WHEN b.bill_type IN ('running','final')
       THEN b.total_amount - ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2)
       ELSE b.total_amount END AS paid_value,
  CASE WHEN b.bill_type IN ('running','final')
       THEN ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2)
       ELSE 0 END AS retention_amount,
  CASE WHEN b.bill_type IN ('running','final')
       THEN b.total_amount - ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) - IFNULL(b.adv_deduction,0)
       ELSE b.total_amount - IFNULL(b.adv_deduction,0) END AS net_payable
FROM bills b;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bill_totals AS
SELECT
  b.project_id,
  SUM(CASE WHEN b.bill_type IN ('running','final')     THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS building_workdone,
  SUM(CASE WHEN b.bill_type IN ('running','final')     THEN IFNULL(b.tax_amount,0)      ELSE 0 END) AS building_tax,
  SUM(CASE WHEN b.bill_type IN ('material','ofm')      THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS material_workdone,
  SUM(CASE WHEN b.bill_type = 'consultancy'            THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS consultancy_workdone,
  SUM(CASE WHEN b.bill_type IN ('solar','solar_final') THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS solar_workdone,
  SUM(CASE WHEN b.bill_type = 'retention'              THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS retention_released,
  SUM(CASE WHEN b.stage = 'Paid' THEN v.paid_value ELSE 0 END)                                        AS paid_value,
  SUM(CASE WHEN b.stage IS NOT NULL AND b.stage <> 'Paid' THEN 1 ELSE 0 END)                          AS pending_bill_count,
  MAX(b.payment_date)                                                                                 AS last_payment_date
FROM bills b JOIN v_bill_paid v ON v.id = b.id
GROUP BY b.project_id;

-- ---------- field rights (same split as the Excel) ---------------------------
DELETE FROM field_permissions WHERE role = 'section_a' AND entity = 'bill';
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_a','project','solar_build_year_id'),
 ('section_c','bill','ho_receiving_date'),('section_c','bill','handover_date'),('section_c','bill','apm_verified_amount'),
 ('section_c','bill','ho_verified_amount'),
 ('section_b','bill','supplier_name'),('section_b','bill','recovery_pct'),
 ('section_b','advance','invoice_date'),('section_b','advance','submission_date'),('section_b','advance','opening_recovered'),
 ('section_c','maint_bill','ho_receiving_date'),('section_c','maint_bill','handover_date'),
 ('section_e','maint_bill','supplier_name'),('section_e','maint_bill','invoice_date'),('section_e','maint_bill','invoice_ref'),
 ('section_e','maint_bill','submission_date'),('section_e','maint_bill','payment_date'),('section_e','maint_bill','workdone_amount'),
 ('section_e','maint_bill','tax_amount'),
 ('section_d','maint_project','budget_category'),('section_d','maint_project','school_ids'),('section_d','maint_project','unit_ids'),
 ('section_d','maint_project','financial_year'),('section_d','maint_project','contractor_name'),('section_d','maint_project','supplier_name'),
 ('section_d','maint_project','pr_date'),('section_d','maint_project','pr_no'),('section_d','maint_project','loa_date'),
 ('section_d','maint_project','loa_no'),('section_d','maint_project','award_wo_tax'),('section_d','maint_project','award_tax'),
 ('section_d','maint_project','manual_campus'),('section_d','maint_project','manual_region'),('section_d','maint_project','remarks'),
 ('section_d','opex_staff','name'),('section_d','opex_staff','designation'),('section_d','opex_staff','department'),
 ('section_d','opex_claim','staff_name'),('section_d','opex_claim','head_name'),('section_d','opex_claim','financial_year'),
 ('section_c','opex_claim','ho_receiving_date'),('section_c','opex_claim','handover_date'),
 ('section_e','opex_claim','submission_date'),('section_e','opex_claim','payment_date'),('section_e','opex_claim','amount'),
 ('section_d','opex_advance','staff_name'),('section_d','opex_advance','head_name'),
 ('section_e','opex_advance','submission_date'),('section_e','opex_advance','paid_date'),('section_e','opex_advance','amount'),
 ('section_e','opex_advance','submission_date');
DELETE FROM field_permissions WHERE role = 'section_b' AND entity = 'advance' AND field_name = 'recovered_amount';

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
 ('opex_advance_overdue_days', '30', 'Opex staff advance not settled after this many days is shown as overdue'),
 ('advance_cutoff_date', '2026-08-31', 'Mobilization / solar advances paid on or before this date are part of the opening Paid Till figures');

INSERT IGNORE INTO lookups (list_name, value, sort_order) VALUES ('programme','Covered Parking',3);

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bills_enriched AS
SELECT
  b.*,
  v.paid_value, v.retention_amount, v.net_payable,
  p.name AS project_name, p.contractor_name, p.is_closed, p.is_awarded, p.build_year_id,
  fy.value AS build_year,
  CASE b.bill_type
    WHEN 'running' THEN 'Running Bill'   WHEN 'final' THEN 'Final Bill'
    WHEN 'material' THEN 'Material Bill' WHEN 'ofm' THEN 'OFM Bill'
    WHEN 'consultancy' THEN 'Consultancy' WHEN 'retention' THEN 'Retention Bill'
    ELSE 'Solar Bill' END                                                               AS bill_type_label
FROM bills b
JOIN v_bill_paid v ON v.id = b.id
JOIN projects p ON p.id = b.project_id
LEFT JOIN lookups fy ON fy.id = p.build_year_id;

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
  GROUP BY mp.id
) x;
