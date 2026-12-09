-- Migration 014: Year-end accrual & next-year cashflow — months to spread each project's balance (typed per project and year)
CREATE TABLE IF NOT EXISTS accrual_plan (
  project_id INT UNSIGNED NOT NULL,
  financial_year VARCHAR(9) NOT NULL,
  months TINYINT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (project_id, financial_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
