-- =====================================================================
--  Migration 038: R&M - details of every Unit ID / School ID. Nothing is deleted.
--  The two year fields can now hold the years of several IDs.
-- =====================================================================
ALTER TABLE maint_projects MODIFY last_maintained_year VARCHAR(120) NULL, MODIFY school_est_year VARCHAR(120) NULL;
