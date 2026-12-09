<?php
/** New Projects — Update last payment status: Services / Material from the Excel Statement of Account (read only, the file is not kept); OFM / Consultancy typed as bills. */
if (!np_b()) { flash('Only Admin and the New Projects accounts team (Section B and those working as Section B) can update the payment status.', 'warn'); redirect('projects'); }
$pid = (int)get('id', 0);
$P = row('SELECT p.*, fy.value fy FROM projects p LEFT JOIN lookups fy ON fy.id = p.build_year_id WHERE p.id = ?', [$pid]);
if (!$P) { flash('Project not found.', 'err'); redirect('projects'); }
if ((int)$P['is_closed'] === 1 || !empty($P['non_budgeted'])) { flash('Update last payment status is for awarded projects that are not closed.', 'warn'); redirect('project', ['id' => $pid, 'tab' => 'bills']); }
$TABS = ['svc' => 'Services (Running / Escalation / Final)', 'mat' => 'Material Supply', 'ofm' => 'OFM bills', 'con' => 'Consultancy bills'];
$t = isset($TABS[(string)get('t')]) ? (string)get('t') : 'svc';
$self = fn(array $x = []) => url('np_lastpay', ['id' => $pid, 't' => $t] + $x);
$SK = 'lp_' . $pid . '_' . $t;

/* ---- the blank template (same layout as the ERP Statement of Account) */
if (get('tpl')) {
    $fp = APP_DIR . '/templates/TCF_Statement_of_Account_Upload_Template.xlsx';
    if (!is_file($fp)) { flash('Template file is missing on the server.', 'err'); redirect('np_lastpay', ['id' => $pid, 't' => $t]); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Statement_of_Account_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string)($P['unit_id'] ?: $P['serial_no'])) . '.xlsx"');
    header('Content-Length: ' . filesize($fp)); readfile($fp); exit;
}
/* ---- working copy: kept in this session; a draft can be saved in the ERP (only the figures read — never the Excel file) */
$draftAll = doc_get('np_lpdraft', $pid); $DRAFT = is_array($draftAll[$t] ?? null) ? $draftAll[$t] : null;
$back = fn(array $x = []) => redirect('np_lastpay', ['id' => $pid, 't' => $t] + $x);
$saveDraft = function () use ($pid, $t, $SK) { $c = $_SESSION[$SK]; $c['saved_at'] = time(); $c['saved_by'] = (string)(user()['full_name'] ?? user()['email'] ?? ''); $c['draft'] = true; $_SESSION[$SK] = $c;
    doc_set('np_lpdraft', $pid, [$t => $c]); audit('project', $pid, 'update', 'last payment draft (' . $t . ')', null, 'saved: ' . $c['name']); };
$payFromPost = function (array $PL): array { $m = []; foreach ($PL['lines'] as $i => $l) { $v = trim((string)($_POST['pay'][$i] ?? '')); if ($v !== '') $m[$l['type'] . ':' . $l['seq']] = $v; } return $m; };

/* ---- read the uploaded statement */
if (is_post() && post('action') === 'read' && in_array($t, ['svc', 'mat'], true)) {
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) { flash('Choose the Excel statement first.', 'err'); $back(); }
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 4);
    if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'xlsx' || substr($head, 0, 2) !== 'PK') { @unlink($f['tmp_name']); flash('Only .xlsx files. In Excel: File → Save As → Excel Workbook (.xlsx).', 'err'); $back(); }
    try { $R = lp_read($f['tmp_name'], $t); }
    catch (Throwable $e) { @unlink($f['tmp_name']); flash('The file could not be read: ' . $e->getMessage(), 'err'); $back(); }
    @unlink($f['tmp_name']);   // the Excel file is deleted at once — never stored
    $_SESSION[$SK] = ['R' => $R, 'R0' => $R, 'name' => (string)$f['name'], 'at' => time(), 'tok' => bin2hex(random_bytes(8)), 'pay' => [], 'edited' => false, 'draft' => false];
    if ($DRAFT) flash('A draft was saved earlier for this project (' . $DRAFT['name'] . '). It stays until you save a new draft, apply, or delete it.', 'warn');
    $back(['chk' => 1]);
}
if (is_post() && post('action') === 'load_draft' && $DRAFT) { $_SESSION[$SK] = $DRAFT + ['tok' => bin2hex(random_bytes(8))]; $_SESSION[$SK]['tok'] = bin2hex(random_bytes(8)); $back(['chk' => 1]); }
if (is_post() && post('action') === 'discard_draft') { doc_set('np_lpdraft', $pid, [$t => null]); audit('project', $pid, 'update', 'last payment draft (' . $t . ')', null, 'deleted'); if (!empty($_SESSION[$SK]['draft'])) unset($_SESSION[$SK]); flash('Draft deleted.'); $back(); }
if (is_post() && post('action') === 'cancel') { unset($_SESSION[$SK]); $back(); }
$tokOk = fn() => isset($_SESSION[$SK]) && hash_equals((string)$_SESSION[$SK]['tok'], (string)post('tok'));
if (is_post() && in_array(post('action'), ['correct', 'undo', 'draft', 'apply'], true) && !$tokOk()) { flash('This screen is out of date (another file or draft was opened meanwhile). Open it again.', 'err'); $back(); }

