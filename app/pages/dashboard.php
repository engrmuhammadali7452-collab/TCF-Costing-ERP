<?php
/** Dashboard — mirrors the Excel "Dashboard" sheet. Counts use No. of Requisition. */
[$where, $params, $sel] = project_filters();
$P = rows("SELECT * FROM v_project_financials WHERE $where", $params);

$agg = function (callable $pred, string $col) use ($P) {
    $n = 0; $s = 0.0;
    foreach ($P as $r) if ($pred($r)) { $n += (int)$r['no_of_requisitions']; $s += (float)$r[$col]; }
    return [$n, $s];
};
$ratio = function (callable $pred, string $num, string $den) use ($P) {
    $a = 0.0; $b = 0.0;
    foreach ($P as $r) if ($pred($r) && (float)$r[$num] != 0 && (float)$r[$den] != 0) { $a += (float)$r[$num]; $b += (float)$r[$den]; }
    return $b > 0 ? $a / $b : null;
};
$all = fn($r) => true;
$selfBuild = fn($r) => $r['donor_status'] === 'Self Build';
$committed = fn($r) => $r['donor_status'] === 'Donor Committed';
$submitted = fn($r) => (int)$r['budget_submitted'] === 1;
$notSubmitted = fn($r) => (int)$r['budget_submitted'] !== 1;
$awarded = fn($r) => (int)$r['is_awarded'] === 1;
$awaitAward = fn($r) => (int)$r['budget_submitted'] === 1 && (int)$r['is_awarded'] !== 1;
$inProg = fn($r) => (int)$r['is_awarded'] === 1 && (int)$r['is_closed'] !== 1;
$closed = fn($r) => (int)$r['is_closed'] === 1;

[, $donor] = $agg($all, 'donor_total');
[, $budget] = $agg($submitted, 'budget_total');
[, $award] = $agg($awarded, 'award_total');
[, $actual] = $agg($all, 'actual_total');
$profits = array_filter(array_map(fn($r) => (int)$r['is_awarded'] === 1 && $r['contractor_profit_pct'] !== null && (float)$r['contractor_profit_pct'] > -1 ? (float)$r['contractor_profit_pct'] : null, $P), fn($v) => $v !== null);

$cards = [
    ['Donor Pitch Amount', '', $donor, [['Self Build', $agg($selfBuild, 'donor_total')], ['Donor Committed', $agg($committed, 'donor_total')]], $ratio($all, 'donor_total', 'requisition_area'), ''],
    ['Construction Budget', 't2', $budget, [['Awaited', $agg($notSubmitted, 'donor_total')], ['Budgeted', $agg($submitted, 'budget_total')]], $ratio($submitted, 'budget_total', 'requisition_area'), ''],
    ['Award Cost', 't3', $award, [['Awaited', $agg($awaitAward, 'budget_total')], ['Awarded', $agg($awarded, 'award_total')]], $ratio($awarded, 'award_construction', 'award_area'),
        $profits ? 'Avg contractor profit ' . pct(array_sum($profits) / count($profits)) . ' (' . count($profits) . ' projects)' : ''],
    ['Actual Cost', 't4', $actual, [['In Progress', $agg($inProg, 'actual_total')], ['Closed', $agg($closed, 'actual_total')]], $ratio($closed, 'actual_construction', 'actual_area_eff'), ''],
];

// bills by type (for the filtered projects)
$ids = array_map(fn($r) => (int)$r['project_id'], $P);
$byType = [];
if ($ids) foreach (rows('SELECT bill_type, COUNT(*) n FROM bills WHERE stage IS NOT NULL AND project_id IN (' . implode(',', $ids) . ') GROUP BY bill_type') as $r) $byType[bill_types()[$r['bill_type']]['group']] = ($byType[bill_types()[$r['bill_type']]['group']] ?? 0) + (int)$r['n'];

