<?php
/** Users & Access: accounts, roles, and which fields Section A / B may edit. Admin only. */
require_role('admin');
if (is_post()) {
    $a = post('action');
    if ($a === 'add') {
        $email = strtolower(trim((string)post('email'))); $pw = (string)post('password'); $un = strtolower(trim((string)post('username'))) ?: null; $role = array_key_exists(post('role'), ROLE_LABELS) ? post('role') : 'viewer';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 8 || trim((string)post('full_name')) === '') flash('Name, a valid email and a password of 8+ characters are required.', 'err');
        elseif ($un !== null && !preg_match('/^[a-z0-9._-]{3,60}$/', $un)) flash('Username: 3–60 letters, numbers, dot, dash or underscore.', 'err');
        elseif (val('SELECT id FROM users WHERE email = ? OR (username IS NOT NULL AND username = ?)', [$email, $un ?? '#'])) flash('A user with this email or username already exists.', 'err');
        else { q('INSERT INTO users (full_name, email, username, password_hash, role, team) VALUES (?,?,?,?,?,?)', [trim((string)post('full_name')), $email, $un, password_hash($pw, PASSWORD_DEFAULT), $role, trim((string)post('team')) ?: null]);
               audit('user', (int)db()->lastInsertId(), 'create', 'role', null, $role); flash('User added. Share the password with them securely.'); }
    }
    if ($a === 'update') {
        $id = (int)post('id'); $u = row('SELECT * FROM users WHERE id = ?', [$id]);
        if ($u) {
            $role = array_key_exists(post('role'), ROLE_LABELS) ? post('role') : $u['role']; $act = post('is_active') ? 1 : 0;
            if ($id === uid() && ($role !== 'admin' || !$act)) flash('You cannot remove your own admin access.', 'err');
            else {
                if ($role !== $u['role']) { q('UPDATE users SET role = ? WHERE id = ?', [$role, $id]); audit('user', $id, 'update', 'role', $u['role'], $role); }
                if ($act !== (int)$u['is_active']) { q('UPDATE users SET is_active = ? WHERE id = ?', [$act, $id]); audit('user', $id, 'update', 'is_active', $u['is_active'], $act); }
                if (strlen((string)post('new_password')) >= 8) { q('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash((string)post('new_password'), PASSWORD_DEFAULT), $id]); audit('user', $id, 'update', 'password', null, '(reset)'); }
                elseif ((string)post('new_password') !== '') flash('New password must be 8+ characters; it was not changed.', 'warn');
                flash('User updated.');
            }
        }
    }
    if ($a === 'np_b') {   // who works as Irfan (Section B) on New Projects
        $v = implode(',', array_values(array_intersect((array)post('np_b', []), ['section_a', 'section_c', 'section_d', 'section_e', 'section_f'])));
        $o = (string)setting('np_b_roles', '');
        if (val("SELECT 1 FROM settings WHERE setting_key = 'np_b_roles'")) q("UPDATE settings SET setting_value = ? WHERE setting_key = 'np_b_roles'", [$v]);
        else q("INSERT INTO settings (setting_key, setting_value, description) VALUES ('np_b_roles', ?, 'New Projects: roles that also have Section B (Irfan) rights')", [$v]);
        audit('settings', 0, 'update', 'np_b_roles', $o, $v); flash('Saved: who works as Section B (Irfan) on New Projects.'); redirect('users');
    }
    if ($a === 'perms') {
        $old = rows('SELECT role, entity, field_name FROM field_permissions');
        q('DELETE FROM field_permissions');
        foreach ((array)post('perm', []) as $key => $role) {
            [$entity, $field] = explode('.', $key, 2) + [1 => ''];
            if (in_array($role, ['section_a', 'section_b', 'section_c', 'section_d', 'section_e', 'section_f'], true) && in_array($entity, ['project', 'bill', 'advance', 'maint_project', 'maint_bill', 'opex_claim', 'opex_advance', 'opex_staff', 'solar_project', 'solar_bill', 'mat_bill'], true) && preg_match('/^[a-z_0-9]+$/', $field))
                q('INSERT INTO field_permissions (role, entity, field_name) VALUES (?,?,?)', [$role, $entity, $field]);
        }
        audit('settings', 0, 'update', 'field_permissions', count($old) . ' rules', (string)val('SELECT COUNT(*) FROM field_permissions') . ' rules');
        flash('Field rights saved.');
    }
    redirect('users');
}
$U = rows('SELECT * FROM users ORDER BY is_active DESC, role, full_name');
$perm = [];
foreach (rows('SELECT * FROM field_permissions') as $p) $perm[$p['entity'] . '.' . $p['field_name']] = $p['role'];
$projectFields = ['unit_id', 'bpr_no', 'name', 'contractor_name', 'supplier_name', 'solar_contractor_name', 'build_year_id', 'region_id', 'programme_id', 'unit_config_id', 'donor_status_id', 'project_type_id', 'no_of_units', 'no_of_requisitions',
    'donor_building_cost', 'donor_tax', 'requisition_raised', 'requisition_area', 'budget_consultancy', 'budget_building', 'budget_tax', 'budget_submitted', 'submitted_budget', 'award_consultancy', 'award_building',
    'award_tax', 'award_material', 'loa_no_services', 'loa_no_material', 'ofm_expected_cost', 'ofm_expected_saving', 'engineering_estimate', 'award_area', 'award_date', 'is_awarded', 'actual_area', 'is_closed', 'paid_till_jun_2026', 'paid_jul_aug_2026', 'paid_aug_services', 'open_tax_pct', 'open_mat_grn', 'open_mat_deesc', 'open_mat_esc', 'open_mat_material', 'open_mat_transport', 'open_mat_gst_pct', 'open_mat_esc_adj', 'open_mat_gst_wh_pct', 'open_mat_tax_pct', 'open_mat_trans_tax_pct', 'paid_aug_ofm', 'open_tax_pct_ofm', 'paid_aug_consultancy', 'open_tax_pct_consultancy', 'solar_requisition', 'solar_awarded', 'solar_build_year_id', 'opening_retention_held', 'opening_consultancy_paid', 'additional_donor_received', 'solar_closed_cost'];
$billFields = array_keys(bill_field_labels());
$advFields = ['invoice_date', 'submission_date', 'issue_date', 'amount', 'opening_recovered'];
$ent = ['project' => $projectFields, 'bill' => $billFields, 'advance' => $advFields,
    'maint_project' => ['budget_category', 'school_ids', 'unit_ids', 'financial_year', 'contractor_name', 'supplier_name', 'pr_date', 'pr_no', 'pr_amount', 'loa_date', 'loa_no', 'award_wo_tax', 'award_tax', 'manual_campus', 'manual_region', 'remarks'],
    'maint_bill' => ['bill_unit_id', 'bill_school_id', 'bill_campus', 'supplier_name', 'ho_receiving_date', 'handover_date', 'invoice_date', 'invoice_ref', 'pr_no', 'submission_date', 'scan_id', 'payment_date', 'amount_paid', 'workdone_amount', 'tax_pct'],
    'opex_claim' => ['staff_name', 'head_name', 'financial_year', 'ho_receiving_date', 'handover_date', 'submission_date', 'scan_id', 'payment_date', 'amount_paid', 'amount', 'recovery_pct', 'pr_no'],
    'opex_advance' => ['staff_name', 'head_name', 'submission_date', 'paid_date', 'amount'],
    'opex_staff' => ['name', 'designation', 'department'],
    'solar_project' => ['unit_id', 'name', 'contractor_name', 'solar_build_year', 'region', 'programme', 'unit_config', 'solar_requisition', 'solar_awarded', 'adv_invoice_date', 'adv_submission_date', 'adv_paid_date', 'adv_amount', 'adv_opening_recovered'],
    'mat_bill' => ['supplier_name', 'ho_receiving_date', 'handover_date', 'invoice_date', 'invoice_ref', 'submission_date', 'scan_id', 'payment_date', 'amount_paid', 'workdone_amount', 'remarks', 'mat_grn_amount', 'mat_deesc_amount', 'mat_esc_amount', 'mat_material_amount', 'mat_transport_amount', 'mat_gst_pct', 'recovery_pct', 'mat_esc_adj', 'mat_gst_wh_pct', 'mat_tax_pct', 'mat_trans_tax_pct'],
    'solar_bill' => ['supplier_name', 'ho_receiving_date', 'handover_date', 'invoice_date', 'invoice_ref', 'submission_date', 'scan_id', 'payment_date', 'amount_paid', 'workdone_amount', 'recovery_pct']];
ob_start(); ?>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Name</th><th>Email</th><th>Username</th><th>Team</th><th>Role</th><th>Active</th><th>Reset password</th><th>Last login</th><th></th></tr></thead><tbody>
<?php foreach ($U as $u): ?><tr><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
<td><?= h($u['full_name']) ?></td><td><?= h($u['email']) ?></td><td class="mono"><?= h($u['username'] ?? '') ?></td><td><?= h($u['team']) ?></td>
<td><select class="search" name="role"><?php foreach (ROLE_LABELS as $k => $l) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></td>
<td><input type="checkbox" name="is_active" value="1"<?= $u['is_active'] ? ' checked' : '' ?>></td>
<td><input class="search" type="password" name="new_password" placeholder="leave blank" autocomplete="new-password" style="width:140px"></td>
<td class="mono" style="font-size:11px"><?= h($u['last_login_at'] ?: '—') ?><?= $u['locked_until'] && strtotime($u['locked_until']) > time() ? ' <span class="stamp stamp-brick">LOCKED</span>' : '' ?></td>
<td><button class="btn sm ghost">Save</button></td></form></tr><?php endforeach; ?>
</tbody></table></div>
<div class="section-title">Add user</div>
<form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="form-grid" style="grid-template-columns:repeat(6,1fr)">
<div class="fld"><label>Full name</label><input name="full_name" required></div><div class="fld"><label>Email</label><input name="email" type="email" required></div><div class="fld"><label>Username (optional)</label><input name="username" pattern="[A-Za-z0-9._-]{3,60}"></div>
<div class="fld"><label>Team</label><input name="team"></div><div class="fld"><label>Role</label><select name="role"><?php foreach (ROLE_LABELS as $k => $l) echo '<option value="' . $k . '"' . ($k === 'viewer' ? ' selected' : '') . '>' . $l . '</option>'; ?></select></div>
<div class="fld"><label>Temporary password (8+)</label><input name="password" type="password" minlength="8" required autocomplete="new-password"></div></div>
<div class="actions" style="margin-top:12px"><button class="btn">Add user</button></div></form>

<div class="section-title">New Projects — also work as Section B (Irfan)</div>
<form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="np_b">
  <p class="muted" style="font-size:12px;margin:0 0 8px">The roles ticked here keep their own rights and also get every Section B right on New Projects: project fields, bills and material bills, advances, payment stages, Statement of Account / IPC sheets, Update last payment status, deleting New Projects bills. Solar, R&amp;M and Opex rights do not change.</p>
  <?php $nb_ = np_b_roles(); foreach (['section_c' => ROLE_LABELS['section_c'] ?? 'Section C', 'section_e' => ROLE_LABELS['section_e'] ?? 'Section E', 'section_a' => ROLE_LABELS['section_a'] ?? 'Section A', 'section_d' => ROLE_LABELS['section_d'] ?? 'Section D', 'section_f' => ROLE_LABELS['section_f'] ?? 'Section F'] as $r_ => $l_): ?>
  <label style="margin-right:18px"><input type="checkbox" name="np_b[]" value="<?= $r_ ?>"<?= in_array($r_, $nb_, true) ? ' checked' : '' ?>> <?= h($l_) ?></label>
  <?php endforeach; ?>
  <div class="actions" style="margin-top:10px"><button class="btn sm">Save</button></div></form>

<div class="section-title">Field rights — who enters each field <span class="muted" style="font-weight:400;font-size:11px">Admin can always edit everything; Viewer can edit nothing</span></div>
<form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="perms">
<div class="grid3">
<?php foreach ($ent as $entity => $fields): ?>
<div><b style="font-size:12.5px"><?= ucfirst(str_replace('_', ' ', $entity)) ?> fields</b><table class="ledger" style="font-size:11.5px"><thead><tr><th>Field</th><th>A</th><th>B</th><th>C</th><th>D</th><th>E</th><th>F</th><th>Admin only</th></tr></thead><tbody>
<?php foreach ($fields as $f): $k = "$entity.$f"; $cur = $perm[$k] ?? ''; ?><tr><td class="mono" style="font-size:10.5px"><?= h($f) ?></td>
<?php foreach (['section_a', 'section_b', 'section_c', 'section_d', 'section_e', 'section_f', ''] as $r): ?><td><input type="radio" name="perm[<?= h($k) ?>]" value="<?= $r ?>"<?= $cur === $r ? ' checked' : '' ?> aria-label="<?= h($f . ' ' . $r) ?>"></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php endforeach; ?></div>
<div class="actions" style="margin-top:12px"><button class="btn" data-confirm="Save the new field rights? They apply immediately to every user.">Save field rights</button></div></form>
<?php render_page('Users & Access', ob_get_clean(), 'Accounts, roles, and Section A–F editing rights');
