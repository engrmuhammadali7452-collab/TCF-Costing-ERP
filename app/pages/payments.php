<?php
/** Payments — mirrors the Excel "Payments" sheet: Part 1 / Part 2 month-wise, stale projects. */
$fy = (string)get('fy', 'all');
$pw = '1=1'; $pp = [];
if ($fy !== 'all' && $fy !== '') { $pw = 'build_year_id = ?'; $pp[] = (int)$fy; }
$P = rows("SELECT * FROM v_project_financials WHERE $pw", $pp);
$paidBills = rows("SELECT * FROM v_bills_enriched WHERE stage = 'Paid' AND $pw", $pp);
$opening = array_sum(array_column($P, 'paid_till_jun_2026')) + array_sum(array_column($P, 'paid_jul_aug_2026')) + array_sum(array_column($P, 'opening_consultancy_paid'))
         + array_sum(array_column($P, 'opening_services_paid')) + array_sum(array_column($P, 'opening_material_total')) + array_sum(array_column($P, 'opening_ofm_total')) + array_sum(array_column($P, 'opening_consultancy_total'));   // closed: June + Jul-Aug; not closed: till 31 Aug in parts
$billsPaid = array_sum(array_column($paidBills, 'paid_value'));
$cutoff = (string)setting('opening_cutoff_date', '2026-08-31');
$part1 = $opening + array_sum(array_map(fn($b) => $b['payment_date'] <= $cutoff ? (float)$b['paid_value'] : 0, $paidBills));

// Part 2 months
$groups = ['Running', 'Escalation', 'Final', 'Material', 'OFM', 'Consultancy', 'Retention', 'Solar'];
$start = new DateTimeImmutable(setting('part2_start_month', '2026-09') . '-01');
$end = new DateTimeImmutable(setting('part2_end_month', '2028-12') . '-01');
$months = [];
for ($m = $start; $m <= $end; $m = $m->modify('+1 month')) $months[$m->format('Y-m')] = array_fill_keys($groups, 0.0);
foreach ($paidBills as $b) {
    $k = substr((string)$b['payment_date'], 0, 7);
    if ($b['payment_date'] > $cutoff && isset($months[$k])) $months[$k][bill_types()[$b['bill_type']]['group']] += (float)$b['paid_value'];
}
$monthTotals = array_map('array_sum', $months);
$part2 = array_sum($monthTotals);
$highest = $monthTotals ? max($monthTotals) : 0; $highMonth = $highest > 0 ? array_search($highest, $monthTotals, true) : null;

$staleDays = (int)setting('stale_days', 60);
$stale = [];
foreach ($P as $r) {
    if ((int)$r['is_awarded'] !== 1 || (int)$r['is_closed'] === 1) continue;
    $d = (int)((strtotime('today') - strtotime($r['last_payment_effective'])) / 86400);
    if ($d > $staleDays) $stale[] = $r + ['days' => $d];
}
usort($stale, fn($a, $b) => $b['days'] <=> $a['days']);

ob_start(); ?>
<div class="kpis">
  <div class="kpi"><div class="label">Total paid (incl. opening)</div><div class="big"><?= big($opening + $billsPaid) ?></div></div>
  <div class="kpi t2"><div class="label">Opening (paid before the ERP)</div><div class="big"><?= big($opening) ?></div></div>
  <div class="kpi t4"><div class="label">Bills paid</div><div class="big"><?= count($paidBills) ?></div><div class="foot"><?= big($billsPaid) ?></div></div>
  <div class="kpi t3"><div class="label">Highest month</div><div class="big"><?= $highMonth ? big($highest) : '—' ?></div><div class="foot"><?= $highMonth ? date('M Y', strtotime($highMonth . '-01')) : 'no payments yet' ?></div></div>
</div>
<div class="section-title">Month-wise payment transfers</div>
<div class="panel pad" style="margin-bottom:12px"><b>Part 1 — total paid till <?= dmy($cutoff) ?>:</b> <span class="mono"><?= rs($part1) ?></span> <span class="muted">(opening balances + bills paid on or before this date)</span></div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Part 2 month</th><?php foreach ($groups as $g) echo '<th class="num">' . h($g) . '</th>'; ?><th class="num">Total</th><th class="num">Cumulative (incl. Part 1)</th></tr></thead><tbody>
<?php $cum = $part1; foreach ($months as $k => $row): $t = array_sum($row); $cum += $t; ?>
  <tr><td><?= date('M Y', strtotime($k . '-01')) ?></td><?php foreach ($groups as $g) echo '<td class="num">' . ($row[$g] ? rs($row[$g]) : '<span class="muted">·</span>') . '</td>'; ?><td class="num"><b><?= $t ? rs($t) : '—' ?></b></td><td class="num"><?= rs($cum) ?></td></tr>
<?php endforeach; ?>
  <tr class="total"><td>Total Part 2</td><?php foreach ($groups as $g) echo '<td class="num">' . rs(array_sum(array_column($months, $g))) . '</td>'; ?><td class="num"><?= rs($part2) ?></td><td></td></tr>
  <tr class="total"><td colspan="<?= count($groups) + 1 ?>">Grand total (Part 1 + Part 2)</td><td class="num" colspan="2"><?= rs($part1 + $part2) ?></td></tr>
</tbody></table></div>

<div class="section-title">Stale projects — no payment in <?= $staleDays ?>+ days</div>
<div class="alertpanel"><div class="ahead"><span class="t">Awarded, not closed · oldest payment first · projects with no payment use <?= dmy(setting('fallback_last_payment_date')) ?></span><span class="n"><?= count($stale) ?></span></div>
<div class="scrollx"><table class="ledger"><thead><tr><th>Project</th><th>Contractor</th><th>Last payment</th><th class="num">Days since</th></tr></thead><tbody>
<?php foreach ($stale as $r): ?><tr><td><a href="<?= h(url('project', ['id' => $r['project_id']])) ?>"><?= h($r['name']) ?></a></td><td><?= h($r['contractor_name']) ?></td><td><?= $r['last_payment_date'] ? dmy($r['last_payment_date']) : '<span class="muted">none recorded</span>' ?></td><td class="num"><?= $r['days'] ?></td></tr><?php endforeach; ?>
<?php if (!$stale): ?><tr><td colspan="4" class="muted">None.</td></tr><?php endif; ?></tbody></table></div></div>
<?php
$fbar = '<form class="filterbar" method="get"><input type="hidden" name="p" value="payments"><div><label>Financial Year</label><select name="fy" onchange="this.form.submit()"><option value="all">All</option>';
foreach (lookups('financial_year') as $k => $v) $fbar .= '<option value="' . $k . '"' . ($fy === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>';
$fbar .= '</select></div></form>';
render_page('Payments', ob_get_clean(), 'Month-wise transfers and FY consumption', $fbar);
