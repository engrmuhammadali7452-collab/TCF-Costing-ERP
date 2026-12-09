<?php
/**
 * Read-only API for Power BI (v2.65.7). Every answer is JSON: {"dataset", "generated_at", "financial_year", "rows": [...]}.
 *
 *   api.php?key=KEY                         list of data sets
 *   api.php?key=KEY&data=rm_le              R&M Latest Estimate per budget head (add &by=proj to count by No. of Projects)
 *   api.php?key=KEY&data=rm_projects        R&M projects, one row per campus line (as on the L.E page)
 *   api.php?key=KEY&data=rm_bills           R&M bills
 *   api.php?key=KEY&data=nc_projects        New Construction projects (all years)
 *   api.php?key=KEY&data=nc_bills           New Construction bills (all years)
 *   api.php?key=KEY&data=solar_projects     Solar Only projects
 *   api.php?key=KEY&data=solar_bills        Solar Only bills
 *   api.php?key=KEY&data=opex_claims        Departmental OPEX claims
 * R&M and OPEX data sets are for one financial year: the current FY (Settings) unless &fy=2025-26 is added.
 * The key is api_key in app/config.php (24+ characters); it can also be sent as the header X-API-Key.
 * The API only reads; it cannot change anything in the ERP.
 */
declare(strict_types=1);
$cfg = is_file(__DIR__ . '/app/config.php') ? require __DIR__ . '/app/config.php' : [];
$key = (string)($_SERVER['HTTP_X_API_KEY'] ?? $_GET['key'] ?? '');
if (strlen((string)($cfg['api_key'] ?? '')) < 24 || !hash_equals((string)$cfg['api_key'], $key)) {
    http_response_code(403); header('Content-Type: application/json'); exit('{"error":"Forbidden"}');
}
require __DIR__ . '/app/bootstrap.php';

/** Keep only the listed columns, in that order; numbers as numbers, empty as null. $num = columns that are amounts / counts. */
function api_pick(array $rows, array $cols, array $num): array
{
    $num = array_flip($num); $out = [];
    foreach ($rows as $r) {
        $o = [];
        foreach ($cols as $as => $col) {
            $name = is_int($as) ? $col : $as; $v = $r[$col] ?? null;
            $whole = preg_match('/(_id|^seq_no|^is_.*|_count|^pending_bills|^no_of_units)$/', $name);   // ids, counts and yes/no as whole numbers
            $o[$name] = $v === null || $v === '' ? null : (isset($num[$name]) ? ($whole ? (int)round((float)$v) : (float)$v) : (string)$v);
        }
        $out[] = $o;
    }
    return $out;
}

