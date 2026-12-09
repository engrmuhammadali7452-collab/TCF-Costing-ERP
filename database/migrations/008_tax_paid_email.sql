-- =====================================================================
--  Migration 008: Tax %, Amount Paid to Contractor, payment emails
-- =====================================================================
ALTER TABLE bills ADD COLUMN tax_pct DECIMAL(7,4) NULL AFTER workdone_amount;
ALTER TABLE bills ADD COLUMN amount_paid DECIMAL(15,2) NULL AFTER payment_date;
ALTER TABLE maint_bills ADD COLUMN tax_pct DECIMAL(7,4) NULL AFTER workdone_amount;
ALTER TABLE maint_bills ADD COLUMN amount_paid DECIMAL(15,2) NULL AFTER payment_date;
ALTER TABLE solar_project_bills ADD COLUMN amount_paid DECIMAL(15,2) NULL AFTER payment_date;
ALTER TABLE opex_claims ADD COLUMN amount_paid DECIMAL(15,2) NULL AFTER payment_date;
ALTER TABLE opex_staff ADD COLUMN email VARCHAR(160) NULL AFTER department;
ALTER TABLE audit_log MODIFY entity ENUM('project','bill','advance','accrual','capex','settings','user','lookup',
  'maint_project','maint_bill','maint_campus','opex_staff','opex_claim','opex_advance','budget_head','solar_project','solar_bill','contractor') NOT NULL;

CREATE TABLE contractors (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(160) NOT NULL,
  ctype      VARCHAR(20)  NOT NULL DEFAULT 'Contractor',   -- Contractor / Supplier / Vendor / Consultant
  email      VARCHAR(160) NULL,
  phone      VARCHAR(60)  NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_contractor_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_log (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity      VARCHAR(20)  NOT NULL,          -- bill / maint_bill / solar_bill / opex_claim
  entity_id   INT UNSIGNED NOT NULL,
  pay_key     VARCHAR(120) NOT NULL,          -- entity:id:date:amount — one email per payment
  to_name     VARCHAR(160) NULL,
  to_email    VARCHAR(160) NULL,
  cc          VARCHAR(255) NULL,
  subject     VARCHAR(255) NULL,
  body        TEXT NULL,
  status      ENUM('sent','failed','no_email') NOT NULL,
  error       VARCHAR(500) NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_key (pay_key),
  KEY idx_email_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
 ('email_enabled', '1', 'Send a payment email when Amount Paid to Contractor + Payment date are saved (1 = yes, 0 = no)'),
 ('email_start_date', '2026-10-05', 'Payments dated before this day never send emails (protects old data)'),
 ('email_from', '', 'Sending address, e.g. payments@tcfengineering.org'),
 ('email_from_name', 'TCF Engineering — Payments', 'Name shown as sender'),
 ('email_cc', '', 'Fixed CC address(es), comma separated'),
 ('smtp_host', '', 'SMTP server (blank = use the server mail function)'),
 ('smtp_port', '465', 'SMTP port (465 = SSL, 587 = TLS)'),
 ('smtp_user', '', 'SMTP user (usually the full email address)'),
 ('smtp_pass', '', 'SMTP password'),
 ('smtp_secure', 'ssl', 'ssl / tls / none');

INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
 ('section_b','bill','tax_pct'),('section_b','bill','amount_paid'),('section_b','mat_bill','amount_paid'),
 ('section_b','solar_bill','amount_paid'),('section_e','maint_bill','tax_pct'),('section_e','maint_bill','amount_paid'),
 ('section_e','opex_claim','amount_paid'),('section_d','opex_staff','email');
