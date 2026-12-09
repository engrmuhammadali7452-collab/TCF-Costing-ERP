<?php
require_role('admin');
/** CSV export (opens directly in Excel). Filters from the calling page are applied. */
$what = (string)get('what', '');
if (!in_array($what, ['projects', 'bills', 'advances'], true)) {
    ob_start(); ?>
    <div class="grid3">
      <a class="panel pad" style="text-decoration:none;color:inherit" href="<?= h(url('export', ['what' => 'projects'])) ?>"><b>Projects</b><div class="muted">All master fields plus calculated totals and bill status</div></a>
      <a class="panel pad" style="text-decoration:none;color:inherit" href="<?= h(url('export', ['what' => 'bills'])) ?>"><b>Bills</b><div class="muted">Every bill with dates, amounts, stage and aging</div></a>
      <a class="panel pad" style="text-decoration:none;color:inherit" href="<?= h(url('export', ['what' => 'advances'])) ?>"><b>Advances</b><div class="muted">Mobilization and solar advances</div></a>
    </div><p class="muted">Tip: filter a list first (Projects or Bills page) and use its Export button to export only what you see.</p>
    <?php render_page('Export', ob_get_clean(), 'Download data as CSV (opens in Excel)'); return;
}
$out = fopen('php://output', 'w');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="tcf_' . $what . '_' . date('Y-m-d_Hi') . '.csv"');
fwrite($out, "\xEF\xBB\xBF");
if ($what === 'projects') {
    [$where, $params] = project_filters();
    $qtext = trim((string)get('q', ''));
    if ($qtext !== '') { $where .= ' AND (name LIKE ? OR contractor_name LIKE ? OR unit_id LIKE ? OR bpr_no LIKE ?)'; array_push($params, "%$qtext%", "%$qtext%", "%$qtext%", "%$qtext%"); }
    if (get('status')) { $where .= ' AND project_status = ?'; $params[] = get('status'); }
    $P = rows("SELECT * FROM v_project_financials WHERE $where ORDER BY serial_no", $params);
    $bs = bill_status_map(array_map(fn($r) => (int)$r['project_id'], $P));
    $cols = ['serial_no', 'unit_id', 'bpr_no', 'name', 'contractor_name', 'supplier_name', 'build_year', 'region', 'programme', 'unit_config', 'donor_status', 'project_type', 'no_of_units', 'no_of_requisitions',
        'project_status', 'donor_total', 'budget_total', 'submitted_budget', 'award_consultancy_eff', 'award_construction', 'award_total', 'engineering_estimate', 'engineering_estimate_total', 'contractor_profit_pct',
        'actual_building', 'actual_tax', 'actual_material_ofm', 'actual_consultancy', 'actual_construction', 'actual_total', 'requisition_area', 'award_area', 'actual_area_eff',
        'donor_per_sft', 'budget_per_sft', 'award_per_sft', 'actual_per_sft', 'paid_till_jun_2026', 'paid_jul_aug_2026', 'paid_aug_services', 'opening_services_tax', 'opening_services_retention', 'opening_services_paid', 'paid_aug_material', 'opening_material_total', 'paid_aug_ofm', 'opening_ofm_total', 'paid_aug_consultancy', 'opening_consultancy_total', 'total_paid', 'retention_hold', 'retention_released', 'retention_pending',
        'solar_requisition', 'solar_awarded', 'solar_closing', 'last_payment_date'];
    fputcsv($out, array_merge($cols, ['bill_status']));
    foreach ($P as $r) fputcsv($out, array_merge(array_map(fn($c) => $r[$c], $cols), [$bs[(int)$r['project_id']]['text'] ?? '-']));
} elseif ($what === 'bills') {
    $where = ['1=1']; $params = [];
    if (($fy = get('fy', 'all')) !== 'all' && $fy !== '') { $where[] = 'build_year_id = ?'; $params[] = (int)$fy; }
    if (isset(bill_types()[(string)get('type', '')])) { $where[] = 'bill_type = ?'; $params[] = get('type'); }
    if (get('stage') === 'pending') $where[] = "stage IS NOT NULL AND stage <> 'Paid'"; elseif (in_array(get('stage'), STAGES, true)) { $where[] = 'stage = ?'; $params[] = get('stage'); }
    $B = rows('SELECT * FROM v_bills_enriched WHERE ' . implode(' AND ', $where) . ' ORDER BY project_name, bill_type, seq_no', $params);
    fputcsv($out, ['project', 'build_year', 'contractor', 'bill_ref', 'bill_type', 'supplier', 'ho_receiving', 'handover', 'invoice_date', 'invoice_ref', 'apm_verified', 'ho_verified', 'submission', 'payment', 'workdone', 'tax', 'total', 'remarks', 'stage', 'aging_invoice_wd', 'aging_ho_wd']);
    foreach ($B as $b) { [$ai, $ah] = bill_aging($b); fputcsv($out, [$b['project_name'], $b['build_year'], $b['contractor_name'], $b['bill_ref'], $b['bill_type_label'], $b['supplier_name'], $b['ho_receiving_date'], $b['handover_date'], $b['invoice_date'], $b['invoice_ref'], $b['apm_verified_amount'], $b['ho_verified_amount'], $b['submission_date'], $b['payment_date'], $b['workdone_amount'], $b['tax_amount'], $b['total_amount'], $b['remarks'], $b['stage'], $ai, $ah]); }
} else {
    $A = rows('SELECT a.*, p.name, p.contractor_name FROM advances a JOIN projects p ON p.id = a.project_id' . (get('type') ? ' WHERE a.advance_type = ?' : '') . ' ORDER BY a.advance_type, p.name', get('type') ? [get('type')] : []);
    fputcsv($out, ['project', 'contractor', 'advance_type', 'issue_date', 'amount', 'recovered', 'pending']);
    foreach ($A as $a) fputcsv($out, [$a['name'], $a['contractor_name'], $a['advance_type'], $a['issue_date'], $a['amount'], $a['recovered_amount'], $a['pending_amount']]);
}
fclose($out);
exit;
