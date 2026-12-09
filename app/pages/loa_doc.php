<?php
/** v2.68.0 — Letter of Award for New Construction (made by Abbas, Section C) or Solar (made by Amanullah, Section F); Admin can make both.
 *  New Construction: the R&M LOA layout, filled from the project (Services or Material Supply award). Solar: the Hasnain Techno layout.
 *  LOA No. follows the ERP No. pattern (2627-NC-LOA-001 / 2627-SOL-LOA-001) and can be typed over. A change after saving makes a new revision. */
if (!erp_docs_ready()) { erp_docs_not_ready('Letter of Award'); return; }
if (!erp_doc_can_view()) redirect('dashboard');
$id = (int)get('id', 0);
$D = $id ? erp_doc($id) : null;
if ($id && (!$D || !in_array($D['doc_type'], ['loa_nc', 'loa_solar'], true))) { flash('LOA not found.', 'err'); redirect('loa_nc'); }
$type = $D ? (string)$D['doc_type'] : ((string)get('new') === 'loa_solar' ? 'loa_solar' : 'loa_nc');
$sol = $type === 'loa_solar'; $listPage = $sol ? 'loa_solar' : 'loa_nc';
$can = erp_doc_can_make($type);
$pid = $D ? (int)$D['project_id'] : (int)get('project', 0);
$P = $pid ? row('SELECT * FROM projects WHERE id = ?', [$pid]) : null;
$part = $D ? (string)($D['d']['part'] ?? 'services') : ((string)get('part') === 'material' ? 'material' : 'services');

if (!$D && !$sol && !$P) {   // New Construction: choose the project and the award first
    if (!$can) { flash('New Construction LOAs are made by Abbas (Section C) and Admin.', 'warn'); redirect($listPage); }
    $PR = rows("SELECT p.id, p.unit_id, p.name, p.award_material, ly.value fy FROM projects p LEFT JOIN lookups ly ON ly.id = p.build_year_id WHERE p.non_budgeted = 0 AND p.is_awarded = 1 ORDER BY ly.sort_order DESC, p.name");
    ob_start(); ?>
<form method="get" class="panel pad" style="max-width:760px"><input type="hidden" name="p" value="loa_doc"><input type="hidden" name="new" value="loa_nc">
<div class="fld"><label>Awarded New Construction project</label><select name="project" required><option value="">— choose —</option>
<?php foreach ($PR as $r) echo '<option value="' . (int)$r['id'] . '">' . h(($r['unit_id'] ? $r['unit_id'] . ' · ' : '') . $r['name'] . ($r['fy'] ? ' (' . $r['fy'] . ')' : '') . ((float)$r['award_material'] > 0 ? ' · 2 LOA' : '')) . '</option>'; ?></select></div>
<div class="fld" style="margin-top:8px"><label>Award</label><select name="part"><option value="services">Building works (Services) — Building awarded + tax</option><option value="material">Material Supply (2 LOA projects) — Material Supply awarded</option></select></div>
<div class="actions" style="margin-top:10px"><button class="btn">Continue</button> <a class="btn ghost" href="<?= h(url($listPage)) ?>">Cancel</a></div></form>
<?php render_page('New LOA — New Construction', ob_get_clean(), 'Step 1 of 2 — choose the project'); return;
}
$T = tpl_get(ERP_DOC_TYPES[$type]['tpl']);
if ($D) $d = $D['d'];
elseif ($sol) $d = ['title' => $T['title'], 'subtitle' => $T['subtitle'], 'contractor' => '', 'dear' => '', 'intro' => $T['intro'], 'terms_a' => $T['terms_a'], 'amount_note' => $T['amount_note'], 'terms_b' => $T['terms_b'],
                    'pay' => $T['pay'], 'closing' => $T['closing'], 'signs' => $T['signs'], 'accept' => $T['accept'], 'sign_line' => $T['sign_line'], 'completion_date' => '', 'job' => 'install', 'rows' => [], 'tpl_ver' => (int)$T['ver']];
else $d = nc_loa_auto($P, $part);
if (!$D && !$can) { flash(($sol ? 'Solar LOAs are made by Amanullah (Section F)' : 'New Construction LOAs are made by Abbas (Section C)') . ' and Admin.', 'warn'); redirect($listPage); }
$edit = $can && (!$D || (get('edit') && $D['status'] !== 'cancelled'));

