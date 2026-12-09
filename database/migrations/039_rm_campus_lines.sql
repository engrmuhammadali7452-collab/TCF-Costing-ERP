-- =====================================================================
--  Migration 039: R&M - one award / PR with several campuses, each campus in its own budget category.
--  Nothing is deleted.
-- =====================================================================
CREATE TABLE IF NOT EXISTS maint_project_lines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  maint_project_id INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  budget_category VARCHAR(160) NULL,
  school_ids VARCHAR(120) NULL,
  unit_ids VARCHAR(120) NULL,
  award_wo_tax DECIMAL(15,2) NULL,
  award_tax DECIMAL(15,2) NULL,
  campus VARCHAR(400) NULL,
  region VARCHAR(80) NULL,
  budget_group VARCHAR(20) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mpl_project (maint_project_id),
  KEY idx_mpl_cat (budget_category),
  CONSTRAINT fk_mpl_project FOREIGN KEY (maint_project_id) REFERENCES maint_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE maint_projects MODIFY unit_ids VARCHAR(600) NULL, MODIFY school_ids VARCHAR(600) NULL;
