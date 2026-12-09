<?php
/** Solar Dashboard — mirrors the Excel "Solar Dashboard" sheet. No retention on solar. */
[$where, $params, $sel] = project_filters();
$P = rows("SELECT * FROM v_project_financials WHERE $where", $params);
$sum = function (string $col) use ($P) { $n = 0; $s = 0.0; foreach ($P as $r) if ((float)$r[$col] > 0) { $n += (int)$r['no_of_requisitions']; $s += (float)$r[$col]; } return [$n, $s]; };
[$nReq, $req] = $sum('solar_requisition'); [$nAw, $aw] = $sum('solar_awarded'); [$nCl, $cl] = $sum('solar_closing');
$ids = array_map(fn($r) => (int)$r['project_id'], $P) ?: [0];
$in = implode(',', $ids);
$adv = rows("SELECT a.*, p.name FROM advances a JOIN projects p ON p.id=a.project_id WHERE a.advance_type='solar' AND a.pending_amount > 0 AND a.project_id IN ($in) ORDER BY a.issue_date");
$B = rows("SELECT * FROM v_bills_enriched WHERE bill_type IN ('solar','solar_final') AND stage IS NOT NULL AND project_id IN ($in)");
foreach ($B as &$b) { [$b['ai'], $b['ah']] = bill_aging($b); $b['age'] = $b['ai'] ?? $b['ah'] ?? 0; } unset($b);
$pend = array_values(array_filter($B, fn($b) => $b['stage'] !== 'Paid')); usort($pend, fn($a, $b) => $b['age'] <=> $a['age']);
ob_start(); ?>
<div class="section-title" style="font-size:15px">A. New Projects — solar <span class="muted" style="font-weight:400;font-size:11px">schools built from 2023 onwards and their solar requisition, award, bills and advances</span></div>
<div class="kpis k3">
  <div class="kpi t3"><div class="label">Solar requisition</div><div class="big"><?= big($req) ?></div><div class="foot"><?= $nReq ?> requisitions</div></div>
  <div class="kpi t2"><div class="label">Solar awarded</div><div class="big"><?= big($aw) ?></div><div class="foot"><?= $nAw ?> requisitions</div></div>
  <div class="kpi t4"><div class="label">Solar closed (from solar bills)</div><div class="big"><?= big($cl) ?></div><div class="foot"><?= $nCl ?> requisitions</div></div>
</div>
<div class="section-title">Variances</div>
<div class="varstrip" style="grid-template-columns:repeat(3,1fr)">
<?php foreach ([['Requisition → Award', $req, $aw], ['Award → Closed', $aw, $cl], ['Requisition → Closed', $req, $cl]] as [$l, $a, $b]): ?><div class="varcard"><div class="vt"><?= h($l) ?></div><?= variance_chip($a, $b) ?></div><?php endforeach; ?>
</div>
<div class="grid2" style="margin-top:6px">
<!--pii-->
<div><div class="section-title">Solar advances — open only</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Project</th><th>Issue date</th><th class="num">Amount</th><th class="num">Recovered</th><th class="num">Pending</th><th class="num">Days (WD)</th></tr></thead><tbody>
<?php foreach ($adv as $a): ?><tr><td><a href="<?= h(url('project', ['id' => $a['project_id'], 'tab' => 'advances'])) ?>"><?= h($a['name']) ?></a></td><td><?= dmy($a['issue_date']) ?></td><td class="num"><?= rs($a['amount']) ?></td><td class="num"><?= rs($a['recovered_amount']) ?></td><td class="num"><b><?= rs($a['pending_amount']) ?></b></td><td class="num"><?= $a['issue_date'] ? workdays($a['issue_date']) : '—' ?></td></tr><?php endforeach; ?>
<?php if (!$adv): ?><tr><td colspan="6" class="muted">No open solar advances.</td></tr><?php endif; ?></tbody></table></div></div>
<!--/pii-->
<div><div class="section-title">Solar bills by stage</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Stage</th><th class="num">Solar bills</th><th class="num">Solar final</th><th class="num">Value</th><th class="num">Avg aging</th></tr></thead><tbody>
<?php foreach (STAGES as $s): $x = array_filter($B, fn($b) => $b['stage'] === $s); $ages = array_column($x, 'age'); ?>
  <tr><td><?= h($s) ?></td><td class="num"><?= count(array_filter($x, fn($b) => $b['bill_type'] === 'solar')) ?></td><td class="num"><?= count(array_filter($x, fn($b) => $b['bill_type'] === 'solar_final')) ?></td><td class="num"><?= big(array_sum(array_column($x, 'total_amount'))) ?></td><td class="num"><?= $ages ? number_format(array_sum($ages) / count($ages), 1) : '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
