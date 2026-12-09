-- =====================================================================
--  Migration 031: Statement of Account and IPC (Certificate of Payment) sheets. Nothing is deleted.
--  project_stages : the payment stages of a New Project (foundation, plinth ...) with an amount each; a running / final bill picks its stages
--  bill_docs      : the extra details typed on a sheet (LOA No., dates, P.O / W.H numbers, tax rates, R&M civil / electrical / plumbing split ...)
-- =====================================================================
CREATE TABLE IF NOT EXISTS project_stages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, sort_no SMALLINT NOT NULL DEFAULT 0,
  stage_name VARCHAR(250) NOT NULL, amount DECIMAL(15,2) NOT NULL DEFAULT 0, bill_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ps_project (project_id), KEY idx_ps_bill (bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS bill_docs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entity VARCHAR(20) NOT NULL, ref_id INT UNSIGNED NOT NULL, data MEDIUMTEXT NULL,
  updated_by INT UNSIGNED NULL, updated_at DATETIME NULL, UNIQUE KEY uq_bd (entity, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
