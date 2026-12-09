-- =====================================================================
--  Migration 062: New Projects - Section B (Irfan) rights back to Irfan + Admin only.
--  Since v2.61.0 (setting np_b_roles = 'section_c,section_e') Abbas (C) and Ammad (E) also had every Section B right on New Projects.
--  User decision 21 Nov 2026: Irfan + Admin only. Abbas keeps his own rights (adds every bill, HO receiving, handover);
--  Ammad keeps R&M bills and Opex. Admin can tick roles again in Users & Access ("also work as Section B").
-- =====================================================================
INSERT INTO audit_log (user_id, entity, entity_id, action, field_name, old_value, new_value, created_at)
  SELECT NULL, 'settings', 0, 'update', 'np_b_roles (update 062: Irfan + Admin only)', setting_value, '', NOW() FROM settings WHERE setting_key = 'np_b_roles' AND setting_value <> '';
UPDATE settings SET setting_value = '' WHERE setting_key = 'np_b_roles';
