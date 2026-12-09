-- Migration 015: Departmental Opex entries that were with Section D (Naveed) move to Section C (Abbas)
UPDATE IGNORE field_permissions SET role = 'section_c' WHERE role = 'section_d' AND entity IN ('opex_claim','opex_advance','opex_staff');
DELETE FROM field_permissions WHERE role = 'section_d' AND entity IN ('opex_claim','opex_advance','opex_staff');
