<?php
/** Maintenance projects — list, filters, Excel download. */
$fy = cur_fy(); $reg = getm('region'); $cat = getm('cat'); $st = getm('status'); $qq = trim((string)get('q', ''));
$w = '1=1'; $pp = [];
if ($fy !== 'all') { $w .= ' AND financial_year = ?'; $pp[] = $fy; }
foreach ([['region', $reg], ['budget_category', $cat]] as [$c_, $v_]) if ($v_) {   // also finds an award by the region / category of any of its campuses
    $ph = rtrim(str_repeat('?,', count($v_)), ',');
    $w .= " AND ($c_ IN ($ph) OR id IN (SELECT maint_project_id FROM maint_project_lines WHERE $c_ IN ($ph)))"; array_push($pp, ...$v_, ...$v_); }
in_sql('status', $st, $w, $pp);
if ($qq !== '') { $w .= ' AND (campus LIKE ? OR contractor_name LIKE ? OR pr_no LIKE ? OR unit_ids LIKE ? OR school_ids LIKE ? OR loa_no LIKE ?)'; array_push($pp, "%$qq%", "%$qq%", "%$qq%", "%$qq%", "%$qq%", "%$qq%"); }
// in LOA No. order; projects with no LOA No. yet come first
$P = rows("SELECT * FROM v_maint_projects WHERE $w ORDER BY (loa_no IS NULL OR TRIM(loa_no) = '') DESC, CAST(loa_no AS UNSIGNED), loa_no, serial_no", $pp);
foreach ($P as $i => $r) $P[$i]['serial_no'] = $i + 1;   // S.No follows the order shown
$SP = maint_split($P); $byP_ = []; foreach ($SP as $x) $byP_[$x['id']][] = $x;
foreach ($P as $i => $r) { $xs = $byP_[$r['id']] ?? [];   // an award with several campuses: show all its categories / regions, and count one project per Unit ID
    $P[$i]['nos'] = array_sum(array_column($xs, '_n')) ?: 1;
    if (count($xs) > 1) { $P[$i]['budget_category'] = implode(' + ', array_unique(array_filter(array_column($xs, 'budget_category')))); $P[$i]['region'] = implode(' + ', array_unique(array_filter(array_column($xs, 'region')))); $P[$i]['n_campus'] = count($xs); } }
if (get('xlsx')) {
    xlsx_send('School_Building_RM_Projects_' . $fy . '.xlsx', ['Maintenance' => ['title' => 'School Building R&M projects — FY ' . $fy,
        'head' => ['S.No', 'Region', 'Budget Head', 'Budget category', 'Campus', 'School ID', 'Unit ID', 'FY', 'Contractor', 'PR Date', 'PR No.', 'PR Amount (with taxes)', 'LOA Date', 'LOA No.', 'Awarded W/O Tax', 'Tax', 'Awarded Total', 'Closed Actual', 'L.E', 'Paid to Date', 'Last Payment', 'Status', 'Remarks'],
        'types' => ['num', 'text', 'text', 'text', 'text', 'text', 'text', 'text', 'text', 'date', 'text', 'money', 'date', 'text', 'money', 'money', 'money', 'money', 'money', 'money', 'date', 'text', 'text'],
        'rows' => array_map(fn($r) => [$r['serial_no'], $r['region'], $r['budget_group'], $r['budget_category'], $r['campus'], $r['school_ids'], $r['unit_ids'], $r['financial_year'], $r['contractor_name'],
            $r['pr_date'], $r['pr_no'], $r['pr_amount'], $r['loa_date'], $r['loa_no'], $r['award_wo_tax'], $r['award_tax'], $r['award_total'], $r['closed_actual'], $r['le_amount'], $r['paid_to_date'], $r['last_payment_date'], $r['status'], $r['remarks']], $P)],
      'Campus-wise' => ['title' => 'Campus-wise — an award with several campuses is one row per campus (how the budget is hit)',
        'head' => ['S.No', 'LOA No.', 'PR No.', 'Campus', 'School ID', 'Unit ID', 'Nos (Unit IDs)', 'Region', 'Budget Head', 'Budget category', 'Contractor', 'PR Amount share', 'Awarded W/O Tax', 'Tax', 'Awarded Total', 'L.E', 'Paid to Date', 'Status'],
        'types' => ['num', 'text', 'text', 'text', 'text', 'text', 'num', 'text', 'text', 'text', 'text', 'money', 'money', 'money', 'money', 'money', 'money', 'text'],
        'rows' => array_map(fn($x) => [array_search($x['id'], array_column($P, 'id')) + 1, $x['loa_no'], $x['pr_no'], $x['campus'], $x['school_ids'], $x['unit_ids'], $x['_n'], $x['region'], $x['budget_group'], $x['budget_category'], $x['contractor_name'],
            $x['pr_amount'], $x['award_wo_tax'], $x['award_tax'], $x['award_total'], $x['le_amount'], $x['paid_to_date'], $x['status']], $SP)]]);
}
$regions = array_column(rows('SELECT DISTINCT region FROM maint_projects WHERE region IS NOT NULL ORDER BY region'), 'region');
$cats = array_column(rows("SELECT DISTINCT name FROM budget_heads WHERE grp='maintenance' ORDER BY sort_order"), 'name');
$fys = array_combine(fy_list(), fy_list()) + ['all' => 'All years'];
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="maint_projects">
<?= sel('fy', $fys, $fy, 'FY', false) ?><?= msel('region', array_combine($regions, $regions), $reg, 'Region') ?><?= msel('cat', array_combine($cats, $cats), $cat, 'Budget category') ?>
<?= msel('status', array_combine(MAINT_STATUSES, MAINT_STATUSES), $st, 'Status') ?>
<div><label>Search</label><input type="text" name="q" value="<?= h($qq) ?>" placeholder="campus, contractor, PR, ID, LOA"></div><div><button class="btn sm">Apply</button></div>
<div><a class="btn sm ghost" href="<?= h(url('maint_projects', $_GET + ['xlsx' => 1])) ?>">Download Excel</a></div>
<?php if (in_array(role(), ['admin', 'section_d'], true)): ?><div><a class="btn sm" href="<?= h(url('maint_project', ['new' => 1])) ?>">+ New R&M project</a></div><div><a class="btn sm ghost" href="<?= h(url('maint_project', ['new' => 1, 'fund' => 1])) ?>">+ Head-only project (Special / Solar R&amp;M / Regional fund)</a></div><?php endif; ?></form>
<?= ledger([['S.No', 'serial_no', 'num', ''], ['Campus', fn($r) => '<a href="' . h(url('maint_project', ['id' => $r['id']])) . '">' . h($r['campus'] ?: '(no campus)') . '</a>' . (!empty($r['n_campus']) ? ' <span class="muted">(' . (int)$r['n_campus'] . ' campuses)</span>' : ''), 'html'], ['LOA No.', 'loa_no'], ['Region', 'region'],
    ['Budget category', 'budget_category'], ['Contractor', 'contractor_name'], ['PR No.', 'pr_no'], ['PR Amount', 'pr_amount', 'money'], ['Awarded', 'award_total', 'money'], ['L.E', 'le_amount', 'money'], ['Paid', 'paid_to_date', 'money'], ['Status', 'status']], $P, 'No R&M projects match.') ?>
<?php render_page('School Building R&M Projects', ob_get_clean(), count($P) . ' projects');
