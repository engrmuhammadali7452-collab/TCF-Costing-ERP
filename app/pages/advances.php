<?php
/** Advances — mobilization and solar. */
$type = in_array(get('type'), ['solar', 'material'], true) ? (string)get('type') : 'mobilization';
$open = get('all') ? false : true;
$A = rows("SELECT a.*, p.name, p.contractor_name, fy.value AS build_year FROM advances a JOIN projects p ON p.id=a.project_id LEFT JOIN lookups fy ON fy.id=p.build_year_id
           WHERE a.advance_type = ?" . ($open ? ' AND a.pending_amount > 0' : '') . ' ORDER BY a.issue_date IS NULL, a.issue_date', [$type]);
ob_start(); ?>
<div class="tabs"><a class="<?= $type === 'mobilization' ? 'active' : '' ?>" href="<?= h(url('advances', ['type' => 'mobilization'] + ($open ? [] : ['all' => 1]))) ?>">Mobilization</a><a class="<?= $type === 'solar' ? 'active' : '' ?>" href="<?= h(url('advances', ['type' => 'solar'] + ($open ? [] : ['all' => 1]))) ?>">Solar</a><a class="<?= $type === 'material' ? 'active' : '' ?>" href="<?= h(url('advances', ['type' => 'material'] + ($open ? [] : ['all' => 1]))) ?>">Material</a></div>
<div class="actions" style="margin-bottom:12px"><a class="btn sm <?= $open ? '' : 'ghost' ?>" href="<?= h(url('advances', ['type' => $type])) ?>">Open only</a><a class="btn sm <?= $open ? 'ghost' : '' ?>" href="<?= h(url('advances', ['type' => $type, 'all' => 1])) ?>">All advances</a>
<a class="btn sm ghost" href="<?= h(url('export', ['what' => 'advances', 'type' => $type])) ?>">Export CSV</a></div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Project</th><th>FY</th><th>Contractor</th><th>Issue date</th><th class="num">Amount</th><th class="num">Recovered</th><th class="num">Pending</th><th class="num">Days (WD)</th></tr></thead><tbody>
<?php foreach ($A as $a): ?><tr><td><a href="<?= h(url('project', ['id' => $a['project_id'], 'tab' => 'advances'])) ?>"><?= h($a['name']) ?></a></td><td><?= h($a['build_year']) ?></td><td><?= h($a['contractor_name']) ?></td><td><?= dmy($a['issue_date']) ?></td>
<td class="num"><?= rs($a['amount']) ?></td><td class="num"><?= rs($a['recovered_amount']) ?></td><td class="num"><b><?= rs($a['pending_amount']) ?></b></td><td class="num"><?= $a['issue_date'] ? workdays($a['issue_date']) : '—' ?></td></tr><?php endforeach; ?>
<?php if ($A): ?><tr class="total"><td colspan="4">Total (<?= count($A) ?>)</td><td class="num"><?= rs(array_sum(array_column($A, 'amount'))) ?></td><td class="num"><?= rs(array_sum(array_column($A, 'recovered_amount'))) ?></td><td class="num"><?= rs(array_sum(array_column($A, 'pending_amount'))) ?></td><td></td></tr>
<?php else: ?><tr><td colspan="8" class="muted">No advances here.</td></tr><?php endif; ?></tbody></table></div>
<p class="muted" style="font-size:11.5px">Advances are entered or edited on each project's Advances tab (Section B / Admin).</p>
<?php render_page('Advances', ob_get_clean(), 'Mobilization, solar and material advances — pending recovery is calculated automatically');
