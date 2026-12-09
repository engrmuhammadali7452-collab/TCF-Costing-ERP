<?php
/** v2.68.0 — PO & LOA templates (Admin). The wording every new PO / LOA starts with. A document already saved keeps its own wording,
 *  so changing a template never changes an issued PO or LOA. Each save is a new template version. The R&M LOA template is saved from an R&M LOA ("save as standard"), as before. */
require_role('admin');
if (!erp_docs_ready()) { erp_docs_not_ready('PO & LOA Templates'); return; }
$KEYS = ['tpl_po_ofm' => 'OFM Purchase Order', 'tpl_po_solar' => 'Solar Purchase Order', 'tpl_loa_nc' => 'LOA — New Construction (starts from the R&M LOA wording)', 'tpl_loa_solar' => 'LOA — Solar (Hasnain Techno layout)'];
$k = (string)get('t', 'tpl_po_ofm'); if (!isset($KEYS[$k])) $k = 'tpl_po_ofm';
$LABELS = ['title' => 'Title', 'title2' => 'Second line of the title', 'subtitle' => 'Heading under the title', 'strn' => 'TCF STRN & NTN', 'salutation' => 'Salutation', 'intro' => 'Opening sentence',
    'transport_note' => 'Transportation note', 'terms' => 'Terms and conditions — one per line', 'signs' => 'Signatures — one per line: Name | Title', 'note' => 'Note under the signatures',
    'terms_a' => 'Terms before the Award Summary — one per line' . ($k === 'tpl_loa_solar' ? '; {AMOUNT} = total in figures and words' : ''), 'amount_note' => 'Sentence under the Award Summary',
    'terms_b' => 'Terms after the Award Summary — one per line; {DATE} = completion date', 'pay_intro' => 'Mode of payments — opening sentence', 'pay' => 'Mode of payments — one per line',
    'closing' => 'Closing — one per line', 'accept' => 'Acceptance line', 'sign_line' => 'Line under the contractor signature'];
if (is_post() && post('action') === 'save') {
    $v = tpl_save($k, array_intersect_key($_POST, tpl_defaults($k)));
    flash($KEYS[$k] . ' template saved as version ' . $v . '. New documents start from it; documents already saved keep their own wording.'); redirect('templates', ['t' => $k]);
}
if (is_post() && post('action') === 'reset') {
    q('DELETE FROM bill_docs WHERE entity = ? AND ref_id = 0', [$k]); audit('template', 0, 'update', $k, null, 'back to the standard wording');
    flash('Template set back to the standard wording.'); redirect('templates', ['t' => $k]);
}
$T = tpl_get($k); $D0 = tpl_defaults($k);
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px;flex-wrap:wrap"><?php foreach ($KEYS as $kk => $lab) echo '<a class="btn sm' . ($kk === $k ? '' : ' ghost') . '" href="' . h(url('templates', ['t' => $kk])) . '">' . h($lab) . '</a> '; ?>
<span class="muted" style="font-size:12px">R&amp;M LOA: open any R&amp;M project's LOA and tick "save as standard" — as before.</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend><?= h($KEYS[$k]) ?> <span class="muted" style="font-weight:400">— version <?= (int)$T['ver'] ?></span></legend>
<div class="form-grid g4">
<?php foreach ($D0 as $f => $def): if ($f === 'ver') continue; $v = (string)$T[$f]; $big = strlen($def) > 90 || strpos($def, "\n") !== false || in_array($f, ['terms', 'signs', 'terms_a', 'terms_b', 'pay', 'closing', 'note', 'intro'], true); ?>
<div class="fld sd"<?= $big ? ' style="grid-column:1/-1"' : '' ?>><label><?= h($LABELS[$f] ?? $f) ?><?= $v !== $def ? ' <span style="color:#b3261e">· changed</span>' : '' ?></label>
<?php if ($big): ?><textarea name="<?= h($f) ?>" rows="<?= max(2, min(14, substr_count($v, "\n") + 2)) ?>" style="width:100%;font-family:inherit;font-size:12.5px"><?= h($v) ?></textarea><?php else: ?><input type="text" name="<?= h($f) ?>" value="<?= h($v) ?>"><?php endif; ?></div>
<?php endforeach; ?></div>
<div class="actions" style="margin-top:12px"><button class="btn">Save template (version <?= (int)$T['ver'] + 1 ?>)</button></div></fieldset></form>
<form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><button class="btn sm ghost" data-confirm="Set this template back to the standard wording?">Back to the standard wording</button></form>
<?php render_page('PO & LOA Templates', ob_get_clean(), 'The wording every new PO and LOA starts with · documents already made keep their own wording');
