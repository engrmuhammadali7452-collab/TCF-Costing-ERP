-- =====================================================================
--  Migration 040: Solar - one project given to more than one contractor.
--  Each contractor has its own awarded amount and its own bills; the project total is the sum. Nothing is deleted.
-- =====================================================================
CREATE TABLE IF NOT EXISTS solar_contractors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity ENUM('np','sp') NOT NULL,
  ref_id INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  contractor_name VARCHAR(160) NOT NULL,
  awarded_amount DECIMAL(15,2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sc_ref (entity, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE projects MODIFY solar_contractor_name VARCHAR(400) NULL;
ALTER TABLE solar_projects MODIFY contractor_name VARCHAR(400) NULL;
