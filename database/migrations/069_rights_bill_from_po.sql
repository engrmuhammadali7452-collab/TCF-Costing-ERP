-- =====================================================================
--  Migration 069 (v2.69.0): rights only. ADDITIVE: rows added to field_permissions; nothing else changes.
--  Abbas (Section C) can type the invoice no. and invoice date on the bills he receives: New Construction bills, Material / OFM bills,
--  Solar bills and R&M bills (Irfan and Ammad keep their rights).
--  Irfan (Section B) can type the Contractor Name and the Material Supplier name on New Construction projects (Inam keeps his rights).
-- =====================================================================
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES
  ('section_c', 'bill', 'invoice_ref'), ('section_c', 'bill', 'invoice_date'),
  ('section_c', 'mat_bill', 'invoice_ref'), ('section_c', 'mat_bill', 'invoice_date'),
  ('section_c', 'solar_bill', 'invoice_ref'), ('section_c', 'solar_bill', 'invoice_date'),
  ('section_c', 'maint_bill', 'invoice_ref'), ('section_c', 'maint_bill', 'invoice_date'),
  ('section_b', 'project', 'contractor_name'), ('section_b', 'project', 'supplier_name');
