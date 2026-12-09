-- =====================================================================
--  Migration 002: production settings (v1.1)
--  Username sign-in, extra indexes, company / currency / backup settings.
-- =====================================================================

ALTER TABLE users ADD COLUMN username VARCHAR(60) NULL AFTER email;
ALTER TABLE users ADD UNIQUE KEY uq_users_username (username);
ALTER TABLE audit_log ADD KEY idx_audit_created (created_at);
ALTER TABLE import_batches ADD KEY idx_batch_status (status);
ALTER TABLE bills ADD KEY idx_bill_invoice_date (invoice_date);

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
 ('company_name',    'The Citizens Foundation', 'Shown in the sidebar and on exports'),
 ('company_address', '',                        'Company address'),
 ('company_phone',   '',                        'Company phone'),
 ('company_email',   '',                        'Company email'),
 ('currency_code',   'PKR',                     'ISO currency code'),
 ('currency_symbol', 'Rs',                      'Symbol shown before amounts'),
 ('backup_keep',     '14',                      'Number of automatic backups to keep'),
 ('force_https',     '0',                       '1 = always redirect to https:// (turn on after SSL is installed)');
