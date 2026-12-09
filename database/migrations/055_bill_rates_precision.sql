-- =====================================================================
--  Migration 055: New Projects bills - rates kept with more decimals, so a bill read from an Excel Statement of Account
--  (Update last payment status) gives exactly the same tax, advance deduction and material taxes as the statement.
--  Nothing is deleted; existing values stay the same.
-- =====================================================================
ALTER TABLE bills MODIFY tax_pct DECIMAL(13,9) NULL, MODIFY recovery_pct DECIMAL(13,9) NULL,
  MODIFY mat_gst_pct DECIMAL(13,9) NULL, MODIFY mat_gst_wh_pct DECIMAL(13,9) NULL, MODIFY mat_tax_pct DECIMAL(13,9) NULL, MODIFY mat_trans_tax_pct DECIMAL(13,9) NULL;
