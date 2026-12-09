<?php
/** Project Individual Report — awarded in parts vs paid, advances, retention, donor, requisition, overall closing. A4. */
require_role('admin');
$id = (int)get('id', 0);
$list = rows('SELECT p.id, p.unit_id, p.name, fy.value fy FROM projects p LEFT JOIN lookups fy ON fy.id = p.build_year_id ORDER BY p.name');
$tools = '<form method="get"><input type="hidden" name="p" value="project_report"><select name="id" style="max-width:420px" onchange="this.form.submit()"><option value="">— choose a project —</option>';
foreach ($list as $o) $tools .= '<option value="' . (int)$o['id'] . '"' . ($o['id'] == $id ? ' selected' : '') . '>' . h(($o['unit_id'] ? $o['unit_id'] . ' · ' : '') . $o['name'] . ($o['fy'] ? ' (' . $o['fy'] . ')' : '')) . '</option>';
$tools .= '</select></form>';
$fys = array_column(rows("SELECT value FROM lookups WHERE list_name='financial_year' ORDER BY sort_order"), 'value');
$tools .= '<form method="get"><input type="hidden" name="p" value="project_report"><input type="hidden" name="all" value="1"><select name="fy"><option value="">All years</option>';
foreach ($fys as $y) $tools .= '<option' . ((string)get('fy') === $y ? ' selected' : '') . '>' . h($y) . '</option>';
$tools .= '</select><select name="st"><option value="">All statuses</option>';
foreach (['Donor Pitched', 'Budget Submitted', 'Project Awarded', 'Project Closed'] as $st) $tools .= '<option' . ((string)get('st') === $st ? ' selected' : '') . '>' . $st . '</option>';
$tools .= '</select><button>All projects report</button></form>';
$tools .= '<form method="get"><input type="hidden" name="p" value="project_report"><input type="hidden" name="fys" value="1"><select name="fy"><option value="">All years</option>'; foreach ($fys as $y) $tools .= '<option' . (get('fys') && (string)get('fy') === $y ? ' selected' : '') . '>' . h($y) . '</option>'; $tools .= '</select><button>Cost by stage summary</button></form>';
$F = $id ? row('SELECT f.*, p.award_building, p.award_tax, p.award_material, p.additional_donor_received, p.unit_id AS uid2 FROM v_project_financials f JOIN projects p ON p.id = f.project_id WHERE f.project_id = ?', [$id]) : null;
$all = (bool)get('all');
if (get('fys')) {   // Cost by stage summary: Rs per Sft from donor pitched to actual, by FY / programme / school type; click a figure for the projects behind it
    $fyF = (string)get('fy', '');
    $FY = rows('SELECT f.*, p.unit_id AS uid2 FROM v_project_financials f JOIN projects p ON p.id = f.project_id WHERE f.build_year IS NOT NULL' . ($fyF !== '' ? ' AND f.build_year = ?' : '') . ' ORDER BY f.build_year, f.name', $fyF !== '' ? [$fyF] : []);
    $STG = ['donor' => ['Donor pitched', 'donor_total', 'requisition_area', fn($f) => true], 'budget' => ['Budget submitted', 'budget_total', 'requisition_area', fn($f) => true],
            'estimate' => ['Engineering estimate', 'engineering_estimate_total', 'award_area', fn($f) => true], 'awarded' => ['Awarded', 'award_total', 'award_area', fn($f) => (int)$f['is_awarded'] === 1 || (int)$f['is_closed'] === 1],
            'actual' => ['Actual (closed projects)', 'actual_total', 'actual_area_eff', fn($f) => (int)$f['is_closed'] === 1]];
    $one = function (array $f, string $k) use ($STG): ?array { [$lab, $ak, $rk, $ok] = $STG[$k]; if (!$ok($f)) return null; $a = (float)$f[$ak]; if ($a <= 0) return null;
        $ar = (float)($f[$rk] ?: ($rk === 'award_area' ? $f['requisition_area'] : 0)); return ['amt' => $a, 'area' => $ar, 'ps' => $ar > 0 ? $a / $ar : null]; };
    $calc = function (array $L, string $k) use ($one): array { $n = 0; $amt = 0.0; $area = 0.0; $nA = 0;
        $all = 0.0;
        foreach ($L as $f) { $x = $one($f, $k); if (!$x) continue; $nA++; $all += $x['amt']; if ($x['area'] > 0) { $n++; $amt += $x['amt']; $area += $x['area']; } }
        return ['n' => $nA, 'n_ps' => $n, 'amt' => $amt, 'area' => $area, 'ps' => $area > 0 ? $amt / $area : null, 'all' => $all, 'avg' => $nA ? $all / $nA : null]; };
    $Mn = fn($v) => $v === null ? '—' : number_format($v / 1e6, $v >= 1e9 ? 0 : 1) . ' M';   // Rs million
    $schoolType = function (array $f): string { $u = strtoupper((string)$f['unit_config']); $hasP = (bool)preg_match('/\d*\s*P\b|P\s*EXT|\dP/', $u); $hasS = (bool)preg_match('/\dS|\bS\b|S\s*EXT/', $u) && !str_contains($u, 'HS');
        if ($hasP && $hasS) return 'Primary + Secondary'; if ($hasP) return 'Primary'; if ($hasS) return 'Secondary'; return 'Other (labs, HS)'; };
    $GROUPS = ['fy' => ['Fiscal year', fn($f) => 'FY ' . $f['build_year']], 'prog' => ['Programme', fn($f) => $f['programme'] ?: 'Not set'], 'type' => ['School type', $schoolType]];
    $order = ['type' => ['Primary', 'Secondary', 'Primary + Secondary', 'Other (labs, HS)']];
    $M = fn($v) => $v === null ? '—' : number_format((float)$v);
    $areaOf = fn(array $f): float => (float)($f['actual_area_eff'] ?: ($f['award_area'] ?: $f['requisition_area']));   // covered area of a project: actual, else awarded, else requisition
    $covArea = function (array $L) use ($areaOf): array { $t = 0.0; $n = 0; foreach ($L as $f) { $a = $areaOf($f); if ($a > 0) { $t += $a; $n++; } } return [$t, $n]; };
    $base = ['p' => 'project_report', 'fys' => 1] + ($fyF !== '' ? ['fy' => $fyF] : []);
    /* ---- Excel: every project with the five stages */
    if (get('xlsx')) {
        $head = ['Unit ID', 'Project', 'FY', 'Programme', 'School type', 'Unit configuration', 'Status', 'Covered area (Sft)']; $types = array_merge(array_fill(0, 7, 'text'), ['num']);
        foreach ($STG as $k => $d) { array_push($head, $d[0] . ' — Sft', $d[0] . ' — Amount', $d[0] . ' — Rs/Sft'); array_push($types, 'num', 'money', 'money'); }
        $rowsX = [];
        foreach ($FY as $f) { $r = [$f['uid2'], $f['name'], $f['build_year'], $f['programme'], $schoolType($f), $f['unit_config'], $f['project_status'], $areaOf($f) ?: null];
            foreach ($STG as $k => $d) { $x = $one($f, $k); array_push($r, $x ? ($x['area'] ?: null) : null, $x ? $x['amt'] : null, $x ? $x['ps'] : null); } $rowsX[] = $r; }
        $sh = ['Group', 'Value', 'Projects', 'Covered area (Sft)', 'Avg Sft / project']; $st = ['text', 'text', 'num', 'num', 'num'];
        foreach ($STG as $k => $d) { array_push($sh, $d[0] . ' — Rs/Sft', $d[0] . ' — Total cost', $d[0] . ' — Avg cost / project'); array_push($st, 'money', 'money', 'money'); }
        $sr = [];
        foreach ($GROUPS as $gk => [$glab, $gfn]) { $grp = []; foreach ($FY as $f) $grp[$gfn($f)][] = $f; if (isset($order[$gk])) { $o = []; foreach ($order[$gk] as $k_) if (isset($grp[$k_])) $o[$k_] = $grp[$k_]; $grp = $o + $grp; } else ksort($grp); $grp['All'] = $FY;
            foreach ($grp as $lab => $L) { $ca = $covArea($L); $r = [$glab, $lab, count($L), $ca[0] ?: null, $ca[1] ? $ca[0] / $ca[1] : null];
                foreach ($STG as $k => $d) { $c = $calc($L, $k); array_push($r, $c['ps'], $c['n'] ? $c['all'] : null, $c['avg']); } $sr[] = $r; } }
        xlsx_send('Project_Cost_by_Stage' . ($fyF !== '' ? '_' . $fyF : '') . '.xlsx', ['Summary' => ['title' => 'Project cost by stage — summary' . ($fyF !== '' ? ' — FY ' . $fyF : ''), 'head' => $sh, 'types' => $st, 'rows' => $sr], 'Projects' => ['title' => 'Project cost by stage — every project' . ($fyF !== '' ? ' — FY ' . $fyF : ''), 'head' => $head, 'types' => $types, 'rows' => $rowsX]]);
    }
    /* ---- detail page: the projects behind one figure */
    if (($dg = (string)get('g', '')) !== '' && isset($GROUPS[$dg]) && isset($STG[(string)get('st')])) {
        $dv = (string)get('v', ''); $sk = (string)get('st');
        $L = array_values(array_filter($FY, fn($f) => $dv === 'All' || ($GROUPS[$dg][1])($f) === $dv));
        $c = $calc($L, $sk);
        echo str_replace('%TOOLS%', $tools, a4_open('Detail — ' . $STG[$sk][0] . ' · ' . ($dv === 'All' ? 'All projects' : $dv), ($fyF !== '' ? 'FY ' . h($fyF) . ' · ' : '') . $c['n'] . ' projects · total cost Rs ' . $Mn($c['all']) . ' · avg Rs ' . $Mn($c['avg']) . ' / project · Rs per Sft ' . $M($c['ps']) . ' = ' . $M($c['amt']) . ' ÷ ' . $M($c['area']) . ' Sft'));
        echo '<p style="margin:0 0 8px"><a href="' . h(url('project_report', $base)) . '">← Back to the summary</a></p>';
        echo '<table class="t small"><thead><tr><th>#</th><th>Unit ID</th><th>Project</th><th>FY</th><th>Programme</th><th>School type</th><th class="n">Covered Sft</th><th class="n">Amount (Rs)</th><th class="n">Rs / Sft</th></tr></thead><tbody>';
        $i = 0; $skip = 0;
        foreach ($L as $f) { $x = $one($f, $sk); if (!$x) continue; $i++; if (!$x['area']) $skip++;
            echo '<tr' . (!$x['area'] ? ' style="color:#86918B"' : '') . '><td>' . $i . '</td><td>' . h($f['uid2']) . '</td><td><a href="' . h(url('project_report', ['id' => $f['project_id']])) . '">' . h($f['name']) . '</a></td><td style="white-space:nowrap">' . h($f['build_year']) . '</td><td>' . h($f['programme']) . '</td><td>' . h($schoolType($f)) . '</td><td class="n">' . ($x['area'] ? $M($x['area']) : 'no area') . '</td><td class="n">' . $M($x['amt']) . '</td><td class="n">' . $M($x['ps']) . '</td></tr>'; }
        echo '<tr class="tot"><td colspan="6">Total — ' . $c['n'] . ' projects' . ($skip ? ' (' . $skip . ' without area not in Rs/Sft)' : '') . '</td><td class="n">' . $M($c['area']) . '</td><td class="n">' . $M($c['all']) . '</td><td class="n">' . $M($c['ps']) . '</td></tr>';
        echo '<tr><td colspan="7">Average cost per project</td><td class="n">' . $M($c['avg']) . '</td><td></td></tr></tbody></table>';
        echo a4_close('Rs per Sft = total amount ÷ total covered area of the projects that have both. Click a project to open its own report.');
        return;
    }
    /* ---- summary page */
    echo str_replace('%TOOLS%', $tools, a4_open('Project Cost by Stage — Summary', ($fyF !== '' ? 'FY ' . h($fyF) . ' · ' : 'All fiscal years · ') . count($FY) . ' projects · Rs per Sft from donor pitched to actual'));
    echo '<style>@media print{.no-print{display:none}}</style><p class="no-print" style="margin:0 0 6px;font-size:8.5pt"><b>Click any figure</b> to see the projects behind it. Point at a figure to see how it is worked out. <a href="' . h(url('project_report', $base + ['xlsx' => 1])) . '">Download detail (Excel)</a><br>In each stage: <b>top</b> = Rs per Sft, <span style="color:#5C6660">small = total cost in Rs million</span>.</p>';
    $sec = 0;
    foreach ($GROUPS as $gk => [$glab, $gfn]) { $sec++;
        if ($gk === 'fy' && $fyF !== '') continue;
        $grp = []; foreach ($FY as $f) $grp[$gfn($f)][] = $f;
        if (isset($order[$gk])) { $o = []; foreach ($order[$gk] as $k_) if (isset($grp[$k_])) $o[$k_] = $grp[$k_]; $grp = $o + $grp; } else ksort($grp);
        $grp['All'] = $FY;
        echo '<h2>' . ['fy' => 'By fiscal year', 'prog' => 'Flagship vs Partnership', 'type' => 'Primary vs Secondary school'][$gk] . ' — Rs per Sft and total cost</h2><table class="t"><thead><tr><th style="width:20%">' . h($glab) . '</th><th class="n">Projects</th><th class="n">Covered Sft</th><th class="n">Avg Sft / project</th>';
        foreach ($STG as $k => $d) echo '<th class="n">' . h(['donor' => 'Donor', 'budget' => 'Budget', 'estimate' => 'Estimate', 'awarded' => 'Awarded', 'actual' => 'Actual'][$k]) . '</th>';
        echo '<th class="n">Donor → last</th></tr></thead><tbody>';
        foreach ($grp as $lab => $L) { $tot = $lab === 'All'; $first = null; $last = null;
            $ca = $covArea($L);
            echo '<tr' . ($tot ? ' class="tot"' : '') . '><td style="white-space:nowrap">' . h($lab) . '</td><td class="n">' . count($L) . '</td><td class="n">' . ($ca[0] ? number_format($ca[0]) : '—') . '</td><td class="n" title="' . h($ca[1] . ' projects with an area') . '">' . ($ca[1] ? number_format($ca[0] / $ca[1]) : '—') . '</td>';
            foreach ($STG as $k => $d) { $c = $calc($L, $k); if ($c['ps']) { $first ??= $c; $last = $c; }
                $tip = $c['n'] ? $c['n'] . ' projects · total cost Rs ' . number_format($c['all']) . ' · avg Rs ' . $Mn($c['avg']) . ' per project' . ($c['ps'] ? ' · Rs per Sft: ' . number_format($c['amt']) . ' ÷ ' . number_format($c['area']) . ' Sft (' . $c['n_ps'] . ' with area) = ' . number_format($c['ps']) : '') : '';
                echo '<td class="n">' . ($c['n'] ? '<a style="color:inherit;text-decoration:none" title="' . h($tip) . '" href="' . h(url('project_report', $base + ['g' => $gk, 'v' => $lab, 'st' => $k])) . '"><span style="text-decoration:underline">' . $M($c['ps']) . '</span><br><span style="font-size:7pt;color:#5C6660;white-space:nowrap">' . $Mn($c['all']) . '</span></a>' : '—') . '</td>'; }
            $dd = ($first && $last && $first !== $last) ? ($last['ps'] - $first['ps']) / $first['ps'] : null;
            echo '<td class="n" style="' . ($dd === null ? '' : ($dd > 0 ? 'color:#B3261E' : 'color:#088C45')) . '">' . ($dd === null ? '—' : ($dd > 0 ? '+' : '') . number_format($dd * 100, 1) . '%') . '</td></tr>'; }
        echo '</tbody></table>'; }
    echo a4_close('Covered area (Sft) = sum of each project\'s covered area (actual, else awarded, else requisition); Avg Sft / project = covered area ÷ projects that have an area. Rs per Sft = total amount ÷ total covered area of the projects that have both. Stage areas: requisition area for donor and budget; awarded area for estimate and award; actual area (or awarded) for actual. Actual = closed projects only. School type from Unit Configuration: Primary = 1P / 2P / 1P Ext.; Secondary = 1S / 1S Ext.; both in one project = Primary + Secondary; Other = labs, HS rooms, vocational rooms. Total cost (Rs million) = sum of that stage\'s amount for all projects that have it (point at a figure for the average cost per project). Red = cost per Sft went up, green = came down.');
    return;
}
if ($all) {
    $w = ['1=1']; $pp = [];
    if (get('fy') !== null && get('fy') !== '') { $w[] = 'f.build_year = ?'; $pp[] = (string)get('fy'); }
    if (get('st') !== null && get('st') !== '') { $w[] = 'f.project_status = ?'; $pp[] = (string)get('st'); }
    $LIST = rows('SELECT f.*, p.award_building, p.award_tax, p.award_material, p.additional_donor_received, p.unit_id AS uid2 FROM v_project_financials f JOIN projects p ON p.id = f.project_id WHERE ' . implode(' AND ', $w) . ' ORDER BY f.build_year, f.name', $pp);
    $pb = paid_by_type();
    $sub = array_sum(array_map(fn($f) => (int)$f['no_of_requisitions'], $LIST)) . ' requisitions in ' . count($LIST) . ' projects' . (get('fy') ? ' · Build Year ' . h(get('fy')) : '') . (get('st') ? ' · ' . h(get('st')) : '') . ' · one project per page';
    echo str_replace('%TOOLS%', $tools, a4_open('All Projects — Individual Reports', $sub));
    $rowsI = []; foreach ($LIST as $f) { $x = project_parts($f, $pb[(int)$f['project_id']] ?? []); $rowsI[] = [$f, $x]; }
    echo '<h2>Index</h2><table class="t small"><thead><tr><th>#</th><th>Unit ID</th><th>Project</th><th>FY</th><th>Status</th><th class="n">Awarded</th><th class="n">Paid</th><th class="n">% paid</th></tr></thead><tbody>';
    $ta = 0; $tp = 0; $i = 0;
    foreach ($rowsI as [$f, $x]) { $i++; $ta += $x['award_total']; $tp += $x['paid_total'];
        echo '<tr class="' . ($x['flag'] ? 'flag' : '') . '"><td>' . $i . '</td><td>' . h($f['uid2']) . '</td><td>' . h($f['name']) . ($x['flag'] ? ' ⚠' : '') . '</td><td>' . h($f['build_year']) . '</td><td>' . h($f['project_status']) . '</td><td class="n">' . number_format($x['award_total']) . '</td><td class="n">' . number_format($x['paid_total']) . '</td><td class="n">' . ($x['award_total'] ? number_format($x['paid_total'] / $x['award_total'] * 100, 1) . '%' : '—') . '</td></tr>'; }
    echo '<tr class="tot"><td colspan="5">Total (' . count($rowsI) . ' projects, ' . array_sum(array_map(fn($r) => (int)$r[0]['no_of_requisitions'], $rowsI)) . ' requisitions)</td><td class="n">' . number_format($ta) . '</td><td class="n">' . number_format($tp) . '</td><td class="n">' . ($ta ? number_format($tp / $ta * 100, 1) . '%' : '—') . '</td></tr></tbody></table>';
    foreach ($LIST as $f) render_project($f, $pb, true);
    echo a4_close('Services = building award + tax; paid = Running / Escalation / Final bills (workdone − retention + tax) + Paid Till June / Aug 2026. Material supply = Material Supply Awarded; paid = Material bills. OFM steel = Expected Cost of OFM Steel; paid = OFM bills. The old Paid Till June / Aug lump sums are not split, so they are shown under services. Projects are counted by No. of Requisition. Flag (bill payments only): services paid % above 30% and higher than material / OFM paid %.');
    return;
}
if (!$F) {
    echo str_replace('%TOOLS%', $tools, a4_open('Project Individual Report', 'Choose a project in the green bar above'));
    echo '<div class="okbox">Choose a project from the list in the green bar to see its report.</div>' . a4_close();
    return;
}
$sub = ''; 
echo str_replace('%TOOLS%', $tools, a4_open($F['name'], 'Unit ID ' . h($F['uid2'] ?: '—') . (trim((string)($F['bpr_no'] ?? '')) !== '' ? ' · BPR No. ' . h($F['bpr_no']) : '') . ' · Build Year ' . h($F['build_year'] ?: '—') . ' · ' . h($F['programme'] ?: '') . ' · ' . h($F['region'] ?: '') . (($loaT = np_loa_text(row('SELECT loa_no_services, loa_no_material FROM projects WHERE id = ?', [(int)$F['project_id']]))) !== '' ? ' · LOA No. <b>' . h($loaT) . '</b>' : '') . ' · Status <b>' . h($F['project_status']) . '</b>'));
render_project($F, paid_by_type(), false);
echo a4_close('Services = building award + tax; paid = Running / Escalation / Final bills (workdone − retention + tax) + Paid Till June / Aug 2026. Material supply = Material Supply Awarded; paid = Material bills. OFM steel = Expected Cost of OFM Steel; paid = OFM bills. The old Paid Till June / Aug lump sums are not split, so they are shown under services. Projects are counted by No. of Requisition. Flag (bill payments only): services paid % above 30% and higher than material / OFM paid %.');

