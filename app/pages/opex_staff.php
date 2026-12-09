<?php
/** Opex staff list (Section D). */
$canWrite = in_array(role(), ['admin', 'section_c'], true);
if (is_post() && post('action') === 'save' && $canWrite) {
    $sid = (int)post('id'); $name = trim((string)post('name'));
    if ($name === '') { flash('Name is required.', 'err'); redirect('opex_staff'); }
    $em = trim((string)post('email'));
    if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) { flash('That email address does not look right.', 'err'); redirect('opex_staff'); }
    $vals = ['name' => mb_substr($name, 0, 120), 'designation' => trim((string)post('designation')) ?: null, 'department' => trim((string)post('department')) ?: null, 'email' => $em ?: null, 'is_active' => post('is_active') === '0' ? 0 : 1];
    try {
        if ($sid) { $o = row('SELECT * FROM opex_staff WHERE id = ?', [$sid]);
            foreach ($vals as $f => $v) if ((string)$o[$f] !== (string)$v) { q("UPDATE opex_staff SET $f = ? WHERE id = ?", [$v, $sid]); audit('opex_staff', $sid, 'update', $f, $o[$f], $v); }
            if ($o['name'] !== $vals['name']) { q('UPDATE opex_claims SET staff_name = ? WHERE staff_name = ?', [$vals['name'], $o['name']]); q('UPDATE opex_advances SET staff_name = ? WHERE staff_name = ?', [$vals['name'], $o['name']]); }
        } else { q('INSERT INTO opex_staff (name, designation, department, email, is_active) VALUES (?,?,?,?,?)', array_values($vals)); audit('opex_staff', (int)db()->lastInsertId(), 'create', null, null, $name); }
        flash('Saved.');
    } catch (PDOException $e) { flash('That name is already in the list.', 'err'); }
    redirect('opex_staff');
}
$S = rows('SELECT s.*, (SELECT IFNULL(SUM(paid_amount),0) FROM opex_claims c WHERE c.staff_name = s.name) AS paid, (SELECT IFNULL(SUM(balance),0) FROM opex_advances a WHERE a.staff_name = s.name) AS adv FROM opex_staff s ORDER BY is_active DESC, name');
$E = (int)get('edit') ? row('SELECT * FROM opex_staff WHERE id = ?', [(int)get('edit')]) : null;
ob_start();
echo ledger([['Name', 'name'], ['Designation', 'designation'], ['Department', 'department'], ['Email', 'email'], ['Active', fn($s) => yn($s['is_active'])], ['Paid (all years)', 'paid', 'money'], ['Advance outstanding', 'adv', 'money'],
    ['', fn($s) => $canWrite ? '<a href="' . h(url('opex_staff', ['edit' => $s['id']])) . '">Edit</a>' : '', 'html']], $S, 'The staff list is empty — add people here or import the Excel (sheet "Opex Staff").');
if ($canWrite): ?>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($E['id'] ?? 0) ?>">
<fieldset><legend><?= $E ? 'Edit person' : 'Add a person' ?></legend><div class="form-grid g4">
<div class="fld sc"><label>Name (unique)</label><input type="text" name="name" value="<?= h($E['name'] ?? '') ?>" maxlength="120"></div>
<div class="fld sc"><label>Designation</label><input type="text" name="designation" value="<?= h($E['designation'] ?? '') ?>" maxlength="120"></div>
<div class="fld sc"><label>Department</label><input type="text" name="department" value="<?= h($E['department'] ?? '') ?>" maxlength="120"></div>
<div class="fld sc"><label>Email (for payment emails)</label><input type="email" name="email" value="<?= h($E['email'] ?? '') ?>" maxlength="160"></div>
<div class="fld sc"><label>Active</label><select name="is_active"><option value="1">Yes</option><option value="0"<?= isset($E['is_active']) && !(int)$E['is_active'] ? ' selected' : '' ?>>No</option></select></div>
</div><div class="actions" style="margin-top:12px"><button class="btn">Save</button></div></fieldset></form>
<?php endif;
render_page('Opex Staff', ob_get_clean(), count($S) . ' people');
