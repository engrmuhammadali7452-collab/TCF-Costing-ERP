-- =====================================================================
--  Migration 054: R&M revised budget FY 2026-27 (management 5% overall cut).
--  Budget heads keep the ORIGINAL Nos / budget and a "5% cut applied?" flag; nos / amount become the REVISED figures
--  (the L.E works out Balance, Remaining Nos and Contingency on the revised budget). Nothing is deleted.
--  Good Category revised budget = 202,650,000 + rounding balance 894,527 = 203,544,527 (total = approved 1,319,654,025).
-- =====================================================================
ALTER TABLE budget_heads ADD COLUMN orig_nos INT NULL, ADD COLUMN orig_amount DECIMAL(15,2) NULL, ADD COLUMN cut_applied VARCHAR(10) NULL;
UPDATE budget_heads SET orig_nos = 177, orig_amount = 318600000, cut_applied = 'Yes', nos = 168, amount = 302400000 WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) = 'Average Category';
UPDATE budget_heads SET orig_nos = 85,  orig_amount = 552500000, cut_applied = 'No',  nos = 85,  amount = 552500000 WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) = 'Major Rehabilitation';
UPDATE budget_heads SET orig_nos = 238, orig_amount = 249900000, cut_applied = 'Yes', nos = 193, amount = 203544527 WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) = 'Good Category';
UPDATE budget_heads SET orig_nos = 80,  orig_amount = 60000000,  cut_applied = 'Yes', nos = 76,  amount = 57000000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) = 'Emergency Flagship';
UPDATE budget_heads SET orig_nos = 1,   orig_amount = 20000000,  cut_applied = 'Yes', nos = 1,   amount = 19000000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) = 'Special Projects';
UPDATE budget_heads SET orig_nos = 100, orig_amount = 50000000,  cut_applied = 'Yes', nos = 95,  amount = 47500000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'External Development Works%';
UPDATE budget_heads SET orig_nos = 150, orig_amount = 7500000,   cut_applied = 'Yes', nos = 142, amount = 7100000   WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) = 'Solar maintenance';
UPDATE budget_heads SET orig_nos = 15,  orig_amount = 75000000,  cut_applied = 'No',  nos = 15,  amount = 75000000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'Major Rehabilitation Works (PSRP%';
UPDATE budget_heads SET orig_nos = 6,   orig_amount = 5109498,   cut_applied = 'No',  nos = 6,   amount = 5109498   WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'GP Learning Spaces (MS-UPVC%';
UPDATE budget_heads SET orig_nos = 10,  orig_amount = 5500000,   cut_applied = 'No',  nos = 10,  amount = 5500000   WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'GP Learning Spaces (Vere%';
UPDATE budget_heads SET orig_nos = 4,   orig_amount = 20000000,  cut_applied = 'No',  nos = 4,   amount = 20000000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'Regions R&M - Southern%';
UPDATE budget_heads SET orig_nos = 3,   orig_amount = 15000000,  cut_applied = 'No',  nos = 3,   amount = 15000000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'Regions R&M - Northern%';
UPDATE budget_heads SET orig_nos = 2,   orig_amount = 10000000,  cut_applied = 'No',  nos = 2,   amount = 10000000  WHERE grp = 'maintenance' AND financial_year = '2026-27' AND TRIM(name) LIKE 'Regions R&M - Local%';