$sets = [
    'rm_le' => 'R&M Latest Estimate per budget head', 'rm_projects' => 'R&M projects (one row per campus line)', 'rm_bills' => 'R&M bills',
    'nc_projects' => 'New Construction projects', 'nc_bills' => 'New Construction bills',
    'solar_projects' => 'Solar Only projects', 'solar_bills' => 'Solar Only bills', 'opex_claims' => 'Departmental OPEX claims',
];
$ds = (string)($_GET['data'] ?? '');
$fy = cur_fy();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$send = function (string $ds, array $rows, ?string $fy = null, array $extra = []): void {
    echo json_encode(array_merge(['dataset' => $ds, 'generated_at' => date('c'), 'financial_year' => $fy], $extra, ['row_count' => count($rows), 'rows' => $rows]),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
};

if ($ds === '') $send('index', array_map(fn($k, $v) => ['data' => $k, 'description' => $v], array_keys($sets), $sets), $fy);
if (!isset($sets[$ds])) { http_response_code(404); exit(json_encode(['error' => 'Unknown data set. Use one of: ' . implode(', ', array_keys($sets))])); }

if ($ds === 'rm_le') {
    $LE_BY = (($_GET['by'] ?? 'unit') === 'proj') ? 'proj' : 'unit';
    $API_MODE = true;
    require APP_DIR . '/pages/maint_le.php';   // works out $data and $fy exactly as the L.E page does
    $rows = array_map(fn($r) => ['financial_year' => $fy, 'budget_group' => $r['grp'], 'budget_head' => $r['h'],
        'original_nos' => $r['onos'], 'original_budget' => $r['ob'], 'cut_applied' => $r['cut'], 'budgeted_nos' => $r['nos'], 'budgeted_avg_cost' => $r['avg'],
        'approved_budget' => $r['b'], 'awarded_nos' => $r['an'], 'awarded_amount' => $r['aa'], 'awarded_avg_cost' => $r['aavg'], 'closed_nos' => $r['cn'],
        'closed_actual' => $r['ca'], 'latest_estimate' => $r['le'], 'utilization' => $r['u'], 'balance' => $r['bal'], 'remaining_nos' => $r['rem'],
        'avg_cost_remaining' => $r['ar'], 'contingency' => $r['ct']], $data);
    $send($ds, api_pick($rows, array_keys($rows[0] ?? ['financial_year' => 1]), ['original_nos', 'original_budget', 'budgeted_nos', 'budgeted_avg_cost', 'approved_budget', 'awarded_nos',
        'awarded_amount', 'awarded_avg_cost', 'closed_nos', 'closed_actual', 'latest_estimate', 'utilization', 'balance', 'remaining_nos', 'avg_cost_remaining', 'contingency']),
        $fy, ['counted_by' => $LE_BY === 'proj' ? 'projects' : 'unit_ids']);
}

if ($ds === 'rm_projects') {
    $P = maint_split(rows('SELECT * FROM v_maint_projects WHERE financial_year = ? ORDER BY campus, id', [$fy]));   // an award over several campuses = one row per campus line, amounts shared as on the L.E page
    $send($ds, api_pick($P, ['project_id' => 'id', 'line_id' => '_line', 'financial_year', 'budget_group', 'budget_head' => 'budget_category', 'region', 'campus', 'unit_ids', 'school_ids',
        'contractor_name', 'status', 'pr_no', 'pr_date', 'pr_amount', 'loa_no', 'loa_date', 'award_wo_tax', 'award_tax', 'award_total', 'bills_total', 'paid_to_date', 'closed_actual',
        'le_amount', 'last_payment_date', 'pending_bills'],
        ['project_id', 'line_id', 'pr_amount', 'award_wo_tax', 'award_tax', 'award_total', 'bills_total', 'paid_to_date', 'closed_actual', 'le_amount', 'pending_bills']), $fy);
}

if ($ds === 'rm_bills') {
    $B = rows('SELECT b.*, p.financial_year, p.budget_category, p.budget_group, p.region, p.campus AS p_campus, p.contractor_name
               FROM maint_bills b JOIN v_maint_projects p ON p.id = b.maint_project_id WHERE p.financial_year = ? ORDER BY b.id', [$fy]);
    foreach ($B as &$b) $b['campus_x'] = $b['bill_campus'] ?: $b['p_campus']; unset($b);
    $send($ds, api_pick($B, ['bill_id' => 'id', 'project_id' => 'maint_project_id', 'erp_no', 'financial_year', 'budget_group', 'budget_head' => 'budget_category', 'region', 'campus' => 'campus_x',
        'contractor_name', 'supplier_name', 'bill_type', 'seq_no', 'bill_ref', 'invoice_ref', 'invoice_date', 'submission_date', 'stage', 'workdone_amount', 'tax_amount', 'total_amount',
        'amount_paid', 'payment_date'], ['bill_id', 'project_id', 'seq_no', 'workdone_amount', 'tax_amount', 'total_amount', 'amount_paid']), $fy);
}

if ($ds === 'nc_projects') {
    $P = rows('SELECT * FROM v_project_financials ORDER BY build_year, name');
    $send($ds, api_pick($P, ['project_id', 'serial_no', 'unit_id', 'name', 'build_year', 'region', 'programme', 'unit_config', 'project_type', 'project_status', 'is_awarded', 'is_closed',
        'contractor_name', 'supplier_name', 'no_of_units', 'award_date', 'donor_total', 'budget_total', 'engineering_estimate_total', 'award_construction', 'award_total', 'actual_total',
        'total_paid', 'retention_hold', 'retention_released', 'retention_pending', 'pending_bill_count', 'last_payment_date', 'award_area', 'award_per_sft', 'actual_per_sft'],
        ['project_id', 'is_awarded', 'is_closed', 'no_of_units', 'donor_total', 'budget_total', 'engineering_estimate_total', 'award_construction', 'award_total', 'actual_total',
         'total_paid', 'retention_hold', 'retention_released', 'retention_pending', 'pending_bill_count', 'award_area', 'award_per_sft', 'actual_per_sft']));
}

if ($ds === 'nc_bills') {
    $B = rows('SELECT * FROM v_bills_enriched ORDER BY id');
    $send($ds, api_pick($B, ['bill_id' => 'id', 'project_id', 'erp_no', 'project_name', 'build_year', 'contractor_name', 'supplier_name', 'bill_type', 'bill_type_label', 'seq_no', 'bill_ref',
        'invoice_ref', 'invoice_date', 'submission_date', 'stage', 'workdone_amount', 'tax_amount', 'retention_amount', 'adv_deduction', 'total_amount', 'net_payable',
        'amount_paid', 'payment_date', 'is_closed'],
        ['bill_id', 'project_id', 'seq_no', 'workdone_amount', 'tax_amount', 'retention_amount', 'adv_deduction', 'total_amount', 'net_payable', 'amount_paid', 'is_closed']));
}

if ($ds === 'solar_projects') {
    $P = rows('SELECT s.*, IFNULL(b.wd, 0) AS bills_workdone, IFNULL(b.paid, 0) AS bills_paid, b.last_pay AS last_payment_date, (s.adv_amount - IFNULL(s.adv_recovered, 0)) AS adv_to_recover
               FROM solar_projects s LEFT JOIN (SELECT solar_project_id, SUM(workdone_amount) wd, SUM(CASE WHEN payment_date IS NOT NULL THEN workdone_amount ELSE 0 END) paid, MAX(payment_date) last_pay
               FROM solar_project_bills GROUP BY solar_project_id) b ON b.solar_project_id = s.id ORDER BY s.name');
    $send($ds, api_pick($P, ['project_id' => 'id', 'unit_id', 'name', 'region', 'programme', 'solar_build_year', 'contractor_name', 'solar_requisition', 'solar_awarded', 'bills_workdone',
        'bills_paid', 'last_payment_date', 'adv_amount', 'adv_recovered', 'adv_to_recover'],
        ['project_id', 'solar_requisition', 'solar_awarded', 'bills_workdone', 'bills_paid', 'adv_amount', 'adv_recovered', 'adv_to_recover']));
}

if ($ds === 'solar_bills') {
    $B = rows('SELECT b.*, s.name AS project_name, s.region FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id ORDER BY b.id');
    $send($ds, api_pick($B, ['bill_id' => 'id', 'project_id' => 'solar_project_id', 'erp_no', 'project_name', 'region', 'supplier_name', 'bill_type', 'seq_no', 'bill_ref', 'invoice_ref',
        'invoice_date', 'submission_date', 'stage', 'workdone_amount', 'adv_deduction', 'net_payable', 'amount_paid', 'payment_date'],
        ['bill_id', 'project_id', 'seq_no', 'workdone_amount', 'adv_deduction', 'net_payable', 'amount_paid']));
}

if ($ds === 'opex_claims') {
    $C = rows('SELECT c.*, s.department FROM opex_claims c LEFT JOIN opex_staff s ON s.name = c.staff_name WHERE c.financial_year = ? ORDER BY c.id', [$fy]);
    $send($ds, api_pick($C, ['claim_id' => 'id', 'erp_no', 'financial_year', 'head_name', 'staff_name', 'department', 'period_month', 'claim_date', 'claim_details', 'amount', 'adv_adjusted',
        'paid_amount', 'stage', 'payment_date'], ['claim_id', 'amount', 'adv_adjusted', 'paid_amount']), $fy);
}
