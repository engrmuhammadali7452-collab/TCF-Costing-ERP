-- Migration 017: Tax Amount is never typed — it is Workdone x Tax %. Old bills with a typed amount stay as they are (locked).
DELETE FROM field_permissions WHERE field_name = 'tax_amount' AND entity IN ('bill','maint_bill');
