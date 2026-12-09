<?php
/** Solar Only project bill (Solar Bill 01 / Solar Final). HO / Handover = C; the rest = B. */
$id = (int)get('id', 0);
$B = $id ? row('SELECT * FROM solar_project_bills WHERE id = ?', [$id]) : null;
if ($id && !$B) { flash('Bill not found.', 'err'); redirect('solar_list'); }
$pid = $B ? (int)$B['solar_project_id'] : (int)get('project', 0); $type = $B ? $B['bill_type'] : (string)get('type', '');
$SCH = null;   // bill started from an existing school (Solar Dashboard, part B): its bill project is opened when the first bill is saved
if (!$B && !$pid && ($sch = (int)get('school', 0))) {
    $SCH = row('SELECT * FROM solar_schools WHERE id = ?', [$sch]);
    if (!$SCH) { flash('School not found.', 'err'); redirect('solar'); }
    $pid = solar_ex_project($sch);
    if ($pid) $SCH = null;
}
$P = $SCH ? ['id' => 0, 'name' => $SCH['school'] . ' — existing school (Unit ' . $SCH['unit_id'] . ')', 'contractor_name' => $SCH['vendor']] : row('SELECT id, name, contractor_name FROM solar_projects WHERE id = ?', [$pid]);
if (!$P || !in_array($type, ['solar', 'solar_final'], true)) { flash('Choose a solar project first.', 'err'); redirect('solar_list'); }
$NEWQ = $SCH ? ['school' => (int)$SCH['id'], 'type' => $type] : ['project' => $pid, 'type' => $type];
$fields = ['ho_receiving_date' => 'date', 'handover_date' => 'date', 'invoice_date' => 'date', 'invoice_ref' => 'text', 'submission_date' => 'date', 'scan_id' => 'text', 'payment_date' => 'date', 'amount_paid' => 'money', 'workdone_amount' => 'money'];
if ($type === 'solar') $fields['recovery_pct'] = 'pct';
$labels = bill_field_labels() + ['recovery_pct' => 'Solar Advance Recovery %'];
$POL = $B ? po_link_of_sp((int)$B['id']) : null;   // v2.71.0: a bill of a Solar PO — its amount comes from Abbas's receipt and Amanullah's items (changed on the PO page)
if ($POL) $GLOBALS['FIELD_DENY']['solar_bill'] = ['workdone_amount', 'recovery_pct'];
$canWrite = in_array(role(), ['admin', 'section_b', 'section_c', 'section_f'], true);
if (bill_lock($B)) $canWrite = false;
bill_return_handle('solar_bill', $B, 'solar_bill', 'sp_bill');
if (!$B && !can_create_bill('solar_only')) { flash('Only the person who enters the HO Receiving date can add a solar bill.', 'warn'); redirect($SCH ? 'solar_existing' : 'sp_project', $SCH ? [] : ['id' => $pid]); }
$SC = solar_cons('sp', $pid); $scMulti = count($SC) >= 2;   // several solar contractors: one Solar Bill 01 and one Solar Final for each; the bill number is the contractor's number
$usedSeq = array_map('intval', array_column(rows('SELECT seq_no FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = ?', [$pid, $type]), 'seq_no'));
$freeSeq = array_values(array_diff(range(1, max(1, count($SC))), $usedSeq));
if (!$B && !$freeSeq) { flash('This bill already exists' . ($scMulti ? ' for every contractor.' : '.'), 'warn'); redirect('sp_project', ['id' => $pid]); }
$billCon = $B ? (trim((string)$B['supplier_name']) ?: ($scMulti ? ($SC[(int)$B['seq_no'] - 1]['contractor_name'] ?? '') : (string)($P['contractor_name'] ?? ''))) : '';
if (is_post() && post('action') === 'delete' && can_delete_bill('solar_only', $type, $B)) { audit('solar_bill', $id, 'delete', null, $B['bill_ref'], null); q('DELETE FROM solar_project_bills WHERE id=?', [$id]); recalc_solar_project($pid); flash('Bill deleted.'); redirect('sp_project', ['id' => $pid]); }
if (is_post() && post('action') === 'save' && $canWrite) {
    $vals = []; $err = [];
    foreach ($fields as $f => $t) { if (!can_edit('solar_bill', $f) || !array_key_exists($f, $_POST)) continue; [$ok, $v] = parse_input(post($f), $t); if (!$ok) $err[] = $labels[$f] ?? $f; else $vals[$f] = $v; }
    if ($err) { flash('Please check: ' . implode(', ', $err), 'err'); redirect('sp_bill', $B ? ['id' => $id] : $NEWQ); }
    if ($POL && !empty($vals['handover_date']) && empty($B['handover_date']) && po_det_state($POL) !== 'done') { flash('Not saved: the PO items of this bill are not ticked yet, so it cannot go to Accounts.', 'err'); redirect('sp_bill', ['id' => $id]); }   // v2.71.0
    if (array_key_exists('invoice_ref', $vals) && ($dup = invoice_dup('solar_project_bills', 'solar_project_id', $pid, $type, $vals['invoice_ref'], (int)($B['id'] ?? 0)))) {
        flash('Not saved: Invoice # "' . $vals['invoice_ref'] . '" is already used on ' . $dup . ' of this project.', 'err'); redirect('sp_bill', $B ? ['id' => $id] : $NEWQ); }
    if (!$B && $SCH) { $pid = solar_ex_project((int)$SCH['id'], true); if (!$pid) { flash('Could not open the bill project of this school.', 'err'); redirect('solar'); } }   // first bill of an existing school
    if (!$B) {
        $sq = 1;
        if ($scMulti) { $sq = (int)post('seq', 0);
            if (!in_array($sq, $freeSeq, true)) { flash('Choose the Solar Contractor — whose bill this is.', 'err'); redirect('sp_bill', $NEWQ); }
            $vals['supplier_name'] = $SC[$sq - 1]['contractor_name']; }
        $ref = ($type === 'solar' ? 'Solar 01' : 'Solar Final') . ($sq > 1 ? ' (C' . $sq . ')' : ''); $cols = array_keys(array_filter($vals, fn($v) => $v !== null));
        q('INSERT INTO solar_project_bills (solar_project_id, bill_type, seq_no, bill_ref' . ($cols ? ',' . implode(',', $cols) : '') . ', created_by) VALUES (?,?,?,?' . str_repeat(',?', count($cols)) . ',?)', array_merge([$pid, $type, $sq, $ref], array_map(fn($c) => $vals[$c], $cols), [uid()]));
        $id = (int)db()->lastInsertId(); audit('solar_bill', $id, 'create', null, null, $ref); }
    else foreach ($vals as $f => $v) { $o = $B[$f]; if (($o === null && $v === null) || ($o !== null && $v !== null && (is_numeric($o) && is_numeric($v) ? abs((float)$o - (float)$v) < 0.00005 : (string)$o === (string)$v))) continue;
        q("UPDATE solar_project_bills SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]); audit('solar_bill', $id, 'update', $f, $o, $v); }
    recalc_solar_project($pid); flash('Bill saved.');
    erp_fill_missing();
    if ($m = payment_notify('solar_bill', (int)$id)) flash($m, strpos($m, 'sent to') !== false ? 'ok' : 'warn');
    redirect('sp_project', ['id' => $pid]);
}
ob_start(); echo bill_lock_note(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h($SCH ? url('solar_existing', ['xq' => (string)$SCH['unit_id'], 'xaw' => 'all']) : url('sp_project', ['id' => $pid])) ?>"><?= $SCH ? '← Back to existing schools' : '← Back to project' ?></a>
<?php if ($POL): ?><a class="btn sm ghost" href="<?= h(url('po', ['id' => $POL['doc_id']])) ?>">The PO of this bill</a><?php if (sp_doc_can() && po_det_state($POL) === 'done'): ?> <a class="btn sm" href="<?= h(url('sp_doc', ['id' => $B['id']])) ?>">Payment certificate &amp; statement of account</a><?php endif; ?><?php endif; ?></div>
<?php if ($POL): ?><div class="flash <?= po_det_state($POL) === 'done' ? '' : 'warn' ?>" style="margin-bottom:10px">Bill of a Solar PO. Its amount is the amount Abbas received<?= po_det_state($POL) === 'done' ? ', matched with the PO items' : ' — <b>its PO items are not ticked yet</b>' ?>. The amount and advance % are changed on the PO page.</div><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><fieldset><legend><?= $type === 'solar' ? 'Solar Bill 01' : 'Solar Final Bill (recovers the remaining advance)' ?></legend><?php if (!empty($B['erp_no'])): ?><div class="flash" style="margin:0 0 10px;display:inline-block">Engineering Ref Code <b class="mono"><?= h($B['erp_no']) ?></b></div><?php endif; ?>
<div class="form-grid g4">
<?php if ($scMulti && !$B) { echo '<div class="fld sc"><label>Solar Contractor — whose bill is this?</label><select name="seq">'; foreach ($SC as $i_ => $c_) if (in_array($i_ + 1, $freeSeq, true)) echo '<option value="' . ($i_ + 1) . '">' . h($c_['contractor_name']) . '</option>'; echo '</select></div>'; }
else echo calc_field('Solar Contractor' . ($scMulti ? '' : ' (from the project)'), $B ? ($billCon !== '' ? $billCon : '— not typed on the project yet') : (($P['contractor_name'] ?? '') !== '' ? (string)$P['contractor_name'] : '— not typed on the project yet')); ?>
<?php foreach ($fields as $f => $t) echo field('solar_bill', $f, $labels[$f] ?? $f, $B[$f] ?? null, $t); ?>
<?= calc_field('Advance deduction (auto)', $B ? rs($B['adv_deduction']) : '—') ?><?= calc_field('Net payable (auto)', $B ? rs($B['net_payable']) : '—') ?><?= calc_field('Stage (auto)', (string)($B['stage'] ?? '—')) ?>
</div><?php if ($canWrite): ?><div class="actions" style="margin-top:12px"><button class="btn">Save bill</button></div><?php endif; ?></fieldset></form>
<?= bill_return_box('solar_bill', $B, 'solar_bill') ?>
<?php if (can_delete_bill('solar_only', $type, $B)): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm danger" data-confirm="Delete this bill?">Delete bill</button></form><?php endif;
render_page(($type === 'solar' ? 'Solar Bill 01' : 'Solar Final') . ' — ' . $P['name'], ob_get_clean());