/* ---- corrections typed on the Correct screen */
if (is_post() && post('action') === 'correct') {
    $_SESSION[$SK]['R'] = lp_correct($_SESSION[$SK]['R'], $_POST, $t); $_SESSION[$SK]['edited'] = true;
    if (post('then') === 'draft') { $saveDraft(); flash('Corrections saved as a draft. Nothing is in the bills yet — open the draft any time, then Apply.'); }
    else flash('Corrections kept. Check the figures, then Apply (or save a draft).');
    $back(['chk' => 1]);
}
if (is_post() && post('action') === 'undo') { $_SESSION[$SK]['R'] = $_SESSION[$SK]['R0'] ?? $_SESSION[$SK]['R']; $_SESSION[$SK]['edited'] = false; flash('Corrections removed — back to the figures of the file.'); $back(['chk' => 1]); }

/* ---- save a draft from the Check screen (with or without corrections), or apply */
if (is_post() && in_array(post('action'), ['draft', 'apply'], true)) {
    $clearIn = post('clear_open') !== null ? (bool)post('clear_open') : null;
    $PL = lp_plan($pid, $t, $_SESSION[$SK]['R'], $clearIn);
    $_SESSION[$SK]['pay'] = $payFromPost($PL) + (array)($_SESSION[$SK]['pay'] ?? []); $_SESSION[$SK]['clear'] = $clearIn;
    $_SESSION[$SK]['spay'] = array_map(fn($v) => trim((string)$v), (array)($_POST['spay'] ?? []));
    if (post('action') === 'draft') { $saveDraft(); flash('Draft saved' . (!empty($_SESSION[$SK]['edited']) ? ' with your corrections' : '') . '. Nothing is in the bills yet — open the draft any time, then Apply.'); $back(['chk' => 1]); }
    if ($PL['errors']) { flash('Not saved — fix the problems listed first (Correct the figures, or upload the file again).', 'err'); $back(['chk' => 1]); }
    $pd = []; $bad = 0;
    foreach ($PL['lines'] as $i => $l) { [$ok, $d] = parse_input((string)($_POST['pay'][$i] ?? ''), 'date'); if (!$ok || !$d) $bad++; else $pd[$i] = $d; }
    if ($bad) { flash("$bad bill(s) without a valid payment date — every bill on the statement is saved as Paid, so each needs its payment date.", 'err'); $back(['chk' => 1]); }
    $spd = [];   // OFM steel: payment date optional (blank = not paid yet)
    foreach ((array)($PL['steel']['lines'] ?? []) as $i => $sl_) { $raw = trim((string)($_POST['spay'][$i] ?? '')); if ($raw === '') continue; [$ok, $d] = parse_input($raw, 'date'); if (!$ok || !$d) { flash('OFM steel line ' . ($i + 1) . ': the payment date is not valid.', 'err'); $back(['chk' => 1]); } $spd[$i] = $d; }
    try { Backup::create(db(), 'before_lastpay'); } catch (Throwable $e) { flash('Backup could not be taken: ' . $e->getMessage() . ' — nothing was changed.', 'err'); $back(['chk' => 1]); }
    try { $n = lp_apply($PL, $pd, $spd); }
    catch (Throwable $e) { error_log('[TCF-ERP lastpay] ' . $e->getMessage()); flash('Not saved — nothing was changed (' . $e->getMessage() . ').', 'err'); $back(['chk' => 1]); }
    $wasEdited = !empty($_SESSION[$SK]['edited']);
    unset($_SESSION[$SK]); if ($DRAFT) doc_set('np_lpdraft', $pid, [$t => null]);
    flash('Payment status updated from ' . $TABS[$t] . ' statement' . ($wasEdited ? ' (with corrections)' : '') . ': ' . $n['new'] . ' bill(s) added, ' . $n['upd'] . ' updated' . ($n['ren'] ? ', ' . $n['ren'] . ' bill(s) renumbered' : '') . '. A backup was taken first. No payment emails were sent for these bills.');
    redirect('project', ['id' => $pid, 'tab' => 'bills']);
}

