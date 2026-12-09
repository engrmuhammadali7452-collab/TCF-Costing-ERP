-- =====================================================================
--  Migration 056:
--  1) New Projects: Section C (Abbas) and Section E (Ammad) also work as Section B (Irfan) - setting np_b_roles (changeable in Users & Access).
--  2) Departmental Opex: several claims of one person, head and month (e.g. several claims on the same day) - the one-claim-per-month rule is removed;
--     each claim can have its claim date and details.
--  3) Solar: one installation can feed other campuses of the same e-compound - solar_schools.fed_by_id (the school whose solar feeds it);
--     a New Projects solar can also feed existing schools - solar_schools.fed_by_project_id. Nothing is deleted.
-- =====================================================================
INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES ('np_b_roles', 'section_c,section_e', 'New Projects: roles that also have Section B (Irfan) rights');
ALTER TABLE opex_claims DROP INDEX uq_claim, ADD KEY idx_claim_person (staff_name, head_name, financial_year, period_month),
  ADD COLUMN claim_date DATE NULL AFTER period_month, ADD COLUMN claim_details VARCHAR(255) NULL AFTER claim_date;
INSERT IGNORE INTO field_permissions (role, entity, field_name) SELECT role, 'opex_claim', 'claim_date' FROM field_permissions WHERE entity = 'opex_claim' AND field_name = 'staff_name' LIMIT 1;
INSERT IGNORE INTO field_permissions (role, entity, field_name) SELECT role, 'opex_claim', 'claim_details' FROM field_permissions WHERE entity = 'opex_claim' AND field_name = 'staff_name' LIMIT 1;
ALTER TABLE solar_schools ADD COLUMN fed_by_id INT UNSIGNED NULL, ADD COLUMN fed_by_project_id INT UNSIGNED NULL, ADD KEY idx_ss_fed (fed_by_id), ADD KEY idx_ss_fedp (fed_by_project_id);
