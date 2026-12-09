<?php
/**
 * v2.71.0 / v2.73.0 — Solar PO Bills: the Solar bill follows the New Construction way of working.
 *   Abbas (Section C)    receives the supplier's bill at HO, tags it to its Solar PO (or keeps it waiting for its PO) and ticks its PO items (Unit IDs).
 *   Amanullah (Section F) revises the PO (additional work, raised and approved by him) only when an invoice is above the PO.
 *   Irfan (Section B)    makes the payment certificate and statement of account, In Finance and Paid.
 */
if (!erp_docs_ready() || !po_det_ready()) { erp_docs_not_ready('Solar PO Bills'); return; }
if (!erp_doc_can_view()) redirect('dashboard');
$canR = po_can_receive();
$date_ = function (string $f): ?string { $v = trim((string)post($f)); return $v !== '' && strtotime($v) ? date('Y-m-d', strtotime($v)) : null; };
$poRow = function (int $id): ?array { $D = erp_doc($id); if (!$D || $D['doc_type'] !== 'po_solar') return null; $D['d'] = json_decode((string)$D['data'], true) ?: []; return $D; };
$dupInv = function (string $sup, string $inv, int $notBill = 0): string {   // the same invoice of the same supplier already received?
    $b = row("SELECT b.bill_ref, b.erp_no FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id WHERE TRIM(b.invoice_ref) = ? AND LOWER(TRIM(COALESCE(NULLIF(b.supplier_name,''), s.contractor_name))) = LOWER(TRIM(?)) AND b.id <> ?", [$inv, $sup, $notBill]);
    if ($b) return 'Invoice ' . $inv . ' of ' . $sup . ' is already received (' . $b['bill_ref'] . ' · ' . $b['erp_no'] . ').';
    if (val('SELECT COUNT(*) FROM po_bill_wait WHERE bill_id IS NULL AND TRIM(invoice_ref) = ? AND LOWER(TRIM(supplier)) = LOWER(TRIM(?))', [$inv, $sup])) return 'Invoice ' . $inv . ' of ' . $sup . ' is already waiting for its PO (below).';
    return ''; };
$back = fn() => redirect('po_receive');

