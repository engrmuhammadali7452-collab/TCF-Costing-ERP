-- =====================================================================
--  Migration 042: Solar - bills against an existing school. Nothing is deleted.
-- =====================================================================
ALTER TABLE solar_projects ADD COLUMN school_ref_id INT UNSIGNED NULL, ADD KEY idx_sp_school (school_ref_id);
