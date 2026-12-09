-- Migration 013: Paid Till June 2026 / Paid Jul–Aug 2026 entered by Section B (like the other opening amounts)
DELETE FROM field_permissions WHERE role = 'section_a' AND entity = 'project' AND field_name IN ('paid_till_jun_2026','paid_jul_aug_2026');
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_b','project','paid_till_jun_2026'),('section_b','project','paid_jul_aug_2026');