/* ---------- receive a bill (Abbas) */
if (is_post() && $canR && post('action') === 'receive') {
    $sup = mb_substr(trim((string)post('supplier')), 0, 200); $inv = mb_substr(trim((string)post('invoice_ref')), 0, 60); $amt = round(erp_num(post('amount')), 2);
    $idt = $date_('invoice_date'); $hdt = $date_('ho_receiving_date'); $to = (string)post('doc'); $err = [];
    if ($sup === '') $err[] = 'Type the supplier.';
    if ($inv === '') $err[] = 'Type the invoice no.';
    if (!$idt) $err[] = 'Type the invoice date.';
    if ($amt <= 0) $err[] = 'Type the bill amount.';
    if (!$hdt) $err[] = 'Type the HO receiving date.'; elseif ($hdt > date('Y-m-d')) $err[] = 'The HO receiving date cannot be in the future.';
    if ($to === '') $err[] = 'Choose the PO of this bill (or "No PO in the ERP yet").';
    if (!$err && ($m_ = $dupInv($sup, $inv))) $err[] = $m_;
    $D = null;
    if (!$err && $to !== 'wait') { $D = $poRow((int)$to); $S_ = $D ? po_status($D, po_links((int)$D['id'])) : null;
        if (!$D || $D['status'] !== 'issued') $err[] = 'That PO is not open.'; }   // v2.72.0: a bill above the PO is received too — the PO is then revised with the additional approval
    if ($err) { flash(implode(' ', $err), 'err'); $_SESSION['po_rcv'] = $_POST; $back(); }
    if ($to === 'wait') {
        q('INSERT INTO po_bill_wait (supplier, invoice_ref, invoice_date, amount, ho_receiving_date, note, created_by) VALUES (?,?,?,?,?,?,?)', [$sup, $inv, $idt, $amt, $hdt, mb_substr(trim((string)post('note')), 0, 400) ?: null, uid()]);
        flash('Bill ' . $inv . ' of ' . $sup . ' (Rs ' . number_format($amt, 2) . ') is kept waiting for its PO. Tag it below as soon as Amanullah makes the PO.');
        $back();
    }
    try { $bid = po_receive_bill($D, $amt, $inv, $idt, $hdt, $sup); } catch (Throwable $e) { flash($e->getMessage(), 'err'); $_SESSION['po_rcv'] = $_POST; $back(); }
    $B_ = row('SELECT bill_ref, erp_no FROM solar_project_bills WHERE id = ?', [$bid]);
    flash('Received: ' . $B_['bill_ref'] . ' · ' . $B_['erp_no'] . ' tagged to PO ' . $D['doc_no'] . ' (Rs ' . number_format($amt, 2) . ').');
    if (po_bill_over($poRow((int)$D['id']), $bid) > 0.5) { flash('This bill is Rs ' . number_format(po_bill_over($poRow((int)$D['id']), $bid), 2) . ' more than what is left on PO ' . $D['doc_no'] . '. Amanullah revises the PO (additional work); then tick its items.', 'warn'); $back(); }
    flash('Now tick the PO items of this bill (paste the Unit IDs from the invoice).'); redirect('po', ['id' => $D['id'], 'det' => $bid]);   // v2.73.0: Abbas ticks the items himself
}
/* ---------- a waiting bill: tag it to its PO once the PO is made (Abbas) */
if (is_post() && $canR && post('action') === 'tag_wait') {
    $W = row('SELECT * FROM po_bill_wait WHERE id = ? AND bill_id IS NULL', [(int)post('wid')]); $D = $poRow((int)post('doc'));
    if (!$W || !$D || $D['status'] !== 'issued') { flash('Choose the PO.', 'err'); $back(); }
    $S_ = po_status($D, po_links((int)$D['id']));
    if ((float)$W['amount'] > $S_['open'] + 1) flash('This bill is Rs ' . number_format((float)$W['amount'] - $S_['open'], 2) . ' more than what is still open on PO ' . $D['doc_no'] . '. Amanullah revises the PO (additional work); then tick its items.', 'warn');   // v2.72.0
    try { $bid = po_receive_bill($D, (float)$W['amount'], (string)$W['invoice_ref'], $W['invoice_date'], $W['ho_receiving_date'], (string)$W['supplier']); } catch (Throwable $e) { flash($e->getMessage(), 'err'); $back(); }
    q('UPDATE po_bill_wait SET doc_id = ?, bill_id = ?, tagged_by = ?, tagged_at = NOW() WHERE id = ?', [$D['id'], $bid, uid(), $W['id']]);
    $B_ = row('SELECT bill_ref, erp_no FROM solar_project_bills WHERE id = ?', [$bid]);
    flash('Tagged: ' . $B_['bill_ref'] . ' · ' . $B_['erp_no'] . ' on PO ' . $D['doc_no'] . '.');
    if (po_bill_over($poRow((int)$D['id']), $bid) > 0.5) $back();
    redirect('po', ['id' => $D['id'], 'det' => $bid]);
}
/* ---------- a bill sent back by Amanullah: correct the amount and / or the PO, then send it to Amanullah again (Abbas) */
if (is_post() && $canR && post('action') === 'fix') {
    $bid = (int)post('bid'); $L0 = po_link_of_sp($bid); $B = row('SELECT * FROM solar_project_bills WHERE id = ?', [$bid]);
    if (!$L0 || !$B || po_det_state($L0) === 'done' || !empty($B['handover_date']) || !empty($B['payment_date'])) { flash('This bill cannot be changed here.', 'err'); $back(); }
    $amt = round(erp_num(post('amount')), 2); $D = $poRow((int)post('doc')); $err = [];
    if ($amt <= 0) $err[] = 'Type the bill amount.';
    if (!$D || $D['status'] !== 'issued') $err[] = 'Choose the PO.';
    if (!$err) { $S_ = po_status($D, po_links((int)$D['id'])); $free_ = $S_['open'] + ((int)$D['id'] === (int)$L0['doc_id'] ? (float)$L0['amount'] : 0);
        if ($amt > $free_ + 1) flash('The bill is Rs ' . number_format($amt - $free_, 2) . ' more than what is still open on PO ' . $D['doc_no'] . '. Amanullah revises the PO (additional work); then tick its items.', 'warn'); }   // v2.72.0
    if ($err) { flash(implode(' ', $err), 'err'); $back(); }
    $oldSp = (int)$B['solar_project_id'];
    if ((int)$D['id'] !== (int)$L0['doc_id']) {   // tagged to the wrong PO: move the bill to the right PO's Solar project
        $sp = po_solar_project($D); $D = $poRow((int)$D['id']);
        $seq = (int)val("SELECT IFNULL(MAX(seq_no),0) + 1 FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = 'solar'", [$sp]); $ref = 'Solar ' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
        $adv = erp_num($D['d']['advance_pct'] ?? 0); $rec = $adv > 0 && $adv < 100 ? round($adv / 100, 4) : null;
        q('UPDATE solar_project_bills SET solar_project_id = ?, seq_no = ?, bill_ref = ?, recovery_pct = ?, updated_by = ? WHERE id = ?', [$sp, $seq, $ref, $rec, uid(), $bid]);
        q("DELETE FROM po_bill_lines WHERE bill_src = 'sp' AND bill_id = ?", [$bid]);
        q('UPDATE po_links SET doc_id = ? WHERE id = ?', [$D['id'], $L0['id']]);
        audit('solar_bill', $bid, 'update', 'po', $B['bill_ref'] . ' on PO #' . $L0['doc_id'], $ref . ' on PO ' . $D['doc_no']);
    }
    if (abs($amt - (float)$B['workdone_amount']) > 0.004) { q('UPDATE solar_project_bills SET workdone_amount = ?, updated_by = ? WHERE id = ?', [$amt, uid(), $bid]); audit('solar_bill', $bid, 'update', 'workdone_amount', $B['workdone_amount'], $amt); }
    q('UPDATE po_links SET amount = ?, det_state = ?, det_note = NULL, det_by = ?, det_at = NOW() WHERE id = ?', [$amt, 'pending', uid(), $L0['id']]);
    recalc_solar_project($oldSp); recalc_solar_project((int)val('SELECT solar_project_id FROM solar_project_bills WHERE id = ?', [$bid])); erp_fill_missing();
    flash('Corrected: Rs ' . number_format($amt, 2) . ' on PO ' . $D['doc_no'] . '.');
    if (po_bill_over($poRow((int)$D['id']), $bid) > 0.5) $back();
    redirect('po', ['id' => $D['id'], 'det' => $bid]);
}

