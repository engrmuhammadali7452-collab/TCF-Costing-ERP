-- Migration 020: School Building R&M — Consultancy bills (Special Projects only, checked in the app)
ALTER TABLE maint_bills MODIFY bill_type ENUM('running','final','material','ofm','consultancy') NOT NULL;
