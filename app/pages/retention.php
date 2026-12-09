<?php
/** Retention — hold (5% of running + escalation + final workdone), released (RM 01/02), pending. */
$all = (bool)get('all');
$R = rows('SELECT * FROM v_project_financials WHERE ' . ($all ? 'retention_hold > 0' : 'is_closed = 1 AND retention_pending > 0.5') . ' ORDER BY retention_pending DESC');
ob_start(); ?>
<div class="actions" style="margin-bottom:12px"><a class="btn sm <?= $all ? 'ghost' : '' ?>" href="<?= h(url('retention')) ?>">Closed projects with pending</a><a class="btn sm <?= $all ? '' : 'ghost' ?>" href="<?= h(url('retention', ['all' => 1])) ?>">All projects with retention</a></div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Project</th><th>FY</th><th>Status</th><th class="num">Running + Final workdone</th><th class="num">Opening held</th><th class="num">Hold (opening + <?= h(setting('retention_percent')) ?>%)</th><th class="num">Released</th><th class="num">Pending</th></tr></thead><tbody>
<?php foreach ($R as $r): ?><tr><td><a href="<?= h(url('project', ['id' => $r['project_id'], 'tab' => 'retention'])) ?>"><?= h($r['name']) ?></a></td><td><?= h($r['build_year']) ?></td><td style="font-size:11.5px"><?= h($r['project_status']) ?></td>
<td class="num"><?= rs((float)$r['actual_building'] - (float)$r['paid_till_jun_2026'] - (float)$r['paid_jul_aug_2026'] - (float)$r['paid_aug_services']) ?></td><td class="num"><?= rs($r['opening_retention_held']) ?></td><td class="num"><?= rs($r['retention_hold']) ?></td><td class="num"><?= rs($r['retention_released']) ?></td><td class="num"><b><?= rs($r['retention_pending']) ?></b></td></tr><?php endforeach; ?>
<?php if ($R): ?><tr class="total"><td colspan="4">Total (<?= count($R) ?>)</td><td class="num"><?= rs(array_sum(array_column($R, 'opening_retention_held'))) ?></td><td class="num"><?= rs(array_sum(array_column($R, 'retention_hold'))) ?></td><td class="num"><?= rs(array_sum(array_column($R, 'retention_released'))) ?></td><td class="num"><?= rs(array_sum(array_column($R, 'retention_pending'))) ?></td></tr>
<?php else: ?><tr><td colspan="7" class="muted">Nothing to show.</td></tr><?php endif; ?></tbody></table></div>
<?php render_page('Retention', ob_get_clean(), 'Retention hold, releases (RM 01 / RM 02) and pending balance');
