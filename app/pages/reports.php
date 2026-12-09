<?php
require_role('admin');
/** Reports — any section, any date range (or This month / Last month / FY). On screen, Excel download, Print / Save as PDF. */
$sec = (string)get('section', 'new_projects');
$SECTIONS = ['new_projects' => 'New Projects', 'solar' => 'Solar', 'maintenance' => 'School Building R&M', 'opex' => 'Departmental Opex'];
if (!isset($SECTIONS[$sec])) $sec = 'new_projects';
[$from, $to, $label] = date_range();
$y = (int)substr($to, 0, 4); $fy = (int)substr($to, 5, 2) >= 7 ? sprintf('%d-%02d', $y, ($y + 1) % 100) : sprintf('%d-%02d', $y - 1, $y % 100);
if (get('fy') && get('preset') === 'fy') $fy = (string)get('fy');
extract(report_data($sec, $from, $to, $fy));

$colsBill = [['Project / Campus / Person', 'name'], ['Bill', 'bill_ref'], ['Engineering Ref Code', 'erp_no'], ['Type', 'type'], [$partyLbl, 'party'], ['Received', fn($b) => $recvDate($b) ?: $b['submission_date'], 'date'],
             ['Payment', 'payment_date', 'date'], ['Bill value', 'value', 'money'], ['Counted as paid', 'paidv', 'money'], ['Net payable', 'net_payable', 'money']];
$colsPend = [['Project / Campus / Person', 'name'], ['Bill', 'bill_ref'], ['Engineering Ref Code', 'erp_no'], ['Type', 'type'], [$partyLbl, 'party'], ['Stage on ' . dmy($to), 'stage_end'], ['Amount', 'value', 'money'], ['Days (WD)', 'age', 'num', '']];
$colsBud = [['Budget head', 'h'], ['Approved', 'b', 'money'], ['Consumed up to ' . dmy($to), 'c', 'money'], ['Balance', 'bal', 'money'], ['% Used', 'u', 'pct']];
$colsAdv = [['Project / Person', 'n'], ['Paid date', 'd', 'date'], ['Advance', 'amt', 'money'], ['Given in period', 'g', 'money'], [$sec === 'opex' ? 'Deducted in claims (to date)' : 'Recovered in period', 'r', 'money'], ['Outstanding at end', 'o', 'money']];
$colsGrp = fn($l) => [[$l, 'g'], ['Bills', 'n', 'num'], ['Paid', 'v', 'money']];

