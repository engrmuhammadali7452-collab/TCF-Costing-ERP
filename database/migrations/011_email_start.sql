-- Migration 011: payment emails start from payments dated 05-Oct-2026 (only if the old default is still set)
UPDATE settings SET setting_value = '2026-10-05' WHERE setting_key = 'email_start_date' AND setting_value = '2026-10-01';