if (is_post() && post('action') === 'save' && $can && (!$D || $D['status'] !== 'cancelled')) {
    $txt = fn($k, $max = 400) => substr(trim(str_replace("\r", '', (string)post($k, ''))), 0, $max);
    $no = $txt('doc_no', 60); $err = [];
    if ($sol) {
        $nd = []; foreach (['title', 'subtitle', 'contractor', 'dear', 'accept', 'sign_line'] as $k) $nd[$k] = $txt($k, 200);
        foreach (['intro', 'terms_a', 'amount_note', 'terms_b', 'pay', 'closing', 'signs'] as $k) $nd[$k] = $txt($k, 8000);
        $nd['completion_date'] = strtotime($txt('completion_date', 10)) ? date('Y-m-d', strtotime($txt('completion_date', 10))) : '';
        $nd['job'] = post('job') === 'repair' ? 'repair' : 'install'; $nd['rows'] = [];
        foreach ((array)($_POST['rw_campus'] ?? []) as $i => $c) { $c = substr(trim((string)$c), 0, 300); $am = erp_num($_POST['rw_amount'][$i] ?? '');
            if ($c === '' && $am == 0.0) continue;
            $cdt = trim((string)($_POST['rw_completion'][$i] ?? ''));
            $nd['rows'][] = ['work' => substr(trim((string)($_POST['rw_work'][$i] ?? '')), 0, 120), 'campus' => $c, 'area' => substr(trim((string)($_POST['rw_area'][$i] ?? '')), 0, 120), 'kw' => erp_num($_POST['rw_kw'][$i] ?? ''), 'amount' => $am, 'completion' => strtotime($cdt) ? date('Y-m-d', strtotime($cdt)) : '']; }
        $nd['tpl_ver'] = (int)($d['tpl_ver'] ?? $T['ver']);
        $amount = loa_solar_total($nd); $party = $nd['contractor'];
        if (!$nd['rows']) $err[] = 'Add at least one site to the Award Summary.';
    } else {
        $nd = ['part' => $part]; foreach (NC_LOA_FIELDS as $k => [$lab, $t]) { $v = $txt($k, $t === 'area' ? 8000 : 400); if ($t === 'date') $v = strtotime($v) ? date('Y-m-d', strtotime($v)) : ''; $nd[$k] = $v; }
        $nd['project_loa_no'] = (string)($d['project_loa_no'] ?? ''); $nd['tpl_ver'] = (int)($d['tpl_ver'] ?? $T['ver']); $nd['rows'] = [];
        foreach ((array)($_POST['rw'] ?? []) as $r) { if (!is_array($r)) continue; $row = [];
            foreach (['region', 'area', 'location', 'campus', 'category', 'school', 'unit'] as $c) $row[$c] = substr(trim(str_replace("\r", '', (string)($r[$c] ?? ''))), 0, 400);
            $row['amount'] = erp_num($r['amount'] ?? ''); if (implode('', array_slice($row, 0, 7)) === '' && $row['amount'] == 0.0) continue; $nd['rows'][] = $row; }
        $amount = array_sum(array_map(fn($r) => (float)$r['amount'], $nd['rows'])); $party = $nd['contractor'];
        if (!$nd['rows']) $err[] = 'The Award Summary has no row.';
    }
    if ($no === '') $err[] = 'LOA No. is empty.';
    elseif (val('SELECT COUNT(*) FROM erp_docs WHERE doc_type = ? AND doc_no = ? AND id <> ?', [$type, $no, $D ? (int)$D['id'] : 0])) $err[] = 'LOA No. ' . $no . ' is already used.';
    if (trim((string)$party) === '') $err[] = 'Contractor is empty.';
    $date = $txt('doc_date', 10); if (!strtotime($date)) $err[] = 'LOA Date is not a date.';
    if ($err) { flash(implode(' ', $err), 'err'); $d = $nd; $postedNo = $no; $postedDate = $date; $edit = true; }
    else {
        $newId = erp_doc_save($D, $type, ['doc_no' => $no, 'doc_date' => date('Y-m-d', strtotime($date)), 'project_id' => $P ? (int)$P['id'] : null, 'party' => $party, 'amount' => $amount,
            'budget_class' => $sol ? ($nd['job'] === 'repair' ? 'OPEX' : 'CAPEX') : 'CAPEX', 'material' => $sol ? ($nd['job'] === 'repair' ? 'Solar Repair & Maintenance' : 'Solar New Installation') : ($part === 'material' ? 'Material Supply' : 'Building works'), 'tpl_ver' => (int)$nd['tpl_ver']], $nd);
        flash($D ? 'LOA saved.' : 'LOA ' . $no . ' saved.'); redirect('loa_doc', ['id' => $newId]);
    }
}
if (is_post() && $D && post('action') === 'cancel' && $can && $D['status'] !== 'cancelled') {
    $note = substr(trim((string)post('note')), 0, 255); if ($note === '') { flash('Type the reason for cancelling.', 'err'); redirect('loa_doc', ['id' => $D['id']]); }
    q("UPDATE erp_docs SET status = 'cancelled', closed_note = ?, updated_by = ?, updated_at = NOW() WHERE id = ?", [$note, uid(), $D['id']]);
    audit('erp_doc', (int)$D['id'], 'update', 'status', $D['status'], 'cancelled — ' . $note); flash('LOA cancelled. It stays in the list, marked Cancelled.'); redirect('loa_doc', ['id' => $D['id']]);
}
if ($D && get('pdf')) {
    if (get('rev') !== null) { $R = row('SELECT * FROM erp_doc_revisions WHERE doc_id = ? AND rev = ?', [$D['id'], (int)get('rev')]); if ($R) { $D['d'] = json_decode((string)$R['data'], true) ?: []; $D['rev'] = (int)$R['rev']; $D['doc_no'] = $R['doc_no']; } }
    audit('erp_doc', (int)$D['id'], 'update', 'pdf', null, erp_doc_no_label($D));
    if ($sol) pdf_loa_solar($D); else pdf_loa(nc_loa_spec($D));
}