ob_start(); ?>
<div class="actions" style="margin:0 0 10px"><a class="btn sm ghost" href="<?= h(url('project', ['id' => $pid, 'tab' => 'bills'])) ?>">← Back to the project bills</a></div>
<div class="panel pad" style="margin-bottom:12px"><b><?= h(($P['unit_id'] ? $P['unit_id'] . ' · ' : '') . $P['name']) ?></b> <span class="muted">· Serial No. <?= h($P['serial_no']) ?> · Build year <?= h($P['fy']) ?> · Contractor <?= h($P['contractor_name'] ?: '—') ?></span></div>
<div class="actions" style="margin:0 0 12px"><?php foreach ($TABS as $k => $lab): ?><a class="btn sm<?= $k === $t ? '' : ' ghost' ?>" href="<?= h(url('np_lastpay', ['id' => $pid, 't' => $k])) ?>"><?= h($lab) ?></a> <?php endforeach; ?></div>
<?php
if (in_array($t, ['ofm', 'con'], true)):   /* ---- OFM / Consultancy: typed one by one (the normal bill form) */
    $bt = $t === 'ofm' ? 'ofm' : 'consultancy';
    $L = rows('SELECT * FROM v_bills_enriched WHERE project_id = ? AND bill_type = ? ORDER BY seq_no', [$pid, $bt]); ?>
  <p class="muted" style="font-size:12.5px"><?= $t === 'ofm' ? 'OFM bills are typed one by one. Add each OFM bill paid so far with its Payment date (the bill turns Paid).' : 'Consultancy bills are typed one by one: choose the bill (Structural Design, BBS, Soil Testing …), the consultant, the amount and the Payment date.' ?></p>
  <div class="actions" style="margin:0 0 10px"><a class="btn" href="<?= h(url('bill', ['project' => $pid, 'type' => $bt])) ?>">+ Add a paid <?= $t === 'ofm' ? 'OFM' : 'consultancy' ?> bill</a></div>
  <?= ledger([['Bill', fn($b) => '<a href="' . h(url('bill', ['id' => $b['id']])) . '">' . h($b['bill_ref']) . '</a>', 'html'], ['Supplier / consultant', 'supplier_name'], ['Invoice', 'invoice_ref'], ['Amount', 'workdone_amount', 'money'], ['Payment date', 'payment_date', 'date'], ['Stage', fn($b) => stage_stamp($b['stage']), 'html']], $L, 'No ' . ($t === 'ofm' ? 'OFM' : 'consultancy') . ' bills yet.') ?>
