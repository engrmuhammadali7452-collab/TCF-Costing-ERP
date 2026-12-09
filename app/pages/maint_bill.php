<?php
/** Add or edit one maintenance bill. HO Receiving / Handover = Section C; the rest = Section E. */
$id = (int)get('id', 0);
$B = $id ? row('SELECT * FROM maint_bills WHERE id = ?', [$id]) : null;
if ($id && !$B) { flash('Bill not found.', 'err'); redirect('maint_projects'); }
$pid = $B ? (int)$B['maint_project_id'] : (int)get('project', 0);
$type = $B ? $B['bill_type'] : (string)get('type', '');
$T = ['running' => ['Running Bill', 'RB'], 'final' => ['Final Bill', 'FINAL'], 'material' => ['Material Bill', 'MRB'], 'ofm' => ['OFM Bill', 'OFM'], 'consultancy' => ['Consultancy Bill', 'CB'], 'solar_maint' => ['Solar Maintenance Bill', 'SM']];
$P = row('SELECT id, campus, pr_no, budget_category FROM maint_projects WHERE id = ?', [$pid]);
if (!$P || !isset($T[$type])) { flash('Choose a project and bill type first.', 'err'); redirect('maint_projects'); }
if (!$B && (($type === 'consultancy' && stripos((string)$P['budget_category'], 'special') === false) || ($type === 'solar_maint' && stripos((string)$P['budget_category'], 'solar') === false))) {
    flash($type === 'consultancy' ? 'Consultancy bills are only for Special Projects.' : 'Solar maintenance bills are only for the Solar maintenance head.', 'warn'); redirect('maint_project', ['id' => $pid]); }
