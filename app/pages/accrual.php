<?php
/** Year-End Accrual & Next-Year Cashflow — New Projects (active list), like the Capex Accrual template. Admin only. */
require_role('admin');
$fy = (string)get('fy', cur_fy()); if (!in_array($fy, fy_list(), true)) $fy = cur_fy();
[$f0, $f1] = fy_range($fy);                                   // closing year: 1 Jul .. 30 Jun
$start = (string)get('start', $fy === '2026-27' ? '2026-10' : substr($f0, 0, 7));   // first month shown month-wise (ERP live from Oct 2026)
if (!preg_match('/^\d{4}-\d{2}$/', $start) || $start . '-01' < $f0 || $start . '-01' > $f1) $start = substr($f0, 0, 7);
$months = []; for ($d = $start . '-01'; $d <= $f1; $d = date('Y-m-d', strtotime($d . ' +1 month'))) $months[] = substr($d, 0, 7);
$y2 = (int)substr($f1, 0, 4); $next = []; for ($i = 0; $i < 12; $i++) $next[] = date('Y-m', mktime(0, 0, 0, 7 + $i, 1, $y2));
$nextFy = $y2 . '-' . substr((string)($y2 + 1), 2);
// save months typed per project
if (is_post() && post('action') === 'months') {
    foreach ((array)post('m', []) as $pid => $v) { $v = trim((string)$v); $pid = (int)$pid;
        if ($v === '') { q('DELETE FROM accrual_plan WHERE project_id = ? AND financial_year = ?', [$pid, $fy]); continue; }
        $n = max(1, min(12, (int)$v));
        q('INSERT INTO accrual_plan (project_id, financial_year, months, updated_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE months = VALUES(months), updated_by = VALUES(updated_by)', [$pid, $fy, $n, uid()]); }
    audit('settings', 0, 'update', 'accrual_months', null, $fy); flash('Months saved.'); redirect('accrual', ['fy' => $fy, 'start' => $start]);
}
// active projects: awarded & not closed, or budget submitted & not awarded
// not closed = no Final bill submitted in Finance (or paid) by the closing date, and not marked Closed
$P = rows("SELECT f.*, p.unit_id AS uid2, f.paid_till_jun_2026 pj, f.paid_jul_aug_2026 pa, p.opening_consultancy_paid oc FROM v_project_financials f JOIN projects p ON p.id = f.project_id
           WHERE f.is_closed = 0 AND (f.is_awarded = 1 OR f.project_status = 'Budget Submitted')
             AND NOT EXISTS (SELECT 1 FROM bills fb WHERE fb.project_id = f.project_id AND fb.bill_type = 'final' AND ((fb.submission_date IS NOT NULL AND fb.submission_date <= ?) OR (fb.payment_date IS NOT NULL AND fb.payment_date <= ?)))
           ORDER BY f.build_year, f.name", [$f1, $f1]);
$plan = []; foreach (rows('SELECT project_id, months FROM accrual_plan WHERE financial_year = ?', [$fy]) as $r) $plan[(int)$r['project_id']] = (int)$r['months'];
$paidM = []; $cons = []; $open = [];
foreach (rows("SELECT v.project_id, v.bill_type, v.payment_date, v.paid_value FROM v_bill_paid v WHERE v.stage = 'Paid' AND v.bill_type NOT IN ('solar','solar_final') AND v.payment_date <= ?", [$f1]) as $b) {
    $pid = (int)$b['project_id'];
    if ($b['bill_type'] === 'consultancy') { $cons[$pid] = ($cons[$pid] ?? 0) + (float)$b['paid_value']; continue; }
    $m = substr($b['payment_date'], 0, 7);
    if ($m < $start) $open[$pid] = ($open[$pid] ?? 0) + (float)$b['paid_value']; else $paidM[$pid][$m] = ($paidM[$pid][$m] ?? 0) + (float)$b['paid_value'];
}
$acc = []; foreach (rows("SELECT v.project_id, SUM(v.paid_value) s FROM v_bill_paid v JOIN bills b ON b.id = v.id WHERE v.bill_type NOT IN ('solar','solar_final') AND b.submission_date IS NOT NULL AND b.submission_date <= ? AND (b.payment_date IS NULL OR b.payment_date > ?) GROUP BY v.project_id", [$f1, $f1]) as $r) $acc[(int)$r['project_id']] = (float)$r['s'];
$R = [];
foreach ($P as $f) {
    $pid = (int)$f['project_id']; $aw = (float)$f['award_total']; $bud = $f['submitted_budget'] !== null ? (float)$f['submitted_budget'] : (float)$f['budget_total'];
    $base = $aw > 0 ? $aw : $bud;
    $c = ($cons[$pid] ?? 0) + (float)$f['oc'] + (float)$f['opening_consultancy_total']; $o = ($open[$pid] ?? 0) + (float)$f['pj'] + (float)$f['pa'] + (float)$f['opening_services_paid'] + (float)$f['opening_material_total'] + (float)$f['opening_ofm_total'];   // paid before the ERP: closed = June + Jul-Aug, not closed = till 31 Aug in parts
    $mv = []; foreach ($months as $m) $mv[$m] = $paidM[$pid][$m] ?? 0;
    $a = $acc[$pid] ?? 0; $le = $c + $o + array_sum($mv) + $a; $diff = $base - $le;
    $def = $diff > 0 && $base > 0 ? (int)min(12, max(1, ceil($diff / ($base * 0.10)))) : 0;
    $n = $plan[$pid] ?? $def; $per = $diff > 0 && $n ? $diff / $n : 0;
    $cf = []; foreach ($next as $i => $m) $cf[$m] = $i < $n ? $per : 0;
    $R[] = ['id' => $pid, 'rq' => (int)$f['no_of_requisitions'], 'n' => $f['name'], 'u' => $f['uid2'], 'fy' => $f['build_year'], 'bud' => $bud, 'aw' => $aw, 'c' => $c, 'o' => $o, 'mv' => $mv, 'a' => $a, 'le' => $le, 'diff' => $diff,
            'wd' => $base ? $le / $base : null, 'nm' => $n, 'typed' => isset($plan[$pid]), 'cf' => $cf, 'cft' => array_sum($cf)];
}
$T = fn($k) => array_sum(array_column($R, $k));
$mTot = []; foreach ($months as $m) $mTot[$m] = array_sum(array_map(fn($r) => $r['mv'][$m], $R));
$cTot = []; foreach ($next as $m) $cTot[$m] = array_sum(array_map(fn($r) => $r['cf'][$m], $R));
$ML = fn($m) => date('M-y', strtotime($m . '-01'));
if (get('xlsx')) {
    $nm = count($months); $L = fn($c) => XlsxReader::colLetter($c);
    $cG = 7; $cH = 8; $cM0 = 9; $cAcc = $cM0 + $nm; $cLE = $cAcc + 1; $cDiff = $cLE + 1; $cWD = $cDiff + 1; $cN = $cWD + 1; $cC0 = $cN + 1; $cTot = $cC0 + 12; $cChk = $cTot + 1;
    $head = array_merge(['S.No', 'Project Name', 'Unit ID', 'Build Year', 'Budgeted Amount', 'Awarded Amount', 'Consultancy Expenses', 'Paid before ' . $ML($start)], array_map($ML, $months),
        ['Accrual (submitted in Finance by ' . dmy($f1) . ', unpaid)', 'LE', 'Diff', 'Work Done %', 'Months'], array_map($ML, $next), ['Total ' . $nextFy, 'Check']);
    $types = array_merge(['num', 'text', 'text', 'text', 'money', 'money', 'money', 'money'], array_fill(0, $nm, 'money'), ['money', 'money', 'money', 'pct', 'num'], array_fill(0, 12, 'money'), ['money', 'money']);
    $rows = []; $r0 = 4;   // row 1 title, row 3 headings, data from row 4
    foreach ($R as $i => $r) { $x = $r0 + $i; $base = 'IF(F' . $x . '>0,F' . $x . ',E' . $x . ')';
        $le = '=SUM(' . $L($cG) . $x . ':' . $L($cAcc) . $x . ')'; $diff = '=' . $base . '-' . $L($cLE) . $x; $wd = '=IF(' . $base . '=0,"",' . $L($cLE) . $x . '/' . $base . ')';
        $cf = []; for ($k = 1; $k <= 12; $k++) $cf[] = '=IF(AND(' . $L($cN) . $x . '>=' . $k . ',' . $L($cDiff) . $x . '>0),' . $L($cDiff) . $x . '/' . $L($cN) . $x . ',0)';
        $rows[] = array_merge([$i + 1, $r['n'], $r['u'], $r['fy'], $r['bud'], $r['aw'], $r['c'], $r['o']], array_values($r['mv']), [$r['a'], $le, $diff, $wd, $r['nm']], $cf,
            ['=SUM(' . $L($cC0) . $x . ':' . $L($cC0 + 11) . $x . ')', '=MAX(' . $L($cDiff) . $x . ',0)-' . $L($cTot) . $x]); }
    $xe = $r0 + count($R) - 1; $tot = ['', 'Monthly Total (all projects)', '', ''];
    for ($c = 5; $c <= $cChk; $c++) $tot[] = in_array($c, [$cWD, $cN], true) ? '' : '=SUM(' . $L($c) . $r0 . ':' . $L($c) . $xe . ')';
    $rows[] = $tot;
    xlsx_send('Budget_vs_Cashflow_Accrual_FY' . $fy . '.xlsx', ['Accrual ' . $fy => ['title' => 'Budget vs Cashflow — Active Projects List · closing FY ' . $fy . ' (as of ' . dmy(min(date('Y-m-d'), $f1)) . ') · next year FY ' . $nextFy, 'head' => $head, 'types' => $types, 'rows' => $rows]]);
}
$Mm = fn($v) => number_format((float)$v / 1e6, 2) . ' M';
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="accrual"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Closing year', false) ?>
<div><label>Month-wise from</label><input type="month" name="start" value="<?= h($start) ?>"></div><div><button class="btn sm">Show</button></div>
<div><a class="btn sm" href="<?= h(url('accrual', ['fy' => $fy, 'start' => $start, 'xlsx' => 1])) ?>">Download Excel (template layout)</a></div></form>
<?= kpis([['Active requisitions', (string)array_sum(array_column($R, 'rq')), '', [['Projects', (string)count($R)], ['Awarded', big($T('aw'))]]],
          ['Latest Estimate (LE)', big($T('le')), 't2', [['Work done', pct($T('aw') ? $T('le') / $T('aw') : null)]]],
          ['Accrual at ' . dmy($f1), big($T('a')), 't3', [['Bills in Finance, unpaid', '']]],
          ['Next-year cashflow ' . $nextFy, big($T('cft')), 't4', [['Balance to pay (Diff)', big($T('diff'))]]]]) ?>
<div class="grid2" style="margin-top:14px">
<div><div class="section-title">Paid month-wise — FY <?= h($fy) ?></div><?= chart(bar_chart(array_map($ML, $months), ['Paid' => array_values($mTot)]), 230) ?></div>
<div><div class="section-title">Planned cashflow — FY <?= h($nextFy) ?></div><?= chart(bar_chart(array_map($ML, $next), ['Planned' => array_values($cTot)]), 230) ?></div>
</div>
<div class="section-title">Active projects <span class="muted" style="font-weight:400;font-size:11px">amounts in Rs million · type <b>Months</b> to spread the balance next year (blank = automatic, 10% of awarded per month)</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="months">
<div class="panel scrollx"><table class="ledger" style="font-size:11.5px"><thead><tr><th>#</th><th>Project</th><th>Unit ID</th><th>FY</th><th class="num">Awarded</th><th class="num">Consult.</th><th class="num">Paid before <?= h($ML($start)) ?></th>
<?php foreach ($months as $m): ?><th class="num"><?= h($ML($m)) ?></th><?php endforeach; ?><th class="num">Accrual</th><th class="num">LE</th><th class="num">Diff</th><th class="num">Done</th><th class="num">Months</th><th class="num">Per month next yr</th></tr></thead><tbody>
<?php foreach ($R as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><a href="<?= h(url('project_report', ['id' => $r['id']])) ?>" target="_blank"><?= h($r['n']) ?></a></td><td><?= h($r['u']) ?></td><td><?= h($r['fy']) ?></td>
<td class="num"><?= $Mm($r['aw'] ?: $r['bud']) ?><?= $r['aw'] ? '' : '<span class="muted"> (budget)</span>' ?></td><td class="num"><?= $Mm($r['c']) ?></td><td class="num"><?= $Mm($r['o']) ?></td>
<?php foreach ($months as $m): ?><td class="num"><?= $r['mv'][$m] ? $Mm($r['mv'][$m]) : '<span class="muted">–</span>' ?></td><?php endforeach; ?>
<td class="num"><?= $r['a'] ? '<b>' . $Mm($r['a']) . '</b>' : '<span class="muted">–</span>' ?></td><td class="num"><?= $Mm($r['le']) ?></td><td class="num"><b><?= $Mm($r['diff']) ?></b></td><td class="num"><?= pct($r['wd']) ?></td>
<td class="num"><input type="text" name="m[<?= $r['id'] ?>]" value="<?= $r['typed'] ? $r['nm'] : '' ?>" placeholder="<?= $r['nm'] ?>" style="width:46px;text-align:right"></td><td class="num"><?= $r['nm'] ? $Mm($r['diff'] / $r['nm']) : '–' ?></td></tr><?php endforeach; ?>
<tr class="total"><td colspan="4">Total (<?= count($R) ?> projects, <?= array_sum(array_column($R, 'rq')) ?> requisitions)</td><td class="num"><?= $Mm($T('aw')) ?></td><td class="num"><?= $Mm($T('c')) ?></td><td class="num"><?= $Mm($T('o')) ?></td>
<?php foreach ($months as $m): ?><td class="num"><?= $Mm($mTot[$m]) ?></td><?php endforeach; ?><td class="num"><?= $Mm($T('a')) ?></td><td class="num"><?= $Mm($T('le')) ?></td><td class="num"><?= $Mm($T('diff')) ?></td><td></td><td></td><td></td></tr>
</tbody></table></div>
<div class="actions" style="margin-top:10px"><button class="btn">Save months</button></div></form>
<p class="muted" style="font-size:11.5px">Active = not closed: no Final bill submitted in Finance by <?= dmy($f1) ?>. LE = consultancy + paid before <?= h($ML($start)) ?> (incl. Paid Till June / Aug 2026) + paid month-wise + accrual (bills submitted in Finance by <?= dmy($f1) ?> and not paid by then). Diff = awarded (budget if not awarded) − LE. Next-year cashflow = Diff ÷ months, from July <?= $y2 ?>. Not-awarded projects use the budget. The Excel download has the full month-wise cashflow in the template layout.</p>
<?php render_page('Year-End Accrual & Cashflow', ob_get_clean(), 'New Projects · closing FY ' . $fy . ' · next year FY ' . $nextFy);
