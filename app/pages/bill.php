<?php
/** Add or edit one bill (any type). Replaces one bill block of the Excel Data sheet. */
$types = bill_types();
$labels = bill_field_labels();
$id = (int)get('id', 0);
$B = $id ? row('SELECT * FROM bills WHERE id = ?', [$id]) : null;
if ($id && !$B) { flash('Bill not found.', 'err'); redirect('bills'); }
$pid = $B ? (int)$B['project_id'] : (int)get('project', 0);
$type = $B ? $B['bill_type'] : (string)get('type', '');
$P = row('SELECT id, name, non_budgeted, ofm_from_services FROM projects WHERE id = ?', [$pid]);
if (!$P || !isset($types[$type])) { flash('Choose a project and bill type first.', 'err'); redirect('projects'); }
$T = $types[$type];
$isSolar = in_array($type, ['solar', 'solar_final'], true);   // solar bills live in the Solar section
$BACK = ['id' => $pid, 'tab' => 'bills'] + ($isSolar ? ['sec' => 'solar'] : []);
if (!$B && !empty($P['non_budgeted']) && $type !== 'consultancy') { flash('This is a Non-budgeted (Pitchlist) project — only Consultancy bills can be added.', 'warn'); redirect('project', $BACK); }
$ENT = in_array($type, ['solar', 'solar_final'], true) ? 'solar_bill' : (in_array($type, ['material', 'ofm'], true) ? 'mat_bill' : 'bill');   // solar = F; material/OFM HO + Handover = D
$fieldType = function ($f) {
    if (substr($f, -5) === '_date') return 'date';
    if (in_array($f, ['workdone_amount', 'tax_amount', 'apm_verified_amount', 'ho_verified_amount', 'ofm_deduct'], true)) return 'money';
    if ($f === 'qty_mt') return 'qty';
    if ($f === 'recovery_pct' || $f === 'tax_pct' || (strncmp($f, 'mat_', 4) === 0 && substr($f, -4) === '_pct')) return 'pct';
    if (strncmp($f, 'mat_', 4) === 0) return 'money';
    if ($f === 'amount_paid') return 'money';
    if ($f === 'remarks') return 'remark';
    return 'text';
};
$canWrite = in_array(role(), ['admin', 'section_b', 'section_c', 'section_d', 'section_f'], true) || (np_b() && !in_array($type, ['solar', 'solar_final'], true));
if (bill_lock($B)) $canWrite = false;
bill_return_handle('bill', $B, $ENT, 'bill');
$MAT = $T['mat_fields'] ?? [];   // material bills: memo-style details (Section B)
$HASPO = in_array($type, ['running', 'escalation', 'final', 'retention', 'material'], true);   // v2.64.0: any number of P.O's on the bill (shown on the Statement of Account and the IPC)
$canExtra = $canWrite && np_b();   // P.O lines and material lines: Section B (New Projects team) and Admin
$ST = !$isSolar && st_applies('np', $type);   // v2.65.0: SRB / PRA sales tax calculation on this bill type
$stMode = $ST && (st_on($B) || st_default_on($B));   // the bill uses it: Workdone / Tax % are worked out from the Sales tax box
if ($ST && $B && is_post() && post('action') === 'st_approve' && is_admin()) { flash(st_approve('np', (int)$B['id']) ? 'Sales tax treatment approved.' : 'Nothing to approve.'); redirect('bill', ['id' => $B['id']]); }
if (in_array($type, ['running', 'final'], true)) stages_ensure($pid);   // every project has the standard stages
$STG = in_array($type, ['running', 'final'], true) ? rows('SELECT s.*, b.bill_ref FROM project_stages s LEFT JOIN bills b ON b.id = s.bill_id WHERE s.project_id = ? ORDER BY s.sort_no, s.id', [$pid]) : [];   // payment stages of the project
$stMine = isset($B['id']) ? array_sum(array_map(fn($s) => (int)$s['bill_id'] === (int)$B['id'] ? (float)$s['amount'] : 0, $STG)) : 0;

