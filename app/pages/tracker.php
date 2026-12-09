<?php
/** Bill Tracker — mirrors the Excel "Bill Tracker" sheet. */
$fy = 'all';   // no year filter on the tracker: all bills in hand
$w = '1=1'; $params = [];
if ($fy !== 'all' && $fy !== '') { $w = 'build_year_id = ?'; $params[] = (int)$fy; }
$B = rows("SELECT * FROM v_bills_enriched WHERE $w AND stage IS NOT NULL", $params);
$groups = ['Running', 'Escalation', 'Final', 'Material', 'OFM', 'Consultancy', 'Retention', 'Solar'];
$gOf = fn($b) => bill_types()[$b['bill_type']]['group'];
$pend = []; $paid = [];
foreach ($B as &$b) { [$b['ai'], $b['ah']] = bill_aging($b); $b['age'] = $b['ai'] ?? $b['ah'] ?? 0; if ($b['stage'] === 'Paid') $paid[] = $b; else $pend[] = $b; } unset($b);
$avg = fn($arr, $k) => ($x = array_filter(array_column($arr, $k), fn($v) => $v !== null)) ? array_sum($x) / count($x) : null;
$mx = fn($arr, $k) => ($x = array_filter(array_column($arr, $k), fn($v) => $v !== null)) ? max($x) : null;
$matrix = [];
foreach ($B as $b) { $matrix[$b['stage']][$gOf($b)]['n'] = ($matrix[$b['stage']][$gOf($b)]['n'] ?? 0) + 1; $matrix[$b['stage']][$gOf($b)]['v'] = ($matrix[$b['stage']][$gOf($b)]['v'] ?? 0) + (float)$b['total_amount']; }
usort($pend, fn($a, $b) => $b['age'] <=> $a['age']);
$dups = rows('SELECT d.invoice_ref, d.occurrences, GROUP_CONCAT(CONCAT(p.name, " ", b.bill_ref) SEPARATOR "; ") AS used_on FROM v_duplicate_invoice_refs d JOIN bills b ON b.invoice_ref = d.invoice_ref JOIN projects p ON p.id = b.project_id GROUP BY d.invoice_ref, d.occurrences');
$mob = rows("SELECT a.*, p.name, p.contractor_name FROM advances a JOIN projects p ON p.id = a.project_id WHERE a.advance_type='mobilization' AND a.pending_amount > 0" . ($params ? ' AND p.build_year_id = ?' : '') . ' ORDER BY a.issue_date', $params);
$ret = rows("SELECT * FROM v_project_financials WHERE is_closed = 1 AND retention_pending > 0.5" . ($params ? ' AND build_year_id = ?' : '') . ' ORDER BY retention_pending DESC', $params);

ob_start(); ?>
<div class="kpis k6">
  <div class="kpi"><div class="label">In-hand bills</div><div class="big"><?= count($pend) ?></div></div>
  <div class="kpi t2"><div class="label">In-hand value</div><div class="big"><?= big(array_sum(array_column($pend, 'total_amount'))) ?></div></div>
  <div class="kpi t4"><div class="label">Bills paid</div><div class="big"><?= count($paid) ?></div></div>
  <div class="kpi t4"><div class="label">Paid value</div><div class="big"><?= big(array_sum(array_column($paid, 'paid_value'))) ?></div></div>
  <div class="kpi t3"><div class="label">Avg aging invoice → today</div><div class="big"><?= ($a = $avg($pend, 'ai')) === null ? '—' : number_format($a, 1) ?></div><div class="foot">working days</div></div>
  <div class="kpi t3"><div class="label">Avg aging HO → today</div><div class="big"><?= ($a = $avg($pend, 'ah')) === null ? '—' : number_format($a, 1) ?></div><div class="foot">working days</div></div>
