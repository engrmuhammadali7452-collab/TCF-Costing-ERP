<?php
/** Budget heads — add / edit / delete heads and amounts per financial year; copy a year to the next. Admin only. */
require_role('admin');
$fy = cur_fy();
$GRP = ['new_projects' => 'A. New Projects', 'solar' => 'B. Solar', 'maintenance' => 'C. School Building R&M', 'opex' => 'D. Departmental Opex'];
// the year after the last one in the list (e.g. 2027-28) — offered under "Start next year" and added to the list automatically
$fyAll = fy_list(); $lastFy = $fyAll ? max($fyAll) : '2026-27'; $ny = (int)substr($lastFy, 0, 4) + 1; $nextFy = sprintf('%04d-%02d', $ny, ($ny + 1) % 100);
if (is_post()) {
    $a = (string)post('action');
    if ($a === 'save') {
        $id = (int)post('id'); $g = (string)post('grp'); $name = trim((string)post('name'));
        [$ok, $amt] = parse_input(post('amount'), 'money'); [$ok2, $nos] = parse_input(post('nos'), 'int'); [$ok3, $avg] = parse_input(post('avg_cost'), 'money');
        if (!isset($GRP[$g]) || $name === '' || !$ok || !$ok2 || !$ok3) { flash('Please check the group, name and amounts.', 'err'); redirect('budget_heads', ['fy' => $fy]); }
        $vals = ['financial_year' => (string)post('fy', $fy), 'grp' => $g, 'subgroup' => trim((string)post('subgroup')) ?: null, 'code' => trim((string)post('code')) ?: null,
                 'name' => mb_substr($name, 0, 160), 'tracked_as' => trim((string)post('tracked_as')) ?: null, 'nos' => $nos, 'avg_cost' => $avg, 'amount' => $amt ?? 0, 'sort_order' => (int)post('sort_order')];
        try {
            if ($id) { $o = row('SELECT * FROM budget_heads WHERE id = ?', [$id]);
                foreach ($vals as $f => $v) if ((string)$o[$f] !== (string)$v && !(is_numeric($o[$f]) && is_numeric($v) && abs((float)$o[$f] - (float)$v) < 0.005)) { q("UPDATE budget_heads SET $f = ? WHERE id = ?", [$v, $id]); audit('budget_head', $id, 'update', $f, $o[$f], $v); } }
            else { q('INSERT INTO budget_heads (' . implode(',', array_keys($vals)) . ') VALUES (' . rtrim(str_repeat('?,', count($vals)), ',') . ')', array_values($vals)); audit('budget_head', (int)db()->lastInsertId(), 'create', null, null, $name); }
            flash('Budget head saved.');
        } catch (PDOException $e) { flash('A head with this name already exists in this group and year.', 'err'); }
        redirect('budget_heads', ['fy' => $vals['financial_year']]);
    }
    if ($a === 'delete') { $o = row('SELECT * FROM budget_heads WHERE id = ?', [(int)post('id')]);
        if ($o) { audit('budget_head', (int)$o['id'], 'delete', null, $o['name'], null); q('DELETE FROM budget_heads WHERE id = ?', [$o['id']]); flash('Budget head deleted.'); }
        redirect('budget_heads', ['fy' => $fy]); }
    if ($a === 'bulk') {   // all heads of the year on one screen
        $n = 0; $bad = 0;
        foreach (rows('SELECT * FROM budget_heads WHERE financial_year = ?', [$fy]) as $o) {
            $id = (int)$o['id'];
            if (isset($_POST['cut_applied'][$id])) { $cv = in_array($_POST['cut_applied'][$id], ['Yes', 'No'], true) ? $_POST['cut_applied'][$id] : null;   // R&M revised budget: 5% cut applied?
                if ($cv !== ($o['cut_applied'] ?? null)) { q('UPDATE budget_heads SET cut_applied = ? WHERE id = ?', [$cv, $id]); audit('budget_head', $id, 'update', 'cut_applied', $o['cut_applied'] ?? null, $cv); $n++; } }
            foreach (['orig_nos' => 'int', 'orig_amount' => 'money', 'nos' => 'int', 'avg_cost' => 'money', 'amount' => 'money'] as $f => $t) {
                if (!isset($_POST[$f][$id])) continue;
                [$ok, $v] = parse_input($_POST[$f][$id], $t);
                if (!$ok) { $bad++; continue; }
                if ($f === 'amount' && $v === null) $v = 0;
                if (($v === null) !== ($o[$f] === null) || abs((float)$o[$f] - (float)$v) > 0.004) { q("UPDATE budget_heads SET $f = ? WHERE id = ?", [$v, $id]); audit('budget_head', $id, 'update', $f, $o[$f], $v); $n++; }
            }
        }
        flash("$n value(s) saved for $fy." . ($bad ? " $bad box(es) were not numbers and were left unchanged." : ''), $bad ? 'warn' : 'ok'); redirect('budget_heads', ['fy' => $fy]);
    }
    if ($a === 'copy') {
        $to = (string)post('to_fy');
        if ($to === $nextFy && !in_array($to, fy_list(), true)) {   // add the new year to the Financial Year list
            q("INSERT IGNORE INTO lookups (list_name, value, sort_order) VALUES ('financial_year', ?, ?)", [$to, (int)val("SELECT IFNULL(MAX(sort_order),0)+1 FROM lookups WHERE list_name='financial_year'")]);
            audit('lookup', (int)db()->lastInsertId(), 'create', 'financial_year', null, $to);
        }
        $zero = post('zero') === '1';
        if (!in_array($to, fy_list(), true)) { flash('Add the new financial year in Dropdown Lists first.', 'err'); redirect('budget_heads', ['fy' => $fy]); }
        $n = 0; foreach (rows('SELECT * FROM budget_heads WHERE financial_year = ?', [$fy]) as $h) {
            if (val('SELECT 1 FROM budget_heads WHERE financial_year=? AND grp=? AND name=?', [$to, $h['grp'], $h['name']])) continue;
            q('INSERT INTO budget_heads (financial_year, grp, subgroup, code, name, tracked_as, nos, avg_cost, amount, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)',
              [$to, $h['grp'], $h['subgroup'], $h['code'], $h['name'], $h['tracked_as'], $zero ? null : $h['nos'], $zero ? null : $h['avg_cost'], $zero ? 0 : $h['amount'], $h['sort_order']]);
            audit('budget_head', (int)db()->lastInsertId(), 'create', null, null, $h['name'] . ' (copied from ' . $fy . ')'); $n++; }
        flash("$n heads copied to $to — now type the amounts and press Save all."); redirect('budget_heads', ['fy' => $to]);
    }
}
$H = rows('SELECT * FROM budget_heads WHERE financial_year = ? ORDER BY FIELD(grp,"new_projects","solar","maintenance","opex"), sort_order, name', [$fy]);
$E = (int)get('edit') ? row('SELECT * FROM budget_heads WHERE id = ?', [(int)get('edit')]) : null;
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="budget_heads"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?><div><button class="btn sm">Show</button></div></form>
<?php if (!$H): ?><div class="empty">No budget heads for <?= h($fy) ?> yet. Use "Start next year" below on an earlier year to copy its heads here, or add heads one by one.</div><?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bulk">
<p class="muted" style="font-size:12px;margin:8px 0">Type the budget of every head for <b><?= h($fy) ?></b> and press <b>Save all</b>. To rename, move or delete a head use Edit. Maintenance: Original = budget before a revision (blank if none); Revised Nos / budget are used by the L.E.</p>
<?php $gt = 0; foreach ($GRP as $g => $t): $x = array_values(array_filter($H, fn($h) => $h['grp'] === $g)); if (!$x) continue; $st = array_sum(array_column($x, 'amount')); $gt += $st; ?>
<div class="section-title"><?= h($t) ?></div>
<?php $RV = $g === 'maintenance'; $ob = $RV ? array_sum(array_map(fn($h) => (float)($h['orig_amount'] ?? 0), $x)) : 0; ?>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Code / GL</th><th>Budget head</th><th>Sub-group</th><th>Tracked as / Category</th><?php if ($RV): ?><th class="num">Original Nos</th><th class="num">Original budget (Rs)</th><th>5% cut applied?</th><?php endif; ?><th class="num"><?= $RV ? 'Revised Nos' : 'Nos' ?></th><th class="num">Avg cost</th><th class="num"><?= $RV ? 'Revised budget (Rs)' : 'Approved amount (Rs)' ?></th><th></th></tr></thead><tbody>
<?php foreach ($x as $h): $i = (int)$h['id']; ?><tr><td class="mono"><?= h($h['code']) ?></td><td><?= h($h['name']) ?></td><td><?= h($h['subgroup']) ?></td><td><?= h($h['tracked_as']) ?></td>
<?php if ($RV): ?>  <td class="num"><input type="text" class="mono" style="width:60px;text-align:right" name="orig_nos[<?= $i ?>]" value="<?= h($h['orig_nos'] ?? '') ?>"></td>
  <td class="num"><input type="text" class="mono" style="width:130px;text-align:right" name="orig_amount[<?= $i ?>]" value="<?= ($h['orig_amount'] ?? null) !== null ? h(number_format((float)$h['orig_amount'])) : '' ?>"></td>
  <td><select name="cut_applied[<?= $i ?>]"><option value="">—</option><?php foreach (['Yes', 'No'] as $o_): ?><option<?= ($h['cut_applied'] ?? '') === $o_ ? ' selected' : '' ?>><?= $o_ ?></option><?php endforeach; ?></select></td>