$SC = $isSolar ? solar_cons('np', $pid) : []; $scMulti = count($SC) >= 2; $scNames = array_column($SC, 'contractor_name');   // the project has several solar contractors
// next sequence for a new bill
$existing = array_map('intval', array_column(rows('SELECT seq_no FROM bills WHERE project_id = ? AND bill_type = ?', [$pid, $type]), 'seq_no'));
$taxLock = tax_locked($B);
if (!$B) {
    if (!can_create_bill('np', $type)) { flash('Only the person who enters the HO Receiving date can add this bill.', 'warn'); redirect('project', $BACK); }
    $max = ($type === 'solar_final' && $scMulti) ? count($SC) : (!empty($T['single']) ? 1 : ($T['max'] ?? 99));   // consultancy: 6 standard ones + any number of extra ones (Architectural Works, other)
    $free = array_values(array_diff(range(1, $max), $existing));
    if (!$free) { flash('All ' . $T['label'] . ' slots are used for this project.', 'warn'); redirect('project', $BACK); }
    $seq = in_array((int)get('seq', 0), $free, true) ? (int)get('seq') : ($type === 'consultancy' ? $free[0] : max($existing ? max($existing) + 1 : 1, $free[0]));
    $consNext = max(CONSULT_FIXED_MAX, $existing ? max($existing) : 0) + 1;   // seq of the next extra consultancy bill
    if (!in_array($seq, $free, true)) $seq = $free[0];
} else $seq = (int)$B['seq_no'];

if (is_post() && post('action') === 'delete' && can_delete_bill('np', $type, $B)) {
    audit('bill', $id, 'delete', null, $B['bill_ref'], null);
    q('UPDATE project_stages SET bill_id = NULL WHERE bill_id = ?', [$id]);   // its stages are free again: not billed
    q('DELETE FROM bills WHERE id = ?', [$id]);
    q("DELETE FROM bill_docs WHERE entity = 'np_bill' AND ref_id = ?", [$id]);   // its Statement / IPC edits
    q('DELETE FROM bill_po WHERE bill_id = ?', [$id]); q('DELETE FROM bill_mat_items WHERE bill_id = ?', [$id]);   // its P.O lines and material lines
    recalc_project_advances($pid);   // advance recovered and material lines follow the bills left
    flash($B['bill_ref'] . ' deleted' . (!empty($B['payment_date']) ? ' (it was Paid — the statement, advance and reports now leave it out)' : '') . '.');
    redirect('project', $BACK);
}

