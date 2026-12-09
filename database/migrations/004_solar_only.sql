-- =====================================================================
--  Migration 004: Solar Only projects (solar at existing schools, NOT new projects)
--  Kept in their own tables so New Projects numbers are never affected.
-- =====================================================================
ALTER TABLE field_permissions MODIFY entity ENUM('project','bill','advance','maint_project','maint_bill','opex_claim','opex_advance','opex_staff','solar_project','solar_bill') NOT NULL;
ALTER TABLE audit_log MODIFY entity ENUM('project','bill','advance','accrual','capex','settings','user','lookup',
  'maint_project','maint_bill','maint_campus','opex_staff','opex_claim','opex_advance','budget_head','solar_project','solar_bill') NOT NULL;

CREATE TABLE solar_projects (
  id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                   VARCHAR(255) NOT NULL,          -- [A]
  region                 VARCHAR(80)  NULL,              -- [A]
  solar_build_year       VARCHAR(7)   NULL,              -- [A]
  contractor_name        VARCHAR(160) NULL,              -- [A]
  solar_requisition      DECIMAL(15,2) NULL,             -- [A]
  solar_awarded          DECIMAL(15,2) NULL,             -- [A]
  adv_invoice_date       DATE NULL,                      -- [B]
  adv_submission_date    DATE NULL,                      -- [B]
  adv_paid_date          DATE NULL,                      -- [B]
  adv_amount             DECIMAL(15,2) NULL,             -- [B]
  adv_opening_recovered  DECIMAL(15,2) NULL,             -- [B]
  adv_recovered          DECIMAL(15,2) NOT NULL DEFAULT 0, -- auto
  import_batch_id        INT UNSIGNED NULL,
  created_by             INT UNSIGNED NULL,
  updated_by             INT UNSIGNED NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_sp_name (name),
  KEY idx_sp_fy (solar_build_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE solar_project_bills (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  solar_project_id   INT UNSIGNED NOT NULL,
  bill_type          ENUM('solar','solar_final') NOT NULL,
  seq_no             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  bill_ref           VARCHAR(40) NOT NULL,
  supplier_name      VARCHAR(160) NULL,          -- [B]
  ho_receiving_date  DATE NULL,                  -- [C]
  handover_date      DATE NULL,                  -- [C]
  invoice_date       DATE NULL,                  -- [B]
  invoice_ref        VARCHAR(60) NULL,           -- [B]
  submission_date    DATE NULL,                  -- [B]
  payment_date       DATE NULL,                  -- [B]
  workdone_amount    DECIMAL(15,2) NULL,         -- [B]
  recovery_pct       DECIMAL(7,4) NULL,          -- [B] (Solar Bill 01)
  adv_deduction      DECIMAL(15,2) NULL,         -- auto
  net_payable        DECIMAL(15,2) AS (IFNULL(workdone_amount,0) - IFNULL(adv_deduction,0)) STORED,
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
  UNIQUE KEY uq_spbill (solar_project_id, bill_type, seq_no),
  KEY idx_spbill_pay (payment_date),
  CONSTRAINT fk_spbill_project FOREIGN KEY (solar_project_id) REFERENCES solar_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_a','solar_project','name'),('section_a','solar_project','region'),('section_a','solar_project','solar_build_year'),
 ('section_a','solar_project','contractor_name'),('section_a','solar_project','solar_requisition'),('section_a','solar_project','solar_awarded'),
 ('section_b','solar_project','adv_invoice_date'),('section_b','solar_project','adv_submission_date'),('section_b','solar_project','adv_paid_date'),
 ('section_b','solar_project','adv_amount'),('section_b','solar_project','adv_opening_recovered'),
 ('section_c','solar_bill','ho_receiving_date'),('section_c','solar_bill','handover_date'),
 ('section_b','solar_bill','supplier_name'),('section_b','solar_bill','invoice_date'),('section_b','solar_bill','invoice_ref'),
 ('section_b','solar_bill','submission_date'),('section_b','solar_bill','payment_date'),('section_b','solar_bill','workdone_amount'),
 ('section_b','solar_bill','recovery_pct');