function render_project(array $F, array $pb, bool $headerBlock): void
{
$X = project_parts($F, $pb[(int)$F['project_id']] ?? []); $id = (int)$F['project_id'];
$adv = rows('SELECT * FROM advances WHERE project_id = ?', [$id]);
$advIssued = array_sum(array_map(fn($a) => $a['issue_date'] ? (float)$a['amount'] : 0, $adv));
$advOut = array_sum(array_map(fn($a) => $a['issue_date'] ? (float)$a['pending_amount'] : 0, $adv));
$req = $F['submitted_budget'] !== null ? (float)$F['submitted_budget'] : (float)$F['budget_total'];
$M = fn($v) => number_format((float)$v);
$P = fn($v) => $v === null ? '—' : number_format((float)$v * 100, 1) . '%';
$sub = 'Unit ID ' . h($F['uid2'] ?: '—') . (trim((string)($F['bpr_no'] ?? '')) !== '' ? ' · BPR No. ' . h($F['bpr_no']) : '') . ' · Build Year ' . h($F['build_year'] ?: '—') . ' · ' . h($F['programme'] ?: '') . ' · ' . h($F['region'] ?: '') . (($loaT = np_loa_text(row('SELECT loa_no_services, loa_no_material FROM projects WHERE id = ?', [(int)$F['project_id']]))) !== '' ? ' · LOA No. <b>' . h($loaT) . '</b>' : '') . ' · Status <b>' . h($F['project_status']) . '</b>';
    if ($headerBlock) echo '<div class="newpage"></div><div class="phead"><b>' . h($F['name']) . '</b><span>' . $sub . '</span></div>';
?>
<?php render_cost_stages($F); ?>
<div class="kpis">
 <div class="kpi"><div class="l">Total awarded</div><div class="v">Rs <?= $M($X['award_total']) ?></div><div class="s">services + material/OFM + consultancy</div></div>
 <div class="kpi"><div class="l">Paid to date</div><div class="v">Rs <?= $M($X['paid_total']) ?></div><div class="s"><?= $P($X['award_total'] ? $X['paid_total'] / $X['award_total'] : null) ?> of awarded</div></div>
 <div class="kpi"><div class="l">Outstanding advance + retention</div><div class="v">Rs <?= $M($advOut + (float)$F['retention_pending']) ?></div><div class="s">advance <?= $M($advOut) ?> · retention <?= $M($F['retention_pending']) ?></div></div>
 <div class="kpi"><div class="l">Balance to pay</div><div class="v">Rs <?= $M(max(0, $X['award_total'] - $X['paid_total'])) ?></div><div class="s">awarded − paid</div></div>
</div>
<?php if ($X['flag']): ?><div class="flagbox"><b>⚠ Attention:</b> services are <b><?= $P($X['parts']['services']['pct_bills']) ?></b> paid through bills while material / OFM is only <b><?= $P($X['mat']['pct']) ?></b> paid (services above 30% and ahead of material).</div>
<?php else: ?><div class="okbox">Services vs material payment is in order (no flag).</div><?php endif; ?>
<h2>1. Awarded and paid — by part</h2>
<table class="t"><thead><tr><th>Part</th><th class="n">Awarded</th><th class="n">Paid to date</th><th class="n">Balance</th><th class="n">% paid</th></tr></thead><tbody>
<?php foreach ($X['parts'] as $k => $p): ?><tr class="<?= $X['flag'] && $k === 'services' ? 'flag' : '' ?>"><td><?= h($p['label']) ?></td><td class="n"><?= $M($p['award']) ?></td><td class="n"><?= $M($p['paid']) ?></td><td class="n"><?= $M($p['award'] - $p['paid']) ?></td><td class="n"><?= $P($p['pct']) ?><?= a4_pbar($p['pct'] ?? 0) ?></td></tr><?php endforeach; ?>
<tr><td>Retention released (RM bills)</td><td class="n">—</td><td class="n"><?= $M($X['retention_released']) ?></td><td class="n">—</td><td class="n"></td></tr>
<tr class="tot"><td>Total</td><td class="n"><?= $M($X['award_total']) ?></td><td class="n"><?= $M($X['paid_total']) ?></td><td class="n"><?= $M($X['award_total'] - $X['paid_total']) ?></td><td class="n"><?= $P($X['award_total'] ? $X['paid_total'] / $X['award_total'] : null) ?></td></tr>
</tbody></table>
<?php if ((float)$F['solar_awarded'] || $X['solar_paid']): ?><div class="muted" style="font-size:8pt">Solar (shown separately): awarded <?= $M($F['solar_awarded']) ?> · paid <?= $M($X['solar_paid']) ?></div><?php endif; ?>
<h2>2. Advances</h2>
<table class="t"><thead><tr><th>Advance</th><th>Paid date</th><th class="n">Issued</th><th class="n">Recovered</th><th class="n">Outstanding today</th></tr></thead><tbody>
<?php foreach ($adv as $a): ?><tr><td><?= h(ucfirst($a['advance_type'])) ?> advance</td><td><?= dmy($a['issue_date']) ?></td><td class="n"><?= $M($a['amount']) ?></td><td class="n"><?= $M($a['recovered_amount']) ?></td><td class="n"><?= $M($a['pending_amount']) ?></td></tr><?php endforeach; ?>
<?php if (!$adv): ?><tr><td colspan="5" class="muted">No advance issued.</td></tr><?php endif; ?>
</tbody></table>
<h2>3. Retention</h2>
<table class="t"><tbody><tr><td>Opening retention held (previous)</td><td class="n"><?= $M($F['opening_retention_held']) ?></td></tr><tr><td>Retention held (opening + <?= h(setting('retention_percent')) ?>% of building workdone)</td><td class="n"><?= $M($F['retention_hold']) ?></td></tr>
<tr><td>Released</td><td class="n"><?= $M($F['retention_released']) ?></td></tr><tr class="tot"><td>Retention outstanding</td><td class="n"><?= $M($F['retention_pending']) ?></td></tr></tbody></table>
<h2>4. Donor and requisition</h2>
<table class="t"><tbody>
<tr><td>Donor commitment / pitched amount</td><td class="n"><?= $M($F['donor_total']) ?></td></tr>
<tr><td>Additional donor amount received for this project</td><td class="n"><?= $M($F['additional_donor_received']) ?></td></tr>
<tr><td>Requisition amount (total construction budget submitted)</td><td class="n"><?= $M($req) ?></td></tr>
</tbody></table>
<h2>5. Overall closing summary</h2>
<table class="t"><tbody>
<tr><td>Requisition (budget submitted)</td><td class="n"><?= $M($req) ?></td></tr>
<tr><td>Total awarded</td><td class="n"><?= $M($X['award_total']) ?></td></tr>
<tr><td>Paid to date</td><td class="n"><?= $M($X['paid_total']) ?></td></tr>
<tr><td>Outstanding advance (to recover)</td><td class="n"><?= $M($advOut) ?></td></tr>
<tr><td>Retention outstanding (to release)</td><td class="n"><?= $M($F['retention_pending']) ?></td></tr>
<tr><td>Balance to pay (awarded − paid)</td><td class="n"><?= $M($X['award_total'] - $X['paid_total']) ?></td></tr>
<tr><td>Actual cost to date (workdone + tax + material + consultancy)</td><td class="n"><?= $M($F['actual_total']) ?></td></tr>
<tr class="tot"><td>Saving vs requisition (requisition − awarded)</td><td class="n"><?= $M($req - $X['award_total']) ?></td></tr>
</tbody></table>
<?php
}

