<?php
/**
 * v2.71.0 — Payment certificate and statement of account of a Solar PO bill (or the certificate of a Solar PO advance).
 *   ?id=<solar bill>   bill of a Solar PO (after Amanullah's item details)
 *   ?adv=<solar project of the PO>   the advance of a Solar PO
 * Made by Irfan (Section B) and Admin, as for New Construction. A paid bill: only Admin changes its sheet.
 */
require_once APP_DIR . '/lib/SolarDocs.php';
if (!sp_doc_can()) { flash('The Solar payment certificate and statement are made by Accounts (Section B) and Admin.', 'warn'); redirect('po_receive'); }
$id = (int)get('id', 0); $adv = (int)get('adv', 0);
if ($adv) { $A = sp_adv_spec($adv); if (!$A) { flash('No advance is recorded on this PO.', 'warn'); redirect('po_receive'); }
    $ent = 'sp_adv'; $ref = $adv; $paid = !empty($A['P']['adv_paid_date']); $self = ['adv' => $adv]; $D = $A['D']; $title = 'Advance — PO ' . $D['doc_no']; }
else { $PO = sp_po_of_bill($id); if (!$PO) { flash('This is not a bill of a Solar PO.', 'warn'); redirect('po_receive'); }
    if (po_det_state($PO[0]) !== 'done') { flash('Amanullah has not added the item details of this bill yet.', 'warn'); redirect('po', ['id' => $PO[1]['id']]); }
    $ent = 'sp_bill'; $ref = $id; $Bx = row('SELECT * FROM solar_project_bills WHERE id = ?', [$id]); $paid = !empty($Bx['payment_date']); $self = ['id' => $id]; $D = $PO[1]; $title = $Bx['bill_ref'] . ' · ' . $Bx['erp_no'] . ' — PO ' . $D['doc_no']; }