</div>
<!--pii-->
<div class="section-title">Top 10 oldest pending solar bills</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Project</th><th>Supplier</th><th>Bill</th><th>Stage</th><th class="num">Value</th><th class="num">Aging (WD)</th></tr></thead><tbody>
<?php foreach (array_slice($pend, 0, 10) as $b): ?><tr><td><?= h($b['project_name']) ?></td><td><?= h($b['supplier_name']) ?></td><td class="mono"><a href="<?= h(url('bill', ['id' => $b['id']])) ?>"><?= h($b['bill_ref']) ?></a></td><td><?= stage_stamp($b['stage']) ?></td><td class="num"><?= rs($b['total_amount']) ?></td><td class="num"><?= $b['age'] ?></td></tr><?php endforeach; ?>
<?php if (!$pend): ?><tr><td colspan="6" class="muted">No pending solar bills.</td></tr><?php endif; ?></tbody></table></div>
<!--/pii-->
<?php $XPAGE = 'solar'; require __DIR__ . '/_solar_existing_part.php'; ?>
<?php $so = row("SELECT COUNT(*) n, IFNULL(SUM(solar_requisition),0) req, IFNULL(SUM(solar_awarded),0) awd, IFNULL(SUM(adv_amount),0) adv, IFNULL(SUM(adv_amount - adv_recovered),0) bal FROM solar_projects");
$sob = row("SELECT IFNULL(SUM(workdone_amount),0) wd, IFNULL(SUM(CASE WHEN payment_date IS NOT NULL THEN workdone_amount ELSE 0 END),0) paid, IFNULL(SUM(CASE WHEN payment_date IS NULL AND stage IS NOT NULL THEN net_payable ELSE 0 END),0) pend FROM solar_project_bills"); ?>
<div class="section-title" style="margin-top:22px">Solar Only projects — solar being installed at existing schools <span class="muted" style="font-weight:400;font-size:11px">their requisition, award, bills and advances · <a href="<?= h(url('solar_list')) ?>">open list</a></span></div>
<?= kpis([['Projects', (string)$so['n']], ['Requisition', big($so['req']), 't2'], ['Awarded', big($so['awd']), 't3'], ['Bills (closing)', big($sob['wd']), 't4', [['Paid', big($sob['paid'])], ['Pending payable', big($sob['pend'])]]],
          ['Advance issued', big($so['adv']), 't5', [['To recover', big($so['bal'])]]]], 'k5') ?>
<?php $nx = (int)val('SELECT COUNT(*) FROM solar_master_extra'); $nAft = (int)val("SELECT COUNT(*) FROM solar_schools WHERE sub_program IN ('Flagship','FAS') AND shift <> 'Morning'");
$nOth = (int)val("SELECT COUNT(*) FROM solar_schools WHERE sub_program NOT IN ('Flagship','FAS') OR sub_program IS NULL"); $nNew = (int)val("SELECT COUNT(*) FROM solar_schools WHERE sub_program IN ('Flagship','FAS') AND shift = 'Morning' AND est_year >= ?", [$cut]); ?>
<p class="muted" style="font-size:11.5px;margin-top:10px">Not counted in part B: <?= number_format($nNew) ?> schools established from <?= $cut ?> onwards (part A) · <?= number_format($nAft) ?> afternoon schools (same building as the morning school) · <?= number_format($nOth) ?> schools of other programmes · <?= number_format($nx) ?> schools of the Solar Master Sheet that are not in the OMS list<?= $canX ? ' (<a href="' . h(url('solar_school', ['list' => 'extra'])) . '">see list</a>)' : '' ?>.</p>
<?php render_page('Solar Dashboard', ob_get_clean(), 'One page: A. New Projects solar · B. Existing Schools / E-Compounds', filter_bar($sel));
