-- =====================================================================
--  Migration 057: New Projects - OFM steel.
--  1) OFM steel bought by TCF (Steel Procurement): each OFM bill keeps its P.R date, quantity (M.Tons), P.O # and W.H #;
--     the project keeps the steel BOQ requirement (M.Tons) -> bought and balance requirement.
--  2) "OFM deducted from services": in some projects the steel bought by TCF is cut from the contractor's running / final bills
--     (after tax, like the advance recovery: Amount payable = work done + tax - retention - advance - OFM steel - adj.).
--     The steel is counted once in the project cost (BPR): as OFM cost, not again inside the services.
--  Nothing is deleted.
-- =====================================================================
ALTER TABLE projects ADD COLUMN ofm_from_services TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN ofm_steel_boq_mt DECIMAL(12,3) NULL;
ALTER TABLE bills ADD COLUMN ofm_deduct DECIMAL(15,2) NULL AFTER adv_deduction, ADD COLUMN qty_mt DECIMAL(12,3) NULL, ADD COLUMN pr_date DATE NULL, ADD COLUMN po_no VARCHAR(40) NULL, ADD COLUMN wh_no VARCHAR(40) NULL;
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_b', 'project', 'ofm_from_services'), ('section_b', 'project', 'ofm_steel_boq_mt'), ('section_b', 'bill', 'ofm_deduct'),
  ('section_b', 'mat_bill', 'pr_no'), ('section_b', 'mat_bill', 'pr_date'), ('section_b', 'mat_bill', 'qty_mt'), ('section_b', 'mat_bill', 'po_no'), ('section_b', 'mat_bill', 'wh_no');

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_bill_paid AS
SELECT b.id, b.project_id, b.bill_type, b.stage, b.payment_date,
  CASE WHEN b.bill_type IN ('running','escalation','final')
       THEN b.total_amount - ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) - IFNULL(b.ofm_deduct,0)
       ELSE b.total_amount END AS paid_value,
  CASE WHEN b.bill_type IN ('running','escalation','final')
       THEN ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2)
       ELSE 0 END AS retention_amount,
  CASE WHEN b.bill_type IN ('running','escalation','final')
       THEN b.total_amount - ROUND(IFNULL(b.workdone_amount,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) - IFNULL(b.adv_deduction,0) - IFNULL(b.ofm_deduct,0)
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
  SUM(CASE WHEN b.bill_type IN ('running','escalation','final') THEN IFNULL(b.ofm_deduct,0) ELSE 0 END) AS ofm_deducted,
  SUM(CASE WHEN b.bill_type = 'ofm' THEN IFNULL(b.qty_mt,0) ELSE 0 END) AS ofm_qty_mt,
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

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_project_financials AS
SELECT
  x.*,
  x.award_consultancy_eff + x.award_construction                                       AS award_total,
  CASE WHEN x.engineering_estimate IS NULL THEN NULL
       ELSE x.engineering_estimate + x.award_consultancy_eff END                        AS engineering_estimate_total,
  CASE WHEN IFNULL(x.engineering_estimate,0) = 0 OR x.award_construction = 0 THEN NULL
       ELSE (x.award_construction + IFNULL(x.ofm_expected_saving,0)) / x.engineering_estimate - 0.85 END AS contractor_profit_pct,
  x.actual_building + x.actual_tax + x.actual_material_ofm - x.ofm_deducted          AS actual_construction,
  x.actual_consultancy + x.actual_building + x.actual_tax + x.actual_material_ofm - x.ofm_deducted AS actual_total,
  CASE WHEN IFNULL(x.requisition_area,0) = 0 OR x.donor_total = 0 THEN NULL
       ELSE x.donor_total / x.requisition_area END                                      AS donor_per_sft,
  CASE WHEN IFNULL(x.requisition_area,0) = 0 OR x.budget_total = 0 THEN NULL
       ELSE x.budget_total / x.requisition_area END                                     AS budget_per_sft,
  CASE WHEN IFNULL(x.award_area,0) = 0 OR x.award_construction = 0 THEN NULL
       ELSE x.award_construction / x.award_area END                                     AS award_per_sft,
  CASE WHEN IFNULL(x.actual_area_eff,0) = 0
         OR (x.actual_building + x.actual_tax + x.actual_material_ofm - x.ofm_deducted) = 0 THEN NULL
       ELSE (x.actual_building + x.actual_tax + x.actual_material_ofm - x.ofm_deducted) / x.actual_area_eff END AS actual_per_sft,
  x.retention_hold - x.retention_released                                               AS retention_pending
FROM (
  SELECT
    p.id AS project_id, p.serial_no, p.unit_id, p.bpr_no, p.name, p.contractor_name, p.supplier_name,
    p.build_year_id, p.region_id, p.programme_id, p.unit_config_id, p.donor_status_id, p.project_type_id,
    fy.value AS build_year, rg.value AS region, pg.value AS programme,
    uc.value AS unit_config, ds.value AS donor_status, pt.value AS project_type,
    p.no_of_units, p.no_of_requisitions, p.requisition_raised, p.is_awarded, p.is_closed, p.budget_submitted,
    CASE WHEN p.is_closed = 1        THEN 'Project Closed'
         WHEN p.is_awarded = 1       THEN 'Project Awarded'
         WHEN p.budget_submitted = 1 THEN 'Budget Submitted'
         ELSE 'Donor Pitched' END                                                         AS project_status,
    COALESCE(p.donor_commitment, IFNULL(p.donor_building_cost,0) + IFNULL(p.donor_tax,0)) AS donor_total,
    CASE WHEN IFNULL(p.submitted_budget,0) > 0 THEN p.submitted_budget
         ELSE IFNULL(p.budget_consultancy,0) + IFNULL(p.budget_building,0) + IFNULL(p.budget_tax,0) END AS budget_total,
    IFNULL(p.budget_consultancy,0) + IFNULL(p.budget_building,0) + IFNULL(p.budget_tax,0) AS budget_parts_total,
    p.submitted_budget,
    IFNULL(bt.consultancy_workdone,0) + IFNULL(p.opening_consultancy_paid,0) + CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_consultancy,0) + ROUND(IFNULL(p.paid_aug_consultancy,0) * IFNULL(p.open_tax_pct_consultancy,0), 2) END AS award_consultancy_eff,
    IFNULL(p.award_building,0) + IFNULL(p.award_tax,0) + IFNULL(p.ofm_expected_cost,0) + IFNULL(p.award_material,0) AS award_construction,
    p.engineering_estimate, p.ofm_expected_cost, p.ofm_expected_saving, p.award_date, p.ofm_from_services, p.ofm_steel_boq_mt,
    IFNULL(bt.ofm_deducted,0) AS ofm_deducted, IFNULL(bt.ofm_qty_mt,0) AS ofm_qty_mt,
    IFNULL(bt.building_workdone,0) + CASE WHEN p.is_closed = 1 THEN IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0) ELSE IFNULL(p.paid_aug_services,0) END AS actual_building,
    IFNULL(bt.building_tax,0) + CASE WHEN p.is_closed = 1 THEN 0 ELSE ROUND(IFNULL(p.paid_aug_services,0) * IFNULL(p.open_tax_pct,0), 2) END AS actual_tax,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE ROUND(IFNULL(p.paid_aug_services,0) * IFNULL(p.open_tax_pct,0), 2) END AS opening_services_tax,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE ROUND(IFNULL(p.paid_aug_services,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) END AS opening_services_retention,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_services,0) END + CASE WHEN p.is_closed = 1 THEN 0 ELSE ROUND(IFNULL(p.paid_aug_services,0) * IFNULL(p.open_tax_pct,0), 2) END - CASE WHEN p.is_closed = 1 THEN 0 ELSE ROUND(IFNULL(p.paid_aug_services,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) END AS opening_services_paid,
    IFNULL(bt.material_workdone,0) + CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.open_mat_material,0) + IFNULL(p.open_mat_transport,0) + ROUND(IFNULL(p.open_mat_material,0) * IFNULL(p.open_mat_gst_pct,0), 2) END + CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_ofm,0) + ROUND(IFNULL(p.paid_aug_ofm,0) * IFNULL(p.open_tax_pct_ofm,0), 2) END AS actual_material_ofm,
    IFNULL(bt.consultancy_workdone,0) + IFNULL(p.opening_consultancy_paid,0) + CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_consultancy,0) + ROUND(IFNULL(p.paid_aug_consultancy,0) * IFNULL(p.open_tax_pct_consultancy,0), 2) END AS actual_consultancy,
    p.requisition_area, p.award_area, COALESCE(p.actual_area, p.award_area)              AS actual_area_eff,
    CASE WHEN p.is_closed = 1 THEN IFNULL(p.paid_till_jun_2026,0) ELSE 0 END             AS paid_till_jun_2026,
    CASE WHEN p.is_closed = 1 THEN IFNULL(p.paid_jul_aug_2026,0) ELSE 0 END              AS paid_jul_aug_2026,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_services,0) END             AS paid_aug_services,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_material,0) END             AS paid_aug_material,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_ofm,0) END                  AS paid_aug_ofm,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_consultancy,0) END          AS paid_aug_consultancy,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.open_mat_material,0) + IFNULL(p.open_mat_transport,0) + ROUND(IFNULL(p.open_mat_material,0) * IFNULL(p.open_mat_gst_pct,0), 2) END AS opening_material_total,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_ofm,0) + ROUND(IFNULL(p.paid_aug_ofm,0) * IFNULL(p.open_tax_pct_ofm,0), 2) END AS opening_ofm_total,
    CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_consultancy,0) + ROUND(IFNULL(p.paid_aug_consultancy,0) * IFNULL(p.open_tax_pct_consultancy,0), 2) END AS opening_consultancy_total,
    CASE WHEN p.is_closed = 1 THEN IFNULL(p.opening_retention_held,0) ELSE 0 END + ROUND((IFNULL(bt.building_workdone,0) + CASE WHEN p.is_closed = 1 THEN 0 ELSE IFNULL(p.paid_aug_services,0) END) *
          (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) AS retention_hold,
    IFNULL(bt.retention_released,0)                                                      AS retention_released,
    p.solar_requisition, p.solar_awarded, IFNULL(bt.solar_workdone,0) + IFNULL(p.solar_closed_cost,0) AS solar_closing, IFNULL(p.solar_closed_cost,0) AS solar_closed_cost,
    IFNULL(bt.paid_value,0)                                                              AS bills_paid_value,
    IFNULL(bt.paid_value,0) + IFNULL(p.opening_consultancy_paid,0) + CASE WHEN p.is_closed = 1 THEN IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0)
         ELSE IFNULL(p.paid_aug_services,0) + ROUND(IFNULL(p.paid_aug_services,0) * IFNULL(p.open_tax_pct,0), 2) - ROUND(IFNULL(p.paid_aug_services,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2)
              + IFNULL(p.open_mat_material,0) + IFNULL(p.open_mat_transport,0) + ROUND(IFNULL(p.open_mat_material,0) * IFNULL(p.open_mat_gst_pct,0), 2) + IFNULL(p.paid_aug_ofm,0) + ROUND(IFNULL(p.paid_aug_ofm,0) * IFNULL(p.open_tax_pct_ofm,0), 2)
              + IFNULL(p.paid_aug_consultancy,0) + ROUND(IFNULL(p.paid_aug_consultancy,0) * IFNULL(p.open_tax_pct_consultancy,0), 2) END AS total_paid,
    IFNULL(p.opening_retention_held,0) AS opening_retention_held, IFNULL(p.opening_consultancy_paid,0) AS opening_consultancy_paid,
    IFNULL(bt.pending_bill_count,0)                                                      AS pending_bill_count,
    bt.last_payment_date,
    COALESCE(bt.last_payment_date,
             (SELECT CAST(setting_value AS DATE) FROM settings WHERE setting_key = 'fallback_last_payment_date')) AS last_payment_effective
  FROM projects p
  LEFT JOIN v_bill_totals bt ON bt.project_id = p.id
  LEFT JOIN lookups fy ON fy.id = p.build_year_id
  LEFT JOIN lookups rg ON rg.id = p.region_id
  LEFT JOIN lookups pg ON pg.id = p.programme_id
  LEFT JOIN lookups uc ON uc.id = p.unit_config_id
  LEFT JOIN lookups ds ON ds.id = p.donor_status_id
  LEFT JOIN lookups pt ON pt.id = p.project_type_id
) x;
