<?php
/** Audit log — every change, import and sign-in. Admin only. */
require_role('admin');
$w = ['1=1']; $p = [];
if (($e = (string)get('entity', '')) !== '') { $w[] = 'a.entity = ?'; $p[] = $e; }
if (($u = (int)get('user', 0)) > 0) { $w[] = 'a.user_id = ?'; $p[] = $u; }
if (($f = (string)get('from', '')) !== '') { $w[] = 'a.created_at >= ?'; $p[] = $f . ' 00:00:00'; }
if (($t = (string)get('to', '')) !== '') { $w[] = 'a.created_at <= ?'; $p[] = $t . ' 23:59:59'; }
if (($s = trim((string)get('q', ''))) !== '') { $w[] = '(a.field_name LIKE ? OR a.old_value LIKE ? OR a.new_value LIKE ?)'; array_push($p, "%$s%", "%$s%", "%$s%"); }
$where = implode(' AND ', $w);
$per = 100; $pg = max(1, (int)get('pg', 1));
$total = (int)val("SELECT COUNT(*) FROM audit_log a WHERE $where", $p);
$L = rows("SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE $where ORDER BY a.id DESC LIMIT $per OFFSET " . (($pg - 1) * $per), $p);
$names = [];
foreach (['project' => 'projects', 'bill' => 'bills'] as $ent => $tbl) {
    $ids = array_unique(array_map(fn($r) => (int)$r['entity_id'], array_filter($L, fn($r) => $r['entity'] === $ent)));
    if ($ids) foreach (rows("SELECT id, " . ($ent === 'bill' ? "CONCAT(bill_ref,' · ',(SELECT name FROM projects WHERE id=project_id))" : 'name') . " AS label FROM $tbl WHERE id IN (" . implode(',', $ids) . ')') as $r) $names[$ent][(int)$r['id']] = $r['label'];
}
$keep = array_diff_key($_GET, ['p' => 1, 'pg' => 1]);
ob_start(); ?>
<form method="get" class="filterbar" style="padding:0 0 12px"><input type="hidden" name="p" value="audit">
<div><label>Record type</label><select name="entity"><option value="">All</option><?php foreach (['project', 'bill', 'advance', 'accrual', 'capex', 'settings', 'user', 'lookup'] as $x) echo '<option' . ($e === $x ? ' selected' : '') . '>' . $x . '</option>'; ?></select></div>
<div><label>User</label><select name="user"><option value="0">All</option><?php foreach (rows('SELECT id, full_name FROM users ORDER BY full_name') as $x) echo '<option value="' . $x['id'] . '"' . ($u === (int)$x['id'] ? ' selected' : '') . '>' . h($x['full_name']) . '</option>'; ?></select></div>
<div><label>From</label><input type="date" name="from" value="<?= h($f) ?>" class="search"></div><div><label>To</label><input type="date" name="to" value="<?= h($t) ?>" class="search"></div>
<div><label>Contains</label><input name="q" value="<?= h($s) ?>" class="search"></div><div style="align-self:flex-end"><button class="btn sm ghost">Filter</button></div></form>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Field</th><th>Old</th><th>New</th><th>IP</th></tr></thead><tbody>
<?php foreach ($L as $l): $lbl = $names[$l['entity']][(int)$l['entity_id']] ?? ($l['entity'] . ' #' . $l['entity_id']); ?>
<tr><td class="mono" style="font-size:11px;white-space:nowrap"><?= h($l['created_at']) ?></td><td><?= h($l['full_name'] ?: 'System') ?></td><td><?= h($l['action']) ?><?= $l['import_batch_id'] ? ' <span class="muted">#' . (int)$l['import_batch_id'] . '</span>' : '' ?></td>
<td style="font-size:12px"><?= $l['entity'] === 'project' && isset($names['project'][(int)$l['entity_id']]) ? '<a href="' . h(url('project', ['id' => $l['entity_id']])) . '">' . h($lbl) . '</a>' : h($lbl) ?></td>
<td class="mono" style="font-size:11px"><?= h($l['field_name']) ?></td><td style="font-size:12px"><?= h(mb_strimwidth((string)$l['old_value'], 0, 40, '…')) ?></td><td style="font-size:12px"><?= h(mb_strimwidth((string)$l['new_value'], 0, 40, '…')) ?></td><td class="mono" style="font-size:10.5px"><?= h($l['ip_address']) ?></td></tr>
<?php endforeach; if (!$L): ?><tr><td colspan="8" class="muted">Nothing found.</td></tr><?php endif; ?></tbody></table></div>
<div class="muted" style="margin-top:6px"><?= $total ?> entries</div><?= paginate($total, $per, $pg, $keep) ?>
<?php render_page('Audit Log', ob_get_clean(), 'Every change, import and sign-in — who, when, old value and new value');
