<?php
require_role('admin');
/** Budget — approved heads vs consumed, all four sections. */
$fy = cur_fy(); [$f0, $f1] = fy_range($fy);
$H = rows('SELECT * FROM budget_heads WHERE financial_year = ? ORDER BY FIELD(grp,"new_projects","solar","maintenance","opex"), sort_order', [$fy]);
$fyId = (int)val("SELECT id FROM lookups WHERE list_name='financial_year' AND value=?", [$fy]);
// New projects: total paid (opening Paid Till + paid bills except solar) of projects with Build Year = FY, by programme
$np = []; foreach (rows("SELECT pg.value prog, SUM(" . NP_OPENING_SQL . ") op FROM projects p LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE p.build_year_id=? GROUP BY pg.value", [$fyId]) as $r) $np[$r['prog']] = (float)$r['op'];
foreach (rows("SELECT pg.value prog, SUM(v.paid_value) pv FROM v_bill_paid v JOIN projects p ON p.id=v.project_id LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE v.stage='Paid' AND v.bill_type NOT IN ('solar','solar_final') AND p.build_year_id=? GROUP BY pg.value", [$fyId]) as $r) $np[$r['prog']] = ($np[$r['prog']] ?? 0) + (float)$r['pv'];
$solar = (float)val("SELECT IFNULL(SUM(v.paid_value),0) FROM v_bill_paid v JOIN projects p ON p.id=v.project_id WHERE v.stage='Paid' AND v.bill_type IN ('solar','solar_final') AND p.solar_build_year_id=?", [$fyId])
       + (float)val("SELECT IFNULL(SUM(b.workdone_amount),0) FROM solar_project_bills b JOIN solar_projects sp ON sp.id=b.solar_project_id WHERE b.payment_date IS NOT NULL AND sp.school_ref_id IS NULL AND sp.solar_build_year=?", [$fy]);
$solarBills = $solar;   // paid solar bills: new projects + Solar Only projects
$solarEx = (float)val('SELECT IFNULL(SUM(awarded_amount),0) FROM solar_schools WHERE budget_fy = ?', [$fy]); $solarExN = (int)val('SELECT COUNT(*) FROM solar_schools WHERE budget_fy = ? AND awarded_amount IS NOT NULL', [$fy]);
$solar += $solarEx;      // existing schools: awarded amounts entered with this Budget Year
$MP = maint_split(rows('SELECT * FROM v_maint_projects WHERE financial_year=?', [$fy]));   // an award with several campuses hits each campus's own category
$mle = []; foreach ($MP as $r) $mle[$r['budget_category']] = ($mle[$r['budget_category']] ?? 0) + (float)$r['le_amount'];   // for Nos (Regional = 1 per region, Special = 1)
$ox = []; foreach (rows('SELECT head_name, SUM(paid_amount) p FROM opex_claims WHERE financial_year=? GROUP BY head_name', [$fy]) as $r) $ox[$r['head_name']] = (float)$r['p'];
foreach ($H as $r) if ($r['grp'] === 'opex' && $r['opening_paid'] !== null) $ox[$r['name']] = ($ox[$r['name']] ?? 0) + (float)$r['opening_paid'];   // Paid till Sep (head-wise)
$groups = ['new_projects' => 'A. New Projects (Construction) — consumed = paid for projects with Build Year ' . $fy, 'solar' => 'B. Solar — consumed = paid solar bills (new projects + Solar Only projects) + existing schools charged to ' . $fy,
           'maintenance' => 'C. School Building R&M — consumed = Latest Estimate (PR Amount; actual once closed)', 'opex' => 'D. Departmental Opex — consumed = paid claims'];