// stale projects
$staleDays = (int)setting('stale_days', 60);
$stale = [];
foreach ($P as $r) {
    if ((int)$r['is_awarded'] !== 1 || (int)$r['is_closed'] === 1) continue;
    $days = (int)((strtotime('today') - strtotime($r['last_payment_effective'])) / 86400);
    if ($days > $staleDays) $stale[] = $r + ['days' => $days];
}
usort($stale, fn($a, $b) => $b['days'] <=> $a['days']);

ob_start(); ?>
<?php if (!$P): ?><div class="empty">No projects match these filters<?= val('SELECT COUNT(*) FROM projects') ? '' : ' — the database is empty. An Admin can load the Excel file from <b>Import from Excel</b>' ?>.</div><?php endif; ?>
<div class="kpis">
<?php foreach ($cards as [$label, $tone, $total, $subs, $sft, $foot]): ?>
  <div class="kpi <?= $tone ?>">
    <div class="label"><?= h($label) ?></div>
    <div class="big"><?= big($total) ?></div>
    <?php foreach ($subs as [$sl, [$n, $v]]): ?><div class="sub"><span><?= h($sl) ?> · <?= $n ?></span><b><?= big($v) ?></b></div><?php endforeach; ?>
    <div class="foot"><?= $sft ? 'Rs ' . number_format($sft) . ' /SFT' : '— /SFT' ?><?= $foot ? ' · ' . h($foot) : '' ?></div>
  </div>
<?php endforeach; ?>
</div>

<div class="section-title">Stage variances <span class="muted" style="font-weight:400;font-size:11px">like for like — each card compares the same projects at both stages · lower = Saving, higher = Approval</span></div>
<div class="varstrip">
<?php // apple to apple: only the projects that reached the later stage, and their own earlier-stage amount
$pair = function (callable $pred, string $from, string $to) use ($P) { $n = 0; $a = 0.0; $b = 0.0;
    foreach ($P as $r) if ($pred($r)) { $n += (int)$r['no_of_requisitions']; $a += (float)$r[$from]; $b += (float)$r[$to]; }   // exactly the projects of the top cards (Budgeted / Awarded / Closed)
    return [$n, $a, $b]; };
foreach ([['Donation → Budget', 'budgeted', $pair($submitted, 'donor_total', 'budget_total')], ['Budget → Award', 'awarded', $pair($awarded, 'budget_total', 'award_total')],
          ['Award → Actual', 'closed', $pair($closed, 'award_total', 'actual_total')], ['Donation → Award', 'awarded', $pair($awarded, 'donor_total', 'award_total')],
          ['Donation → Actual', 'closed', $pair($closed, 'donor_total', 'actual_total')]] as [$l, $what, [$n, $a, $b]]): ?>
  <div class="varcard"><div class="vt"><?= h($l) ?> · <?= $n ?> <?= $what ?></div><?= variance_chip($a, $b) ?>
    <div class="vt" style="margin-top:6px"><?= h(strtok($l, ' ')) ?> <?= big($a) ?> → <?= big($b) ?></div></div>
<?php endforeach; ?>
</div>

<?php // Saving from 2 LOA / OFM (Expected Saving typed on each awarded project) — totals only
$sv = []; $svN = 0; $svT = 0.0; $svAward = 0.0;
foreach ($P as $r) { $x = (float)($r['ofm_expected_saving'] ?? 0); if ((int)$r['is_awarded'] !== 1 || $x == 0.0) continue;
    $y = $r['build_year'] ?: '(no year)'; $sv[$y] = $sv[$y] ?? ['y' => $y, 'n' => 0, 's' => 0.0, 'a' => 0.0];
    $sv[$y]['n'] += (int)$r['no_of_requisitions']; $sv[$y]['s'] += $x; $sv[$y]['a'] += (float)$r['award_construction'];
    $svN += (int)$r['no_of_requisitions']; $svT += $x; $svAward += (float)$r['award_construction']; }