if (is_post() && post('action') === 'save' && $canWrite) {
    $vals = []; $errors = [];
    foreach (array_merge($T['fields'], $MAT) as $f) {
        if (!can_edit($ENT, $f) || !array_key_exists($f, $_POST)) continue;
        if ($f === 'tax_amount' || ($f === 'tax_pct' && $taxLock)) continue;   // tax amount is never typed; old typed tax stays locked
        $ft = $fieldType($f);
        if ($ft === 'remark') { $v = trim((string)post($f)); $vals[$f] = in_array($v, WorkbookImporter::REMARKS, true) ? $v : null; continue; }
        [$ok, $v] = parse_input(post($f), $ft);
        if (!$ok) $errors[] = $labels[$f]; else $vals[$f] = $v;
    }
    $consRef = null;   // name of an extra consultancy bill (Architectural Works / typed)
    if (!$B && $type === 'consultancy') {
        $sp = (string)post('seq', (string)$seq);
        if (isset(CONSULT_EXTRA[$sp])) {
            $nm = $sp === 'arch' ? CONSULT_EXTRA['arch'] : trim((string)post('cons_name', ''));
            if ($nm === '') $errors[] = 'the name of the consultancy (type it next to "Other consultancy")';
            else { $seq = $consNext; $consRef = consult_extra_ref($pid, $nm); }
        } else { $s = (int)$sp; if (in_array($s, array_diff(range(1, CONSULT_FIXED_MAX), $existing), true)) $seq = $s; }
    }
    if ($B && $type === 'consultancy' && (int)$B['seq_no'] > CONSULT_FIXED_MAX && (is_admin() || can_create_bill('np', $type)) && trim((string)post('cons_name', '')) !== '') {   // rename an extra consultancy bill
        $nn = mb_substr(trim(preg_replace('/\s+/', ' ', (string)post('cons_name'))), 0, 40);
        if ($nn !== $B['bill_ref']) {
            if (val("SELECT 1 FROM bills WHERE project_id = ? AND bill_type = 'consultancy' AND LOWER(bill_ref) = LOWER(?) AND id <> ?", [$pid, $nn, $id])) $errors[] = 'the consultancy name ("' . $nn . '" is already used on this project)';
            else { q('UPDATE bills SET bill_ref = ?, updated_by = ? WHERE id = ?', [$nn, uid(), $id]); audit('bill', $id, 'update', 'bill_ref', $B['bill_ref'], $nn); $renamed = $nn; }
        }
    }
    if ($scMulti && $type === 'solar_final' && !$B) {   // one Solar Final per contractor: the bill number is the contractor's number
        $s = (int)post('seq', 0);
        if (!in_array($s, $free, true)) $errors[] = 'the Solar Contractor (choose whose Final Bill this is)';
        else { $seq = $s; $vals['supplier_name'] = $SC[$seq - 1]['contractor_name']; }
    }
    if ($scMulti && $type === 'solar' && (array_key_exists('supplier_name', $vals) || !$B)) {   // the bill must be for one of the project's solar contractors (whoever adds the bill chooses)
        $want = !$B ? (string)post('sc_pick', '') : (string)($vals['supplier_name'] ?? '');
        $pick = null; foreach ($scNames as $nm) if (solar_same_name($nm, $want)) $pick = $nm;
        if ($pick === null) $errors[] = 'the Solar Contractor (choose one of the contractors of this project)'; else $vals['supplier_name'] = $pick;
    }
    if ($errors) { flash('Please check: ' . implode(', ', $errors), 'err'); redirect('bill', $B ? ['id' => $id] : ['project' => $pid, 'type' => $type]); }
    if (array_key_exists('invoice_ref', $vals) && ($dup = invoice_dup('bills', 'project_id', $pid, $type, $vals['invoice_ref'], (int)($B['id'] ?? 0)))) {
        flash('Not saved: Invoice # "' . $vals['invoice_ref'] . '" is already used on ' . $dup . ' of this project (same bill type). Check the invoice number.', 'err');
        redirect('bill', $B ? ['id' => $id] : ['project' => $pid, 'type' => $type]);
    }
    if (!empty($vals['supplier_name'])) contractor_remember($vals['supplier_name'], $type === 'consultancy' ? 'Consultant' : ($isSolar ? 'Contractor' : 'Supplier'));
    $merged = array_merge($B ?? [], $vals);
    if (!empty($merged['payment_date']) && !empty($merged['invoice_date']) && $merged['payment_date'] < $merged['invoice_date']) flash('Note: payment date is earlier than the invoice date.', 'warn');
    $stTick = $STG && post('stages_shown') === '1' && can_edit($ENT, 'workdone_amount') && array_filter((array)($_POST['stages'] ?? []));
    $stRun = fn(int $bid): string => ($ST && isset($_POST['st']['shown'])) ? st_apply('np', $bid, (array)$_POST['st'], (bool)$stTick) : '';   // sales tax box
    if (!$B) {
        $cols = array_keys(array_filter($vals, fn($v) => $v !== null));
        $ref = $consRef ?? bill_ref($type, $seq);
        q('INSERT INTO bills (project_id, bill_type, seq_no, bill_ref' . ($cols ? ',' . implode(',', $cols) : '') . ', created_by) VALUES (?,?,?,?' . str_repeat(',?', count($cols)) . ',?)',
            array_merge([$pid, $type, $seq, $ref], array_map(fn($c) => $vals[$c], $cols), [uid()]));
        $id = (int)db()->lastInsertId();
        audit('bill', $id, 'create', null, null, $ref);
        foreach ($cols as $c) audit('bill', $id, 'update', $c, null, $vals[$c]);
        if ($canExtra && $HASPO && post('po_shown') === '1') bill_pos_save($id, (array)($_POST['po'] ?? []));

        flash($ref . ' added.'); if (($sm_ = $stRun($id)) !== '') flash(trim($sm_), str_contains($sm_, 'not applied') ? 'warn' : 'ok');
    } else {
        $n = 0;
        foreach ($vals as $f => $v) {
            $o = $B[$f];
            $same = ($o === null && $v === null) || ($o !== null && $v !== null && (is_numeric($o) && is_numeric($v) ? abs((float)$o - (float)$v) < 0.005 : (string)$o === (string)$v));
            if ($same) continue;
            q("UPDATE bills SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]);
            audit('bill', $id, 'update', $f, $o, $v); $n++;
        }
        $nx = ($canExtra && $HASPO && post('po_shown') === '1') ? bill_pos_save((int)$id, (array)($_POST['po'] ?? [])) : 0;   // P.O lines
        $nm = 0;   // material lines removed in v2.65.3 (old format)
        $msg = array_filter([$n ? "$n field(s)" : '', $nx ? "$nx P.O line(s)" : '', $nm ? "$nm material line(s)" : '']);
        if (!empty($renamed)) $msg[] = 'name (now "' . $renamed . '")';
        $sm_ = $stRun((int)$id);
        if ($msg || $sm_ === '') flash($msg ? implode(', ', $msg) . ' saved.' : 'Nothing changed.', $msg ? 'ok' : 'warn');
        if ($sm_ !== '') flash(trim($sm_), str_contains($sm_, 'not applied') ? 'warn' : 'ok');
    }
    $wd0_ = val('SELECT workdone_amount FROM bills WHERE id = ?', [$id]);
    if ($STG && post('stages_shown') === '1' && can_edit($ENT, 'workdone_amount')) {   // stages ticked on the bill -> Workdone = their total
        $stSum = stages_apply((int)$id, $pid, (array)($_POST['stages'] ?? []));
        if ($stSum > 0) flash('Workdone is ' . rs($stSum) . ' — the total of the stages ticked.');
    }
    if (!$taxLock && in_array('tax_pct', $T['fields'], true)) q('UPDATE bills SET tax_amount = ROUND(IFNULL(workdone_amount,0) * IFNULL(tax_pct,0), 2) WHERE id = ?', [$id]);
    if ($ST && abs((float)val('SELECT workdone_amount FROM bills WHERE id = ?', [$id]) - (float)$wd0_) > 0.004) q('UPDATE bills SET st_gross = NULL, st_method = IF(st_auth IS NULL, NULL, \'S\'), st_ok_by = NULL, st_ok_at = NULL WHERE id = ? AND st_auth IS NOT NULL', [$id]);   // stages changed the basic amount: approval again
    recalc_project_advances($pid);
    erp_fill_missing();
    if ($m = payment_notify('bill', (int)$id)) flash($m, strpos($m, 'sent to') !== false ? 'ok' : 'warn');
    $ref = val('SELECT invoice_ref FROM bills WHERE id = ?', [$id]);
    if ($ref) {
        $dups = rows('SELECT b.bill_ref, p.name FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.invoice_ref = ? AND b.id <> ?', [$ref, $id]);
        if ($dups) flash('Invoice Ref "' . $ref . '" is also used on: ' . implode('; ', array_map(fn($d) => $d['name'] . ' ' . $d['bill_ref'], $dups)), 'warn');
    }
    redirect('bill', ['id' => $id]);
}

$B = $B ?: ['bill_ref' => bill_ref($type, $seq), 'stage' => null];
[$ai, $ah] = isset($B['id']) ? bill_aging($B) : [null, null];
ob_start(); echo bill_lock_note(); ?>
<div class="legend-keys"><span class="k-a">Section A enters</span><span class="k-b">Section B enters</span><span class="k-c">Calculated automatically</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend><?= h(!isset($B['id']) && $type === 'consultancy' ? 'New consultancy bill' : $B['bill_ref']) ?> · <?= h($T['label']) ?></legend>
<?php if (!isset($B['id']) && $type === 'consultancy'): ?>
  <div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:12px"><div class="fld" style="min-width:300px"><label>Consultancy bill</label><select name="seq" id="consSel">
  <?php foreach ($T['names'] as $i => $nm) if ($i < CONSULT_FIXED_MAX && !in_array($i + 1, $existing, true)) echo '<option value="' . ($i + 1) . '"' . ($seq === $i + 1 ? ' selected' : '') . '>' . h($nm) . '</option>';
  foreach (CONSULT_EXTRA as $k_ => $nm) echo '<option value="' . $k_ . '"' . (count(array_diff(range(1, CONSULT_FIXED_MAX), $existing)) === 0 && $k_ === 'arch' ? ' selected' : '') . '>' . h($nm) . '</option>'; ?></select></div>
  <div class="fld" id="consNm" style="min-width:300px;display:none"><label>Name of the consultancy (e.g. MEP Design, Supervision)</label><input type="text" name="cons_name" maxlength="34"></div></div>
  <script>(function(){var s=document.getElementById('consSel'),n=document.getElementById('consNm');function f(){n.style.display=s.value==='other'?'':'none';}s.addEventListener('change',f);f();})();</script>
<?php elseif ($type === 'consultancy' && (int)$B['seq_no'] > CONSULT_FIXED_MAX && (is_admin() || can_create_bill('np', $type)) && $canWrite): ?>
  <div class="fld" style="max-width:360px;margin-bottom:12px"><label>Consultancy name (change it here)</label><input type="text" name="cons_name" maxlength="40" value="<?= h($B['bill_ref']) ?>"></div>
<?php endif; ?>
<?php if (!empty($B['erp_no'])): ?><div class="flash" style="margin:0 0 10px;display:inline-block">Engineering Ref Code <b class="mono"><?= h($B['erp_no']) ?></b></div><?php endif; ?>
<div class="form-grid g4">
<?php [$partyLabel, $partyName] = party_for($type, proj_parties('np', $pid), ($scMulti && $type === 'solar_final') ? ($B['supplier_name'] ?? null) : null);
if ($scMulti && $type === 'solar_final' && !isset($B['id'])) {   // new Solar Final: choose the contractor
    echo '<div class="fld sc"><label>Solar Contractor — whose Final Bill is this?</label><select name="seq">';
    foreach ($SC as $i_ => $c_) if (in_array($i_ + 1, $free, true)) echo '<option value="' . ($i_ + 1) . '"' . ($seq === $i_ + 1 ? ' selected' : '') . '>' . h($c_['contractor_name']) . '</option>';
    echo '</select></div>';
} elseif (!in_array('supplier_name', $T['fields'], true)) echo calc_field($partyLabel . ' (from the project)', $partyName !== '' ? $partyName : '— not typed on the project yet');
foreach ($T['fields'] as $f) {
    $ft = $fieldType($f);
    if ($f === 'supplier_name' && $scMulti && !isset($B['id'])) { echo '<div class="fld sc"><label>Solar Contractor — whose bill is this?</label><select name="sc_pick"><option value="">— choose —</option>'; foreach ($scNames as $nm_) echo '<option value="' . h($nm_) . '">' . h($nm_) . '</option>'; echo '</select></div>'; continue; }
    if ($f === 'supplier_name' && $scMulti) { $cur_ = null; foreach ($scNames as $nm_) if (solar_same_name($nm_, $B[$f] ?? '')) $cur_ = $nm_; echo field($ENT, $f, 'Solar Contractor — whose bill is this?', $cur_, 'select', array_combine($scNames, $scNames)); continue; }
    if ($f === 'supplier_name') { echo field($ENT, $f, $partyLabel . ' name', ($B[$f] ?? null) ?: ($isSolar && $partyName !== '' ? $partyName : null), 'text'); continue; }   // OFM / Consultancy: typed on the bill; Solar: filled from the Solar Contractor
    if ($f === 'tax_amount') { echo calc_field($taxLock ? 'Tax Amount (old bill — typed, locked)' : 'Tax Amount (auto = Workdone × Tax %)', isset($B['id']) ? rs($B['tax_amount']) : '—'); continue; }
    if ($f === 'tax_pct' && $taxLock) { echo calc_field('Tax %', 'not used — old bill with typed tax'); continue; }
    if ($f === 'ofm_deduct') {   // OFM steel cut from the contractor: only on projects where the steel is deducted from the services contract
        if (empty($P['ofm_from_services']) && ($B[$f] ?? null) === null) continue;
        echo field($ENT, $f, $labels[$f], $B[$f] ?? null, 'money');
        $ob_ = (float)val("SELECT IFNULL(SUM(workdone_amount),0) FROM bills WHERE project_id = ? AND bill_type = 'ofm'", [$pid]);
        $oc_ = (float)val("SELECT IFNULL(SUM(ofm_deduct),0) FROM bills WHERE project_id = ? AND bill_type IN ('running','escalation','final') AND id <> ?", [$pid, (int)($B['id'] ?? 0)]);
        echo calc_field('OFM steel bought − cut on other bills = still to cut', rs($ob_) . ' − ' . rs($oc_) . ' = ' . rs($ob_ - $oc_));
        continue;
    }
    if ($f === 'workdone_amount' && $MAT) continue;   // material bills: no typed Workdone — the bill value is Invoice with GST (calculated)
    if ($stMode && $f === 'workdone_amount') { echo calc_field('Workdone = Basic amount (from the Sales tax box)', isset($B['id']) ? rs($B['workdone_amount'], 2) : '—'); continue; }
    if ($stMode && $f === 'tax_pct') { echo calc_field('Tax % (from the Sales tax box)', isset($B['id']) && $B['tax_pct'] !== null ? st_pct_txt((float)$B['tax_pct']) : '—'); continue; }
    if ($f === 'workdone_amount' && $stMine > 0) { echo calc_field('Workdone Amount (auto = stages ticked below)', rs($B['workdone_amount'], 2)); continue; }
    if ($ft === 'remark') echo field($ENT, $f, $labels[$f], $B[$f] ?? null, 'select', array_combine(WorkbookImporter::REMARKS, WorkbookImporter::REMARKS));
    else echo field($ENT, $f, $labels[$f], $B[$f] ?? null, $ft);
}
if (in_array('tax_amount', $T['fields'], true)) echo calc_field('Total (Workdone + Tax)', isset($B['id']) ? rs($B['total_amount']) : '—');
if ($MAT) {
    $hasD = mat_has_details($B);
    foreach ($MAT as $f) {
        $v = $B[$f] ?? null;
        if ($v === null && !$hasD && isset(MAT_DEFAULTS[$f]) && can_edit($ENT, $f)) $v = MAT_DEFAULTS[$f];   // usual rates, can be changed on every bill
        echo field($ENT, $f, $f === 'recovery_pct' ? 'Advance Recovery % (blank = 0)' : $labels[$f], $v, $fieldType($f));
    }
    echo calc_field('Invoice with GST (auto)', isset($B['workdone_amount']) ? rs($B['workdone_amount'], 2) : '—');
    echo calc_field('Net Amount payable (auto)', $hasD ? rs($B['mat_net_amount'] ?? null, 2) : '—');
}
echo calc_field('Stage', $B['stage'] ?? '—');
echo calc_field('Aging from invoice (WD)', $ai === null ? '—' : (string)$ai);
echo calc_field('Aging from HO receiving (WD)', $ah === null ? '—' : (string)$ah);
?>
</div>
<?php if ($ST): ?><?= st_box_html('np', $pid, isset($B['id']) ? $B : null, $canWrite && can_edit($ENT, 'workdone_amount'), $stMine > 0) ?><?php endif; ?>
<?php if ($STG && isset($B['id'])): $canTick = can_edit($ENT, 'workdone_amount'); ?>
<div style="margin-top:14px"><b style="font-size:13px">Stages billed with this bill</b> <span class="muted" style="font-size:11.5px">— tick the stage(s) this bill is for and press Save; the Workdone Amount fills by itself. Stages and amounts are entered on the <a href="<?= h(url('project', ['id' => $pid, 'tab' => 'stages'])) ?>">project's Stages tab</a>.</span>
<?php if ($canTick): ?><input type="hidden" name="stages_shown" value="1"><?php endif; ?>
<?php if (!array_filter($STG, fn($s) => (float)$s['amount'] > 0)): ?><div class="flash warn" style="margin:8px 0 0">The stages of this project have no amounts yet, so ticking them cannot fill the Workdone. Type the stage amounts on the project's Stages tab first; until then type the Workdone Amount above.</div><?php endif; ?>
<div class="panel scrollx" style="margin-top:6px"><table class="ledger"><thead><tr><th style="width:40px"></th><th style="width:40px">#</th><th>Stage</th><th class="num" style="width:150px">Amount (Rs)</th><th style="width:110px">Billed in</th></tr></thead><tbody>
<?php foreach ($STG as $s): $mine = (int)$s['bill_id'] === (int)$B['id']; $other = $s['bill_id'] && !$mine; ?>
<tr><td><input type="checkbox" name="stages[]" value="<?= (int)$s['id'] ?>"<?= $mine ? ' checked' : '' ?><?= $other || !$canTick ? ' disabled' : '' ?>></td><td><?= (int)$s['sort_no'] ?></td><td><?= h($s['stage_name']) ?></td><td class="num"><?= rs($s['amount']) ?></td><td><?= $mine ? '<b>this bill</b>' : h($s['bill_ref'] ?? '—') ?></td></tr>
<?php endforeach; ?>
<tr class="total"><td colspan="3">Ticked for this bill</td><td class="num"><?= rs($stMine) ?></td><td></td></tr></tbody></table></div></div>
<?php elseif (in_array($type, ['running', 'final'], true) && isset($B['id'])): ?><p class="muted" style="font-size:11.5px;margin:10px 0 0">No payment stages are entered for this project yet (project → Stages tab). Until then the Workdone Amount is typed here.</p>
<?php endif; ?>
<?php if ($MAT):
    $mc = $hasD ? mat_calc($B) : null;
    $matAdv = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'material'", [$pid]);
    $pc = fn($v) => rtrim(rtrim(number_format((float)$v * 100, 2, '.', ''), '0'), '.') . '%'; ?>
<p class="muted" style="font-size:11.5px;margin:10px 0 0">Material advance of this project: <?= $matAdv ? 'Rs ' . rs($matAdv['amount']) . ' · recovered ' . rs($matAdv['recovered_amount']) . ' · balance ' . rs($matAdv['pending_amount']) : 'none entered' ?>
 — entered on the <a href="<?= h(url('project', ['id' => $pid, 'tab' => 'advances'])) ?>">project's Advances tab</a>. It is deducted here by the Recovery % and never more than the balance.</p>
<?php if ($hasD): ?>
<div class="panel scrollx" style="margin-top:12px;max-width:640px"><table class="ledger"><thead><tr><th></th><th>Working (calculated automatically)</th><th class="num">Amount (Rs)</th></tr></thead><tbody>
<?php if ($mc['grn_net'] !== null): ?><tr><td></td><td>GRN Amount <?= rs($B['mat_grn_amount'], 2) ?> less De-Escalation <?= rs($B['mat_deesc_amount'] ?? 0, 2) ?></td><td class="num"><?= rs($mc['grn_net'], 2) ?></td></tr><?php endif; ?>
<tr><td></td><td>Material <?= rs($B['mat_material_amount'] ?? 0, 2) ?> + Transportation <?= rs($B['mat_transport_amount'] ?? 0, 2) ?> + GST <?= $pc($B['mat_gst_pct'] ?? 0) ?> <?= rs($mc['gst'], 2) ?></td><td class="num"></td></tr>
<tr><td><b>A</b></td><td><b>Invoice Amount with GST</b></td><td class="num"><b><?= rs($mc['invoice'], 2) ?></b></td></tr>
<tr><td><b>B</b></td><td>Less: Mobilization Advance (<?= $pc($B['recovery_pct'] ?? 0) ?>)</td><td class="num"><?= rs(-$mc['adv'], 2) ?></td></tr>
<tr><td></td><td>Less: Adj. of Escalation / Savings</td><td class="num"><?= rs(-(float)($B['mat_esc_adj'] ?? 0), 2) ?></td></tr>
<tr><td><b>C</b></td><td><b>Amount Payable</b></td><td class="num"><b><?= rs($mc['payable'], 2) ?></b></td></tr>
<tr><td><b>D</b></td><td>Less: GST withheld (<?= $pc($B['mat_gst_wh_pct'] ?? 0) ?> of GST)</td><td class="num"><?= rs(-$mc['gst_wh'], 2) ?></td></tr>
<tr><td><b>E</b></td><td>Less: Tax <?= $pc($B['mat_tax_pct'] ?? 0) ?> on material + GST (Rs <?= rs((float)($B['mat_material_amount'] ?? 0) + $mc['gst'], 2) ?>)</td><td class="num"><?= rs(-$mc['tax_mat'], 2) ?></td></tr>
<tr><td></td><td>Less: Tax <?= $pc($B['mat_trans_tax_pct'] ?? 0) ?> on transportation (Rs <?= rs($B['mat_transport_amount'] ?? 0, 2) ?>)</td><td class="num"><?= rs(-$mc['tax_trans'], 2) ?></td></tr>
<tr class="total"><td><b>F</b></td><td>NET AMOUNT PAYABLE</td><td class="num"><?= rs($mc['net'], 2) ?></td></tr>
</tbody></table></div>
<?php else: ?><p class="muted" style="font-size:11.5px;margin:6px 0 0">Type the Material and Transportation amounts and press Save — GST, Invoice with GST, deductions and Net Amount are then calculated. Old bills keep their earlier amount until these are typed.</p>
<?php endif; ?>
<?php endif; ?>
<?php if ($HASPO): $PO = bill_pos((int)($B['id'] ?? 0)); $poRows = $PO; if ($canExtra) for ($i_ = 0; $i_ < 3; $i_++) $poRows[] = ['id' => 0, 'po_no' => '', 'wh_no' => '', 'po_date' => null, 'amount' => null]; ?>
<div style="margin-top:16px"><b style="font-size:13px">P.O's of this bill</b> <span class="muted" style="font-size:11.5px">— type as many P.O's as the bill has, each with its W.H # (warehouse number). All of them print on the Statement of Account and the IPC. Three more blank rows come after each save.</span>
<?php if ($canExtra): ?><input type="hidden" name="po_shown" value="1"><?php endif; ?>
<div class="panel scrollx" style="margin-top:6px;max-width:900px"><table class="ledger"><thead><tr><th style="width:34px">#</th><th>P.O #</th><th style="width:150px">W.H # (warehouse)</th><th style="width:160px">P.O Date</th><th class="num" style="width:170px">P.O Amount (Rs)</th><th style="width:64px">Remove</th></tr></thead><tbody>
<?php foreach ($poRows as $i_ => $r_): $new_ = !(int)$r_['id']; $ro_ = $canExtra ? '' : ' readonly'; ?><tr><td><?= $i_ + 1 ?><input type="hidden" name="po[<?= $i_ ?>][id]" value="<?= (int)$r_['id'] ?>"></td>
<td><input type="text" maxlength="60" style="width:100%" class="mono" name="po[<?= $i_ ?>][no]" value="<?= h($r_['po_no']) ?>"<?= $ro_ ?> placeholder="<?= $new_ ? 'P.O number' : '' ?>"></td>
<td><input type="text" maxlength="40" style="width:140px" class="mono" name="po[<?= $i_ ?>][wh]" value="<?= h((string)($r_['wh_no'] ?? '')) ?>"<?= $ro_ ?> placeholder="<?= $new_ ? 'W.H number' : '' ?>"></td>
<td><input type="date" name="po[<?= $i_ ?>][date]" value="<?= h((string)$r_['po_date']) ?>"<?= $ro_ ?>></td>
<td class="num"><input type="text" class="mono" inputmode="decimal" style="width:150px;text-align:right" name="po[<?= $i_ ?>][amount]" value="<?= $r_['amount'] !== null ? h(number_format((float)$r_['amount'], 2)) : '' ?>"<?= $ro_ ?>></td>
<td><?= $new_ || !$canExtra ? '' : '<input type="checkbox" name="po[' . $i_ . '][del]" value="1">' ?></td></tr><?php endforeach; ?>
<?php if ($PO): ?><tr class="total"><td colspan="4"><?= count($PO) ?> P.O(s)</td><td class="num"><?= rs(array_sum(array_map(fn($r) => (float)$r['amount'], $PO))) ?></td><td></td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>
</fieldset>
<div class="actions">
  <?php if ($canWrite): ?><button class="btn"><?= isset($B['id']) ? 'Save bill' : 'Add bill' ?></button><?php endif; ?>
  <a class="btn ghost" href="<?= h(url('project', $BACK)) ?>"><?= $isSolar ? 'Back to solar project' : 'Back to project' ?></a>
</div>
</form>
<?php if (isset($B['id']) && doc_can_edit('np') && in_array($type, ['running', 'escalation', 'final', 'retention', 'material'], true)): ?><div class="actions no-print" style="margin-top:12px"><a class="btn ghost" href="<?= h(url('bill_doc', ['k' => 'np', 'id' => $B['id']])) ?>"><?= $type === 'material' ? 'Material IPC — edit / download PDF' : 'Statement of Account &amp; IPC — edit / download PDF' ?></a></div><?php endif; ?>
<?php if ($ST && isset($B['id']) && is_admin() && st_on($B) && empty($B['st_ok_at'])): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="st_approve"><button class="btn">Approve the sales tax treatment</button> <span class="muted" style="font-size:12px"><?= h($B['st_auth'] . ' · ' . (ST_REG[$B['st_reg']] ?? '') . ' · ' . ($B['st_method'] === 'R' ? 'Reverse' : 'Straight')) ?></span></form><?php endif; ?>
<?= bill_return_box('bill', $B, $ENT) ?>
<?php if (can_delete_bill('np', $type, $B) && isset($B['id'])): ?>
<form method="post" style="margin-top:24px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm danger" data-confirm="Delete <?= h($B['bill_ref']) ?>?<?= !empty($B['payment_date']) ? ' This bill is PAID — it will be removed from the Statement of Account, the advance recovery and all reports. This is recorded in the audit log.' : '' ?>">Delete bill</button></form>
<?php endif;
render_page($B['bill_ref'] . ' — ' . $P['name'], ob_get_clean(), $T['label'] . ' · stage updates automatically from the dates you enter');