$sheets = []; ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="budget"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?><div><button class="btn sm">Apply</button></div>
<div><a class="btn sm ghost" href="<?= h(url('budget', ['fy' => $fy, 'xlsx' => 1])) ?>">Download Excel</a></div><div><a class="btn sm" href="<?= h(url('budget_heads', ['fy' => $fy])) ?>">Budget Entry — add / change budgets</a></div><div><button type="button" class="btn sm ghost" onclick="window.print()">Print / PDF</button></div></form>
<?php if (!$H): ?><div class="empty">No budget heads for FY <?= h($fy) ?> — add them on <a href="<?= h(url('budget_heads', ['fy' => $fy])) ?>">Budget Entry</a>.</div><?php endif;
$grand = [0, 0];
foreach ($groups as $g => $title): $x = array_values(array_filter($H, fn($r) => $r['grp'] === $g)); if (!$x) continue;
    $data = [];
    if ($g === 'new_projects') {
        $by = []; foreach ($x as $r) $by[$r['tracked_as'] ?: $r['name']][] = $r;
        foreach ($by as $t => $list) { $b = array_sum(array_column($list, 'amount')); $c = $np[$t] ?? 0;
            $data[] = ['h' => implode(' + ', array_column($list, 'name')), 't' => $t, 'b' => $b, 'c' => $c, 'bal' => $b - $c, 'u' => $b ? $c / $b : null]; }
    } elseif ($g === 'solar') { $b = array_sum(array_column($x, 'amount')); $data[] = ['h' => implode(' + ', array_column($x, 'name')), 't' => 'Solar', 'b' => $b, 'c' => $solar, 'bal' => $b - $solar, 'u' => $b ? $solar / $b : null]; }
    else foreach ($x as $r) { $c = $g === 'maintenance' ? ($mle[$r['name']] ?? 0) : ($ox[$r['name']] ?? 0);
        $ux = $g === 'maintenance' ? rm_units(array_filter($MP, fn($m) => $m['budget_category'] === $r['name'])) : [];
        $data[] = ['bn' => $g === 'maintenance' ? rm_head_nos($r) : null, 'an' => $g === 'maintenance' ? count(array_filter($ux, fn($u) => $u['awarded'])) : null, 'h' => $r['name'], 't' => $g === 'maintenance' ? (stripos((string)$r['subgroup'], 'regional') !== false ? 'Regional' : 'Engineering') : $r['tracked_as'], 'b' => $r['amount'], 'c' => $c, 'bal' => (float)$r['amount'] - $c, 'u' => (float)$r['amount'] ? $c / $r['amount'] : null]; }
    $grand[0] += array_sum(array_column($data, 'b')); $grand[1] += array_sum(array_column($data, 'c'));
    $sheets[$g] = $data; ?>
<div class="section-title"><?= h($title) ?></div>
<?= ledger(array_merge([['Budget head', 'h'], ['Tracked as', 't']], $g === 'maintenance' ? [['Budgeted Nos', 'bn', 'num'], ['Awarded Nos', 'an', 'num']] : [], [['Approved Budget', 'b', 'money'], ['Consumed', 'c', 'money'], ['Balance', 'bal', 'money'], ['% Used', 'u', 'pct']]), $data) ?>
<?php if ($g === 'solar'): ?><div class="panel scrollx" style="max-width:720px;margin-top:8px"><table class="ledger"><thead><tr><th>Solar consumed — made up of</th><th class="num">Amount (Rs)</th></tr></thead><tbody>
<tr><td>Paid solar bills — new projects and Solar Only projects</td><td class="num"><?= rs($solarBills) ?></td></tr>
<tr><td>Existing schools — awarded amounts entered with Budget Year <?= h($fy) ?> (<?= $solarExN ?> school<?= $solarExN === 1 ? '' : 's' ?>)</td><td class="num"><?= rs($solarEx) ?></td></tr>
<tr class="total"><td>Total consumed against the Solar budget</td><td class="num"><?= rs($solar) ?></td></tr></tbody></table></div><?php endif; ?>
<?php if ($g === 'maintenance'): ?><p class="muted" style="font-size:11.5px">Nos: a Regional head counts 1 per region and Special Projects count 1 — amounts include every project.</p><?php endif; ?>
<?php endforeach;
echo kpis([['Grand total budget', big($grand[0])], ['Consumed', big($grand[1]), 't2'], ['Balance', big($grand[0] - $grand[1]), 't4'], ['% Used', pct($grand[0] ? $grand[1] / $grand[0] : null), 't3']]);
if (get('xlsx')) { ob_end_clean(); $rowsX = []; foreach ($sheets as $g => $d) foreach ($d as $r) $rowsX[] = [$groups[$g], $r['h'], $r['t'], $r['bn'] ?? null, $r['an'] ?? null, $r['b'], $r['c'], $r['bal'], $r['u']];
    xlsx_send('Budget_' . $fy . '.xlsx', ['Budget' => ['title' => 'Budget ' . $fy . ' — approved vs consumed', 'head' => ['Section', 'Budget head', 'Tracked as', 'Budgeted Nos', 'Awarded Nos', 'Approved', 'Consumed', 'Balance', '% Used'], 'types' => ['text', 'text', 'text', 'num', 'num', 'money', 'money', 'money', 'pct'], 'rows' => $rowsX]]); }
render_page('Budget ' . $fy, ob_get_clean(), 'Approved budget heads vs consumed — all sections');
