<?php
/** Maintenance Latest Estimate — per budget head: budget, awarded, closed (actual), L.E, balance, remaining. */
$fy = cur_fy();
$BY = (isset($LE_BY) && $LE_BY === 'proj') ? 'proj' : 'unit';   // two L.E pages: Nos counted by Unit ID, or by number of projects
$PG = $BY === 'proj' ? 'maint_le2' : 'maint_le'; $W = $BY === 'proj' ? 'Projects' : 'Unit IDs';
$heads = rows("SELECT * FROM budget_heads WHERE grp='maintenance' AND financial_year=? ORDER BY sort_order", [$fy]);
$P = maint_split(rows('SELECT * FROM v_maint_projects WHERE financial_year = ?', [$fy]));   // one row per campus of an award; Nos = one per Unit ID
/* Nos (one budget head): by No. of Projects = every awarded project (award / LOA) counts 1, however many campus lines or Unit IDs it has -
   a second award on the same campus is a new project and counts again. By Unit ID = the Unit IDs of each project (each ID once within the project;
   no Unit ID typed -> the units of its campus in the Campus List). An award split over two budget heads counts in each. */
$grp = function (array $x): array { $g = []; foreach ($x as $r) { $id = (int)$r['id']; $g[$id] ??= ['u' => [], 'rows' => []]; $g[$id]['rows'][] = $r; foreach (split_ids($r['unit_ids'] ?? '') as $u) $g[$id]['u'][(string)$u] = true; } return $g; };
$unitsOf = fn(array $p): int => !empty($p['rows'][0]['is_fund']) ? 1 : ($p['u'] ? count($p['u']) : max(array_map(fn($r) => (int)($r['_nu'] ?? 1), $p['rows'])));
$nos = function (array $x) use ($BY, $grp, $unitsOf): int { $g = $grp($x); return $BY === 'proj' ? count($g) : array_sum(array_map($unitsOf, $g)); };
$data = [];
foreach ($heads as $hd) {
    $x = array_filter($P, fn($r) => $r['budget_category'] === $hd['name']);
    $aw = array_filter($x, fn($r) => (float)$r['award_total'] > 0); $an = $nos($aw); $le = array_sum(array_column($x, 'le_amount'));   // awarded only (a project with no award yet, e.g. On Hold, is not counted)
    $rem = (int)$hd['nos'] - $an; $bal = (float)$hd['amount'] - $le;
    $data[] = ['grp' => stripos((string)$hd['subgroup'], 'regional') !== false ? 'Regional Budget for Minor R&M' : 'Engineering Budget for School Building R&M',
        'h' => $hd['name'], 'onos' => $hd['orig_nos'] ?? null, 'ob' => isset($hd['orig_amount']) ? (float)$hd['orig_amount'] : null, 'cut' => (string)($hd['cut_applied'] ?? ''), 'nos' => $hd['nos'], 'avg' => $hd['avg_cost'], 'b' => $hd['amount'], 'an' => $an, 'aa' => array_sum(array_column($x, 'award_total')),
        'cn' => $nos(array_filter($x, fn($r) => $r['status'] === 'Closed')), 'aavg' => $an > 0 ? array_sum(array_column($x, 'award_total')) / $an : null, 'ca' => array_sum(array_map(fn($r) => (float)$r['closed_actual'], $x)), 'le' => $le,
        'u' => $hd['amount'] > 0 ? $le / $hd['amount'] : null, 'bal' => $bal, 'rem' => $rem, 'ar' => $rem > 0 ? $bal / $rem : null, 'ct' => $rem > 0 && $hd['avg_cost'] ? $bal / $rem - (float)$hd['avg_cost'] : null];
}
if (!empty($API_MODE)) return;   // api.php needs only the figures, not the page
$REV = (bool)array_filter($heads, fn($h_) => ($h_['orig_amount'] ?? null) !== null);   // a revised budget is loaded (original kept): show original, 5% cut flag, revised
$cols = $REV ? [['Budget head', 'h'], ['Original Nos', 'onos', 'num'], ['Original Budget', 'ob', 'money'], ['5% Cut Applied?', 'cut'], ['Revised Nos', 'nos', 'num'], ['Budgeted Avg Cost', 'avg', 'money', ''], ['Revised Budget', 'b', 'money']]
             : [['Budget head', 'h'], ['Budgeted Nos', 'nos', 'num'], ['Budgeted Avg Cost', 'avg', 'money', ''], ['Approved Budget', 'b', 'money']];
