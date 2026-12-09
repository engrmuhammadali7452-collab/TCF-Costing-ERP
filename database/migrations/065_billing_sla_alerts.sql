-- =====================================================================
--  Migration 065 (v2.65.9): Billing dashboard — holidays, urgent payments, Finance alert emails.
--  ADDITIVE ONLY: four new tables and new settings. No existing table, column or bill is changed or deleted.
-- =====================================================================
CREATE TABLE IF NOT EXISTS holidays (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  hdate DATE NOT NULL,
  name VARCHAR(120) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_holiday_date (hdate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS urgent_marks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity VARCHAR(20) NOT NULL,
  bill_id INT UNSIGNED NOT NULL,
  mark_date DATE NOT NULL,
  reason VARCHAR(300) NOT NULL,
  marked_by INT UNSIGNED NULL,
  marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cleared_at DATETIME NULL,
  cleared_by INT UNSIGNED NULL,
  clear_reason VARCHAR(300) NULL,
  KEY idx_urgent_bill (entity, bill_id),
  KEY idx_urgent_open (cleared_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_alerts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alert_date DATE NOT NULL,
  kind VARCHAR(20) NOT NULL,
  to_list VARCHAR(500) NULL,
  cc_list VARCHAR(500) NULL,
  n_normal INT NOT NULL DEFAULT 0,
  n_urgent INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL,
  error VARCHAR(500) NULL,
  subject VARCHAR(200) NULL,
  body MEDIUMTEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_alert_day (alert_date, kind, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_alert_bills (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alert_id INT UNSIGNED NOT NULL,
  entity VARCHAR(20) NOT NULL,
  bill_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  age_wd INT NULL,
  over_wd INT NULL,
  amount DECIMAL(15,2) NULL,
  KEY idx_fab_alert (alert_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
 ('sla_normal_days', '7', 'Finance timeline for normal payments, in working days after the submission date (submission day = day 0)'),
 ('sla_urgent_days', '3', 'Finance timeline for URGENT payments, in working days after the urgent mark (never later than the normal date)'),
 ('alert_enabled', '1', 'Finance overdue email: 1 = send every working day, 0 = off'),
 ('alert_time', '09:30', 'Finance overdue email: time (Pakistan time, HH:MM). The cron job must run every 30 minutes'),
 ('alert_to', '', 'Finance overdue email: To (emails, comma separated)'),
 ('alert_cc', '', 'Finance overdue email: CC (emails, comma separated)');

-- To / CC filled from the email addresses already saved on the Users page (Section B, E → To; Section A, C → CC). Admin can change them.
UPDATE settings SET setting_value = LEFT(IFNULL((SELECT GROUP_CONCAT(DISTINCT u.email ORDER BY u.role SEPARATOR ', ') FROM users u WHERE u.is_active = 1 AND u.role IN ('section_b','section_e') AND u.email LIKE '%@%'), ''), 255)
 WHERE setting_key = 'alert_to' AND setting_value = '';
UPDATE settings SET setting_value = LEFT(IFNULL((SELECT GROUP_CONCAT(DISTINCT u.email ORDER BY u.role SEPARATOR ', ') FROM users u WHERE u.is_active = 1 AND u.role IN ('section_a','section_c') AND u.email LIKE '%@%'), ''), 255)
 WHERE setting_key = 'alert_cc' AND setting_value = '';

-- Pakistan public holidays 2026 (Cabinet Division circular of 19 Jan 2026 and later notifications). Admin can edit the list.
INSERT IGNORE INTO holidays (hdate, name) VALUES
 ('2026-02-05', 'Kashmir Day'),
 ('2026-03-20', 'Eid-ul-Fitr'),
 ('2026-03-21', 'Eid-ul-Fitr'),
 ('2026-03-23', 'Pakistan Day'),
 ('2026-05-01', 'Labour Day'),
 ('2026-05-26', 'Eid-ul-Azha'),
 ('2026-05-27', 'Eid-ul-Azha'),
 ('2026-05-28', 'Eid-ul-Azha / Youm-e-Takbeer'),
 ('2026-06-25', 'Ashura (9 Muharram)'),
 ('2026-06-26', 'Ashura (10 Muharram)'),
 ('2026-08-14', 'Independence Day'),
 ('2026-08-26', 'Eid Milad-un-Nabi'),
 ('2026-11-09', 'Iqbal Day'),
 ('2026-12-25', 'Quaid-e-Azam Day / Christmas'),
 ('2027-02-05', 'Kashmir Day'),
 ('2027-03-23', 'Pakistan Day'),
 ('2027-05-01', 'Labour Day'),
 ('2027-08-14', 'Independence Day'),
 ('2027-11-09', 'Iqbal Day'),
 ('2027-12-25', 'Quaid-e-Azam Day / Christmas');