$locked = $paid && !is_admin();
/* ---------- save */
if (is_post() && post('action') === 'save') {
    if ($locked) { flash('This bill is paid — only Admin can change its sheet.', 'err'); redirect('sp_doc', $self); }
    $mode = post('tax_mode') === 'exc' ? 'exc' : 'inc'; $wp = trim((string)post('wht_pct')) === '' ? null : erp_num(post('wht_pct'));
    if ($mode === 'exc' && ($wp === null || $wp <= 0 || $wp >= 100)) { flash('Type the withholding tax % (exclusive of tax).', 'err'); redirect('sp_doc', $self); }
    $cd = trim((string)post('cert_date')); $cd = $cd !== '' && strtotime($cd) ? date('Y-m-d', strtotime($cd)) : null;
    $v = ['cert_date' => $cd, 'tax_mode' => $mode, 'wht_pct' => $mode === 'exc' ? $wp : null, 'subject' => mb_substr(trim((string)post('subject')), 0, 400), 'title' => mb_substr(trim((string)post('title')), 0, 400)];
    if ($ent === 'sp_bill') foreach ([1, 2] as $i) { $t = mb_substr(trim((string)post('ded' . $i . '_t')), 0, 120); $a = round(erp_num(post('ded' . $i . '_v')), 2); $v['ded' . $i . '_t'] = $a != 0 ? $t : null; $v['ded' . $i . '_v'] = $a != 0 && $t !== '' ? $a : null;
        if ($a != 0 && $t === '') { flash('Type what the other deduction ' . $i . ' is for.', 'err'); redirect('sp_doc', $self); } }
    $old = doc_get($ent, $ref); doc_set($ent, $ref, $v);
    audit($ent === 'sp_adv' ? 'solar_project' : 'solar_bill', $ref, 'update', 'sheet', $old ? json_encode(array_intersect_key($old, $v)) : null, json_encode(array_filter($v, fn($x) => $x !== null && $x !== '')));
    flash('Sheet saved.'); redirect('sp_doc', $self);
}
/* ---------- PDFs */
if (($pdf = (string)get('pdf', '')) !== '') {
    if ($ent === 'sp_adv') { audit('solar_project', $ref, 'update', 'sheet_pdf', null, 'advance_ipc'); pdf_solar_ipc(sp_adv_spec($adv)['ipc']); }
    $SP = sp_bill_specs($id); if (!$SP) { flash('Could not make the sheet.', 'err'); redirect('sp_doc', $self); }
    audit('solar_bill', $id, 'update', 'sheet_pdf', null, $pdf === 'statement' ? 'statement' : 'ipc');
    $pdf === 'statement' ? pdf_solar_statement($SP['statement']) : pdf_solar_ipc($SP['ipc']);
}
$doc = doc_get($ent, $ref);
if ($ent === 'sp_bill') { $SP = sp_bill_specs($id); $I = $SP['ipc']; $F = $SP['F']; } else { $A = sp_adv_spec($adv); $I = $A['ipc']; }
$ro = $locked ? ' disabled' : '';
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('po', ['id' => $D['id']])) ?>">← PO <?= h($D['doc_no']) ?></a><?php if ($ent === 'sp_bill'): ?> <a class="btn sm ghost" href="<?= h(url('sp_bill', ['id' => $id])) ?>">The bill</a><?php endif; ?>
<a class="btn sm" href="<?= h(url('sp_doc', $self + ['pdf' => 'ipc'])) ?>">Download Payment Certificate (PDF)</a><?php if ($ent === 'sp_bill'): ?> <a class="btn sm" href="<?= h(url('sp_doc', $self + ['pdf' => 'statement'])) ?>">Download Statement of Account (PDF)</a><?php endif; ?></div>
<?php if ($locked): ?><div class="flash warn">Paid — the sheet is locked. The PDFs can still be downloaded.</div><?php endif; ?>
<form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<b>What is typed on the sheet</b> <span class="muted">— everything else comes from the bill<?= $ent === 'sp_bill' ? ', the PO items and the advance' : ' and the PO' ?>.</span>
<div class="form-grid g4" style="margin-top:8px">
<div class="fld sd"><label>Certificate date</label><input type="date" name="cert_date" value="<?= h((string)($doc['cert_date'] ?? date('Y-m-d'))) ?>"<?= $ro ?>></div>
<div class="fld sd" style="grid-column:span 2"><label>Tax</label><div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;padding-top:4px">
<label style="display:inline-flex;gap:5px;align-items:center;font-size:13px"><input type="radio" style="width:auto" name="tax_mode" value="inc"<?= ($doc['tax_mode'] ?? 'inc') !== 'exc' ? ' checked' : '' ?><?= $ro ?>> Inclusive of govt. tax — nothing deducted</label>
<label style="display:inline-flex;gap:5px;align-items:center;font-size:13px"><input type="radio" style="width:auto" name="tax_mode" value="exc"<?= ($doc['tax_mode'] ?? '') === 'exc' ? ' checked' : '' ?><?= $ro ?>> Exclusive — deduct withholding tax @</label>
<input type="text" name="wht_pct" value="<?= h(isset($doc['wht_pct']) ? erp_qty_txt($doc['wht_pct']) : '') ?>" class="mono" style="width:60px;text-align:right" placeholder="%" aria-label="Withholding tax %"<?= $ro ?>> %</div></div>
<?php if ($ent === 'sp_bill'): foreach ([1, 2] as $i): ?>
<div class="fld sd"><label>Other deduction <?= $i ?> — what for (optional)</label><input type="text" name="ded<?= $i ?>_t" value="<?= h((string)($doc['ded' . $i . '_t'] ?? '')) ?>"<?= $ro ?>></div>
<div class="fld sd"><label>Other deduction <?= $i ?> — amount</label><input type="text" name="ded<?= $i ?>_v" value="<?= h(isset($doc['ded' . $i . '_v']) ? number_format((float)$doc['ded' . $i . '_v'], 2, '.', '') : '') ?>" class="mono"<?= $ro ?>></div>
<?php endforeach; endif; ?>
<div class="fld" style="grid-column:span 2"><label>Heading (blank = from the PO)</label><textarea name="title" rows="2" style="width:100%" placeholder="<?= h($I['title']) ?>"<?= $ro ?>><?= h((string)($doc['title'] ?? '')) ?></textarea></div>
<div class="fld" style="grid-column:span 2"><label>Subject (blank = from the PO)</label><textarea name="subject" rows="2" style="width:100%" placeholder="<?= h($I['subject']) ?>"<?= $ro ?>><?= h((string)($doc['subject'] ?? '')) ?></textarea></div>
</div><?php if (!$locked): ?><div class="actions" style="margin-top:8px"><button class="btn">Save sheet</button></div><?php endif; ?></form>
<div class="section-title">Payment certificate — figures</div>
<?php $lines = [['A.', 'Awarded Amount (PO amount)', $I['awarded']]];
if (!empty($I['advline'])) $lines[] = ['B.', $I['advline'][0], $I['advline'][1]];
else { foreach ($I['rows'] as $r) $lines[] = ['', $r[0] . ' · ' . ($r[1] ?: '—') . ' · Unit ' . ($r[2] ?: '—') . ' · School ' . ($r[3] ?: '—'), $r[4]]; $lines[] = ['B.', 'Total Value of Work Done', $I['wd']]; }
foreach ($I['ded'] as $x) $lines[] = ['', $x[0], -$x[1]];
$lines[] = ['C', 'Total Deduction', -$I['tded']]; $lines[] = ['D', 'Amount Payable (B-C) ' . $I['taxnote'], $I['pay']];
echo ledger([['', 0], ['', 1], ['Rs', 2, 'money']], $lines, '', false); ?>
<p class="muted" style="font-size:11.5px">RUPEES: <?= h(amount_words((float)$I['pay'])) ?>. Signatures as on the Solar template: Manager Accounts (Engg), Manager Solar (Engg), Sr. Manager C &amp; B (Engg), SPM (Engg), D.M P&amp;P, HOD/VP.</p>
<?php if ($ent === 'sp_bill'): $St = $SP['statement']; ?>
<div class="section-title">Statement of account — summary</div>
<?= ledger([['', 0], ['', 1], ['Rs', 2, 'money']], array_map(fn($r) => [$r[0], $r[1], $r[2]], $St['summary']), '', false) ?>
<?= ledger(array_map(fn($h, $i) => [$h, $i, $i > 2 && $i < 9 ? 'money' : null], $St['thead'], array_keys($St['thead'])), $St['trows'], 'No bills.', false) ?>
<?php endif; ?>
<?php render_page($ent === 'sp_adv' ? 'Solar Advance — Payment Certificate' : 'Solar Bill — Payment Certificate & Statement', ob_get_clean(), $title);