<?php
elseif (!get('chk') || !isset($_SESSION[$SK])):   /* ---- upload form */ ?>
  <?php if ($DRAFT): ?>
  <div class="panel pad" style="border-left:4px solid #E07A00;margin-bottom:12px"><b>A draft is saved for this project</b> — file <?= h($DRAFT['name']) ?>, saved <?= h(date('d-M-y H:i', (int)($DRAFT['saved_at'] ?? $DRAFT['at']))) ?><?= !empty($DRAFT['saved_by']) ? ' by ' . h($DRAFT['saved_by']) : '' ?><?= !empty($DRAFT['edited']) ? ' · <b>with corrections</b>' : '' ?>. Not in the bills yet.
    <div class="actions" style="margin-top:8px"><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="load_draft"><button class="btn sm">Open the draft</button></form>
    <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="discard_draft"><button class="btn sm ghost" data-confirm="Delete the saved draft?">Delete the draft</button></form></div></div>
  <?php endif; ?>
  <?php if (isset($_SESSION[$SK])): ?><div class="actions" style="margin:0 0 10px"><a class="btn sm ghost" href="<?= h($self(['chk' => 1])) ?>">← Back to the file read before (<?= h($_SESSION[$SK]['name']) ?>)</a></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="read">
    <p style="margin-top:0"><b>Upload the <?= $t === 'svc' ? 'Statement of Account' : 'Material Statement' ?> (Excel .xlsx)</b> — the ERP reads it, shows you every bill and its effect on the project; you can correct the figures, save a draft, or Apply. <b>The Excel file is not kept</b> — it is deleted as soon as it is read.</p>
    <ul class="muted" style="font-size:12.5px;margin:0 0 10px 18px;padding:0">
      <li>Your team's own statement is read as it is (or the ERP template): a header row with <b>R.B. #</b> and <?= $t === 'svc' ? '<b>Value of work done</b> (SRB / PRA, Retention, Mobilization Advance, Amount Payable, SRB 20% withheld, Tax 8% …)' : '<b>Invoice Amount Material</b>, <b>Invoice Amount Transportation</b> (GRN, De-Escalation, GST 18%, Mobilization Advance, GST 100%, Tax 4.5% / 5.5% …)' ?>, one line per bill (RB 01, RB 02 … FINAL<?= $t === 'mat' ? ' / MRB 01 …' : '' ?>), then the <b>Total</b> line.</li>
      <?php if ($t === 'svc'): ?><li><b>OFM steel</b>: the "STEEL PROCUREMENT" table under the statement (P.R Date, Requisition No, Vendor, QTY, Amount, P.O # / W.H #, BOQ Requirement) is read too — each purchase becomes an OFM bill of this project. A column "OFM Steel" in the statement = steel cut from the contractor (after tax, like the advance).</li><?php endif; ?>
      <li>Several bills paid together on one line: write them in R.B. # as <b>RB 03 &amp; 04</b> (or <b>RB 05-07</b>) — saved as one bill, the next bill continues after the last number. A bill paid in parts may be on several lines with the same R.B. # — they are added together.</li>
      <li>Every line is a bill already <b>paid</b>. A first line "M.A" / "<?= $t === 'svc' ? 'Mob. Advance' : 'Mat. Advance' ?>" (advance paid) is read too.</li>
      <li>No statement in this layout yet? <a href="<?= h(url('np_lastpay', ['id' => $pid, 't' => $t, 'tpl' => 1])) ?>">Download the blank template</a> (sheets "Statement of Account" with the Steel Procurement table, and "Material Statement" for the Material LOA — your team's layout; yellow cells are typed, the rest works out by formula).</li>
    </ul>
    <div class="form-grid g4"><div class="fld"><label>Excel file</label><input type="file" name="file" accept=".xlsx" required></div><div class="fld"><label>&nbsp;</label><button class="btn">Read the file</button></div></div>
  </form>
<?php
elseif (get('edit')):   /* ---- Correct the figures */
    $S = $_SESSION[$SK]; $svc = $t === 'svc'; $R = $S['R']; $F = lp_fields($t); $H = $R['head'];
    $advL = array_values(array_filter($R['lines'], fn($L) => ($L['type'] ?? '') === 'adv')); $advSum = array_sum(array_map(fn($L) => (float)$L['adv_paid'], $advL));
    $pctTxt = function ($v) { $p = lp_pct($v); return $p === null ? '' : rtrim(rtrim(number_format($p * 100, 4, '.', ''), '0'), '.'); };
    $lines = array_values(array_filter($R['lines'], fn($L) => ($L['type'] ?? '') !== 'adv')); ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="correct"><input type="hidden" name="tok" value="<?= h($S['tok']) ?>">
  <div class="panel pad" style="margin-bottom:12px"><b>Correct the figures read from <?= h($S['name']) ?></b> <span class="muted">— change any box, tick Delete to drop a line, use the empty lines at the bottom to add a bill. Retention, payable and the rest are worked out again. Nothing is saved in the bills until Apply.</span></div>
  <div class="form-grid g4" style="margin-bottom:12px">
    <div class="fld"><label><?= $svc ? 'Mobilization' : 'Material' ?> advance paid</label><input type="text" class="mono" name="adv_paid" value="<?= $advSum ? h(number_format($advSum)) : '' ?>"></div>
    <div class="fld"><label>Advance paid on</label><input type="date" name="adv_date" value="<?= h($advL[0]['date'] ?? '') ?>"></div>
    <div class="fld"><label>Paid up to (default payment date)</label><input type="date" name="paid_up_to" value="<?= h(lp_date(lp_head($H, ['paid up to'])) ?? '') ?>"></div>
    <?php if ($svc): ?>
    <div class="fld"><label>Tax name</label><input type="text" name="tax_name" value="<?= h(lp_txt(lp_head($H, ['tax name']))) ?>" placeholder="PRA / SRB / KPRA / BRA"></div>
    <div class="fld"><label>Tax % (when a line's tax is blank)</label><input type="text" class="mono" name="tax_pct" value="<?= h($pctTxt(lp_head($H, ['tax %']))) ?>" placeholder="e.g. 16"></div>
    <div class="fld"><label>Withholding tax %</label><input type="text" class="mono" name="wht_pct" value="<?= h($pctTxt(lp_head($H, ['withholding tax %']))) ?>" placeholder="e.g. 8"></div>
    <div class="fld"><label>Tax withheld %</label><input type="text" class="mono" name="stw_pct" value="<?= h($pctTxt(lp_head($H, ['tax withheld %']))) ?>" placeholder="e.g. 20"></div>
    <?php endif; ?>
  </div>
  <div class="panel scrollx"><table class="ledger"><thead><tr><th>Delete</th><th>R.B. #</th><th>Invoice #</th><th>Date</th><?php foreach ($F as [$lab]) echo '<th class="num">' . h($lab) . '</th>'; ?></tr></thead><tbody>
  <?php $ix = array_keys(array_filter($R['lines'], fn($L) => ($L['type'] ?? '') !== 'adv'));
  foreach ($ix as $i): $L = $R['lines'][$i]; ?>
    <tr><td><input type="checkbox" name="ln[<?= $i ?>][del]" value="1"></td><td><input type="text" name="ln[<?= $i ?>][ref]" value="<?= h($L['ref_txt']) ?>" style="width:90px"></td>
      <td><input type="text" name="ln[<?= $i ?>][inv]" value="<?= h($L['inv']) ?>" style="width:130px"></td><td><input type="date" name="ln[<?= $i ?>][date]" value="<?= h((string)$L['date']) ?>"></td>
      <?php foreach ($F as $k => [$lab, $key, $sign]) { $v = $L['f'][$key] ?? null; $d = $v === null ? null : (float)$v * $sign; echo '<td class="num"><input type="text" class="mono" style="width:120px;text-align:right" name="ln[' . $i . '][' . $k . ']" value="' . ($d === null ? '' : h(number_format($d, abs($d) - floor(abs($d)) > 0.004 ? 2 : 0))) . '"></td>'; } ?></tr>
  <?php endforeach;
  for ($j = 0; $j < 3; $j++): $k_ = 'n' . $j; ?>
    <tr style="background:#FAFBF7"><td class="muted" style="font-size:11px">add</td><td><input type="text" name="ln[<?= $k_ ?>][ref]" placeholder="<?= $svc ? 'RB 06' : 'MRB 03' ?>" style="width:90px"></td><td><input type="text" name="ln[<?= $k_ ?>][inv]" style="width:130px"></td><td><input type="date" name="ln[<?= $k_ ?>][date]"></td>
      <?php foreach ($F as $k => $_) echo '<td class="num"><input type="text" class="mono" style="width:120px;text-align:right" name="ln[' . $k_ . '][' . $k . ']"></td>'; ?></tr>
  <?php endfor; ?></tbody></table></div>
  <p class="muted" style="font-size:11.5px">Deductions (advance, adjustment<?= $svc ? '' : ', GST withheld, taxes' ?>) are typed as plain amounts — the ERP deducts them. R.B. #: RB 01 … RB nn, ESC 01, FINAL<?= $svc ? ', Opening' : ' / MRB 01 …' ?>; several bills paid together: RB 03 &amp; 04 or RB 05-07.</p>
  <div class="actions" style="margin-top:12px"><button class="btn" name="then" value="check">Save corrections — back to the Check screen</button> <button class="btn ghost" name="then" value="draft">Save corrections as a draft</button> <a class="btn ghost" href="<?= h($self(['chk' => 1])) ?>">Cancel</a></div>
  </form>
<?php
else:   /* ---- Check screen */
    $S = $_SESSION[$SK]; $svc = $t === 'svc';
    $PL = lp_plan($pid, $t, $S['R'], get('clear') !== null ? (bool)get('clear') : ($S['clear'] ?? null)); $clear = $PL['clear_open'];
    $I = lp_impact($PL); ?>
  <div class="panel pad" style="margin-bottom:12px">File <b><?= h($S['name']) ?></b> · sheet "<?= h((string)$PL['sheet']) ?>" · <?= count($PL['lines']) ?> bill line(s)<?= $PL['adv_paid'] ? ' + advance paid ' . rs($PL['adv_paid']) : '' ?><?= $PL['open'] ? ' + opening line' : '' ?>
    <span class="muted"> · read <?= h(date('d-M-y H:i', (int)$S['at'])) ?></span>
    <?= !empty($S['edited']) ? ' · <span class="stamp stamp-amber">corrected</span>' : '' ?><?= !empty($S['draft']) ? ' · <span class="stamp stamp-teal">draft saved ' . h(date('d-M-y H:i', (int)($S['saved_at'] ?? time()))) . '</span>' : '' ?> <span class="muted">· not in the bills yet</span>
    <div class="actions" style="margin-top:8px"><a class="btn sm" href="<?= h($self(['chk' => 1, 'edit' => 1])) ?>">Correct the figures</a> <a class="btn sm ghost" href="<?= h($self()) ?>">Re-upload the file</a>
    <?php if (!empty($S['edited'])): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="undo"><input type="hidden" name="tok" value="<?= h($S['tok']) ?>"><button class="btn sm ghost" data-confirm="Remove all corrections and go back to the figures of the file?">Undo corrections</button></form><?php endif; ?></div></div>
  <?php foreach ($PL['errors'] as $e) echo '<div class="flash err">' . h($e) . '</div>'; foreach ($PL['warn'] as $w) echo '<div class="flash warn">' . h($w) . '</div>'; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="tok" value="<?= h($S['tok']) ?>"><?php if ($PL['has_open'] && !$PL['open']): ?><input type="hidden" name="clear_open" value="<?= $clear ? 1 : 0 ?>"><?php endif; ?>
  <div class="section-title">Bills on the statement — saved as Paid</div>
  <div class="panel scrollx"><table class="ledger"><thead><tr><th>Bill</th><th>In the ERP now</th><th>Invoice #</th><th>Invoice date</th><th>Payment date *</th>
  <?php $ofmC = $svc && (array_filter($PL['lines'], fn($l) => !empty($l['x']['ofm_col']) || (float)($l['x']['ofm'] ?? 0) > 0) || !empty($P['ofm_from_services'])); ?>
  <?php if ($svc): ?><th class="num">Work done</th><th class="num">Tax</th><th class="num">Retention</th><th class="num">Advance</th><?= $ofmC ? '<th class="num">OFM steel</th>' : '' ?><th class="num">Adj.</th><th class="num">Payable</th>
  <?php else: ?><th class="num">Material</th><th class="num">Transport</th><th class="num">GST</th><th class="num">Invoice with GST</th><th class="num">Advance</th><th class="num">Payable</th><th class="num">Net</th><?php endif; ?><th>Check</th></tr></thead><tbody>
  <?php $tot = []; $cellsOf = fn(array $x) => $svc ? array_merge([$x['wd'], $x['tax'], -$x['ret'], -$x['adv']], $ofmC ? [-(float)($x['ofm'] ?? 0)] : [], [-$x['esc'], $x['pay']]) : [$x['mat'], $x['tr'], $x['gst'], $x['inv'], -$x['adv'], $x['pay'], $x['net']];
  if ($PL['open']): $o = $PL['open']; $cells = $cellsOf($o['x']); foreach ($cells as $k => $v) $tot[$k] = ($tot[$k] ?? 0) + $v; ?>
    <tr><td><b>Opening</b></td><td style="font-size:12px">replaces <?= h(np_open_label()) ?></td><td><?= h($o['inv']) ?></td><td><?= h(dmy($o['date'])) ?></td><td class="muted">—</td>
      <?php foreach ($cells as $v) echo '<td class="num mono">' . rs($v) . '</td>'; ?><td style="font-size:11.5px"><?= $o['diff'] ? '<span style="color:#b3261e">' . h(implode(' · ', $o['diff'])) . '</span>' : '<span style="color:#088c45">OK</span>' ?></td></tr>
  <?php endif;
  foreach ($PL['lines'] as $i => $l): $x = $l['x'];
      $now = $l['erp'] ? h($l['erp_ref']) . ' · ' . h($l['erp_stage'] ?: 'no dates') . ($l['erp_paid'] ? '' : ' → Paid') . ($l['erp_ref'] !== $l['ref'] ? ' → <b>' . h($l['ref']) . '</b>' : '') : '<span class="stamp stamp-teal">new bill</span>';
      $cells = $cellsOf($x); foreach ($cells as $k => $v) $tot[$k] = ($tot[$k] ?? 0) + $v;
      $pdv = ($S['pay'][$l['type'] . ':' . $l['seq']] ?? null) ?: ($l['erp_paid'] ?? $PL['paid_up_to']); ?>
    <tr><td><b><?= h($l['ref']) ?></b></td><td style="font-size:12px"><?= $now ?></td>
      <td><?= h($l['inv']) ?></td><td><?= h(dmy($l['date'])) ?></td><td><input type="date" name="pay[<?= $i ?>]" value="<?= h($pdv) ?>" style="width:140px" required></td>
      <?php foreach ($cells as $v) echo '<td class="num mono">' . rs($v) . '</td>'; ?>
      <td style="font-size:11.5px"><?= $l['diff'] ? '<span style="color:#b3261e">' . h(implode(' · ', $l['diff'])) . '</span>' : '<span style="color:#088c45">OK</span>' ?><?= !empty($l['note']) ? '<br><span style="color:#8a5a00">' . h($l['note']) . ' — will be updated</span>' : '' ?></td></tr>
  <?php endforeach; ?>
    <tr class="total"><td colspan="5">Total</td><?php foreach ($tot as $v) echo '<td class="num mono">' . rs($v) . '</td>'; ?><td></td></tr>
  </tbody></table></div>
  <p class="muted" style="font-size:11.5px">Worked out the ERP way: <?= $svc ? 'tax from the file, retention ' . h(doc_pct_label(retention_rate())) . ' of work done, payable = work done + tax − retention − advance' . ($ofmC ? ' − OFM steel' : '') . ' − adjustment; the Final bill recovers whatever is left of the advance' : 'invoice = material + transportation + GST, payable = invoice − advance − adjustment; GST withheld and taxes as in the file' ?>. Red = the file's figure differs from the ERP rule. Payment date: the statement has none, so the "Paid up to" date (<?= h(dmy($PL['paid_up_to'])) ?>) is filled in — change it bill by bill if you know the real dates.</p>
  <?php if (!empty($PL['steel'])): $ST_ = $PL['steel']; $fmtQ = fn($q) => $q === null ? '—' : rtrim(rtrim(number_format((float)$q, 3), '0'), '.'); ?>
  <div class="section-title">OFM steel bought by TCF — from the Steel Procurement table <span class="muted" style="font-weight:400;font-size:11px">each purchase = an OFM bill of this project (cost charged to this project)</span></div>
  <div class="panel scrollx"><table class="ledger"><thead><tr><th>OFM bill</th><th>In the ERP now</th><th>P.R Date</th><th>Requisition No</th><th>Vendor</th><th class="num">QTY (M.Tons)</th><th class="num">Amount</th><th>P.O #</th><th>W.H #</th><th>Payment date (blank = not paid yet)</th></tr></thead><tbody>
  <?php if ($ST_['boq'] !== null): ?><tr><td colspan="5"><b>BOQ Requirement</b><?= $ST_['boq_erp'] !== null && abs((float)$ST_['boq_erp'] - (float)$ST_['boq']) > 0.0005 ? ' <span class="muted">(ERP had ' . h($fmtQ($ST_['boq_erp'])) . ')</span>' : '' ?></td><td class="num mono"><b><?= h($fmtQ($ST_['boq'])) ?></b></td><td colspan="4"></td></tr><?php endif; ?>
  <?php $qT = 0; $aT = 0; foreach ($ST_['lines'] as $i => $sl): $L = $sl['L']; $qT += (float)$L['qty']; $aT += (float)$L['amt']; $spv = ($S['spay'][$i] ?? '') ?: ($sl['erp_paid'] ?? ''); ?>
    <tr><td><b><?= h($sl['ref']) ?></b></td><td style="font-size:12px"><?= $sl['erp'] ? h($sl['erp_ref']) . ($sl['note'] ? ' · <span style="color:#8a5a00">' . h($sl['note']) . '</span>' : '') : '<span class="stamp stamp-teal">new OFM bill</span>' ?></td>
      <td><?= h(dmy($L['date'])) ?></td><td class="mono"><?= h($L['pr']) ?></td><td><?= h($L['vendor']) ?></td><td class="num mono"><?= h($fmtQ($L['qty'])) ?></td><td class="num mono"><?= rs($L['amt']) ?></td><td class="mono"><?= h($L['po']) ?></td><td class="mono"><?= h($L['wh']) ?></td>
      <td><input type="date" name="spay[<?= $i ?>]" value="<?= h($spv) ?>" style="width:140px"></td></tr>
  <?php endforeach; ?>
    <tr class="total"><td colspan="5">Total procurement</td><td class="num mono"><?= h($fmtQ($qT)) ?></td><td class="num mono"><?= rs($aT) ?></td><td colspan="3"></td></tr>
    <?php if ($ST_['boq'] !== null): ?><tr><td colspan="5"><b>Balance requirement</b></td><td class="num mono"><b><?= h($fmtQ((float)$ST_['boq'] - $qT)) ?></b></td><td colspan="4"></td></tr><?php endif; ?>
  </tbody></table></div>
  <p class="muted" style="font-size:11.5px">Matched with the OFM bills already in the ERP by Requisition No or P.O #. Type the payment date of the purchases already paid to the vendor; a blank date keeps the bill as not paid yet.</p>
  <?php endif; ?>
  <?php if ($PL['renum']): ?>
  <div class="section-title">Bills in hand in the ERP — renumbered after the last paid bill</div>
  <?= ledger([['Now', 'old_ref'], ['Becomes', fn($r) => '<b>' . h($r['new_ref']) . '</b>', 'html'], ['Invoice', 'inv'], ['Stage', fn($r) => stage_stamp($r['stage']), 'html']], $PL['renum'], '', false) ?>
  <p class="muted" style="font-size:11.5px">These bills are not on the statement (not paid yet). They keep their order and move after the last paid bill; their dates and amounts do not change.</p>
  <?php endif; ?>
  <?php if ($PL['has_open'] && !$PL['open']): ?>
  <div class="panel pad" style="border-left:4px solid #E07A00;margin:12px 0"><label><input type="checkbox"<?= $clear ? ' checked' : '' ?> onchange="location.href='<?= h($self(['chk' => 1])) ?>&clear='+(this.checked?1:0)"> Remove the opening typed before — <?= h(np_open_label()) ?>: <?= $svc ? 'services work done ' . rs($P['paid_aug_services']) . ', mobilization advance recovered ' . rs($PL['adv']['opening_recovered'] ?? 0) : 'material supply ' . rs($P['open_mat_material'] ?? $P['paid_aug_material'] ?? 0) . ', material advance recovered ' . rs($PL['adv']['opening_recovered'] ?? 0) ?> — the statement now lists those bills one by one</label>
    <div class="muted" style="font-size:11.5px">Keep it ticked when the statement starts from the first bill; untick only if the statement lists just the bills after the opening.</div></div>
  <?php endif; ?>
  <div class="section-title">Effect on the project</div>
  <?php $B_ = $I['before']; $A_ = $I['after']; $rowsI = [
      [$svc ? 'Bills (running / escalation / final)' : 'Material bills', $B_['n'] . ' (' . $B_['paid_n'] . ' paid)', $A_['n'] . ' (' . $A_['paid_n'] . ' paid)'],
      [$svc ? 'Work done (without tax)' : 'Invoices with GST', rs($B_['wd']), rs($A_['wd'])]];
    if ($svc) { $rowsI[] = ['Tax', rs($B_['tax']), rs($A_['tax'])]; $rowsI[] = ['Retention held', rs($B_['ret']), rs($A_['ret'])]; }
    $rowsI[] = [($svc ? 'Mobilization' : 'Material') . ' advance paid', rs($I['adv_amt_before']), rs($I['adv_amt_after'])];
    $rowsI[] = ['Advance recovered', rs($B_['adv']), rs($A_['adv'])]; $rowsI[] = ['Advance balance (recovered from the next bills)', rs($B_['adv_bal']), rs($A_['adv_bal'])];
    $rowsI[] = [$svc ? 'Award balance (building + tax − work done − tax)' : 'Material award balance', $I['award'] > 0 ? rs($B_['award_bal']) : '<span class="muted">award not entered</span>', $I['award'] > 0 ? rs($A_['award_bal']) : '<span class="muted">award not entered</span>'];
    $rowsI[] = ['Last bill paid', h($B_['last']), '<b>' . h($A_['last']) . '</b>']; $rowsI[] = ['Next bill entered in the ERP', '', '<b>' . h($A_['next']) . '</b>']; ?>
  <div class="panel scrollx" style="max-width:820px"><table class="ledger"><thead><tr><th></th><th class="num">ERP now</th><th class="num">After Apply</th></tr></thead><tbody>
  <?php foreach ($rowsI as [$a, $b, $c]): ?><tr><td><?= h($a) ?></td><td class="num mono"><?= $b ?></td><td class="num mono"><?= $c ?></td></tr><?php endforeach; ?></tbody></table></div>
  <?php if ($svc && ($PL['wht_pct'] !== null || $PL['st_name'])): ?><p class="muted" style="font-size:11.5px">Statement rates from the file: <?= $PL['st_name'] ? 'tax name ' . h($PL['st_name']) . ' · ' : '' ?><?= $PL['tax_pct'] !== null ? 'tax ' . h(doc_pct_label($PL['tax_pct'])) . ' · ' : '' ?><?= $PL['wht_pct'] !== null ? 'withholding tax ' . h(doc_pct_label($PL['wht_pct'])) . ' · ' : '' ?><?= $PL['stw_pct'] !== null ? 'tax withheld ' . h(doc_pct_label($PL['stw_pct'])) : '' ?> — used on this project's next Statement of Account and IPC.</p><?php endif; ?>
  <div class="actions" style="margin-top:14px"><?php if (!$PL['errors']): ?><button class="btn" name="action" value="apply" data-confirm="Save these bills as Paid and update the project? A backup is taken first.">Apply — update the ERP</button> <?php endif; ?>
    <button class="btn ghost" name="action" value="draft">Save as draft<?= !empty($S['edited']) ? ' (with corrections)' : '' ?></button>
    <a class="btn ghost" href="<?= h($self(['chk' => 1, 'edit' => 1])) ?>">Correct the figures</a> <a class="btn ghost" href="<?= h($self()) ?>">Re-upload the file</a></div>
  <?php if ($PL['errors']): ?><p style="color:#b3261e;font-size:12px;margin:6px 0 0">Apply appears when the problems in red are fixed — use Correct the figures, or fix the Excel and Re-upload. You can save a draft meanwhile.</p><?php endif; ?>
  </form>
  <form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn sm ghost">Close without saving<?= !empty($S['draft']) ? ' (the saved draft stays)' : '' ?></button></form>
<?php endif;
render_page('Update last payment status', ob_get_clean(), 'New Projects · ' . $TABS[$t] . ' · from the Excel statement (the Excel file is never stored)');