$cols = array_merge($cols, [['Awarded Nos (' . $W . ')', 'an', 'num'], ['Awarded Amount', 'aa', 'money'], ['Awarded Avg Cost (per ' . ($BY === 'proj' ? 'project' : 'Unit ID') . ')', 'aavg', 'money', ''],
         ['Closed Nos (' . $W . ')', 'cn', 'num'], ['Closed Actual', 'ca', 'money'], ['Latest Estimate', 'le', 'money'], ['Utilization', 'u', 'pct'], ['Balance', 'bal', 'money'], ['Remaining Nos (' . $W . ')', 'rem', 'num'],
         ['Avg Cost (Remaining)', 'ar', 'money', ''], ['Contingency', 'ct', 'money', '']]);
if (get('xlsx')) xlsx_send('School_Building_RM_LE_by_' . ($BY === 'proj' ? 'Projects' : 'Unit_ID') . '_' . $fy . '.xlsx', ['L.E' => ['title' => 'School Building R&M Latest Estimate — by ' . ($BY === 'proj' ? 'No. of Projects' : 'Unit ID') . ' — FY ' . $fy, 'head' => array_column($cols, 0),
    'types' => array_map(fn($c) => $c[2] ?? 'text', $cols), 'rows' => array_map(fn($r) => array_map(fn($c) => $r[$c[1]], $cols), $data)]]);
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="<?= $PG ?>"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?>
<div><button class="btn sm">Apply</button></div><div><a class="btn sm ghost" href="<?= h(url($PG, ['fy' => $fy, 'xlsx' => 1])) ?>">Download Excel</a></div><div><button type="button" class="btn sm ghost" onclick="window.print()">Print / PDF</button></div></form>
<div class="actions no-print" style="margin:6px 0 8px"><a class="btn sm<?= $BY === 'unit' ? '' : ' ghost' ?>" href="<?= h(url('maint_le', ['fy' => $fy])) ?>">L.E — by Unit ID</a> <a class="btn sm<?= $BY === 'proj' ? '' : ' ghost' ?>" href="<?= h(url('maint_le2', ['fy' => $fy])) ?>">L.E — by No. of Projects</a></div>
<p class="muted" style="font-size:12px"><b><?= $BY === 'proj' ? 'Counted by project: every awarded project (award / LOA) counts 1, however many campus lines or Unit IDs it has. A second award on the same campus is a new project and counts again. Projects with no award yet (e.g. On Hold) are not counted. Awarded, Closed and Remaining Nos, the average costs and the contingency follow this count.' : 'Counted by Unit ID: every Unit ID of each awarded project counts 1 (each ID once within the project, even if entered on several lines); a project with no Unit ID typed takes the units of its campus from the Campus List. A campus with 4 Unit IDs counts 4, and its award is shared over 4 for the average cost. A second award on the same campus counts its units again.' ?></b> The amounts are the same on both pages.</p>
<p class="muted" style="font-size:12px">The L.E of a project is its PR Amount (with all taxes) — 0 while no PR Amount is typed. When the Final Bill is With Accounts, In Process with Finance (amount typed) or Paid, the project is Closed and its actual cost (all its bills) replaces the PR amount. Head-only projects (Special, Solar R&amp;M, Regional funds) follow their bills. An award with several campuses is counted campus by campus, each under its own budget category.</p>
<?php foreach (['Engineering Budget for School Building R&M', 'Regional Budget for Minor R&M'] as $g): $x = array_values(array_filter($data, fn($r) => $r['grp'] === $g)); if (!$x) continue; ?>
<div class="section-title"><?= h($g) ?></div><?= ledger($cols, $x) ?>
<?php endforeach; ?>
<?php   // the projects behind the Awarded Nos (to check against the R&M project list)
    $AL = []; foreach ($P as $r) { if ((float)$r['award_total'] <= 0) continue; $k_ = $r['budget_category'] . '|' . (int)$r['id']; $AL[$k_] ??= ['head' => (string)$r['budget_category'], 'grp' => (string)($r['budget_group'] ?? ''), 'rows' => [], 'u' => [], 'amt' => 0.0, 'id' => (int)$r['id'], 'pr' => (string)$r['pr_no'], 'loa' => (string)$r['loa_no'], 'campus' => [], 'region' => (string)$r['region']];
        $AL[$k_]['rows'][] = $r; $AL[$k_]['amt'] += (float)$r['award_total']; foreach (split_ids($r['unit_ids'] ?? '') as $u) $AL[$k_]['u'][(string)$u] = true; $AL[$k_]['campus'][trim((string)$r['campus'])] = true; }
    uasort($AL, fn($a, $b) => [$a['head'], $a['id']] <=> [$b['head'], $b['id']]); $hc = array_count_values(array_column($AL, 'head')); ?>