/** Cost journey of a project: Donor pitched -> Budget submitted -> Engineering estimate -> Awarded -> Actual, with covered area and Rs per Sft. */
function render_cost_stages(array $F): void
{
    $A = fn($v) => $v !== null && (float)$v > 0 ? (float)$v : null;
    $req = $A($F['requisition_area']); $awa = $A($F['award_area']); $act = $A($F['actual_area_eff']);
    $closed = (int)$F['is_closed'] === 1;
    $actAmt = (float)$F['actual_total'];
    $S = [
        ['Donor pitched', '', $A($F['donor_total']), $req, $A($F['donor_per_sft'])],
        ['Budget submitted', '', $A($F['submitted_budget'] ?? $F['budget_total']) ?? $A($F['budget_total']), $req, null],
        ['Engineering estimate', '', $A($F['engineering_estimate_total']), $awa ?? $req, null],
        ['Awarded', $F['award_date'] ? dmy($F['award_date']) : '', $A($F['award_total']), $awa, null],
        [$closed ? 'Actual (closed)' : 'Actual to date', $closed ? '' : 'in progress', $actAmt > 0 ? $actAmt : null, $act, null],
    ];
    foreach ($S as $i => $r) if ($r[4] === null && $r[2] !== null && $r[3]) $S[$i][4] = $r[2] / $r[3];   // Rs per Sft = amount / covered area of that stage
    $maxPs = max(array_map(fn($r) => (float)($r[4] ?? 0), $S)) ?: 1;
    $M = fn($v) => $v === null ? '—' : number_format((float)$v);
    $base = $S[0][2] ?? $S[1][2];
    echo '<h2>Project cost — stage by stage</h2><table class="t cs"><thead><tr><th style="width:3%">#</th><th style="width:22%">Stage</th><th class="n" style="width:11%">Covered area (Sft)</th><th class="n" style="width:13%">Amount (Rs)</th><th class="n" style="width:8%">Rs / Sft</th><th style="width:14%"></th><th class="n" style="width:19%">Change vs previous stage</th><th class="n" style="width:10%">vs Donor</th></tr></thead><tbody>';
    $prev = null;
    foreach ($S as $i => [$st, $note, $amt, $area, $ps]) {
        $wip = $i === 4 && !$closed;   // not closed: actual to date is progress, not a final cost
        $chg = (!$wip && $amt !== null && $prev !== null) ? $amt - $prev : null;
        $vsD = (!$wip && $amt !== null && $base) ? ($amt - $base) / $base : null;
        if ($wip) { $aw_ = $S[3][2]; echo '<tr class="tot"><td>5</td><td style="white-space:nowrap"><b>' . h($st) . '</b> <span class="muted" style="font-size:7pt">· in progress</span></td><td class="n">' . $M($area) . '</td><td class="n">' . $M($amt) . '</td><td class="n">—</td><td>' . ($aw_ && $amt ? a4_pbar($amt / $aw_) : '') . '</td><td class="n" colspan="2">' . ($aw_ && $amt ? number_format($amt / $aw_ * 100, 1) . '% of awarded done' : 'no work done recorded yet') . '</td></tr>'; continue; }
        $cc = fn($v) => $v === null ? '' : ($v > 0 ? 'color:#B3261E' : ($v < 0 ? 'color:#088C45' : ''));
        echo '<tr' . ($i === 4 ? ' class="tot"' : '') . '><td>' . ($i + 1) . '</td><td style="white-space:nowrap"><b>' . h($st) . '</b> ' . ($note !== '' ? ' <span class="muted" style="font-size:7pt">· ' . h($note) . '</span>' : '') . '</td>'
            . '<td class="n">' . $M($area) . '</td><td class="n">' . $M($amt) . '</td><td class="n"><b>' . $M($ps) . '</b></td>'
            . '<td>' . ($ps ? '<div class="pb" style="height:7px"><span style="width:' . round($ps / $maxPs * 100, 1) . '%;background:#1D6D52"></span></div>' : '') . '</td>'
            . '<td class="n" style="' . $cc($chg) . '">' . ($chg === null ? '—' : ($chg > 0 ? '+' : '') . number_format($chg) . ($prev ? ' (' . ($chg > 0 ? '+' : '') . number_format($chg / $prev * 100, 1) . '%)' : '')) . '</td>'
            . '<td class="n" style="' . $cc($vsD) . '">' . ($vsD === null || $i === 0 ? '—' : ($vsD > 0 ? '+' : '') . number_format($vsD * 100, 1) . '%') . '</td></tr>';
        if ($amt !== null) $prev = $amt;
    }
    $first = null; $last = null; foreach ($S as $k_ => $r) if ($r[2] !== null && ($closed || $k_ < 4)) { $first ??= $r; $last = $r; }
    if ($first && $last && $first !== $last) {
        $d = $last[2] - $first[2]; $pf = $first[4]; $pl = $last[4];
        echo '<tr><td></td><td colspan="7" style="background:#F6F8F7"><b>' . h($first[0]) . ' → ' . h($last[0]) . ':</b> amount ' . number_format($first[2]) . ' → ' . number_format($last[2]) . ' (' . ($d > 0 ? '+' : '') . number_format($d) . ', ' . ($d > 0 ? '+' : '') . number_format($d / $first[2] * 100, 1) . '%)'
            . ($pf && $pl ? ' · Rs / Sft ' . number_format($pf) . ' → ' . number_format($pl) . ' (' . ($pl > $pf ? '+' : '') . number_format(($pl - $pf) / $pf * 100, 1) . '%)' : '') . '</td></tr>';
    }
    echo '</tbody></table><div class="muted" style="font-size:7pt;margin:-2px 0 8px">Covered area: requisition area for donor and budget; awarded area for estimate and award; actual area (or awarded) for actual. Change in red = cost went up, green = came down. Actual = work done + tax + material / OFM + consultancy; for a project not yet closed it shows the progress against the award.</div>';
}
