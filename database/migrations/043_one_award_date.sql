-- =====================================================================
--  Migration 043: New Projects - one Award Date for both LOAs (Services and Material Supply).
--  A project that only had an LOA date keeps it as its Award Date. Nothing is deleted.
-- =====================================================================
UPDATE projects SET award_date = COALESCE(loa_date_services, loa_date_material) WHERE award_date IS NULL AND COALESCE(loa_date_services, loa_date_material) IS NOT NULL;