</div>
<?php $stV = []; foreach (STAGES as $s) if ($s !== 'Paid') $stV[$s] = array_sum(array_map(fn($b) => $b['stage'] === $s ? (float)$b['total_amount'] : 0, $pend));
$bk = ['0–15 days' => 0, '16–30 days' => 0, '31–60 days' => 0, 'Over 60 days' => 0];
foreach ($pend as $b) { $a = (int)$b['age']; $bk[$a <= 15 ? '0–15 days' : ($a <= 30 ? '16–30 days' : ($a <= 60 ? '31–60 days' : 'Over 60 days'))]++; } ?>
<?php require_once __DIR__ . '/bill_breakup.inc.php'; [$bf0, $bf1] = fy_range(cur_fy()); echo bill_breakup('np', 'tracker', $bf0, $bf1); ?>
<div class="grid2" style="margin-top:14px"><div><div class="section-title">In-hand bills by stage (value)</div><?= chart(bar_chart(array_keys($stV), ['Rs' => array_values($stV)]), 240) ?></div>
<div><div class="section-title">Aging of in-hand bills (working days)</div><?= chart(bar_chart(array_keys($bk), ['Bills' => array_values($bk)]), 240) ?></div></div>
<div class="section-title">Bills by stage × type</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Stage</th><?php foreach ($groups as $g) echo '<th class="num">' . h($g) . '</th>'; ?><th class="num">Total</th><th class="num">Value</th></tr></thead><tbody>
<?php $colT = []; foreach (STAGES as $s): $rowN = 0; $rowV = 0; ?>
  <tr><td><a href="<?= h(url('bills', ['stage' => $s, 'fy' => $fy])) ?>"><?= h($s) ?></a></td>
  <?php foreach ($groups as $g) { $n = $matrix[$s][$g]['n'] ?? 0; $rowN += $n; $rowV += $matrix[$s][$g]['v'] ?? 0; $colT[$g] = ($colT[$g] ?? 0) + $n; echo '<td class="num">' . ($n ?: '<span class="muted">·</span>') . '</td>'; } ?>
  <td class="num"><b><?= $rowN ?></b></td><td class="num"><?= big($rowV) ?></td></tr>
<?php endforeach; ?>
  <tr class="total"><td>Total</td><?php foreach ($groups as $g) echo '<td class="num">' . ($colT[$g] ?? 0) . '</td>'; ?><td class="num"><?= count($B) ?></td><td class="num"><?= big(array_sum(array_column($B, 'total_amount'))) ?></td></tr>
</tbody></table></div>

<div class="grid2" style="margin-top:4px">
<div><div class="section-title">Aging by stage (working days)</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Stage</th><th class="num">Bills</th><th class="num">Avg invoice→</th><th class="num">Max invoice→</th><th class="num">Avg HO→</th><th class="num">Max HO→</th></tr></thead><tbody>
<?php foreach (STAGES as $s): $x = array_filter($B, fn($b) => $b['stage'] === $s); ?>
  <tr><td><?= h($s) ?></td><td class="num"><?= count($x) ?></td><td class="num"><?= ($v = $avg($x, 'ai')) === null ? '—' : number_format($v, 1) ?></td><td class="num"><?= $mx($x, 'ai') ?? '—' ?></td>
  <td class="num"><?= ($v = $avg($x, 'ah')) === null ? '—' : number_format($v, 1) ?></td><td class="num"><?= $mx($x, 'ah') ?? '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<div><div class="section-title">Aging by bill type — total duration</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Type</th><th class="num">Bills</th><th class="num">Avg invoice→</th><th class="num">Max invoice→</th><th class="num">Avg HO→</th><th class="num">Max HO→</th></tr></thead><tbody>
<?php foreach ($groups as $g): $x = array_filter($B, fn($b) => $gOf($b) === $g); ?>
  <tr><td><?= h($g) ?></td><td class="num"><?= count($x) ?></td><td class="num"><?= ($v = $avg($x, 'ai')) === null ? '—' : number_format($v, 1) ?></td><td class="num"><?= $mx($x, 'ai') ?? '—' ?></td>
  <td class="num"><?= ($v = $avg($x, 'ah')) === null ? '—' : number_format($v, 1) ?></td><td class="num"><?= $mx($x, 'ah') ?? '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
</div>

