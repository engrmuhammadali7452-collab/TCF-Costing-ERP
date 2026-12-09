<?php
/** Dropdown lists (replaces the Lists sheet) + aliases for old spellings. Admin only. */
require_role('admin');
$LISTS = ['financial_year' => 'Financial Year', 'region' => 'Region', 'programme' => 'Programme', 'unit_config' => 'Unit Configuration', 'donor_status' => 'Donor Status', 'project_type' => 'Project Type'];
$list = isset($LISTS[get('list')]) ? get('list') : 'region';
if (is_post()) {
    $a = post('action');
    if ($a === 'add' && trim((string)post('value')) !== '') {
        $v = trim((string)post('value'));
        if (val('SELECT id FROM lookups WHERE list_name = ? AND value = ?', [$list, $v])) flash('"' . $v . '" already exists.', 'warn');
        else { q('INSERT INTO lookups (list_name, value, sort_order) VALUES (?,?,?)', [$list, $v, (int)val('SELECT IFNULL(MAX(sort_order),0)+1 FROM lookups WHERE list_name = ?', [$list])]); audit('lookup', (int)db()->lastInsertId(), 'create', null, null, "$list: $v"); flash('Added.'); }
    }
    if ($a === 'save') {
        foreach ((array)post('val', []) as $id => $r) {
            $old = row('SELECT * FROM lookups WHERE id = ? AND list_name = ?', [(int)$id, $list]); if (!$old) continue;
            $nv = trim((string)($r['value'] ?? '')); $so = (int)($r['sort'] ?? 0); $act = !empty($r['active']) ? 1 : 0;
            if ($nv !== '' && $nv !== $old['value']) { q('UPDATE lookups SET value = ? WHERE id = ?', [$nv, $id]); audit('lookup', (int)$id, 'update', 'value', $old['value'], $nv); }
            if ($so !== (int)$old['sort_order']) q('UPDATE lookups SET sort_order = ? WHERE id = ?', [$so, $id]);
            if ($act !== (int)$old['is_active']) { q('UPDATE lookups SET is_active = ? WHERE id = ?', [$act, $id]); audit('lookup', (int)$id, 'update', 'is_active', $old['is_active'], $act); }
        }
        flash('List saved.');
    }
    if ($a === 'alias' && trim((string)post('alias')) !== '' && (int)post('target')) {
        q('INSERT INTO lookup_aliases (list_name, alias, lookup_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE lookup_id = VALUES(lookup_id)', [$list, trim((string)post('alias')), (int)post('target')]);
        audit('lookup', (int)post('target'), 'update', 'alias', null, post('alias')); flash('Alias saved.');
    }
    if ($a === 'del_alias') { q('DELETE FROM lookup_aliases WHERE id = ? AND list_name = ?', [(int)post('id'), $list]); flash('Alias removed.'); }
    redirect('lists', ['list' => $list]);
}
$vals = rows('SELECT l.*, (SELECT COUNT(*) FROM projects p WHERE p.build_year_id=l.id OR p.region_id=l.id OR p.programme_id=l.id OR p.unit_config_id=l.id OR p.donor_status_id=l.id OR p.project_type_id=l.id) used FROM lookups l WHERE list_name = ? ORDER BY sort_order, value', [$list]);
$aliases = rows('SELECT a.*, l.value FROM lookup_aliases a JOIN lookups l ON l.id = a.lookup_id WHERE a.list_name = ? ORDER BY a.alias', [$list]);
ob_start(); ?>
<div class="tabs"><?php foreach ($LISTS as $k => $l) echo '<a class="' . ($k === $list ? 'active' : '') . '" href="' . h(url('lists', ['list' => $k])) . '">' . h($l) . '</a>'; ?></div>
<div class="grid2"><div>
<form method="post" class="panel scrollx"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<table class="ledger"><thead><tr><th>Value</th><th class="num">Order</th><th>Active</th><th class="num">Used by</th></tr></thead><tbody>
<?php foreach ($vals as $v): ?><tr><td><input class="search" name="val[<?= (int)$v['id'] ?>][value]" value="<?= h($v['value']) ?>" style="width:100%"></td>
<td class="num"><input class="search mono" name="val[<?= (int)$v['id'] ?>][sort]" value="<?= (int)$v['sort_order'] ?>" style="width:60px;text-align:right"></td>
<td><input type="checkbox" name="val[<?= (int)$v['id'] ?>][active]" value="1"<?= $v['is_active'] ? ' checked' : '' ?>></td><td class="num"><?= (int)$v['used'] ?> projects</td></tr><?php endforeach; ?>
</tbody></table><div class="pad"><button class="btn sm">Save list</button> <span class="muted" style="font-size:11px">Renaming updates every project that uses the value. Inactive values stay on old records but disappear from dropdowns.</span></div></form>
<form method="post" class="actions" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input class="search" name="value" placeholder="New <?= h(strtolower($LISTS[$list])) ?> value" required><button class="btn sm">Add</button></form>
</div><div>
<div class="section-title" style="margin-top:0">Aliases — other spellings the importer accepts</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Spelling in Excel</th><th>Means</th><th></th></tr></thead><tbody>
<?php foreach ($aliases as $a): ?><tr><td class="mono"><?= h($a['alias']) ?></td><td><?= h($a['value']) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="del_alias"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn sm ghost">Remove</button></form></td></tr><?php endforeach; ?>
<?php if (!$aliases): ?><tr><td colspan="3" class="muted">None.</td></tr><?php endif; ?></tbody></table></div>
<form method="post" class="actions" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="alias"><input class="search" name="alias" placeholder="e.g. North West" required>
<select class="search" name="target"><?php foreach (lookups($list) as $id => $v) echo '<option value="' . $id . '">' . h($v) . '</option>'; ?></select><button class="btn sm">Add alias</button></form>
</div></div>
<?php render_page('Dropdown Lists', ob_get_clean(), 'Values offered in every dropdown and filter');
