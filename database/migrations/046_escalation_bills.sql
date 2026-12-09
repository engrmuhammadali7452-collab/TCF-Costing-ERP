-- v2.45.0: Escalation bills in New Projects (same as running bills: tax, advance recovery, retention), counted inside Building awarded.
-- Bill totals split material bills and OFM bills, so each award is matched with its own bills.
ALTER TABLE bills MODIFY bill_type ENUM('running','final','material','ofm','consultancy','retention','solar','solar_final','escalation') NOT NULL;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bill_paid AS
SELECT b.id, b.project_id, b.bill_type, b.stage, b.payment_date,
  CASE WHEN b.bill_type IN ('running','escalation','final')
       THEN b.total_amount - ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2)
       ELSE b.total_amount END AS paid_value,
  CASE WHEN b.bill_type IN ('running','escalation','final')
       THEN ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2)
       ELSE 0 END AS retention_amount,
  CASE WHEN b.bill_type IN ('running','escalation','final')
       THEN b.total_amount - ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) - IFNULL(b.adv_deduction,0)
       ELSE b.total_amount - IFNULL(b.adv_deduction,0) END AS net_payable
FROM bills b;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bill_totals AS
SELECT
  b.project_id,
  SUM(CASE WHEN b.bill_type IN ('running','escalation','final') THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS building_workdone,
  SUM(CASE WHEN b.bill_type IN ('running','escalation','final') THEN IFNULL(b.tax_amount,0)      ELSE 0 END) AS building_tax,
  SUM(CASE WHEN b.bill_type IN ('material','ofm')      THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS material_workdone,
  SUM(CASE WHEN b.bill_type = 'material'               THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS material_bills_workdone,
  SUM(CASE WHEN b.bill_type = 'ofm'                    THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS ofm_bills_workdone,
  SUM(CASE WHEN b.bill_type = 'escalation'             THEN IFNULL(b.workdone_amount,0) + IFNULL(b.tax_amount,0) ELSE 0 END) AS escalation_total,
  SUM(CASE WHEN b.bill_type = 'consultancy'            THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS consultancy_workdone,
  SUM(CASE WHEN b.bill_type IN ('solar','solar_final') THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS solar_workdone,
  SUM(CASE WHEN b.bill_type = 'retention'              THEN IFNULL(b.workdone_amount,0) ELSE 0 END) AS retention_released,
  SUM(CASE WHEN b.stage = 'Paid' THEN v.paid_value ELSE 0 END)                                        AS paid_value,
  SUM(CASE WHEN b.stage IS NOT NULL AND b.stage <> 'Paid' THEN 1 ELSE 0 END)                          AS pending_bill_count,
  MAX(b.payment_date)                                                                                 AS last_payment_date
FROM bills b JOIN v_bill_paid v ON v.id = b.id
GROUP BY b.project_id;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bills_enriched AS
SELECT
  b.*,
  v.paid_value, v.retention_amount, v.net_payable,
  p.name AS project_name, p.contractor_name, p.is_closed, p.is_awarded, p.build_year_id,
  fy.value AS build_year,
  CASE b.bill_type
    WHEN 'running' THEN 'Running Bill'   WHEN 'final' THEN 'Final Bill'
    WHEN 'escalation' THEN 'Escalation Bill'
    WHEN 'material' THEN 'Material Bill' WHEN 'ofm' THEN 'OFM Bill'
    WHEN 'consultancy' THEN 'Consultancy' WHEN 'retention' THEN 'Retention Bill'
    ELSE 'Solar Bill' END                                                               AS bill_type_label
FROM bills b
JOIN v_bill_paid v ON v.id = b.id
JOIN projects p ON p.id = b.project_id
LEFT JOIN lookups fy ON fy.id = p.build_year_id;