<?php endif; ?>  <td class="num"><input type="text" class="mono" style="width:70px;text-align:right" name="nos[<?= $i ?>]" value="<?= h($h['nos']) ?>"></td>
  <td class="num"><input type="text" class="mono" style="width:120px;text-align:right" name="avg_cost[<?= $i ?>]" value="<?= $h['avg_cost'] !== null ? h(number_format((float)$h['avg_cost'])) : '' ?>"></td>
  <td class="num"><input type="text" class="mono" style="width:150px;text-align:right" name="amount[<?= $i ?>]" value="<?= h(number_format((float)$h['amount'])) ?>"></td>
  <td><a href="<?= h(url('budget_heads', ['fy' => $fy, 'edit' => $i])) ?>#form">Edit</a></td></tr><?php endforeach; ?>
<tr class="total"><?php if ($RV): ?><td colspan="5">Total — <?= h($t) ?> (<?= count($x) ?> heads)</td><td class="num"><?= $ob ? rs($ob) : '' ?></td><td colspan="3"></td><?php else: ?><td colspan="6">Total — <?= h($t) ?> (<?= count($x) ?> heads)</td><?php endif; ?><td class="num"><?= rs($st) ?></td><td></td></tr>
</tbody></table></div>
<?php endforeach; ?>
<div class="actions" style="margin-top:12px"><button class="btn">Save all</button> <span class="muted" style="font-size:12px">Grand total <?= h($fy) ?>: <b>Rs <?= rs($gt) ?></b></span></div>
</form>
<?php endif; ?>
<form method="post" id="form" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($E['id'] ?? 0) ?>">
<fieldset><legend><?= $E ? 'Edit budget head' : 'Add a budget head' ?></legend><div class="form-grid g4">
<div class="fld"><label>Financial Year</label><select name="fy"><?php foreach (fy_list() as $y): ?><option<?= ($E['financial_year'] ?? $fy) === $y ? ' selected' : '' ?>><?= h($y) ?></option><?php endforeach; ?></select></div>
<div class="fld"><label>Group</label><select name="grp"><?php foreach ($GRP as $g => $t): ?><option value="<?= h($g) ?>"<?= ($E['grp'] ?? '') === $g ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
<div class="fld"><label>Budget head name</label><input type="text" name="name" value="<?= h($E['name'] ?? '') ?>" maxlength="160"></div>
<div class="fld"><label>Code / GL</label><input type="text" name="code" value="<?= h($E['code'] ?? '') ?>"></div>
<div class="fld"><label>Tracked as (Flagship / Partnership / Covered Parking / Solar / category)</label><input type="text" name="tracked_as" value="<?= h($E['tracked_as'] ?? '') ?>"></div>
<div class="fld"><label>Sub-group (R&amp;M: Engineering… / Regional…)</label><input type="text" name="subgroup" value="<?= h($E['subgroup'] ?? '') ?>"></div>
<div class="fld"><label>Nos</label><input type="text" name="nos" class="mono" value="<?= h($E['nos'] ?? '') ?>"></div>
<div class="fld"><label>Average cost</label><input type="text" name="avg_cost" class="mono" value="<?= h($E['avg_cost'] ?? '') ?>"></div>
<div class="fld"><label>Approved amount</label><input type="text" name="amount" class="mono" value="<?= h($E['amount'] ?? '') ?>"></div>
<div class="fld"><label>Order</label><input type="text" name="sort_order" class="mono" value="<?= h($E['sort_order'] ?? '0') ?>"></div>
</div><div class="actions" style="margin-top:12px"><button class="btn">Save</button><?php if ($E): ?> <a class="btn ghost" href="<?= h(url('budget_heads', ['fy' => $fy])) ?>">Cancel</a><?php endif; ?></div></fieldset></form>
<?php if ($E): ?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$E['id'] ?>"><button class="btn sm danger" data-confirm="Delete this budget head?">Delete this head</button></form><?php endif; ?>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="copy"><fieldset><legend>Start next year</legend>
<p class="muted" style="font-size:12px">Copies all heads of <?= h($fy) ?> to another year, then you type the new amounts on one screen. Heads already in that year are not touched. The new year <?= h($nextFy) ?> is added to the Financial Year list automatically.</p>
<div class="form-grid g4"><div class="fld"><label>Copy to</label><select name="to_fy"><option selected><?= h($nextFy) ?></option><?php foreach (fy_list() as $y) if ($y !== $fy) echo '<option>' . h($y) . '</option>'; ?></select></div>
<div class="fld"><label>Amounts</label><select name="zero"><option value="1">Start blank (type new amounts)</option><option value="0">Copy this year's amounts (then change)</option></select></div></div>
<div class="actions" style="margin-top:10px"><button class="btn">Copy heads</button></div></fieldset></form>
<?php render_page('Budget Entry', ob_get_clean(), 'Budgets of all heads per financial year — used by Budget, R&M L.E and Opex');