/* ---------- page */
$OPEN = po_solar_open();
$LK = rows("SELECT l.*, b.bill_ref, b.erp_no, b.invoice_ref, b.invoice_date, b.ho_receiving_date, b.workdone_amount, b.supplier_name, d.doc_no, d.party FROM po_links l JOIN solar_project_bills b ON b.id = l.bill_id JOIN erp_docs d ON d.id = l.doc_id
            WHERE l.bill_src = 'sp' AND l.det_state IN ('pending', 'returned') AND b.payment_date IS NULL ORDER BY l.det_at, l.id");
foreach ($LK as &$r_) $r_['over'] = po_bill_over($poRow((int)$r_['doc_id']), (int)$r_['bill_id']); unset($r_);
$OVR = array_values(array_filter($LK, fn($r) => $r['over'] > 0.5)); $TCK = array_values(array_filter($LK, fn($r) => $r['over'] <= 0.5));
$WAIT = rows('SELECT * FROM po_bill_wait WHERE bill_id IS NULL ORDER BY id');
$keep = $_SESSION['po_rcv'] ?? []; unset($_SESSION['po_rcv']);
$sup = array_values(array_unique(array_merge(array_map(fn($D) => (string)$D['party'], $OPEN), array_column(rows('SELECT name FROM contractors WHERE is_active = 1 ORDER BY name'), 'name'))));
$poOpts = function (string $party, int $cur = 0) use ($OPEN): string {   // POs of this supplier first
    $a = $OPEN; usort($a, fn($x, $y) => (strcasecmp(trim($y['party']), trim($party)) === 0) <=> (strcasecmp(trim($x['party']), trim($party)) === 0));
    $o = '<option value="">— choose the PO —</option>';
    foreach ($a as $D) $o .= '<option value="' . (int)$D['id'] . '"' . ((int)$D['id'] === $cur ? ' selected' : '') . '>' . h($D['doc_no'] . ' · ' . $D['party'] . ' · open Rs ' . number_format($D['open'], 2)) . '</option>';
    return $o; };
ob_start(); ?>
<style>.chip{font-size:11px;font-weight:600;padding:1px 7px;border:1px solid;white-space:nowrap;display:inline-block}.chip.ok{color:#145440;border-color:#088C45;background:#E3F2EA}.chip.can{color:#1F3F7A;border-color:#5B7DB8;background:#E8EEF8}.chip.no{color:#4F5B55;border-color:#C9D3CD;background:#fff}
#rcvPOs tr.dim td{color:#8A8F8C}#rcvPOs tr.hide{display:none}</style>
<?= kpis([['Waiting for a PO', (string)count($WAIT), 't3', [['Amount', big(array_sum(array_column($WAIT, 'amount')))]]], ['Items not ticked yet (Abbas)', (string)count($TCK), 't2', [['Amount', big(array_sum(array_column($TCK, 'workdone_amount')))]]],
          ['Need PO revision (Amanullah)', (string)count($OVR), 't5', [['Amount over', big(array_sum(array_column($OVR, 'over')))]]], ['Solar POs with money open', (string)count(array_filter($OPEN, fn($x) => $x['open'] > 0.5)), '', [['Still open', big(array_sum(array_column($OPEN, 'open')))]]]]) ?>
<?php if ($canR): ?>
<form method="post" class="panel pad" id="rcvForm" style="margin:14px 0;border-top:3px solid var(--tcf-orange)"><?= csrf_field() ?><input type="hidden" name="action" value="receive">
<b>Receive a Solar bill at HO</b> <span class="muted">— type what is on the supplier's bill and choose its PO. Next you tick its PO items (paste the Unit IDs from the invoice).</span>
<div class="form-grid g4" style="margin-top:8px">
<div class="fld sd" style="grid-column:span 2"><label>Supplier (M/S)</label><input type="text" name="supplier" id="rcvSup" list="dl_rcv_sup" value="<?= h((string)($keep['supplier'] ?? '')) ?>" required><datalist id="dl_rcv_sup"><?php foreach ($sup as $s_) echo '<option value="' . h($s_) . '">'; ?></datalist></div>
<div class="fld sd"><label>Bill amount (Rs)</label><input type="text" name="amount" id="rcvAmt" class="mono" value="<?= h((string)($keep['amount'] ?? '')) ?>" required></div>
<div class="fld sd"><label>Supplier's invoice no.</label><input type="text" name="invoice_ref" value="<?= h((string)($keep['invoice_ref'] ?? '')) ?>" required></div>
<div class="fld sd"><label>Invoice date</label><input type="date" name="invoice_date" value="<?= h((string)($keep['invoice_date'] ?? '')) ?>" required></div>
<div class="fld sd"><label>HO receiving date</label><input type="date" name="ho_receiving_date" value="<?= h((string)($keep['ho_receiving_date'] ?? date('Y-m-d'))) ?>" required></div>
<div class="fld" style="grid-column:span 2"><label>Note (optional)</label><input type="text" name="note" value="<?= h((string)($keep['note'] ?? '')) ?>"></div>
</div>
<div class="section-title" style="font-size:12px">Choose the PO of this bill <span class="muted" style="font-weight:400" id="rcvHint">— type the supplier and the amount: that supplier's POs come first, and a PO whose open amount equals the bill is marked. A bill above the PO can be received; Amanullah then revises the PO (additional work).</span></div>
<div class="scrollx"><table class="ledger" id="rcvPOs"><thead><tr><th></th><th>PO No.</th><th>Date</th><th>Supplier</th><th>Purpose</th><th class="num">PO amount</th><th class="num">Billed</th><th class="num">Still open</th><th></th></tr></thead><tbody>
<?php foreach ($OPEN as $D): ?>
<tr data-party="<?= h(mb_strtolower(trim((string)$D['party']))) ?>" data-open="<?= h((string)$D['open']) ?>"><td><input type="radio" name="doc" value="<?= (int)$D['id'] ?>" aria-label="Tag to PO <?= h($D['doc_no']) ?>"<?= (string)($keep['doc'] ?? '') === (string)$D['id'] ? ' checked' : '' ?>></td>
<td><a href="<?= h(url('po', ['id' => $D['id']])) ?>" target="_blank"><?= h(erp_doc_no_label($D)) ?></a></td><td><?= h(dmy($D['doc_date'])) ?></td><td><?= h((string)$D['party']) ?></td><td><?= h(mb_strimwidth((string)($D['d']['purpose'] ?? ''), 0, 60, '…')) ?></td>
<td class="num mono"><?= number_format((float)$D['amount'], 2) ?></td><td class="num mono"><?= number_format((float)$D['billed'], 2) ?></td><td class="num mono"><?= number_format((float)$D['open'], 2) ?></td><td class="m"></td></tr>
<?php endforeach; ?>
<tr data-wait="1"><td><input type="radio" name="doc" value="wait" aria-label="No PO in the ERP yet"<?= (string)($keep['doc'] ?? '') === 'wait' ? ' checked' : '' ?>></td><td colspan="8"><b>No PO in the ERP yet</b> <span class="muted">— keep the bill waiting for its PO (Amanullah sees it in the list below)</span></td></tr>
</tbody></table></div>
<div class="actions" style="margin-top:8px"><button class="btn" data-confirm="Receive this bill and tag it?">Receive bill</button></div>
</form>
<script>
(function () { var f = document.getElementById('rcvForm'); if (!f) return; var sup = document.getElementById('rcvSup'), amt = document.getElementById('rcvAmt'), body = f.querySelector('#rcvPOs tbody');
  var n = function (v) { var x = Number(String(v || '').replace(/,/g, '')); return isNaN(x) ? 0 : x; };
  function upd() { var s = sup.value.trim().toLowerCase(), a = n(amt.value), rows = Array.prototype.slice.call(body.querySelectorAll('tr[data-party]'));
    rows.forEach(function (tr) { var o = n(tr.getAttribute('data-open')), same = s !== '' && (tr.getAttribute('data-party') === s || tr.getAttribute('data-party').indexOf(s) !== -1 || s.indexOf(tr.getAttribute('data-party')) !== -1), m = tr.querySelector('.m'), r = tr.querySelector('input');
      var exact = a > 0 && Math.abs(o - a) <= 1, can = a <= 0 || a <= o + 1; tr.setAttribute('data-score', (same ? 4 : 0) + (exact ? 2 : 0) + (can ? 1 : 0));
      m.innerHTML = a > 0 ? (exact ? '<span class="chip ok">Open amount = bill amount</span>' : (can ? '<span class="chip can">Can take this bill</span>' : '<span class="chip no">Bill is Rs ' + (a - o).toLocaleString('en-US', {maximumFractionDigits: 2}) + ' over — PO revision needed</span>')) : '';
      tr.classList.toggle('dim', s !== '' && !same); });
    rows.sort(function (x, y) { return n(y.getAttribute('data-score')) - n(x.getAttribute('data-score')); }).forEach(function (tr) { body.insertBefore(tr, body.querySelector('tr[data-wait]')); });
    var best = rows.filter(function (tr) { return n(tr.getAttribute('data-score')) >= 7; }); if (best.length === 1 && !f.querySelector('input[name=doc]:checked')) best[0].querySelector('input').checked = true; }
  sup.addEventListener('input', upd); amt.addEventListener('input', upd); upd(); })();
</script>
<?php endif; ?>
<div class="section-title">Received — PO items not ticked yet <span class="muted" style="font-weight:400;font-size:11px">— Abbas ticks the items of each bill on its PO page; a bill above the PO waits for Amanullah's PO revision</span></div>
<?= ledger([['Bill', fn($r) => '<a href="' . h(url('sp_bill', ['id' => $r['bill_id']])) . '">' . h($r['bill_ref'] . ' · ' . $r['erp_no']) . '</a>', 'html'], ['Supplier', fn($r) => $r['supplier_name'] ?: $r['party']], ['Invoice', fn($r) => $r['invoice_ref'] . ' · ' . dmy($r['invoice_date'])],
    ['Received', 'ho_receiving_date', 'date'], ['PO', fn($r) => '<a href="' . h(url('po', ['id' => $r['doc_id']])) . '">' . h($r['doc_no']) . '</a>', 'html'], ['Amount', 'workdone_amount', 'money'],
    ['PO check', fn($r) => $r['over'] > 0.5 ? '<span class="chip no" style="color:#b3261e;border-color:#b3261e">Needs PO revision · Rs ' . number_format($r['over'], 2) . ' over — Amanullah</span>' . (erp_doc_can_make('po_solar') ? ' <a class="btn sm" href="' . h(url('po', ['id' => $r['doc_id'], 'edit' => 1, 'for' => $r['bill_id']])) . '">Revise the PO</a>' : '') : '<span class="chip ok">Within the PO</span>' . (po_can_detail() ? ' <a class="btn sm" href="' . h(url('po', ['id' => $r['doc_id'], 'det' => $r['bill_id']])) . '#mbForm">Tick the items</a>' : ''), 'html'],
    ['', fn($r) => $canR ? '<form method="post" class="stf" style="display:flex;gap:4px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="action" value="fix"><input type="hidden" name="bid" value="' . (int)$r['bill_id'] . '"><input type="text" name="amount" value="' . h(number_format((float)$r['workdone_amount'], 2, '.', '')) . '" class="mono" style="width:110px" aria-label="Bill amount"><select name="doc" style="max-width:240px" aria-label="PO">' . $poOpts((string)($r['supplier_name'] ?: $r['party']), (int)$r['doc_id']) . '</select><button class="btn sm ghost">Correct</button></form>' : '', 'html']], $LK, 'Every received bill has its items ticked.') ?>
<div class="section-title">Waiting for a PO <span class="muted" style="font-weight:400;font-size:11px">— received at HO before the PO was made in the ERP. Amanullah: make the PO; Abbas: tag the bill to it.</span></div>
<?= ledger([['Received', 'ho_receiving_date', 'date'], ['Supplier', 'supplier'], ['Invoice', fn($r) => $r['invoice_ref'] . ' · ' . dmy($r['invoice_date'])], ['Amount', 'amount', 'money'], ['Note', 'note'],
    ['', fn($r) => $canR ? '<form method="post" class="stf" style="display:flex;gap:4px">' . csrf_field() . '<input type="hidden" name="action" value="tag_wait"><input type="hidden" name="wid" value="' . (int)$r['id'] . '"><select name="doc" style="max-width:300px" aria-label="PO">' . $poOpts((string)$r['supplier']) . '</select><button class="btn sm">Tag to PO</button></form>' : '', 'html']], $WAIT, 'No bill is waiting for a PO.') ?>
<p class="muted" style="font-size:11.5px">After ticking the items: Abbas hands the bill to Accounts (With Accounts) on the PO page or the bill page; Irfan makes the payment certificate and statement of account, submits it to Finance with the Bill Scan ID and enters the payment. The contractor gets the payment email as for every bill.</p>
<?php render_page('Solar PO Bills', ob_get_clean(), 'Abbas receives, tags & ticks the items · Amanullah revises a PO when an invoice is above it · Irfan: sheets, Finance, payment');