$fields = ['ho_receiving_date' => 'date', 'handover_date' => 'date', 'invoice_date' => 'date', 'invoice_ref' => 'text', 'submission_date' => 'date', 'scan_id' => 'text', 'payment_date' => 'date', 'amount_paid' => 'money', 'workdone_amount' => 'money'];
if (in_array($type, ['running', 'final', 'solar_maint'], true)) { $fields['tax_pct'] = 'pct'; $fields['tax_amount'] = 'money'; }
if ($type === 'consultancy') $fields = ['pr_no' => 'text'] + $fields;
if (ofm_ready() && in_array($type, ['running', 'final'], true)) { $fields['ofm_deduct'] = 'money'; $fields['ofm_note'] = 'text'; }   // v2.66.0 OFM material recovered from this bill (Ammad)
if ($type === 'ofm' || $type === 'consultancy') $fields = ['supplier_name' => 'text'] + $fields;
$isFund = (bool)(int)val('SELECT is_fund FROM maint_projects WHERE id = ?', [$pid]);   // head-only project: the bill says which campus it is for
if ($isFund) $fields = ['bill_unit_id' => 'text', 'bill_school_id' => 'text', 'bill_campus' => 'text', 'pr_no' => 'text'] + $fields;
$labels = bill_field_labels();
$labels['bill_unit_id'] = 'Unit ID'; $labels['bill_school_id'] = 'School ID'; $labels['bill_campus'] = 'Campus name (blank = from the Unit / School ID)';
[$partyLabel, $partyName] = party_for($type, proj_parties('rm', $pid));
$labels['supplier_name'] = $partyLabel . ' name'; $labels['pr_no'] = 'PR No.';
$labels['tax_pct'] = 'Tax % (blank = no tax)';
$OFX = ofm_ready() ? ofm_ledger($pid) : null;
$labels['ofm_deduct'] = 'OFM deduction (Rs, after tax)' . ($OFX ? ' — suggested ' . number_format(ofm_suggest($OFX, $B)) : '');
$labels['ofm_note'] = 'OFM note (e.g. why less is deducted)';
$canWrite = in_array(role(), ['admin', 'section_c', 'section_e'], true);
if (bill_lock($B)) $canWrite = false;
bill_return_handle('maint_bill', $B, 'maint_bill', 'maint_bill');
$taxLock = tax_locked($B);
$ST = st_applies('rm', $type);   // v2.65.0: SRB / PRA sales tax calculation (R&M Running / Final bills)
$stMode = $ST && (st_on($B) || st_default_on($B));
if ($ST && $B && is_post() && post('action') === 'st_approve' && is_admin()) { flash(st_approve('rm', (int)$B['id']) ? 'Sales tax treatment approved.' : 'Nothing to approve.'); redirect('maint_bill', ['id' => $B['id']]); }
if (!$B) {
    if (!can_create_bill('rm')) { flash('Only the person who enters the HO Receiving date can add an R&M bill.', 'warn'); redirect('maint_project', ['id' => $pid]); }
    $used = array_map('intval', array_column(rows('SELECT seq_no FROM maint_bills WHERE maint_project_id = ? AND bill_type = ?', [$pid, $type]), 'seq_no'));
    if ($type === 'final' && $used) { flash('This project already has a Final bill.', 'warn'); redirect('maint_project', ['id' => $pid]); }
    $seq = $used ? max($used) + 1 : 1;
} else $seq = (int)$B['seq_no'];
if (is_post() && post('action') === 'delete' && can_delete_bill('rm', $type, $B)) {
    audit('maint_bill', $id, 'delete', null, $B['bill_ref'], null); q('DELETE FROM maint_bills WHERE id = ?', [$id]); maint_fund_sync($pid);
    flash($B['bill_ref'] . ' deleted.'); redirect('maint_project', ['id' => $pid]);
}
if (is_post() && post('action') === 'save' && $canWrite) {
    $vals = []; $err = [];
    foreach ($fields as $f => $t) { if (!can_edit('maint_bill', $f) || !array_key_exists($f, $_POST)) continue; if ($f === 'tax_amount' || ($f === 'tax_pct' && $taxLock)) continue; [$ok, $v] = parse_input(post($f), $t); if (!$ok) $err[] = $labels[$f] ?? $f; else $vals[$f] = $v; }
    if ($err) { flash('Please check: ' . implode(', ', $err), 'err'); redirect('maint_bill', $B ? ['id' => $id] : ['project' => $pid, 'type' => $type]); }
    if ($isFund && (array_key_exists('bill_unit_id', $vals) || array_key_exists('bill_school_id', $vals)) && empty($vals['bill_campus']) && (array_key_exists('bill_campus', $vals) || empty($B['bill_campus']))) {   // campus name from the Campus List
        $u = $vals['bill_unit_id'] ?? ($B['bill_unit_id'] ?? null); $sc = $vals['bill_school_id'] ?? ($B['bill_school_id'] ?? null); $c = null;
        foreach (split_ids((string)$u) as $x) { $c = row('SELECT * FROM maint_campuses WHERE unit_id = ? LIMIT 1', [$x]); if ($c) break; }
        if (!$c) foreach (split_ids((string)$sc) as $x) { $c = row('SELECT * FROM maint_campuses WHERE school_id = ? LIMIT 1', [$x]); if ($c) break; }
        if ($c) { $vals['bill_campus'] = $c['campus']; if (empty($u) && !empty($c['unit_id'])) $vals['bill_unit_id'] = (string)$c['unit_id']; if (empty($sc) && !empty($c['school_id'])) $vals['bill_school_id'] = (string)$c['school_id']; }
    }
    if (array_key_exists('invoice_ref', $vals) && ($dup = invoice_dup('maint_bills', 'maint_project_id', $pid, $type, $vals['invoice_ref'], (int)($B['id'] ?? 0)))) {
        flash('Not saved: Invoice # "' . $vals['invoice_ref'] . '" is already used on ' . $dup . ' of this project (same bill type). Check the invoice number.', 'err');
        redirect('maint_bill', $B ? ['id' => $id] : ['project' => $pid, 'type' => $type]); }
    if (!$B) {
        $ref = $type === 'final' ? 'FINAL' : $T[$type][1] . ' ' . sprintf('%02d', $seq);
        $cols = array_keys(array_filter($vals, fn($v) => $v !== null));
        q('INSERT INTO maint_bills (maint_project_id, bill_type, seq_no, bill_ref' . ($cols ? ',' . implode(',', $cols) : '') . ', created_by) VALUES (?,?,?,?' . str_repeat(',?', count($cols)) . ',?)',
            array_merge([$pid, $type, $seq, $ref], array_map(fn($c) => $vals[$c], $cols), [uid()]));
        $id = (int)db()->lastInsertId(); audit('maint_bill', $id, 'create', null, null, $ref);
        foreach ($cols as $c) audit('maint_bill', $id, 'update', $c, null, $vals[$c]);
        flash($ref . ' added.');
        $sm_ = ($ST && isset($_POST['st']['shown'])) ? st_apply('rm', (int)$id, (array)$_POST['st']) : ''; if ($sm_ !== '') flash(trim($sm_), str_contains($sm_, 'not applied') ? 'warn' : 'ok');
    } else {
        $n = 0;
        foreach ($vals as $f => $v) { $o = $B[$f]; if (($o === null && $v === null) || ($o !== null && $v !== null && (is_numeric($o) && is_numeric($v) ? abs((float)$o - (float)$v) < 0.005 : (string)$o === (string)$v))) continue;
            q("UPDATE maint_bills SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]); audit('maint_bill', $id, 'update', $f, $o, $v); $n++; }
        $sm_ = ($ST && isset($_POST['st']['shown'])) ? st_apply('rm', (int)$id, (array)$_POST['st']) : '';   // sales tax box
        if ($n || $sm_ === '') flash($n ? "$n field(s) saved." : 'Nothing changed.', $n ? 'ok' : 'warn');
        if ($sm_ !== '') flash(trim($sm_), str_contains($sm_, 'not applied') ? 'warn' : 'ok');
    }
    if (!$taxLock && isset($fields['tax_pct']) && empty(doc_get('rm_bill', (int)$id)['tax_own'])) q('UPDATE maint_bills SET tax_amount = ROUND(IFNULL(workdone_amount,0) * IFNULL(tax_pct,0), 2) WHERE id = ?', [$id]);
    erp_fill_missing(); maint_fund_sync($pid);
    if ($m = payment_notify('maint_bill', (int)$id)) flash($m, strpos($m, 'sent to') !== false ? 'ok' : 'warn');
    $ref = val('SELECT invoice_ref FROM maint_bills WHERE id = ?', [$id]);
    if ($ref && (int)val('SELECT COUNT(*) FROM maint_bills WHERE invoice_ref = ?', [$ref]) > 1) flash('Warning: invoice ref ' . $ref . ' is used on another maintenance bill.', 'warn');
    if (ofm_ready() && in_array($type, ['running', 'final'], true) && ($ox_ = ofm_ledger($pid))) { $nb_ = row('SELECT * FROM maint_bills WHERE id = ?', [$id]); $sg_ = ofm_suggest($ox_, $nb_); $od_ = (float)($nb_['ofm_deduct'] ?? 0);
        if ($sg_ - $od_ > 0.5 && trim((string)$nb_['ofm_note']) === '') flash('OFM: Rs ' . number_format($sg_ - $od_) . ' less than the balance is deducted on this bill — please write the reason in "OFM note".', 'warn');
        if ($type === 'final' && $ox_['bal'] > 0.5) flash('OFM: Rs ' . number_format($ox_['bal']) . ' is still not recovered from the contractor on this project.', 'warn'); }
    redirect('maint_project', ['id' => $pid]);
}
ob_start(); echo bill_lock_note(); if (ofm_ready() && in_array($type, ['running', 'final', 'ofm'], true)) echo ofm_box_html($pid, $B); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('maint_project', ['id' => $pid])) ?>">← Back to project</a></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend><?= h($B['bill_ref'] ?? ($type === 'final' ? 'FINAL' : $T[$type][1] . ' ' . sprintf('%02d', $seq))) ?> <span class="muted" style="font-weight:400">orange = Section C, teal = Section E</span></legend><?php if (!empty($B['erp_no'])): ?><div class="flash" style="margin:0 0 10px;display:inline-block">Engineering Ref Code <b class="mono"><?= h($B['erp_no']) ?></b></div><?php endif; ?>
<div class="form-grid g4">
<?php if (!isset($fields['supplier_name'])) echo calc_field($partyLabel . ' (from the project)', $partyName !== '' ? $partyName : '— not typed on the project yet');
foreach ($fields as $f => $t) {
    if ($f === 'supplier_name') { echo field('maint_bill', $f, $labels[$f], $B[$f] ?? null, $t); continue; }   // typed on the bill
    if ($f === 'tax_amount') { echo calc_field($taxLock ? 'Tax Amount (old bill — typed, locked)' : (isset($B['id']) && !empty(doc_get('rm_bill', (int)$B['id'])['tax_own']) ? 'Tax Amount (as the IPC — set on the sheet page)' : 'Tax Amount (auto = Workdone × Tax %)'), isset($B['id']) ? rs($B['tax_amount']) : '—'); continue; }
    if ($f === 'tax_pct' && $taxLock) { echo calc_field('Tax %', 'not used — old bill with typed tax'); continue; }
    if ($stMode && $f === 'workdone_amount') { echo calc_field('Workdone = Basic amount (from the Sales tax box)', isset($B['id']) ? rs($B['workdone_amount'], 2) : '—'); continue; }
    if ($stMode && $f === 'tax_pct') { echo calc_field('Tax % (from the Sales tax box)', isset($B['id']) && $B['tax_pct'] !== null ? st_pct_txt((float)$B['tax_pct']) : '—'); continue; }
    echo field('maint_bill', $f, $labels[$f] ?? $f, $B[$f] ?? null, $t); } ?>
<?= calc_field('Total (auto)', $B ? rs($B['total_amount']) : '—') ?><?= calc_field('Stage (auto)', (string)($B['stage'] ?? '—')) ?>
</div><?php if ($ST) echo st_box_html('rm', $pid, isset($B['id']) ? $B : null, $canWrite && can_edit('maint_bill', 'workdone_amount')); ?>
<?php if ($canWrite): ?><div class="actions" style="margin-top:12px"><button class="btn">Save bill</button></div><?php endif; ?></fieldset></form>
<?php if ($ST && isset($B['id']) && is_admin() && st_on($B) && empty($B['st_ok_at'])): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="st_approve"><button class="btn">Approve the sales tax treatment</button> <span class="muted" style="font-size:12px"><?= h($B['st_auth'] . ' · ' . (ST_REG[$B['st_reg']] ?? '') . ' · ' . ($B['st_method'] === 'R' ? 'Reverse' : 'Straight')) ?></span></form><?php endif; ?>
<?php if (!empty($B['id']) && doc_can_edit('rm') && in_array($type, ['running', 'final'], true)): ?><div class="actions no-print" style="margin-top:12px"><a class="btn ghost" href="<?= h(url('bill_doc', ['k' => 'rm', 'id' => $B['id']])) ?>">IPC (Certificate of Payment) — edit / download PDF</a></div><?php endif; ?>
<?= bill_return_box('maint_bill', $B, 'maint_bill') ?>
<?php if (can_delete_bill('rm', $type, $B)): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm danger" data-confirm="Delete this bill?">Delete bill</button></form><?php endif;
render_page($T[$type][0] . ' — ' . ($P['campus'] ?: $P['pr_no']), ob_get_clean());
