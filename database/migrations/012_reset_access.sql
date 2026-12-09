-- Migration 012: access reset before go-live — every account except Admin is switched off (not deleted).
-- Admin re-creates or re-activates people in Users & Access.
UPDATE users SET is_active = 0 WHERE role <> 'admin';