$no = $postedNo ?? ($D ? (string)$D['doc_no'] : loa_next_no($type)); $date = $postedDate ?? ($D ? (string)$D['doc_date'] : date('Y-m-d'));
$PV = $D ?: ['doc_no' => $no, 'rev' => 0, 'doc_date' => $date, 'd' => $d];
$ro = $edit ? '' : ' readonly';
$fld = function (string $k, string $label, string $type = 'text', bool $wide = false) use ($d, $edit, $ro) {
    $v = (string)($d[$k] ?? '');
    if ($type === 'area') return '<div class="fld' . ($edit ? ' sd' : '') . '" style="grid-column:1/-1"><label>' . h($label) . '</label><textarea name="' . h($k) . '" rows="' . max(2, min(14, substr_count($v, "\n") + 2)) . '" style="width:100%;font-family:inherit;font-size:12.5px"' . $ro . '>' . h($v) . '</textarea></div>';
    return '<div class="fld' . ($edit ? ' sd' : '') . '"' . ($wide ? ' style="grid-column:span 2"' : '') . '><label>' . h($label) . '</label><input type="' . ($type === 'date' ? 'date' : 'text') . '" name="' . h($k) . '" value="' . h($v) . '"' . $ro . '></div>';
};
$cons = array_column(rows("SELECT name FROM contractors WHERE is_active = 1 ORDER BY name"), 'name');
foreach (rows('SELECT DISTINCT contractor_name n FROM solar_contractors WHERE TRIM(IFNULL(contractor_name,"")) <> ""') as $r) if (!in_array($r['n'], $cons, true)) $cons[] = $r['n'];
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px">
  <a class="btn sm ghost" href="<?= h(url($listPage)) ?>">← <?= $sol ? 'Solar LOAs' : 'New Construction LOAs' ?></a>
  <?php if ($P): ?><a class="btn sm ghost" href="<?= h(url('project', ['id' => $P['id']])) ?>">Project: <?= h($P['unit_id'] ?: $P['name']) ?></a><?php endif; ?>
  <?php if ($D): ?><a class="btn sm" href="<?= h(url('loa_doc', ['id' => $D['id'], 'pdf' => 1])) ?>">Download LOA (PDF)</a>
  <?php if ($can && !$edit && $D['status'] !== 'cancelled'): ?><a class="btn sm ghost" href="<?= h(url('loa_doc', ['id' => $D['id'], 'edit' => 1])) ?>">Change this LOA</a><?php endif; endif; ?>
