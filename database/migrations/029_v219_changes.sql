-- =====================================================================
--  Migration 029: v2.19 changes. Nothing is deleted.
--  1. Consultancy award = consultancy bills (plus opening consultancy paid). Zero until a bill is entered; the budget is never used as the award.
--  2. Solar Requisition can be entered by Section A.
--  3. Every contractor / supplier / consultant name already used goes into the Contractor List, so all name boxes offer the same list.
--  4. Existing schools solar: Budget Year - an awarded amount entered with a Budget Year is charged to that year's Solar budget.
-- =====================================================================
INSERT IGNORE INTO field_permissions (role, entity, field_name) VALUES ('section_a','project','solar_requisition');
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(contractor_name), 'Contractor' FROM projects WHERE contractor_name IS NOT NULL AND TRIM(contractor_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(supplier_name), 'Supplier' FROM projects WHERE supplier_name IS NOT NULL AND TRIM(supplier_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(solar_contractor_name), 'Contractor' FROM projects WHERE solar_contractor_name IS NOT NULL AND TRIM(solar_contractor_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(consultant_name), 'Consultant' FROM projects WHERE consultant_name IS NOT NULL AND TRIM(consultant_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(supplier_name), 'Supplier' FROM bills WHERE supplier_name IS NOT NULL AND TRIM(supplier_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(contractor_name), 'Contractor' FROM maint_projects WHERE contractor_name IS NOT NULL AND TRIM(contractor_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(supplier_name), 'Supplier' FROM maint_projects WHERE supplier_name IS NOT NULL AND TRIM(supplier_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(supplier_name), 'Supplier' FROM maint_bills WHERE supplier_name IS NOT NULL AND TRIM(supplier_name) <> '';
INSERT IGNORE INTO contractors (name, ctype) SELECT DISTINCT TRIM(contractor_name), 'Contractor' FROM solar_projects WHERE contractor_name IS NOT NULL AND TRIM(contractor_name) <> '';
ALTER TABLE solar_schools ADD COLUMN budget_fy VARCHAR(9) NULL AFTER awarded_amount;
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_project_financials AS
SELECT
  x.*,
  x.award_consultancy_eff + x.award_construction                                       AS award_total,
  CASE WHEN x.engineering_estimate IS NULL THEN NULL
       ELSE x.engineering_estimate + x.award_consultancy_eff END                        AS engineering_estimate_total,
  CASE WHEN IFNULL(x.engineering_estimate,0) = 0 OR x.award_construction = 0 THEN NULL
       ELSE (x.award_construction + IFNULL(x.ofm_expected_saving,0)) / x.engineering_estimate - 0.85 END AS contractor_profit_pct,
  x.actual_building + x.actual_tax + x.actual_material_ofm                              AS actual_construction,
  x.actual_consultancy + x.actual_building + x.actual_tax + x.actual_material_ofm       AS actual_total,
  CASE WHEN IFNULL(x.requisition_area,0) = 0 OR x.donor_total = 0 THEN NULL
       ELSE x.donor_total / x.requisition_area END                                      AS donor_per_sft,
  CASE WHEN IFNULL(x.requisition_area,0) = 0 OR x.budget_total = 0 THEN NULL
       ELSE x.budget_total / x.requisition_area END                                     AS budget_per_sft,
  CASE WHEN IFNULL(x.award_area,0) = 0 OR x.award_construction = 0 THEN NULL
       ELSE x.award_construction / x.award_area END                                     AS award_per_sft,
  CASE WHEN IFNULL(x.actual_area_eff,0) = 0
         OR (x.actual_building + x.actual_tax + x.actual_material_ofm) = 0 THEN NULL
       ELSE (x.actual_building + x.actual_tax + x.actual_material_ofm) / x.actual_area_eff END AS actual_per_sft,
  x.retention_hold - x.retention_released                                               AS retention_pending
FROM (
  SELECT
    p.id AS project_id, p.serial_no, p.unit_id, p.name, p.contractor_name, p.supplier_name,
    p.build_year_id, p.region_id, p.programme_id, p.unit_config_id, p.donor_status_id, p.project_type_id,
    fy.value AS build_year, rg.value AS region, pg.value AS programme,
    uc.value AS unit_config, ds.value AS donor_status, pt.value AS project_type,
    p.no_of_units, p.no_of_requisitions, p.requisition_raised, p.is_awarded, p.is_closed, p.budget_submitted,
    CASE WHEN p.is_closed = 1        THEN 'Project Closed'
         WHEN p.is_awarded = 1       THEN 'Project Awarded'
         WHEN p.budget_submitted = 1 THEN 'Budget Submitted'
         ELSE 'Donor Pitched' END                                                         AS project_status,
    COALESCE(p.donor_commitment, IFNULL(p.donor_building_cost,0) + IFNULL(p.donor_tax,0)) AS donor_total,
    IFNULL(p.budget_consultancy,0) + IFNULL(p.budget_building,0) + IFNULL(p.budget_tax,0) AS budget_total,
    p.submitted_budget,
    IFNULL(bt.consultancy_workdone,0) + IFNULL(p.opening_consultancy_paid,0)             AS award_consultancy_eff,
    IFNULL(p.award_building,0) + IFNULL(p.award_tax,0) + IFNULL(p.ofm_expected_cost,0) + IFNULL(p.award_material,0) AS award_construction,
    p.engineering_estimate, p.ofm_expected_cost, p.ofm_expected_saving, p.award_date,
    IFNULL(bt.building_workdone,0) + IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0) AS actual_building,
    IFNULL(bt.building_tax,0)                                                            AS actual_tax,
    IFNULL(bt.material_workdone,0)                                                       AS actual_material_ofm,
    IFNULL(bt.consultancy_workdone,0) + IFNULL(p.opening_consultancy_paid,0)             AS actual_consultancy,
    p.requisition_area, p.award_area, COALESCE(p.actual_area, p.award_area)              AS actual_area_eff,
    IFNULL(p.paid_till_jun_2026,0)                                                       AS paid_till_jun_2026,
    IFNULL(p.paid_jul_aug_2026,0)                                                        AS paid_jul_aug_2026,
    IFNULL(p.opening_retention_held,0) + ROUND(IFNULL(bt.building_workdone,0) *
          (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = 'retention_percent') / 100, 2) AS retention_hold,
    IFNULL(bt.retention_released,0)                                                      AS retention_released,
    p.solar_requisition, p.solar_awarded, IFNULL(bt.solar_workdone,0) + IFNULL(p.solar_closed_cost,0) AS solar_closing, IFNULL(p.solar_closed_cost,0) AS solar_closed_cost,
    IFNULL(bt.paid_value,0)                                                              AS bills_paid_value,
    IFNULL(bt.paid_value,0) + IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0) + IFNULL(p.opening_consultancy_paid,0) AS total_paid,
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