if (get('xlsx')) {
    $mk = fn($cols, $data, $title) => ['title' => $title, 'head' => array_column($cols, 0), 'types' => array_map(fn($c) => $c[2] ?? 'text', $cols),
        'rows' => array_map(fn($r) => array_map(fn($c) => ($c[1] instanceof Closure) ? $c[1]($r) : ($r[$c[1]] ?? null), $cols), $data)];
    $t = $SECTIONS[$sec] . ' — ' . $label;
    $sheets = ['Budget vs consumed' => $mk($colsBud, $bud, $t . ' — budget FY ' . $fy), 'Bills received' => $mk($colsBill, $received, $t), 'Bills paid' => $mk($colsBill, $paid, $t),
               'Pending at end date' => $mk($colsPend, $pending, $t), 'Paid by type' => $mk($colsGrp('Type'), $byType, $t), 'Paid by ' . strtolower($headLbl) => $mk($colsGrp($headLbl), $byHead, $t),
               'Paid by ' . strtolower($regLbl) => $mk($colsGrp($regLbl), $byRegion, $t), 'Paid by party' => $mk($colsGrp($partyLbl), $byParty, $t)];
    if ($byPerson) $sheets['Paid by person'] = $mk($colsGrp('Person'), $byPerson, $t);
    if ($adv) $sheets['Advances'] = $mk($colsAdv, $adv, $t);
    xlsx_send('Report_' . str_replace(' ', '_', $SECTIONS[$sec]) . '_' . $from . '_to_' . $to . '.xlsx', $sheets);
}
$sum = fn($l, $k) => array_sum(array_column($l, $k));
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="reports">
<?= sel('section', $SECTIONS, $sec, 'Section', false) ?>
<div><label>From</label><input type="date" name="from" value="<?= h($from) ?>"></div><div><label>To</label><input type="date" name="to" value="<?= h($to) ?>"></div>
<div><button class="btn sm">Show report</button></div>
<div><a class="btn sm ghost" href="<?= h(url('reports', ['section' => $sec, 'preset' => 'this_month'])) ?>">This month</a></div>
<div><a class="btn sm ghost" href="<?= h(url('reports', ['section' => $sec, 'preset' => 'last_month'])) ?>">Last month</a></div>
<div><a class="btn sm ghost" href="<?= h(url('reports', ['section' => $sec, 'preset' => 'fy', 'fy' => $fy])) ?>">Whole FY</a></div>
<?php foreach ([1, 2, 3, 4] as $q): ?><div><a class="btn sm ghost" href="<?= h(url('reports', ['section' => $sec, 'preset' => 'q' . $q, 'fy' => $fy])) ?>">Q<?= $q ?></a></div><?php endforeach; ?>
<div><a class="btn sm" href="<?= h(url('reports', ['section' => $sec, 'from' => $from, 'to' => $to, 'xlsx' => 1])) ?>">Download Excel</a></div>
<div><button type="button" class="btn sm ghost" onclick="window.print()">Quick print</button></div></form>
<div class="rep-form no-print" style="background:#EAF1EC;border-color:#BFD8CA"><div style="align-self:center"><b>Management report (A4, ready to save as PDF)</b></div>
<div><a class="btn sm" target="_blank" href="<?= h(url('report_print', ['section' => $sec, 'from' => $from, 'to' => $to])) ?>"><?= h($SECTIONS[$sec]) ?> report</a></div>
<div><a class="btn sm" target="_blank" href="<?= h(url('report_print', ['section' => 'all', 'from' => $from, 'to' => $to])) ?>">All sections report</a></div>
<div><a class="btn sm ghost" target="_blank" href="<?= h(url('report_print', ['section' => $sec, 'from' => $from, 'to' => $to, 'detail' => 1])) ?>">With detailed lists (annex)</a></div></div>
<div class="rep-head"><div><b style="font-size:16px"><?= h($SECTIONS[$sec]) ?> report</b><div class="muted"><?= h($label) ?> · budget year <?= h($fy) ?> · printed <?= date('d-M-Y H:i') ?></div></div></div>
<?= kpis([['Bills received', big($sum($received, 'value')), '', [['Count', (string)count($received)]]], ['Bills paid', big($sum($paid, 'paidv')), 't2', [['Count', (string)count($paid)]]],
          ['Pending on ' . dmy($to), big($sum($pending, 'value')), 't3', [['Count', (string)count($pending)]]],
          ['Budget used up to ' . dmy($to), pct($sum($bud, 'b') ? $sum($bud, 'c') / $sum($bud, 'b') : null), 't4', [['Consumed', big($sum($bud, 'c'))], ['Budget', big($sum($bud, 'b'))]]]]) ?>
<div class="section-title">Budget vs consumed up to <?= dmy($to) ?></div><?= ledger($colsBud, $bud, 'No budget heads for FY ' . $fy . '.') ?>
<div class="grid2" style="margin-top:14px"><div><div class="section-title">Paid in period by type</div><?= ledger($colsGrp('Type'), $byType, 'No payments in this period.') ?></div>
<div><div class="section-title">Paid in period by <?= h(strtolower($headLbl)) ?></div><?= ledger($colsGrp($headLbl), $byHead, 'No payments in this period.') ?></div></div>
<div class="grid2"><div><div class="section-title">Paid in period by <?= h(strtolower($regLbl)) ?></div><?= ledger($colsGrp($regLbl), $byRegion, 'No payments in this period.') ?></div>
<div><div class="section-title">Paid in period by <?= h(strtolower($partyLbl)) ?></div><?= ledger($colsGrp($partyLbl), $byParty, 'No payments in this period.', true, 15) ?></div></div>
<?php if ($byPerson): ?><div class="section-title">Paid in period by person</div><?= ledger($colsGrp('Person'), $byPerson) ?><?php endif; ?>
<?php if ($adv): ?><div class="section-title"><?= $sec === 'opex' ? 'Staff advances' : ($sec === 'solar' ? 'Solar advances' : 'Mobilization advances') ?></div><?= ledger($colsAdv, $adv) ?><?php endif; ?>
<div class="section-title">Bills received in period (<?= count($received) ?>)</div><?= ledger($colsBill, $received, 'None.', true, 200) ?>
<div class="section-title">Bills paid in period (<?= count($paid) ?>)</div><?= ledger($colsBill, $paid, 'None.', true, 200) ?>
<div class="section-title">Pending bills on <?= dmy($to) ?> (<?= count($pending) ?>)</div><?= ledger($colsPend, $pending, 'None.', true, 200) ?>
<p class="muted" style="font-size:11px">Received = invoice date (or HO receiving date). Paid = payment transfer date. "Counted as paid" for Running / Final bills = Workdone − retention + Tax (advances are never counted as payments). Maintenance consumed = awarded amount, or actual once the Final Bill is paid.</p>
<?php render_page('Reports', ob_get_clean(), $SECTIONS[$sec] . ' · ' . $label);
