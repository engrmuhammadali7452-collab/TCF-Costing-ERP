-- =====================================================================
--  Migration 030: School Building R&M - head-only (fund) projects. Nothing is deleted.
--  One project per budget head (one per region for a Regional head) with only the head and its bills:
--  Special Projects, Solar R&M, Regional funds. Its awarded amount and L.E follow the bills entered.
-- =====================================================================
ALTER TABLE maint_projects ADD COLUMN is_fund TINYINT(1) NOT NULL DEFAULT 0;
