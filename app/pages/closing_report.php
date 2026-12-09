<?php
/** Yearly Closing Report — all on-going projects, for accruals: awarded, paid to date, balance (accrual), advance outstanding, retention. */
require_role('admin');
$fy = cur_fy(); [, $fyEnd] = fy_range($fy);
$asof = (string)get('asof', min(date('Y-m-d'), $fyEnd)); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asof)) $asof = date('Y-m-d');
$pb = paid_by_type($asof);
// New Projects: awarded and not closed
$NP = [];
foreach (rows('SELECT f.*, p.award_building, p.award_tax, p.award_material FROM v_project_financials f JOIN projects p ON p.id = f.project_id WHERE f.is_awarded = 1 AND f.is_closed = 0 ORDER BY f.build_year, f.name') as $f) {
    $X = project_parts($f, $pb[(int)$f['project_id']] ?? []);
    $ao = (float)val('SELECT IFNULL(SUM(pending_amount),0) FROM advances WHERE project_id = ? AND issue_date IS NOT NULL AND issue_date <= ?', [$f['project_id'], $asof]);
    $NP[] = ['rq' => (int)$f['no_of_requisitions'], 'n' => $f['name'], 'fy' => $f['build_year'], 'c' => $f['contractor_name'], 'a' => $X['award_total'], 'p' => $X['paid_total'], 'b' => max(0, $X['award_total'] - $X['paid_total']), 'ao' => $ao, 'r' => (float)$f['retention_pending'], 'flag' => $X['flag']];
}
// School Building R&M: awarded / in progress
$RM = [];
foreach (rows("SELECT * FROM v_maint_projects WHERE status IN ('Awarded','In Progress') ORDER BY financial_year, campus") as $m) {
    $paid = (float)val('SELECT IFNULL(SUM(total_amount - ' . ofm_col() . '),0) FROM maint_bills WHERE maint_project_id = ? AND payment_date IS NOT NULL AND payment_date <= ?', [$m['id'], $asof]);   // v2.66.0: net of OFM recovered (no double count)
    $RM[] = ['n' => $m['campus'], 'fy' => $m['financial_year'], 'c' => $m['contractor_name'], 'h' => $m['budget_category'], 'a' => (float)$m['award_total'], 'p' => $paid, 'b' => max(0, (float)$m['award_total'] - $paid)];
}
// Solar Only: awarded and final not paid
$SO = [];
foreach (rows('SELECT sp.*, (SELECT IFNULL(SUM(workdone_amount),0) FROM solar_project_bills b WHERE b.solar_project_id = sp.id AND b.payment_date IS NOT NULL AND b.payment_date <= ?) paid,
  (SELECT COUNT(*) FROM solar_project_bills b WHERE b.solar_project_id = sp.id AND b.bill_type = "solar_final" AND b.payment_date IS NOT NULL) fin, (SELECT COUNT(*) FROM solar_contractors c WHERE c.entity = "sp" AND c.ref_id = sp.id) need FROM solar_projects sp WHERE IFNULL(sp.solar_awarded,0) > 0 ORDER BY sp.name', [$asof]) as $s)
    if ((int)$s['fin'] < max(1, (int)$s['need'])) $SO[] =   /* open until every contractor's Solar Final is paid */ ['n' => $s['name'], 'fy' => $s['solar_build_year'], 'c' => $s['contractor_name'], 'a' => (float)$s['solar_awarded'], 'p' => (float)$s['paid'], 'b' => max(0, (float)$s['solar_awarded'] - (float)$s['paid']),
                                  'ao' => (float)$s['adv_amount'] - (float)$s['adv_recovered']];
$sum = fn($l, $k) => array_sum(array_column($l, $k));
if (get('xlsx')) xlsx_send('Yearly_Closing_Accruals_' . $asof . '.xlsx', [
    'New Projects' => ['title' => 'On-going New Projects — closing as of ' . dmy($asof), 'head' => ['Project', 'Build Year', 'Contractor', 'Awarded', 'Paid to date', 'Balance (accrual)', 'Advance outstanding', 'Retention outstanding', 'Flag'],
        'types' => ['text', 'text', 'text', 'money', 'money', 'money', 'money', 'money', 'text'], 'rows' => array_map(fn($r) => [$r['n'], $r['fy'], $r['c'], $r['a'], $r['p'], $r['b'], $r['ao'], $r['r'], $r['flag'] ? 'Services ahead of material' : ''], $NP)],
    'School Building R&M' => ['title' => 'On-going R&M projects — closing as of ' . dmy($asof), 'head' => ['Campus', 'FY', 'Contractor', 'Budget category', 'Awarded', 'Paid to date', 'Balance (accrual)'],
        'types' => ['text', 'text', 'text', 'text', 'money', 'money', 'money'], 'rows' => array_map(fn($r) => [$r['n'], $r['fy'], $r['c'], $r['h'], $r['a'], $r['p'], $r['b']], $RM)],
    'Solar Only' => ['title' => 'On-going Solar Only projects — closing as of ' . dmy($asof), 'head' => ['Project', 'Build Year', 'Contractor', 'Awarded', 'Paid to date', 'Balance (accrual)', 'Advance outstanding'],
        'types' => ['text', 'text', 'text', 'money', 'money', 'money', 'money'], 'rows' => array_map(fn($r) => [$r['n'], $r['fy'], $r['c'], $r['a'], $r['p'], $r['b'], $r['ao']], $SO)]]);
$tools = '<form method="get"><input type="hidden" name="p" value="closing_report"><span>As of</span><input type="date" name="asof" value="' . h($asof) . '"><button>Show</button></form><a href="' . h(url('closing_report', ['asof' => $asof, 'xlsx' => 1])) . '">Download Excel</a>';
echo str_replace('%TOOLS%', $tools, a4_open('Yearly Closing Report — On-going Projects (Accruals)', 'Closing as of <b>' . dmy($asof) . '</b>'));
$M = fn($v) => number_format((float)$v);
?>
<div class="kpis">
 <div class="kpi"><div class="l">On-going projects</div><div class="v"><?= $sum($NP, 'rq') + count($RM) + count($SO) ?></div><div class="s">New <?= $sum($NP, 'rq') ?> requisitions · R&amp;M <?= count($RM) ?> · Solar Only <?= count($SO) ?></div></div>
 <div class="kpi"><div class="l">Awarded</div><div class="v">Rs <?= $M($sum($NP, 'a') + $sum($RM, 'a') + $sum($SO, 'a')) ?></div><div class="s">all on-going</div></div>
 <div class="kpi"><div class="l">Paid to date</div><div class="v">Rs <?= $M($sum($NP, 'p') + $sum($RM, 'p') + $sum($SO, 'p')) ?></div><div class="s">up to <?= dmy($asof) ?></div></div>
 <div class="kpi"><div class="l">Balance = accrual</div><div class="v">Rs <?= $M($sum($NP, 'b') + $sum($RM, 'b') + $sum($SO, 'b')) ?></div><div class="s">awarded − paid</div></div>
</div>
<table class="t"><thead><tr><th>Section</th><th class="n">Nos</th><th class="n">Awarded</th><th class="n">Paid to date</th><th class="n">Balance (accrual)</th><th class="n">Advance outstanding</th><th class="n">Retention outstanding</th></tr></thead><tbody>
<tr><td>New Projects (by requisition)</td><td class="n"><?= $sum($NP, 'rq') ?></td><td class="n"><?= $M($sum($NP, 'a')) ?></td><td class="n"><?= $M($sum($NP, 'p')) ?></td><td class="n"><?= $M($sum($NP, 'b')) ?></td><td class="n"><?= $M($sum($NP, 'ao')) ?></td><td class="n"><?= $M($sum($NP, 'r')) ?></td></tr>
<tr><td>School Building R&amp;M</td><td class="n"><?= count($RM) ?></td><td class="n"><?= $M($sum($RM, 'a')) ?></td><td class="n"><?= $M($sum($RM, 'p')) ?></td><td class="n"><?= $M($sum($RM, 'b')) ?></td><td class="n">—</td><td class="n">—</td></tr>
<tr><td>Solar Only</td><td class="n"><?= count($SO) ?></td><td class="n"><?= $M($sum($SO, 'a')) ?></td><td class="n"><?= $M($sum($SO, 'p')) ?></td><td class="n"><?= $M($sum($SO, 'b')) ?></td><td class="n"><?= $M($sum($SO, 'ao')) ?></td><td class="n">—</td></tr>
</tbody></table>
<h2>1. New Projects — on-going</h2>
<table class="t small"><thead><tr><th>Project</th><th>FY</th><th>Contractor</th><th class="n">Awarded</th><th class="n">Paid</th><th class="n">Balance</th><th class="n">Adv. out</th><th class="n">Retention</th></tr></thead><tbody>
<?php foreach ($NP as $r): ?><tr class="<?= $r['flag'] ? 'flag' : '' ?>"><td><?= h($r['n']) ?><?= $r['flag'] ? ' ⚠' : '' ?></td><td><?= h($r['fy']) ?></td><td><?= h($r['c']) ?></td><td class="n"><?= $M($r['a']) ?></td><td class="n"><?= $M($r['p']) ?></td><td class="n"><b><?= $M($r['b']) ?></b></td><td class="n"><?= $M($r['ao']) ?></td><td class="n"><?= $M($r['r']) ?></td></tr><?php endforeach; ?>
<tr class="tot"><td colspan="3">Total (<?= count($NP) ?> projects, <?= $sum($NP, 'rq') ?> requisitions)</td><td class="n"><?= $M($sum($NP, 'a')) ?></td><td class="n"><?= $M($sum($NP, 'p')) ?></td><td class="n"><?= $M($sum($NP, 'b')) ?></td><td class="n"><?= $M($sum($NP, 'ao')) ?></td><td class="n"><?= $M($sum($NP, 'r')) ?></td></tr>
</tbody></table>
<h2>2. School Building R&amp;M — on-going</h2>
<table class="t small"><thead><tr><th>Campus</th><th>FY</th><th>Contractor</th><th>Category</th><th class="n">Awarded</th><th class="n">Paid</th><th class="n">Balance</th></tr></thead><tbody>
<?php foreach ($RM as $r): ?><tr><td><?= h($r['n']) ?></td><td><?= h($r['fy']) ?></td><td><?= h($r['c']) ?></td><td><?= h($r['h']) ?></td><td class="n"><?= $M($r['a']) ?></td><td class="n"><?= $M($r['p']) ?></td><td class="n"><b><?= $M($r['b']) ?></b></td></tr><?php endforeach; ?>
<tr class="tot"><td colspan="4">Total (<?= count($RM) ?>)</td><td class="n"><?= $M($sum($RM, 'a')) ?></td><td class="n"><?= $M($sum($RM, 'p')) ?></td><td class="n"><?= $M($sum($RM, 'b')) ?></td></tr>
</tbody></table>
<?php if ($SO): ?><h2>3. Solar Only — on-going</h2>
<table class="t small"><thead><tr><th>Project</th><th>FY</th><th>Contractor</th><th class="n">Awarded</th><th class="n">Paid</th><th class="n">Balance</th><th class="n">Adv. out</th></tr></thead><tbody>
<?php foreach ($SO as $r): ?><tr><td><?= h($r['n']) ?></td><td><?= h($r['fy']) ?></td><td><?= h($r['c']) ?></td><td class="n"><?= $M($r['a']) ?></td><td class="n"><?= $M($r['p']) ?></td><td class="n"><b><?= $M($r['b']) ?></b></td><td class="n"><?= $M($r['ao']) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?= a4_close('On-going = awarded and not closed (R&amp;M: Awarded / In Progress; Solar Only: Final bill not paid). Balance = awarded − paid up to the closing date; this is the amount to accrue. ⚠ = services paid ahead of material / OFM.') ?>