<details style="margin:14px 0"><summary class="section-title" style="cursor:pointer;display:list-item">Awarded projects counted — <?= count($AL) ?> projects (click to open)</summary>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>#</th><th>Budget category</th><th>Campus</th><th>Region</th><th>PR No. / LOA</th><th>Unit IDs</th><th class="num">Nos (Unit IDs)</th><th class="num">Awarded (with tax)</th></tr></thead><tbody>
<?php $i_ = 0; foreach ($AL as $a): ?><tr><td><?= ++$i_ ?></td><td><?= h($a['head'] ?: '— (no budget category)') ?></td><td><?= h(implode('  &  ', array_keys($a['campus']))) ?></td><td><?= h($a['region']) ?></td>
<td><a href="<?= h(url('maint_project', ['id' => $a['id']])) ?>"><?= h(trim(($a['pr'] !== '' ? 'PR ' . $a['pr'] : 'Project #' . $a['id']) . ($a['loa'] !== '' ? ' · LOA ' . $a['loa'] : ''))) ?></a><?= count($a['rows']) > 1 ? ' <span class="muted" style="font-size:11px">(' . count($a['rows']) . ' lines — counted 1)</span>' : '' ?></td>
<td class="mono"><?= h(implode(' & ', array_keys($a['u']))) ?: '<span class="muted">none typed — from Campus List</span>' ?></td><td class="num"><?= $unitsOf(['u' => $a['u'], 'rows' => $a['rows']]) ?></td><td class="num"><?= rs($a['amt']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<p class="muted" style="font-size:11.5px">One row per awarded project (award / LOA) and budget category. An award entered as several campus lines (e.g. one line per Unit ID) is still 1 project. A second award on the same campus is a separate project and counts again. Projects with no award yet (e.g. On Hold) are not counted.</p></details>
<div class="section-title">Grand total</div>
<?php if ($REV): ?><p class="muted" style="font-size:12px">Revised budget (management 5% overall cut): Original <?= rs(array_sum(array_column($data, 'ob'))) ?> → Revised <?= rs(array_sum(array_column($data, 'b'))) ?> (cut <?= rs(array_sum(array_column($data, 'ob')) - array_sum(array_column($data, 'b'))) ?>); Nos <?= number_format(array_sum(array_column($data, 'onos'))) ?> → <?= number_format(array_sum(array_column($data, 'nos'))) ?>. Balance, Remaining Nos and Contingency are worked out on the revised budget.</p><?php endif; ?>
<?= kpis([[$REV ? 'Revised Budget' : 'Approved Budget', big(array_sum(array_column($data, 'b')))], ['Awarded', big(array_sum(array_column($data, 'aa'))), 't2'], ['Closed Actual', big(array_sum(array_column($data, 'ca'))), 't3'],
          ['Latest Estimate', big(array_sum(array_column($data, 'le'))), 't4'], ['Balance', big(array_sum(array_column($data, 'bal'))), 't5']], 'k5') ?>
<?php render_page('School Building R&M L.E — by ' . ($BY === 'proj' ? 'No. of Projects' : 'Unit ID') . ' — ' . $fy, ob_get_clean(), 'Latest Estimate by budget head · Nos counted by ' . ($BY === 'proj' ? 'awarded project (each award once)' : 'Unit ID'));