</div>
<?php if ($D && $D['status'] === 'cancelled'): ?><div class="flash err">Cancelled — <?= h((string)$D['closed_note']) ?></div><?php endif; ?>
<?php if (!$sol && !empty($d['project_loa_no'])): ?><div class="flash">The project already carries LOA No. <b><?= h($d['project_loa_no']) ?></b> (typed by Irfan on the project). This ERP letter gets its own number below; the project's number is not changed.</div><?php endif; ?>
<form method="post" id="loaForm"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset style="min-width:0"><legend><?= h(ERP_DOC_TYPES[$type]['label']) ?><?= $D ? ' ' . h(erp_doc_no_label($D)) : ' — new' ?> <span class="muted" style="font-weight:400"><?= $edit ? '— every box can be changed; amounts in words are written by the ERP' : ($can ? '' : '— made by ' . ($sol ? 'Amanullah (Section F)' : 'Abbas (Section C)') . ' or Admin') ?></span></legend>
<div class="form-grid g4">
<div class="fld<?= $edit ? ' sd' : '' ?>"><label>LOA No. (next number — you can change it)</label><input type="text" name="doc_no" value="<?= h($no) ?>"<?= $ro ?>></div>
<div class="fld<?= $edit ? ' sd' : '' ?>"><label>LOA Date</label><input type="date" name="doc_date" value="<?= h($date) ?>"<?= $ro ?>></div>
<?php if ($sol): ?>
<div class="fld<?= $edit ? ' sd' : '' ?>" style="grid-column:span 2"><label>Contractor — pick from the list or type</label><input type="text" name="contractor" value="<?= h($d['contractor'] ?? '') ?>" list="dl_loa_con"<?= $ro ?>><datalist id="dl_loa_con"><?php foreach ($cons as $c) echo '<option value="' . h($c) . '">'; ?></datalist></div>
<div class="fld<?= $edit ? ' sd' : '' ?>"><label>Job type</label><select name="job"<?= $edit ? '' : ' disabled' ?>><option value="install"<?= ($d['job'] ?? '') !== 'repair' ? ' selected' : '' ?>>Solar New Installation / New Construction (CAPEX)</option><option value="repair"<?= ($d['job'] ?? '') === 'repair' ? ' selected' : '' ?>>Solar Repair &amp; Maintenance (OPEX)</option></select></div>
<?= $fld('dear', 'Dear … (e.g. Mr. Hasnain)') ?><?= $fld('completion_date', 'Completion date', 'date') ?><?= $fld('title', 'Title') ?><?= $fld('subtitle', 'Heading under the title (e.g. Solar System Installation)', 'text', true) ?>
</div>
<div class="section-title" style="font-size:12px">Award Summary <span class="muted" style="font-weight:400">— Price/kW and the total are worked out by the ERP</span></div>
<?php if ($edit): $SRC = loa_solar_sources(); ?>
<div class="no-print" style="display:flex;gap:8px;align-items:center;margin-bottom:6px"><select id="loaPick" style="max-width:640px"><option value="">Add a site from the Solar lists (Solar Only / new schools / existing schools) …</option><?php foreach ($SRC as $i => $s) echo '<option value="' . $i . '">' . h($s[0] . ($s[4] ? ' · Rs ' . number_format($s[4]) : '')) . '</option>'; ?></select>
<script type="application/json" id="loaSrc"><?= json_encode(array_map(fn($s) => ['campus' => $s[1], 'area' => $s[2], 'amount' => $s[4], 'kw' => $s[5]], $SRC), JSON_HEX_TAG | JSON_HEX_AMP) ?></script><a href="#" id="loaAddRow">+ Add an empty row</a></div>
<?php endif; ?>
<div class="scrollx"><table class="ledger"><thead><tr><th>#</th><th>Work / Action</th><th>Campus (Unit IDs)</th><th>Area</th><th class="num">kW</th><th class="num">Awarded Amount</th><th class="num">Price/kW</th><th>Completion (blank = LOA date above)</th><th></th></tr></thead>
<tbody id="loaRows"><?php $rowsS = $d['rows'] ?? []; if ($edit && !$rowsS) $rowsS = [[]];
foreach ($rowsS as $i => $r): $kw = erp_num($r['kw'] ?? 0); $am = erp_num($r['amount'] ?? 0); ?>
<tr><td class="sno"><?= $i + 1 ?></td><td><input type="text" name="rw_work[]" value="<?= h($r['work'] ?? (($d['job'] ?? '') === 'repair' ? 'Solar Repair & Maintenance' : 'New Solar System Installation')) ?>" style="width:190px"<?= $ro ?>></td>
<td><input type="text" name="rw_campus[]" value="<?= h($r['campus'] ?? '') ?>" style="width:320px"<?= $ro ?>></td><td><input type="text" name="rw_area[]" value="<?= h($r['area'] ?? '') ?>" style="width:110px"<?= $ro ?>></td>
<td><input type="text" name="rw_kw[]" value="<?= $kw ? h(erp_qty_txt($kw)) : '' ?>" class="mono" style="width:60px;text-align:right"<?= $ro ?>></td><td><input type="text" name="rw_amount[]" value="<?= $am ? h(number_format($am, 0, '.', '')) : '' ?>" class="mono" style="width:110px;text-align:right"<?= $ro ?>></td>
<td class="num mono ppk"><?= $kw && $am ? number_format($am / $kw) : '' ?></td><td><input type="date" name="rw_completion[]" value="<?= h($r['completion'] ?? '') ?>"<?= $ro ?>></td><td><?= $edit ? '<a href="#" class="rw-del" style="color:#b3261e">✕</a>' : '' ?></td></tr>
<?php endforeach; ?></tbody>
<tbody><tr class="total"><td colspan="5">Total</td><td class="num mono" id="loaTot"><?= number_format(loa_solar_total($d)) ?></td><td colspan="3" class="muted" id="loaWords" style="font-weight:400"><?= h(rupee_words(loa_solar_total($d))) ?></td></tr></tbody></table></div>
<div class="form-grid g4" style="margin-top:10px">
<?= $fld('intro', 'Opening sentence', 'area') ?><?= $fld('terms_a', 'Terms before the Award Summary — one per line; {AMOUNT} = the total in figures and words', 'area') ?><?= $fld('amount_note', 'Sentence under the Award Summary', 'area') ?>
<?= $fld('terms_b', 'Terms after the Award Summary — one per line; {DATE} = completion date', 'area') ?><?= $fld('pay', 'Mode of payments — one per line', 'area') ?><?= $fld('closing', 'Closing — one per line', 'area') ?>
<?= $fld('signs', 'Signatures — one per line: Name | Title', 'area') ?><?= $fld('accept', 'Acceptance line', 'text', true) ?><?= $fld('sign_line', 'Line under the contractor signature', 'text', true) ?>
</div>
<?php else: ?>
<?php foreach (['loa_date', 'bpr_no', 'unit_id', 'budget', 'programme', 'award_part', 'region_title', 'mqi_note', 'sme_name', 'apm_name', 'title', 'title2', 'subtitle', 'contractor', 'contractor_status', 'contractor_email', 'completion_date'] as $k) echo $fld($k, NC_LOA_FIELDS[$k][0], NC_LOA_FIELDS[$k][1], in_array($k, ['subtitle', 'contractor'], true)); ?>
</div>
<div class="section-title" style="font-size:12px">Award Summary <span class="muted" style="font-weight:400">— from the project (<?= $part === 'material' ? 'Material Supply awarded' : 'Building awarded + tax' ?>); every box can be changed</span></div>
<div class="scrollx"><table class="ledger"><thead><tr><th>#</th><th>Region</th><th>Area</th><th>Location</th><th>Campus Name</th><th>Category</th><th>School ID</th><th>Unit ID</th><th class="num">Awarded Amount</th></tr></thead><tbody>
<?php foreach (($d['rows'] ?? []) as $i => $r): ?><tr><td><?= $i + 1 ?></td>
<?php foreach (['region' => 100, 'area' => 100, 'location' => 220, 'campus' => 200, 'category' => 90, 'school' => 70, 'unit' => 70] as $c => $w): ?><td><textarea name="rw[<?= $i ?>][<?= $c ?>]" rows="2" style="width:<?= $w ?>px;font-family:inherit;font-size:12px"<?= $ro ?>><?= h($r[$c] ?? '') ?></textarea></td><?php endforeach; ?>
<td><input type="text" name="rw[<?= $i ?>][amount]" value="<?= h(number_format(erp_num($r['amount'] ?? 0), 0, '.', '')) ?>" class="mono" style="width:110px;text-align:right"<?= $ro ?>></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="form-grid g4" style="margin-top:10px">
<?php foreach (['intro', 'terms_a', 'amount_note', 'terms_b', 'pay_intro', 'pay', 'closing', 'signs', 'accept', 'sign_line', 'det_area', 'det_units', 'det_type', 'det_donor', 'det_remarks'] as $k) echo $fld($k, NC_LOA_FIELDS[$k][0], NC_LOA_FIELDS[$k][1]); ?>
</div>
<?php endif; ?>
<?php if ($edit): ?><div class="actions" style="margin-top:12px"><button class="btn"><?= $D ? 'Save changes (makes Revision ' . ((int)$D['rev'] + 1) . ')' : 'Save LOA' ?></button><?php if ($D): ?> <a class="btn ghost" href="<?= h(url('loa_doc', ['id' => $D['id']])) ?>">Cancel</a><?php endif; ?></div><?php endif; ?>
</fieldset></form>
<?php if ($D): ?>
<?php if ($can && $D['status'] !== 'cancelled'): ?><form method="post" class="no-print" style="margin-top:8px;display:flex;gap:8px;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="text" name="note" placeholder="Reason for cancelling" style="min-width:320px"><button class="btn sm danger" data-confirm="Cancel this LOA? It stays in the list, marked Cancelled.">Cancel LOA</button></form><?php endif; ?>
<?php $REV = rows('SELECT r.*, u.full_name byname FROM erp_doc_revisions r LEFT JOIN users u ON u.id = r.saved_by WHERE r.doc_id = ? ORDER BY r.rev DESC', [$D['id']]); if ($REV): ?>
<div class="section-title">Previous versions</div>
<?= ledger([['Version', fn($r) => 'Rev ' . (int)$r['rev']], ['LOA No.', 'doc_no'], ['Amount', 'amount', 'money'], ['Replaced on', 'saved_at', 'date'], ['By', 'byname'], ['', fn($r) => '<a href="' . h(url('loa_doc', ['id' => $D['id'], 'pdf' => 1, 'rev' => (int)$r['rev']])) . '">PDF of this version</a>', 'html']], $REV, '', false) ?>
<?php endif; ?>
<div class="section-title" style="margin-top:18px">Letter of Award — preview</div>
<?= $sol ? loa_solar_html($PV) : loa_html(nc_loa_spec($PV)) ?>
<?php endif; ?>
<?php if ($edit && $sol): ?>
<script>(function () {
  var body = document.getElementById('loaRows'), first = body.querySelector('tr'), proto = first.cloneNode(true);
  function n(v) { var x = Number(String(v || '').replace(/,/g, '')); return isNaN(x) ? 0 : x; }
  function calc() { var t = 0; Array.prototype.forEach.call(body.querySelectorAll('tr'), function (tr, i) { tr.querySelector('.sno').textContent = i + 1;
      var kw = n(tr.querySelector('[name="rw_kw[]"]').value), a = n(tr.querySelector('[name="rw_amount[]"]').value); t += a; tr.querySelector('.ppk').textContent = kw && a ? Math.round(a / kw).toLocaleString('en-US') : ''; });
    document.getElementById('loaTot').textContent = Math.round(t).toLocaleString('en-US'); document.getElementById('loaWords').textContent = 'Amount in words is written by the ERP on saving.'; }
  function add(v) { var tr = proto.cloneNode(true); tr.querySelectorAll('input').forEach(function (i) { if (i.name !== 'rw_work[]') i.value = ''; });
    v = v || {}; ['campus', 'area', 'kw', 'amount'].forEach(function (k) { if (v[k]) tr.querySelector('[name="rw_' + k + '[]"]').value = v[k]; });
    var only = body.querySelectorAll('tr'); if (only.length === 1 && !only[0].querySelector('[name="rw_campus[]"]').value && !only[0].querySelector('[name="rw_amount[]"]').value) only[0].remove();
    body.appendChild(tr); calc(); }
  document.getElementById('loaAddRow').addEventListener('click', function (e) { e.preventDefault(); add(); });
  var src = JSON.parse(document.getElementById('loaSrc').textContent), pick = document.getElementById('loaPick');
  pick.addEventListener('change', function () { var s = src[Number(pick.value)]; if (s) add({ campus: s.campus, area: s.area, kw: s.kw, amount: s.amount ? Math.round(s.amount) : '' }); pick.value = ''; });
  body.addEventListener('click', function (e) { if (e.target.closest('.rw-del')) { e.preventDefault(); if (body.querySelectorAll('tr').length > 1) e.target.closest('tr').remove(); calc(); } });
  body.addEventListener('input', calc);
})();</script>
<?php endif; ?>
<?php render_page($D ? 'LOA ' . erp_doc_no_label($D) : 'New ' . ERP_DOC_TYPES[$type]['label'], ob_get_clean(), $sol ? 'Solar · made by Amanullah (Section F) / Admin' : 'New Construction · ' . ($P['name'] ?? '') . ' · made by Abbas (Section C) / Admin');