<!--pii-->
<div class="section-title">Top 10 oldest pending bills</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>#</th><th>Project</th><th>Contractor / Supplier</th><th>Bill</th><th>Stage</th><th class="num">Value</th><th class="num">Aging (invoice)</th><th class="num">Aging (HO)</th></tr></thead><tbody>
<?php foreach (array_slice($pend, 0, 10) as $i => $b): ?>
  <tr><td class="mono"><?= $i + 1 ?></td><td><a href="<?= h(url('project', ['id' => $b['project_id'], 'tab' => 'bills'])) ?>"><?= h($b['project_name']) ?></a></td><td><?= h(party_for((string)$b['bill_type'], proj_parties('np', (int)$b['project_id']), $b['supplier_name'])[1] ?: $b['contractor_name']) ?></td>
  <td class="mono"><a href="<?= h(url('bill', ['id' => $b['id']])) ?>"><?= h($b['bill_ref']) ?></a></td><td><?= stage_stamp($b['stage']) ?></td><td class="num"><?= rs($b['total_amount']) ?></td><td class="num"><?= $b['ai'] ?? '—' ?></td><td class="num"><?= $b['ah'] ?? '—' ?></td></tr>
<?php endforeach; if (!$pend): ?><tr><td colspan="8" class="muted">No pending bills.</td></tr><?php endif; ?>
</tbody></table></div>

<div class="grid2" style="margin-top:4px">
<div><div class="section-title">Mobilization advance — open only</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Project</th><th>Issue date</th><th class="num">Amount</th><th class="num">Recovered</th><th class="num">Pending</th><th class="num">Days (WD)</th></tr></thead><tbody>
<?php foreach ($mob as $a): ?><tr><td><a href="<?= h(url('project', ['id' => $a['project_id'], 'tab' => 'advances'])) ?>"><?= h($a['name']) ?></a></td><td><?= dmy($a['issue_date']) ?></td><td class="num"><?= rs($a['amount']) ?></td><td class="num"><?= rs($a['recovered_amount']) ?></td><td class="num"><b><?= rs($a['pending_amount']) ?></b></td><td class="num"><?= $a['issue_date'] ? workdays($a['issue_date']) : '—' ?></td></tr><?php endforeach; ?>
<?php if (!$mob): ?><tr><td colspan="6" class="muted">No open advances.</td></tr><?php else: ?><tr class="total"><td>Total</td><td></td><td class="num"><?= rs(array_sum(array_column($mob, 'amount'))) ?></td><td class="num"><?= rs(array_sum(array_column($mob, 'recovered_amount'))) ?></td><td class="num"><?= rs(array_sum(array_column($mob, 'pending_amount'))) ?></td><td></td></tr><?php endif; ?>
</tbody></table></div></div>
<div>
<div class="section-title">Retention pending — closed projects</div>
<div class="alertpanel"><div class="ahead"><span class="t">Retention not fully released</span><span class="n"><?= count($ret) ?></span></div>
<div class="scrollx"><table class="ledger" style="font-size:11.5px"><thead><tr><th>Project</th><th class="num">Hold</th><th class="num">Released</th><th class="num">Pending</th></tr></thead><tbody>
<?php foreach (array_slice($ret, 0, 15) as $r): ?><tr><td><a href="<?= h(url('project', ['id' => $r['project_id'], 'tab' => 'retention'])) ?>"><?= h($r['name']) ?></a></td><td class="num"><?= rs($r['retention_hold']) ?></td><td class="num"><?= rs($r['retention_released']) ?></td><td class="num"><b><?= rs($r['retention_pending']) ?></b></td></tr><?php endforeach; ?>
<?php if (!$ret): ?><tr><td colspan="4" class="muted">None.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="section-title">Duplicate invoice references</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Invoice ref</th><th class="num">Used</th><th>Where</th></tr></thead><tbody>
<?php foreach ($dups as $d): ?><tr><td class="mono err"><?= h($d['invoice_ref']) ?></td><td class="num"><?= (int)$d['occurrences'] ?></td><td style="font-size:11.5px"><?= h($d['used_on']) ?></td></tr><?php endforeach; ?>
<?php if (!$dups): ?><tr><td colspan="3"><span class="stamp stamp-moss">No duplicates</span></td></tr><?php endif; ?></tbody></table></div>
</div></div>
<!--/pii-->
<?php
render_page('Bill Tracker', ob_get_clean(), 'Status of in-hand bills · aging in working days (' . h(setting('weekend_days')) . ' excluded)');
