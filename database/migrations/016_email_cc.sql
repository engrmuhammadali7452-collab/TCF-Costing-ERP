-- Migration 016: fixed CC for payment emails (Ammad Siddiqui, M. Irfan) — only if no CC was set yet
UPDATE settings SET setting_value = 'ammad.siddiqui@tcf.org.pk, m.irfan@tcf.org.pk' WHERE setting_key = 'email_cc' AND (setting_value IS NULL OR setting_value = '');
