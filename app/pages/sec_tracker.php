<?php
/** Bill / claim tracker for Solar, School Building R&M and Departmental Opex — in-hand bills by stage, aging, month-wise received vs paid. */
$sec = $TRACK_SEC ?? 'solar';
$TT = ['solar' => ['Solar Bill Tracker', 'solar_tracker', 'bills'], 'maintenance' => ['School Building R&M Bill Tracker', 'maint_tracker', 'bills'], 'opex' => ['Departmental Opex Claims Tracker', 'opex_tracker', 'claims']];
[$title, $page, $word] = $TT[$sec];
$fy = cur_fy(); [$f0, $f1] = fy_range($fy);
$to = min(date('Y-m-d'), $f1);
$D = report_data($sec, $f0, $to, $fy); $X = report_extras($D, $fy);
$pend = $D['pending']; $paid = $D['paid']; $recv = $D['received'];
$sumv = fn($l, $k) => array_sum(array_map(fn($r) => (float)($r[$k] ?? 0), $l));
$ages = array_values(array_filter(array_column($pend, 'age'), fn($v) => $v !== null));
$stages = $sec === 'opex' ? ['Claim entered', 'At HO', 'With Accounts', 'In Finance'] : ['Invoice Received', 'In Queue at HO', 'With Accounts', 'In Process with Finance'];
$byStage = []; foreach ($stages as $s) $byStage[$s] = ['n' => 0, 'v' => 0.0];
foreach ($pend as $b) { $s = $b['stage_end']; if ($sec === 'opex') $s = ['In Process with Finance' => 'In Finance', 'In Queue at HO' => 'At HO', 'Invoice Received' => 'Claim entered'][$s] ?? $s;
    $byStage[$s]['n'] = ($byStage[$s]['n'] ?? 0) + 1; $byStage[$s]['v'] = ($byStage[$s]['v'] ?? 0) + (float)$b['value']; }
$types = []; foreach (array_merge($pend, $paid) as $b) $types[$b['type']] = 1; $types = array_keys($types); sort($types);
$mx = []; foreach ($pend as $b) { $mx[$b['type']]['p'] = ($mx[$b['type']]['p'] ?? 0) + 1; $mx[$b['type']]['pv'] = ($mx[$b['type']]['pv'] ?? 0) + (float)$b['value']; }
foreach ($paid as $b) { $mx[$b['type']]['d'] = ($mx[$b['type']]['d'] ?? 0) + 1; $mx[$b['type']]['dv'] = ($mx[$b['type']]['dv'] ?? 0) + (float)$b['paidv']; }
$mRecv = $X['months']; foreach ($mRecv as $k => $v) $mRecv[$k] = 0.0;
foreach ($D['B'] as $b) { $rd = ($b['invoice_date'] ?? null) ?: ($b['ho_receiving_date'] ?? null) ?: ($b['submission_date'] ?? null); if ($rd && $rd <= $to && isset($mRecv[substr($rd, 0, 7)])) $mRecv[substr($rd, 0, 7)] += (float)$b['value']; }
$mLabels = array_map(fn($k) => date('M', strtotime($k . '-01')), array_keys($X['months']));
ob_start(); ?>
<?= kpis([['In-hand ' . $word, (string)count($pend), '', [['Value', big($sumv($pend, 'value'))]]],
          ['Received FY to date', big($sumv($recv, 'value')), 't2', [['Count', (string)count($recv)]]],
          ['Paid FY to date', big($sumv($paid, 'paidv')), 't4', [['Count', (string)count($paid)]]],
          ['Avg age in hand', $ages ? number_format(array_sum($ages) / count($ages), 1) . ' days' : '—', 't3', [['Oldest', $ages ? max($ages) . ' days' : '—']]]]) ?>
<?php require_once __DIR__ . '/bill_breakup.inc.php'; echo bill_breakup(['solar' => 'solar', 'maintenance' => 'rm', 'opex' => 'opex'][$sec], $page, $f0, $f1); ?>
<div class="grid2" style="margin-top:14px">
<div><div class="section-title">In-hand <?= h($word) ?> by stage (value)</div><?= chart(bar_chart(array_keys($byStage), ['Rs' => array_column($byStage, 'v')]), 240) ?></div>
<div><div class="section-title">Aging of in-hand <?= h($word) ?> (working days)</div><?php $bk = []; foreach ($X['buckets'] as $k => [$n, $v]) if ($k !== 'No date' || $n) $bk[$k] = $n; ?><?= chart(bar_chart(array_keys($bk), [ucfirst($word) => array_values($bk)]), 240) ?></div>
</div>
<div class="section-title">Month-wise — received vs paid (FY <?= h($fy) ?>)</div>
<?= chart(bar_chart($mLabels, ['Received' => array_values($mRecv), 'Paid' => array_values($X['months'])]), 260) ?>
<div class="grid2" style="margin-top:14px"><div>
<div class="section-title">In-hand <?= h($word) ?> by stage</div>
<?= ledger([['Stage', fn($r) => h($r['s']), 'html'], [ucfirst($word), 'n', 'num'], ['Value', 'v', 'money']], array_map(fn($s, $r) => ['s' => $s] + $r, array_keys($byStage), $byStage)) ?>
</div><div>
<div class="section-title">By type — in hand vs paid this FY</div>
<?= ledger([['Type', 't'], ['In hand', 'p', 'num'], ['In-hand value', 'pv', 'money'], ['Paid', 'd', 'num'], ['Paid value', 'dv', 'money']], array_map(fn($t) => ['t' => $t] + ($mx[$t] ?? []) + ['p' => 0, 'pv' => 0, 'd' => 0, 'dv' => 0], $types)) ?>
</div></div>
<!--pii-->
<div class="section-title">Oldest in-hand <?= h($word) ?> (top 15)</div>
<?= ledger([[$sec === 'opex' ? 'Person' : 'Project / campus', 'name'], [$sec === 'opex' ? 'Month' : 'Bill', 'bill_ref'], [$sec === 'opex' ? 'Head' : 'Contractor / supplier', $sec === 'opex' ? 'head' : 'party'], ['Stage', 'stage_end'], ['Amount', 'value', 'money'], ['Days (WD)', 'age', 'num', '']], array_slice($pend, 0, 15), 'Nothing in hand.', false) ?>
<!--/pii-->
<?php render_page($title, ob_get_clean(), 'FY ' . $fy . ' up to ' . dmy($to) . ' · aging in working days');
