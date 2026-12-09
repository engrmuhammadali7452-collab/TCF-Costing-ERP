-- =====================================================================
--  TCF Cost & Accounts Control  —  Migration 001: base schema
--  Target : MySQL 5.7.8+ / 8.0  or  MariaDB 10.3+   (InnoDB, utf8mb4)
--  Import : cPanel > phpMyAdmin > select database > Import > this file
--  Notes  : * No stored procedures/functions/triggers (often blocked on
--             shared hosting). All derived numbers come from VIEWS and
--             STORED GENERATED COLUMNS, which work on standard plans.
--           * Working-day aging (Excel NETWORKDAYS) is computed in PHP.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. USERS & ACCESS
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(120) NOT NULL,
  email           VARCHAR(160) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,                 -- PHP password_hash()
  role            ENUM('admin','section_a','section_b','viewer') NOT NULL DEFAULT 'viewer',
  team            VARCHAR(80)  NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  failed_logins   TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- brute-force lockout
  locked_until    DATETIME     NULL,
  last_login_at   DATETIME     NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which role may edit which field (replaces Excel Section A / B protected ranges).
-- Admin edits everything; viewer edits nothing. Checked server-side on every save.
CREATE TABLE field_permissions (
  role        ENUM('section_a','section_b') NOT NULL,
  entity      ENUM('project','bill','advance') NOT NULL,
  field_name  VARCHAR(60) NOT NULL,
  PRIMARY KEY (role, entity, field_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. LOOKUP LISTS  (all dropdowns; FK-linked so typos like
--    "North West" vs "North-west" can no longer happen)
-- ---------------------------------------------------------------------
CREATE TABLE lookups (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  list_name   ENUM('financial_year','region','programme','unit_config',
                   'donor_status','project_type') NOT NULL,
  value       VARCHAR(80) NOT NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_lookup (list_name, value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. SYSTEM SETTINGS  (the "magic numbers" from the Excel formulas)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  setting_key    VARCHAR(60) PRIMARY KEY,
  setting_value  VARCHAR(255) NOT NULL,
  description    VARCHAR(255) NULL,
  updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. PROJECTS  (one row per project — replaces Data sheet master cols)
--    [A] = Section A edits   [B] = Section B edits   (admin: all)
-- ---------------------------------------------------------------------
CREATE TABLE projects (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  serial_no            INT UNSIGNED NULL,
  unit_id              VARCHAR(20)  NULL,                         -- [A]
  name                 VARCHAR(255) NOT NULL,                     -- [A]
  contractor_name      VARCHAR(160) NULL,                         -- [A]
  supplier_name        VARCHAR(160) NULL,                         -- [A] material supplier (Excel col F)
  build_year_id        INT UNSIGNED NULL,                         -- [A] lookups.financial_year
  region_id            INT UNSIGNED NULL,                         -- [A]
  programme_id         INT UNSIGNED NULL,                         -- [A]
  unit_config_id       INT UNSIGNED NULL,                         -- [A]
  donor_status_id      INT UNSIGNED NULL,                         -- [A]
  project_type_id      INT UNSIGNED NULL,                         -- [A] Single LOA / 2 LOA / OFM
  no_of_units          SMALLINT UNSIGNED NULL,                    -- [A]
  no_of_requisitions   SMALLINT UNSIGNED NOT NULL DEFAULT 1,      -- [A] drives all "project counts"

  -- Donor pitch
  donor_building_cost  DECIMAL(15,2) NULL,                        -- [A]
  donor_tax            DECIMAL(15,2) NULL,                        -- [A]
  donor_commitment     DECIMAL(15,2) NULL,                        -- [A] if blank = building + tax
  requisition_raised   TINYINT(1) NOT NULL DEFAULT 0,             -- [A]
  requisition_area     DECIMAL(12,2) NULL,                        -- [A] SFT

  -- Construction budget
  budget_consultancy   DECIMAL(15,2) NULL,                        -- [A]
  budget_building      DECIMAL(15,2) NULL,                        -- [A]
  budget_tax           DECIMAL(15,2) NULL,                        -- [A]
  budget_submitted     TINYINT(1) NOT NULL DEFAULT 0,             -- [A]
  submitted_budget     DECIMAL(15,2) NULL,                        -- [A] reference only (Excel col P); budget card uses calculated total

  -- Award
  award_consultancy    DECIMAL(15,2) NULL,                        -- [A]
  award_building       DECIMAL(15,2) NULL,                        -- [A]
  award_tax            DECIMAL(15,2) NULL,                        -- [A]
  ofm_expected_cost    DECIMAL(15,2) NULL,                        -- [A] expected OFM steel
  ofm_expected_saving  DECIMAL(15,2) NULL,                        -- [A]
  engineering_estimate DECIMAL(15,2) NULL,                        -- [A]
  award_area           DECIMAL(12,2) NULL,                        -- [A] SFT
  award_date           DATE NULL,                                 -- [A]
  is_awarded           TINYINT(1) NOT NULL DEFAULT 0,             -- [A]

  -- Closing
  actual_area          DECIMAL(12,2) NULL,                        -- [A] SFT
  is_closed            TINYINT(1) NOT NULL DEFAULT 0,             -- [A]

  -- Opening payments made before this system existed
  paid_till_jun_2026   DECIMAL(15,2) NULL,                        -- [A]
  paid_jul_aug_2026    DECIMAL(15,2) NULL,                        -- [A]

  -- Solar
  solar_requisition    DECIMAL(15,2) NULL,                        -- [A]
  solar_awarded        DECIMAL(15,2) NULL,                        -- [A]

  import_batch_id      INT UNSIGNED NULL,
  created_by           INT UNSIGNED NULL,
  updated_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,

  KEY idx_proj_unit (unit_id),
  KEY idx_proj_filters (build_year_id, region_id, programme_id, unit_config_id, donor_status_id, project_type_id),
  KEY idx_proj_status (is_awarded, is_closed),
  CONSTRAINT fk_proj_fy     FOREIGN KEY (build_year_id)   REFERENCES lookups(id),
  CONSTRAINT fk_proj_region FOREIGN KEY (region_id)       REFERENCES lookups(id),
  CONSTRAINT fk_proj_prog   FOREIGN KEY (programme_id)    REFERENCES lookups(id),
  CONSTRAINT fk_proj_unit   FOREIGN KEY (unit_config_id)  REFERENCES lookups(id),
  CONSTRAINT fk_proj_donor  FOREIGN KEY (donor_status_id) REFERENCES lookups(id),
  CONSTRAINT fk_proj_type   FOREIGN KEY (project_type_id) REFERENCES lookups(id),
  CONSTRAINT fk_proj_cby    FOREIGN KEY (created_by)      REFERENCES users(id),
  CONSTRAINT fk_proj_uby    FOREIGN KEY (updated_by)      REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. BILLS  (ONE table for every bill type — replaces the 39 fixed
--    column blocks in the Data sheet. No more 15-RB limit.)
-- ---------------------------------------------------------------------
CREATE TABLE bills (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id         INT UNSIGNED NOT NULL,
  bill_type          ENUM('running','final','material','ofm','consultancy',
                          'retention','solar','solar_final') NOT NULL,
  seq_no             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  bill_ref           VARCHAR(40) NOT NULL,        -- 'RB 01','FINAL','MRB 03','OFM 01','Soil Testing','RM 01','Solar 01','Solar Final'
  supplier_name      VARCHAR(160) NULL,           -- [A] OFM / consultancy / solar only

  ho_receiving_date  DATE NULL,                   -- [A]
  handover_date      DATE NULL,                   -- [A] handover to accounts
  apm_verified_amount DECIMAL(15,2) NULL,         -- [A] final bill only (Contractor/APM verified amount)
  ho_verified_amount  DECIMAL(15,2) NULL,         -- [A] final bill only (HO verified amount)
  invoice_date       DATE NULL,                   -- [B]
  invoice_ref        VARCHAR(60) NULL,            -- [B] duplicate check
  submission_date    DATE NULL,                   -- [B] submission in finance
  payment_date       DATE NULL,                   -- [B] payment transfer date
  workdone_amount    DECIMAL(15,2) NULL,          -- [B] (retention bills: amount released)
  tax_amount         DECIMAL(15,2) NULL,          -- [B] running & final only
  remarks            ENUM('Hold due to Invoice','Hold due to Supporting Documents',
                          'Hold due to HOTO') NULL, -- [B] final bill only

  -- auto-calculated, identical to the Excel logic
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

  UNIQUE KEY uq_bill (project_id, bill_type, seq_no),
  KEY idx_bill_stage (stage),
  KEY idx_bill_type_stage (bill_type, stage),
  KEY idx_bill_invoice_ref (invoice_ref),
  KEY idx_bill_payment (payment_date),
  CONSTRAINT fk_bill_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_bill_cby     FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_bill_uby     FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. ADVANCES  (Mobilization + Solar)  — all fields [B]
-- ---------------------------------------------------------------------
CREATE TABLE advances (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id        INT UNSIGNED NOT NULL,
  advance_type      ENUM('mobilization','solar') NOT NULL,
  issue_date        DATE NULL,
  amount            DECIMAL(15,2) NULL,
  recovered_amount  DECIMAL(15,2) NOT NULL DEFAULT 0,
  pending_amount    DECIMAL(15,2) AS (IFNULL(amount,0) - IFNULL(recovered_amount,0)) STORED,
  import_batch_id   INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by        INT UNSIGNED NULL,
  updated_at        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_adv (project_id, advance_type),
  KEY idx_adv_open (advance_type, pending_amount),
  CONSTRAINT fk_adv_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_adv_uby     FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. ACCRUAL & BUDGET  (replaces Backend sheet)  — admin only
-- ---------------------------------------------------------------------
CREATE TABLE accrual_lines (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id       INT UNSIGNED NULL,
  unit_id          VARCHAR(20) NOT NULL,             -- match key from Accrual_Capex file
  build_year       VARCHAR(7)  NULL,                 -- FY reference is grouped by this
  project_name     VARCHAR(255) NULL,
  latest_estimate  DECIMAL(15,2) NULL,               -- LE  (B)
  closing_amount   DECIMAL(15,2) NULL,               -- Total Accrual / Closing (C)
  accrual_to_book  DECIMAL(15,2) AS (IFNULL(closing_amount,0) - IFNULL(latest_estimate,0)) STORED,  -- C - B
  imported_from    VARCHAR(120) NULL,
  import_batch_id  INT UNSIGNED NULL,
  imported_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_accrual_unit (unit_id, build_year),
  CONSTRAINT fk_accr_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE capex_budget_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  financial_year  VARCHAR(7)  NOT NULL,
  item_code       VARCHAR(30) NULL,
  item_name       VARCHAR(160) NOT NULL,
  amount          DECIMAL(15,2) NOT NULL DEFAULT 0,
  KEY idx_capex_fy (financial_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- How each FY's reference figure is built on the Payments page.
-- consumed_mode 'zero' reproduces today's Excel rule
-- (accrual years show consumed = 0 until accrual data is updated).
CREATE TABLE fy_reference (
  financial_year  VARCHAR(7) PRIMARY KEY,
  source          ENUM('accrual','approved_budget','manual') NOT NULL,
  manual_amount   DECIMAL(15,2) NULL,
  consumed_mode   ENUM('live','zero') NOT NULL DEFAULT 'live',
  note            VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. AUDIT LOG  (every change, who / when / old → new)
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  entity      ENUM('project','bill','advance','accrual','capex','settings','user','lookup') NOT NULL,
  entity_id   INT UNSIGNED NOT NULL,
  action      ENUM('create','update','delete','import','undo','login') NOT NULL,
  field_name  VARCHAR(60) NULL,
  old_value   TEXT NULL,
  new_value   TEXT NULL,
  ip_address  VARCHAR(45) NULL,
  import_batch_id INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_entity (entity, entity_id),
  KEY idx_audit_batch (import_batch_id),
  KEY idx_audit_user (user_id, created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. IMPORT BATCHES  (every Excel import; used for reports and undo)
-- ---------------------------------------------------------------------
CREATE TABLE import_batches (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  import_type     ENUM('workbook','accrual') NOT NULL,
  file_name       VARCHAR(255) NOT NULL,
  stored_file     VARCHAR(255) NOT NULL,
  mode            ENUM('first_load','fill_blanks','overwrite') NOT NULL DEFAULT 'first_load',
  status          ENUM('staged','imported','undone','failed') NOT NULL DEFAULT 'staged',
  summary_json    MEDIUMTEXT NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  imported_at     DATETIME NULL,
  undone_at       DATETIME NULL,
  CONSTRAINT fk_batch_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Old / alternative spellings that map to a list value (e.g. "North West" -> "North-west")
CREATE TABLE lookup_aliases (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  list_name  VARCHAR(40) NOT NULL,
  alias      VARCHAR(120) NOT NULL,
  lookup_id  INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_alias (list_name, alias),
  CONSTRAINT fk_alias_lookup FOREIGN KEY (lookup_id) REFERENCES lookups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- VIEWS  (replace the Excel formula columns & Calc_Bills sheet)
-- =====================================================================

-- Per-project bill aggregates
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bill_totals AS
SELECT
  b.project_id,
  SUM(CASE WHEN b.bill_type IN ('running','final')     THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS building_workdone,
  SUM(CASE WHEN b.bill_type IN ('running','final')     THEN IFNULL(b.tax_amount,0)      ELSE 0 END) AS building_tax,
  SUM(CASE WHEN b.bill_type IN ('material','ofm')      THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS material_workdone,
  SUM(CASE WHEN b.bill_type = 'consultancy'            THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS consultancy_workdone,
  SUM(CASE WHEN b.bill_type IN ('solar','solar_final') THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS solar_workdone,
  SUM(CASE WHEN b.bill_type = 'retention'              THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS retention_released,
  SUM(CASE WHEN b.stage = 'Paid' THEN b.total_amount ELSE 0 END)                                     AS paid_value,
  SUM(CASE WHEN b.stage IS NOT NULL AND b.stage <> 'Paid' THEN 1 ELSE 0 END)                          AS pending_bill_count,
  MAX(b.payment_date)                                                                                 AS last_payment_date
FROM bills b
GROUP BY b.project_id;

-- Full project picture. Formulas mirror the Excel Data sheet exactly:
--   Donor Commitment (T) = U + V          Budget Total (Z)       = AA + AB + AC
--   Consultancy Award (AG) = AA           Construction Award(AH) = AI + AJ + AK
--   Award Total (AF) = AG + AH            Eng. Estimate Total(AR)= AQ + AG
--   Profit % (AS) = AH / AQ - 0.85        Actual Area (AZ)       = AL
--   Actual Building (AW) = RB+Final workdone + Paid Till June + Paid Jul-Aug
--   Actual Construction (AV) = AW + AX(tax) + AY(material+OFM);  Actual Total (AT) = AU + AV
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_project_financials AS
SELECT
  x.*,
  x.award_consultancy_eff + x.award_construction                                       AS award_total,
  CASE WHEN x.engineering_estimate IS NULL THEN NULL
       ELSE x.engineering_estimate + x.award_consultancy_eff END                        AS engineering_estimate_total,
  CASE WHEN IFNULL(x.engineering_estimate,0) = 0 OR x.award_construction = 0 THEN NULL
       ELSE x.award_construction / x.engineering_estimate - 0.85 END                    AS contractor_profit_pct,
  x.actual_building + x.actual_tax + x.actual_material_ofm                              AS actual_construction,
  x.actual_consultancy + x.actual_building + x.actual_tax + x.actual_material_ofm       AS actual_total,
  CASE WHEN IFNULL(x.requisition_area,0) = 0 OR x.donor_total = 0 THEN NULL
       ELSE x.donor_total / x.requisition_area END                                      AS donor_per_sft,
  CASE WHEN IFNULL(x.requisition_area,0) = 0 OR x.budget_total = 0 THEN NULL
       ELSE x.budget_total / x.requisition_area END                                     AS budget_per_sft,
  CASE WHEN IFNULL(x.award_area,0) = 0 OR x.award_construction = 0 THEN NULL
       ELSE x.award_construction / x.award_area END                                     AS award_per_sft,
  CASE WHEN IFNULL(x.actual_area_eff,0) = 0
         OR (x.actual_building + x.actual_tax + x.actual_material_ofm) = 0 THEN NULL
       ELSE (x.actual_building + x.actual_tax + x.actual_material_ofm) / x.actual_area_eff END AS actual_per_sft,
  x.retention_hold - x.retention_released                                               AS retention_pending
FROM (
  SELECT
    p.id AS project_id, p.serial_no, p.unit_id, p.name, p.contractor_name, p.supplier_name,
    p.build_year_id, p.region_id, p.programme_id, p.unit_config_id, p.donor_status_id, p.project_type_id,
    fy.value AS build_year, rg.value AS region, pg.value AS programme,
    uc.value AS unit_config, ds.value AS donor_status, pt.value AS project_type,
    p.no_of_units, p.no_of_requisitions, p.requisition_raised, p.is_awarded, p.is_closed, p.budget_submitted,
    CASE WHEN p.is_closed = 1        THEN 'Project Closed'
         WHEN p.is_awarded = 1       THEN 'Project Awarded'
         WHEN p.budget_submitted = 1 THEN 'Budget Submitted'
         ELSE 'Donor Pitched' END                                                         AS project_status,
    COALESCE(p.donor_commitment, IFNULL(p.donor_building_cost,0) + IFNULL(p.donor_tax,0)) AS donor_total,
    IFNULL(p.budget_consultancy,0) + IFNULL(p.budget_building,0) + IFNULL(p.budget_tax,0) AS budget_total,
    p.submitted_budget,
    COALESCE(p.award_consultancy, p.budget_consultancy, 0)                                AS award_consultancy_eff,
    IFNULL(p.award_building,0) + IFNULL(p.award_tax,0) + IFNULL(p.ofm_expected_cost,0)    AS award_construction,
    p.engineering_estimate, p.ofm_expected_cost, p.ofm_expected_saving, p.award_date,
    IFNULL(bt.building_workdone,0) + IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0) AS actual_building,
    IFNULL(bt.building_tax,0)                                                            AS actual_tax,
    IFNULL(bt.material_workdone,0)                                                       AS actual_material_ofm,
    IFNULL(bt.consultancy_workdone,0)                                                    AS actual_consultancy,
    p.requisition_area, p.award_area, COALESCE(p.actual_area, p.award_area)              AS actual_area_eff,
    IFNULL(p.paid_till_jun_2026,0)                                                       AS paid_till_jun_2026,
    IFNULL(p.paid_jul_aug_2026,0)                                                        AS paid_jul_aug_2026,
    ROUND(IFNULL(bt.building_workdone,0) *
          (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) AS retention_hold,
    IFNULL(bt.retention_released,0)                                                      AS retention_released,
    p.solar_requisition, p.solar_awarded, IFNULL(bt.solar_workdone,0)                    AS solar_closing,
    IFNULL(bt.paid_value,0)                                                              AS bills_paid_value,
    IFNULL(bt.paid_value,0) + IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0) AS total_paid,
    IFNULL(bt.pending_bill_count,0)                                                      AS pending_bill_count,
    bt.last_payment_date,
    COALESCE(bt.last_payment_date,
             (SELECT CAST(setting_value AS DATE) FROM settings WHERE setting_key = 'fallback_last_payment_date')) AS last_payment_effective
  FROM projects p
  LEFT JOIN v_bill_totals bt ON bt.project_id = p.id
  LEFT JOIN lookups fy ON fy.id = p.build_year_id
  LEFT JOIN lookups rg ON rg.id = p.region_id
  LEFT JOIN lookups pg ON pg.id = p.programme_id
  LEFT JOIN lookups uc ON uc.id = p.unit_config_id
  LEFT JOIN lookups ds ON ds.id = p.donor_status_id
  LEFT JOIN lookups pt ON pt.id = p.project_type_id
) x;

-- Bill-level view for Bill Tracker / Payments (aging computed in PHP)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bills_enriched AS
SELECT
  b.*,
  p.name AS project_name, p.contractor_name, p.is_closed, p.is_awarded, p.build_year_id,
  fy.value AS build_year,
  CASE b.bill_type
    WHEN 'running' THEN 'Running Bill'   WHEN 'final' THEN 'Final Bill'
    WHEN 'material' THEN 'Material Bill' WHEN 'ofm' THEN 'OFM Bill'
    WHEN 'consultancy' THEN 'Consultancy' WHEN 'retention' THEN 'Retention Bill'
    ELSE 'Solar Bill' END                                                               AS bill_type_label
FROM bills b
JOIN projects p ON p.id = b.project_id
LEFT JOIN lookups fy ON fy.id = p.build_year_id;

-- Duplicate invoice references (Bill Tracker red panel)
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_duplicate_invoice_refs AS
SELECT invoice_ref, COUNT(*) AS occurrences
FROM bills
WHERE invoice_ref IS NOT NULL AND invoice_ref <> ''
GROUP BY invoice_ref
HAVING COUNT(*) > 1;

-- =====================================================================
-- SEED DATA
-- =====================================================================
INSERT INTO settings (setting_key, setting_value, description) VALUES
 ('retention_percent',          '5',          'Retention hold % on running + final workdone (tax excluded)'),
 ('stale_days',                 '60',         'Active project (awarded, not closed) with no payment for 60+ days is flagged stale'),
 ('fallback_last_payment_date', '2026-09-10', 'Used as last payment date when a project has no payment recorded'),
 ('current_fy',                 '2026-27',    'Default financial year filter'),
 ('weekend_days',               'Sat,Sun',    'Excluded from working-day aging'),
 ('opening_cutoff_date',        '2026-08-31', 'Payments Part 1 = everything paid up to this date'),
 ('part2_start_month',          '2026-09',    'Payments Part 2 first month'),
 ('part2_end_month',            '2028-12',    'Payments Part 2 last month'),
 ('max_upload_mb',              '20',         'Largest Excel file accepted by the importer');

INSERT INTO lookups (list_name, value, sort_order) VALUES
 ('financial_year','2023-24',1),('financial_year','2024-25',2),('financial_year','2025-26',3),('financial_year','2026-27',4),
 ('region','Central',1),('region','North',2),('region','North Punjab',3),('region','North-west',4),('region','Lower Sindh',5),
 ('region','Upper Sindh',6),('region','PS-South',7),('region','South',8),('region','South Punjab',9),('region','South-west',10),
 ('programme','Flagship',1),('programme','Partnership',2),
 ('donor_status','Donor Committed',1),('donor_status','Self Build',2),
 ('project_type','Single LOA',1),('project_type','2 LOA',2),('project_type','OFM',3),
 ('unit_config','1P',1),('unit_config','1P Ext',2),('unit_config','1P Ext.',3),('unit_config','1P Ext.+1S',4),('unit_config','1P&1S',5),
 ('unit_config','1P&2S',6),('unit_config','1P+1S',7),('unit_config','1P+1S Ext.',8),('unit_config','1S',9),('unit_config','1S Ext.',10),
 ('unit_config','1S+1S Ext.',11),('unit_config','12HS',12),('unit_config','2 HS rooms',13),('unit_config','2P',14),('unit_config','2P & 1S',15),
 ('unit_config','2P Ext.',16),('unit_config','2P+2S',17),('unit_config','2S',18),('unit_config','3P',19),('unit_config','labs',20),
 ('unit_config','Vocational Room',21);

INSERT INTO fy_reference (financial_year, source, consumed_mode, note) VALUES
 ('2023-24','accrual','zero','Consumed shown as 0 until accrual data is updated'),
 ('2024-25','accrual','zero','Consumed shown as 0 until accrual data is updated'),
 ('2025-26','accrual','zero','Consumed shown as 0 until accrual data is updated'),
 ('2026-27','approved_budget','live','Approved CAPEX budget, consumed live');

INSERT INTO capex_budget_items (financial_year, item_code, item_name, amount) VALUES
 ('2026-27','Building CL-00001','New Projects (Flagship)',3262656868.37),
 ('2026-27','Building CL-00002','New Projects (Partnership)',794075030.05),
 ('2026-27','Building CL-00004','TCF New College',324923196.00),
 ('2026-27','Building CL-00005','Development with Covered Parking for Event',5000000.00),
 ('2026-27','Building CL-00003','HS Room',20000000.00);

-- Section A / B edit rights (mirrors the Excel protected ranges)
INSERT INTO field_permissions (role, entity, field_name) VALUES
 ('section_a','project','unit_id'),('section_a','project','supplier_name'),('section_a','project','submitted_budget'),('section_a','project','name'),('section_a','project','contractor_name'),
 ('section_a','project','build_year_id'),('section_a','project','region_id'),('section_a','project','programme_id'),
 ('section_a','project','unit_config_id'),('section_a','project','donor_status_id'),('section_a','project','project_type_id'),
 ('section_a','project','no_of_units'),('section_a','project','no_of_requisitions'),
 ('section_a','project','donor_building_cost'),('section_a','project','donor_tax'),('section_a','project','donor_commitment'),
 ('section_a','project','requisition_raised'),('section_a','project','requisition_area'),
 ('section_a','project','budget_consultancy'),('section_a','project','budget_building'),('section_a','project','budget_tax'),
 ('section_a','project','budget_submitted'),
 ('section_a','project','award_consultancy'),('section_a','project','award_building'),('section_a','project','award_tax'),
 ('section_a','project','ofm_expected_cost'),('section_a','project','ofm_expected_saving'),('section_a','project','engineering_estimate'),
 ('section_a','project','award_area'),('section_a','project','award_date'),('section_a','project','is_awarded'),
 ('section_a','project','actual_area'),('section_a','project','is_closed'),
 ('section_a','project','paid_till_jun_2026'),('section_a','project','paid_jul_aug_2026'),
 ('section_a','project','solar_requisition'),('section_a','project','solar_awarded'),
 ('section_a','bill','supplier_name'),('section_a','bill','ho_receiving_date'),('section_a','bill','handover_date'),
 ('section_a','bill','apm_verified_amount'),('section_a','bill','ho_verified_amount'),
 ('section_b','bill','invoice_date'),('section_b','bill','invoice_ref'),('section_b','bill','submission_date'),
 ('section_b','bill','payment_date'),('section_b','bill','workdone_amount'),('section_b','bill','tax_amount'),
 ('section_b','bill','remarks'),
 ('section_b','advance','issue_date'),('section_b','advance','amount'),('section_b','advance','recovered_amount');

INSERT INTO lookup_aliases (list_name, alias, lookup_id)
SELECT 'region','North West', id FROM lookups WHERE list_name='region' AND value='North-west' UNION ALL
SELECT 'region','South West', id FROM lookups WHERE list_name='region' AND value='South-west' UNION ALL
SELECT 'region','Northwest',  id FROM lookups WHERE list_name='region' AND value='North-west' UNION ALL
SELECT 'region','Southwest',  id FROM lookups WHERE list_name='region' AND value='South-west';

-- First admin user is created by the installer (install.php) in Sprint 1,
-- so no default password is ever shipped inside this file.
