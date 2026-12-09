<?php
/** All bills across projects, filterable. */
$types = bill_types();
$where = ['1=1']; $params = [];
$fy = (string)get('fy', 'all'); $type = (string)get('type', ''); $stage = (string)get('stage', ''); $qtext = trim((string)get('q', ''));
if ($fy !== 'all' && $fy !== '') { $where[] = 'build_year_id = ?'; $params[] = (int)$fy; }
if (isset($types[$type])) { $where[] = 'bill_type = ?'; $params[] = $type; }
if ($stage === 'pending') $where[] = "stage IS NOT NULL AND stage <> 'Paid'";
elseif ($stage === 'none') $where[] = 'stage IS NULL';
elseif (in_array($stage, STAGES, true)) { $where[] = 'stage = ?'; $params[] = $stage; }
if ($qtext !== '') { $where[] = '(project_name LIKE ? OR invoice_ref LIKE ? OR contractor_name LIKE ? OR supplier_name LIKE ?)'; array_push($params, "%$qtext%", "%$qtext%", "%$qtext%", "%$qtext%"); }
$w = implode(' AND ', $where);
$per = 60; $pg = max(1, (int)get('pg', 1));
$total = (int)val("SELECT COUNT(*) FROM v_bills_enriched WHERE $w", $params);
$B = rows("SELECT *, (SELECT x.erp_no FROM bills x WHERE x.id = v_bills_enriched.id) AS erp_no FROM v_bills_enriched WHERE $w ORDER BY project_name, FIELD(bill_type,'running','escalation','final','retention','material','ofm','consultancy','solar','solar_final'), seq_no LIMIT $per OFFSET " . (($pg - 1) * $per), $params);
$keep = array_diff_key($_GET, ['p' => 1, 'pg' => 1]);
ob_start(); ?>
<form method="get" class="filterbar" style="padding:0 0 12px">
  <input type="hidden" name="p" value="bills">
  <div><label>Financial Year</label><select name="fy" onchange="this.form.submit()"><option value="all">All</option><?php foreach (lookups('financial_year') as $k => $v) echo '<option value="' . $k . '"' . ($fy === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>'; ?></select></div>
  <div><label>Bill type</label><select name="type" onchange="this.form.submit()"><option value="">All</option><?php foreach ($types as $k => $t) echo '<option value="' . $k . '"' . ($type === $k ? ' selected' : '') . '>' . h($t['label']) . '</option>'; ?></select></div>
  <div><label>Stage</label><select name="stage" onchange="this.form.submit()"><option value="">All</option><option value="pending"<?= $stage === 'pending' ? ' selected' : '' ?>>All pending</option>
    <?php foreach (STAGES as $s) echo '<option' . ($stage === $s ? ' selected' : '') . '>' . h($s) . '</option>'; ?><option value="none"<?= $stage === 'none' ? ' selected' : '' ?>>No dates yet</option></select></div>
  <div><label>Search</label><input class="search" name="q" value="<?= h($qtext) ?>" placeholder="Project, invoice ref, supplier"></div>
  <div style="align-self:flex-end"><button class="btn ghost sm">Apply</button> <a class="btn ghost sm" href="<?= h(url('export', array_merge($keep, ['what' => 'bills']))) ?>">Export CSV</a></div>
</form>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Project</th><th>Bill</th><th>Type</th><th>Invoice</th><th>HO Receiving</th><th>Handover</th><th>Submission</th><th>Payment</th><th class="num">Value</th><th>Stage</th><th class="num">Aging</th></tr></thead><tbody>
<?php foreach ($B as $b): [$ai, $ah] = bill_aging($b); ?>
  <tr><td><a href="<?= h(url('project', ['id' => $b['project_id'], 'tab' => 'bills'])) ?>"><?= h($b['project_name']) ?></a></td>
  <td class="mono"><a href="<?= h(url('bill', ['id' => $b['id']])) ?>"><?= h($b['bill_ref']) ?></a><div class="muted" style="font-size:10.5px"><?= h($b['erp_no'] ?? '') ?></div></td><td><?= h($b['bill_type_label']) ?></td>
  <td><?= dmy($b['invoice_date']) ?><?= $b['invoice_ref'] ? '<div class="muted mono" style="font-size:10.5px">' . h($b['invoice_ref']) . '</div>' : '' ?></td>
  <td><?= dmy($b['ho_receiving_date']) ?></td><td><?= dmy($b['handover_date']) ?></td><td><?= dmy($b['submission_date']) ?></td><td><?= dmy($b['payment_date']) ?></td>
  <td class="num"><?= rs($b['total_amount']) ?></td><td><?= stage_stamp($b['stage']) ?></td><td class="num"><?= $ai ?? $ah ?? '—' ?></td></tr>
<?php endforeach; if (!$B): ?><tr><td colspan="11" class="muted">No bills match.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="muted" style="margin-top:8px"><?= $total ?> bill(s). New bills are added from a project's Bills tab.</div>
<?= paginate($total, $per, $pg, $keep) ?>
<?php render_page('Bills', ob_get_clean(), 'Every bill across all projects — Running, Final, Material, OFM, Consultancy, Retention, Solar');
