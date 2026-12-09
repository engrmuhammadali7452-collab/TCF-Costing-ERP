<?php
/** Fiscal Year Closing — budget vs consumed and the projects of that year closed in the year (+ still on-going), all 4 sections. A4. */
require_role('admin');
$fy = (string)get('fy', cur_fy()); if (!in_array($fy, fy_list(), true)) $fy = cur_fy();
[$f0, $f1] = fy_range($fy); $asof = min($f1, date('Y-m-d'));
$fyId = (int)val("SELECT id FROM lookups WHERE list_name='financial_year' AND value=?", [$fy]);
$BUD = fy_budget($fy);
$M = fn($v) => number_format((float)$v); $P = fn($v) => $v === null ? '—' : number_format((float)$v * 100, 1) . '%';
$sum = fn($l, $k) => array_sum(array_map(fn($r) => (float)($r[$k] ?? 0), $l));
$pb = paid_by_type();
// ---- New Projects of this FY (Build Year)
$npC = []; $npO = [];
foreach (rows('SELECT f.*, p.award_building, p.award_tax, p.award_material FROM v_project_financials f JOIN projects p ON p.id = f.project_id WHERE f.build_year_id = ? ORDER BY f.name', [$fyId]) as $f) {
    $X = project_parts($f, $pb[(int)$f['project_id']] ?? []);
    $r = ['rq' => (int)$f['no_of_requisitions'], 'n' => $f['name'], 'g' => $f['programme'], 'a' => $X['award_total'], 'act' => (float)$f['actual_total'], 'p' => $X['paid_total'], 'flag' => $X['flag']];
    if ((int)$f['is_closed']) { $r['s'] = $r['a'] - $r['act']; $npC[] = $r; }
    elseif ((int)$f['is_awarded']) { $r['b'] = max(0, $r['a'] - $r['p']); $npO[] = $r; }
}
// ---- R&M of this FY: closed = Final bill paid within the FY
$rmC = []; $rmO = [];
foreach (rows('SELECT * FROM v_maint_projects WHERE financial_year = ? ORDER BY campus', [$fy]) as $m) {
    $fp = val("SELECT MAX(payment_date) FROM maint_bills WHERE maint_project_id = ? AND bill_type = 'final' AND payment_date IS NOT NULL", [$m['id']]);
    $r = ['n' => $m['campus'], 'g' => $m['budget_category'], 'a' => (float)$m['award_total'], 'p' => (float)$m['paid_to_date']];
    if ($fp && $fp >= $f0 && $fp <= $f1) { $r['act'] = (float)$m['closed_actual']; $r['s'] = $r['a'] - $r['act']; $r['d'] = $fp; $rmC[] = $r; }
    elseif (in_array($m['status'], ['Awarded', 'In Progress'], true)) { $r['b'] = max(0, $r['a'] - $r['p']); $rmO[] = $r; }
}
// ---- Solar of this FY (Solar Build Year): Data projects + Solar Only; closed = Solar Final paid / closing entered
$soC = []; $soO = [];
foreach (rows('SELECT p.id, p.name, p.solar_awarded FROM projects p WHERE p.solar_build_year_id = ? ORDER BY p.name', [$fyId]) as $s) {
    $wd = (float)val("SELECT IFNULL(SUM(workdone_amount),0) FROM bills WHERE project_id = ? AND bill_type IN ('solar','solar_final')", [$s['id']]);
    $fin = val("SELECT MAX(payment_date) FROM bills WHERE project_id = ? AND bill_type = 'solar_final' AND payment_date IS NOT NULL", [$s['id']]);
    if ($fin && (int)val("SELECT COUNT(*) FROM bills WHERE project_id = ? AND bill_type = 'solar_final' AND payment_date IS NOT NULL", [$s['id']]) < max(1, solar_cons_n('np', (int)$s['id']))) $fin = null;   // several solar contractors: closed when every Solar Final is paid
    $paid = (float)($pb[(int)$s['id']]['solar'] ?? 0) + (float)($pb[(int)$s['id']]['solar_final'] ?? 0);
    $r = ['n' => $s['name'], 'g' => 'Solar (new project)', 'a' => (float)$s['solar_awarded'], 'p' => $paid];
    if ($fin && $fin >= $f0 && $fin <= $f1) { $r['act'] = $wd; $r['s'] = $r['a'] - $wd; $soC[] = $r; } elseif ($r['a'] > 0) { $r['b'] = max(0, $r['a'] - $paid); $soO[] = $r; }
}
foreach (rows('SELECT sp.*, (SELECT MAX(payment_date) FROM solar_project_bills b WHERE b.solar_project_id = sp.id AND b.bill_type = "solar_final" AND b.payment_date IS NOT NULL) fin,
  (SELECT IFNULL(SUM(workdone_amount),0) FROM solar_project_bills b WHERE b.solar_project_id = sp.id) wd,
  (SELECT IFNULL(SUM(workdone_amount),0) FROM solar_project_bills b WHERE b.solar_project_id = sp.id AND b.payment_date IS NOT NULL) paid FROM solar_projects sp WHERE sp.solar_build_year = ? ORDER BY sp.name', [$fy]) as $s) {
    $r = ['n' => $s['name'], 'g' => 'Solar Only', 'a' => (float)$s['solar_awarded'], 'p' => (float)$s['paid']];
    if ($s['fin'] && (int)val('SELECT COUNT(*) FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = "solar_final" AND payment_date IS NOT NULL', [$s['id']]) < max(1, solar_cons_n('sp', (int)$s['id']))) $s['fin'] = null;
    if ($s['fin'] && $s['fin'] >= $f0 && $s['fin'] <= $f1) { $r['act'] = (float)$s['wd']; $r['s'] = $r['a'] - $r['act']; $soC[] = $r; } elseif ($r['a'] > 0) { $r['b'] = max(0, $r['a'] - $r['p']); $soO[] = $r; }
}
// ---- Opex: persons consumed in the FY
$ox = rows('SELECT c.staff_name n, s.department d, SUM(c.paid_amount) p FROM opex_claims c LEFT JOIN opex_staff s ON s.name = c.staff_name WHERE c.financial_year = ? GROUP BY c.staff_name, s.department HAVING p > 0 ORDER BY p DESC', [$fy]);
$cnt = fn(array $L) => array_sum(array_map(fn($r) => (int)($r['rq'] ?? 1), $L));   // New Projects count by requisition; R&M and solar one each
$SEC = ['new_projects' => ['New Projects', $npC, $npO], 'solar' => ['Solar', $soC, $soO], 'maintenance' => ['School Building R&M', $rmC, $rmO], 'opex' => ['Departmental Opex', [], []]];
if (get('xlsx')) {
    $sh = []; $sumRows = [];
    foreach ($SEC as $k => [$t, $C, $O]) { $b = $sum($BUD[$k], 'b'); $c = $sum($BUD[$k], 'c'); $sumRows[] = [$t, $b, $c, $b - $c, $b ? $c / $b : null, $cnt($C), $sum($C, 'act'), $cnt($O), $sum($O, 'b')]; }
    $sh['Summary'] = ['title' => 'FY ' . $fy . ' closing — summary', 'head' => ['Section', 'Budget', 'Consumed', 'Balance', '% Used', 'Closed (New Projects by requisition)', 'Closed actual cost', 'On-going (New Projects by requisition)', 'On-going balance (accrual)'], 'types' => ['text', 'money', 'money', 'money', 'pct', 'num', 'money', 'num', 'money'], 'rows' => $sumRows];
    foreach ($SEC as $k => [$t, $C, $O]) {
        $sh[$t . ' budget'] = ['title' => $t . ' — budget vs consumed FY ' . $fy, 'head' => ['Budget head', 'Approved', 'Consumed', 'Balance', '% Used'], 'types' => ['text', 'money', 'money', 'money', 'pct'], 'rows' => array_map(fn($r) => [$r['h'], $r['b'], $r['c'], $r['bal'], $r['u']], $BUD[$k])];
        if ($k !== 'opex') $sh[$t . ' closed'] = ['title' => $t . ' — projects of FY ' . $fy . ' closed', 'head' => ['Project / campus', 'Category', 'Awarded', 'Actual cost', 'Saving'], 'types' => ['text', 'text', 'money', 'money', 'money'], 'rows' => array_map(fn($r) => [$r['n'], $r['g'], $r['a'], $r['act'], $r['s']], $C)];
    }
    xlsx_send('FY_Closing_' . $fy . '.xlsx', $sh);
}
$tools = '<form method="get"><input type="hidden" name="p" value="fy_closing"><span>Financial Year</span><select name="fy" onchange="this.form.submit()">';
foreach (fy_list() as $y) $tools .= '<option' . ($y === $fy ? ' selected' : '') . '>' . h($y) . '</option>';
$tools .= '</select></form><a href="' . h(url('fy_closing', ['fy' => $fy, 'xlsx' => 1])) . '">Download Excel</a>';
echo str_replace('%TOOLS%', $tools, a4_open('Fiscal Year Closing — FY ' . $fy, 'Budget vs consumed and projects of FY ' . h($fy) . ' closed in the year · up to ' . dmy($asof)));
$tb = 0; $tc = 0; foreach ($BUD as $l) { $tb += $sum($l, 'b'); $tc += $sum($l, 'c'); }
$nC = $cnt($npC) + count($rmC) + count($soC); $nO = $cnt($npO) + count($rmO) + count($soO);
?>
<div class="kpis">
 <div class="kpi"><div class="l">Budget FY <?= h($fy) ?></div><div class="v">Rs <?= $M($tb) ?></div><div class="s">all 4 sections</div></div>
 <div class="kpi"><div class="l">Consumed</div><div class="v">Rs <?= $M($tc) ?></div><div class="s"><?= $P($tb ? $tc / $tb : null) ?> used · balance <?= $M($tb - $tc) ?></div></div>
 <div class="kpi"><div class="l">Projects closed in FY</div><div class="v"><?= $nC ?></div><div class="s">actual Rs <?= $M($sum($npC, 'act') + $sum($rmC, 'act') + $sum($soC, 'act')) ?></div></div>
 <div class="kpi"><div class="l">Still on-going (accrual)</div><div class="v"><?= $nO ?></div><div class="s">balance Rs <?= $M($sum($npO, 'b') + $sum($rmO, 'b') + $sum($soO, 'b')) ?></div></div>
</div>
<h2>Summary by section</h2>
<table class="t"><thead><tr><th>Section</th><th class="n">Budget</th><th class="n">Consumed</th><th class="n">Balance</th><th class="n">Used</th><th class="n">Closed</th><th class="n">Closed actual</th><th class="n">On-going</th><th class="n">Accrual</th></tr></thead><tbody>
<?php foreach ($SEC as $k => [$t, $C, $O]): $b = $sum($BUD[$k], 'b'); $c = $sum($BUD[$k], 'c'); ?>
<tr><td><?= h($t) ?></td><td class="n"><?= $M($b) ?></td><td class="n"><?= $M($c) ?></td><td class="n"><?= $M($b - $c) ?></td><td class="n"><?= $P($b ? $c / $b : null) ?><?= a4_pbar($b ? $c / $b : 0) ?></td>
<td class="n"><?= $k === 'opex' ? '—' : $cnt($C) ?></td><td class="n"><?= $k === 'opex' ? '—' : $M($sum($C, 'act')) ?></td><td class="n"><?= $k === 'opex' ? '—' : $cnt($O) ?></td><td class="n"><?= $k === 'opex' ? '—' : $M($sum($O, 'b')) ?></td></tr>
<?php endforeach; ?>
<tr class="tot"><td>Total</td><td class="n"><?= $M($tb) ?></td><td class="n"><?= $M($tc) ?></td><td class="n"><?= $M($tb - $tc) ?></td><td class="n"><?= $P($tb ? $tc / $tb : null) ?></td><td class="n"><?= $nC ?></td><td class="n"><?= $M($sum($npC, 'act') + $sum($rmC, 'act') + $sum($soC, 'act')) ?></td><td class="n"><?= $nO ?></td><td class="n"><?= $M($sum($npO, 'b') + $sum($rmO, 'b') + $sum($soO, 'b')) ?></td></tr>
</tbody></table>
<?php $no = 0; foreach ($SEC as $k => [$t, $C, $O]): $no++; ?>
<div class="newpage"></div>
<h2><?= $no ?>. <?= h($t) ?> — FY <?= h($fy) ?></h2>
<table class="t small"><thead><tr><th>Budget head</th><th class="n">Approved</th><th class="n">Consumed</th><th class="n">Balance</th><th class="n">Used</th></tr></thead><tbody>
<?php foreach ($BUD[$k] as $r): ?><tr><td><?= h($r['h']) ?></td><td class="n"><?= $M($r['b']) ?></td><td class="n"><?= $M($r['c']) ?></td><td class="n"><?= $M($r['bal']) ?></td><td class="n"><?= $P($r['u']) ?><?= a4_pbar($r['u'] ?? 0) ?></td></tr><?php endforeach; ?>
<?php if (!$BUD[$k]): ?><tr><td colspan="5" class="muted">No budget heads for this year (Admin → Budget Heads).</td></tr><?php endif; ?>
<tr class="tot"><td>Total</td><td class="n"><?= $M($sum($BUD[$k], 'b')) ?></td><td class="n"><?= $M($sum($BUD[$k], 'c')) ?></td><td class="n"><?= $M($sum($BUD[$k], 'bal')) ?></td><td></td></tr></tbody></table>
<?php if ($k === 'opex'): ?>
<h3 style="font-size:9.5pt;margin:10px 0 4px">Consumed by person (paid claims, FY <?= h($fy) ?>)</h3>
<table class="t small"><thead><tr><th>Person</th><th>Department</th><th class="n">Paid</th></tr></thead><tbody>
<?php foreach ($ox as $r): ?><tr><td><?= h($r['n']) ?></td><td><?= h($r['d']) ?></td><td class="n"><?= $M($r['p']) ?></td></tr><?php endforeach; if (!$ox): ?><tr><td colspan="3" class="muted">No paid claims.</td></tr><?php endif; ?>
</tbody></table>
<?php else: ?>
<h3 style="font-size:9.5pt;margin:10px 0 4px">Projects of FY <?= h($fy) ?> closed (<?= $k === 'new_projects' ? count($C) . ' projects, ' . $cnt($C) . ' requisitions' : count($C) ?>)</h3>
<table class="t small"><thead><tr><th>Project / campus</th><th>Category</th><th class="n">Awarded</th><th class="n">Actual cost</th><th class="n">Saving / (excess)</th></tr></thead><tbody>
<?php foreach ($C as $r): ?><tr><td><?= h($r['n']) ?></td><td><?= h($r['g']) ?></td><td class="n"><?= $M($r['a']) ?></td><td class="n"><?= $M($r['act']) ?></td><td class="n"><?= $r['s'] < 0 ? '(' . $M(-$r['s']) . ')' : $M($r['s']) ?></td></tr><?php endforeach; ?>
<?php if (!$C): ?><tr><td colspan="5" class="muted">No project of this year closed yet.</td></tr><?php else: ?><tr class="tot"><td colspan="2">Total</td><td class="n"><?= $M($sum($C, 'a')) ?></td><td class="n"><?= $M($sum($C, 'act')) ?></td><td class="n"><?= $M($sum($C, 's')) ?></td></tr><?php endif; ?>
</tbody></table>
<h3 style="font-size:9.5pt;margin:10px 0 4px">Projects of FY <?= h($fy) ?> still on-going — to accrue (<?= $k === 'new_projects' ? count($O) . ' projects, ' . $cnt($O) . ' requisitions' : count($O) ?>)</h3>
<table class="t small"><thead><tr><th>Project / campus</th><th>Category</th><th class="n">Awarded</th><th class="n">Paid</th><th class="n">Balance (accrual)</th></tr></thead><tbody>
<?php foreach ($O as $r): ?><tr class="<?= !empty($r['flag']) ? 'flag' : '' ?>"><td><?= h($r['n']) ?><?= !empty($r['flag']) ? ' ⚠' : '' ?></td><td><?= h($r['g']) ?></td><td class="n"><?= $M($r['a']) ?></td><td class="n"><?= $M($r['p']) ?></td><td class="n"><?= $M($r['b']) ?></td></tr><?php endforeach; ?>
<?php if (!$O): ?><tr><td colspan="5" class="muted">None.</td></tr><?php else: ?><tr class="tot"><td colspan="2">Total</td><td class="n"><?= $M($sum($O, 'a')) ?></td><td class="n"><?= $M($sum($O, 'p')) ?></td><td class="n"><?= $M($sum($O, 'b')) ?></td></tr><?php endif; ?>
</tbody></table>
<?php endif; ?>
<?php endforeach; ?>
<?= a4_close('Projects of the year = New Projects by Build Year, Solar by Solar Build Year, R&amp;M by Current Maintenance FY. Closed in the year: New Projects marked Closed; R&amp;M / Solar when the Final bill is paid within the year. Consumed follows the Budget page rules (New Projects paid, Solar paid, R&amp;M Latest Estimate, Opex paid claims). Balance of on-going projects = awarded − paid = amount to accrue.') ?>