ksort($sv); foreach ($sv as &$r) $r['p'] = $r['a'] > 0 ? $r['s'] / $r['a'] : null; unset($r); ?>
<div class="section-title" style="margin-top:22px">Saving from 2 LOA / OFM <span class="muted" style="font-weight:400;font-size:11px">amount saved by awarding material separately (2 LOA) or by OFM · awarded projects</span></div>
<div class="grid2">
  <div><?= kpis([['Total saving', big($svT), 't4'], ['Requisitions with saving', number_format($svN), 't2'], ['Saving as % of construction award', $svAward > 0 ? pct($svT / $svAward) : '—', 't3']], 'k3') ?></div>
  <div><?= ledger([['Build Year', 'y'], ['Requisitions', 'n', 'num'], ['Saving (Rs)', 's', 'money'], ['Construction award of these projects', 'a', 'money'], ['Saving %', 'p', 'pct']], array_values($sv), 'No saving entered yet — it is the "Expected Saving (2 LOA / OFM)" box on each project.') ?></div>
</div>
<?= ofm_dash_block($P)   // v2.68.0: OFM summary — nothing above or below it is changed ?>

<div class="grid2" style="margin-top:22px">
  <div>
    <div class="section-title">Projects by stage</div>
    <div class="panel scrollx"><table class="ledger">
      <thead><tr><th>Stage</th><th class="num">Requisitions</th><th class="num">Amount at stage</th></tr></thead><tbody>
      <?php $tot = [0, 0]; foreach ([['Donor Pitched', 'donor_total'], ['Budget Submitted', 'budget_total'], ['Project Awarded', 'award_total'], ['Project Closed', 'actual_total']] as [$st, $col]):
          [$n, $v] = $agg(fn($r) => $r['project_status'] === $st, $col); $tot[0] += $n; ?>
        <tr><td><a href="<?= h(url('projects', array_merge($sel, ['status' => $st]))) ?>"><?= h($st) ?></a></td><td class="num"><?= $n ?></td><td class="num"><?= big($v) ?></td></tr>
      <?php endforeach; ?>
      <tr class="total"><td>Total</td><td class="num"><?= $tot[0] ?></td><td></td></tr>
    </tbody></table></div>
    <div class="section-title">Cost at each stage</div>
    <?= chart(bar_chart(['Donor pitched', 'Budget', 'Awarded', 'Actual'], ['Rs' => [$donor, $budget, $award, $actual]]), 250) ?>
  </div>
  <div>
<!--pii-->
    <div class="section-title">Stale projects</div>
    <div class="alertpanel">
      <div class="ahead"><span class="t">Awarded, not closed, no payment in <?= $staleDays ?>+ days</span><span class="n"><?= count($stale) ?></span></div>
      <div class="scrollx"><table class="ledger" style="font-size:11.5px">
        <thead><tr><th>Project</th><th>Contractor</th><th>Last payment</th><th class="num">Days</th></tr></thead><tbody>
        <?php foreach (array_slice($stale, 0, 8) as $r): ?>
          <tr><td><a href="<?= h(url('project', ['id' => $r['project_id']])) ?>"><?= h($r['name']) ?></a></td><td><?= h($r['contractor_name']) ?></td>
          <td><?= $r['last_payment_date'] ? dmy($r['last_payment_date']) : '<span class="muted">none recorded</span>' ?></td><td class="num"><?= $r['days'] ?></td></tr>
        <?php endforeach; if (!$stale): ?><tr><td colspan="4" class="muted">None — every active project has a recent payment.</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
    <?php if (count($stale) > 8): ?><div style="margin-top:6px"><a href="<?= h(url('payments')) ?>">See all <?= count($stale) ?> on the Payments page</a></div><?php endif; ?>
<!--/pii-->
  </div>
</div>
<?php
render_page('Dashboard', ob_get_clean(), 'Donor pitch through actual cost · ' . array_sum(array_column($P, 'no_of_requisitions')) . ' requisitions in view', filter_bar($sel));
