<?php
/** v2.68.0 — one Purchase Order: make (OFM PO inside a New Construction project / Solar PO from an approved PR), see, change (a new revision), PDF,
 *  and the supplier's bills linked to it (Abbas). Makes / changes: Naveed (Section D) + Admin. Links bills: Abbas (Section C) + Admin. Others can read. */
if (!erp_docs_ready()) { erp_docs_not_ready('Purchase Order'); return; }
if (!erp_doc_can_view()) redirect('dashboard');
$id = (int)get('id', 0);
$D = $id ? erp_doc($id) : null;
if ($id && (!$D || !in_array($D['doc_type'], ['po_ofm', 'po_solar'], true))) { flash('PO not found.', 'err'); redirect('po_register'); }
if ($D) $D = po_ensure_keys($D);   // v2.70.0: every line gets its own key (bills are tied to it); an older Solar PO remembers its PR quantities
$type = $D ? (string)$D['doc_type'] : ((string)get('new') === 'po_solar' ? 'po_solar' : 'po_ofm');
$solar = $type === 'po_solar';
$pid = $D ? (int)$D['project_id'] : (int)get('project', 0);
$P = $pid ? row('SELECT * FROM projects WHERE id = ?', [$pid]) : null;
$can = erp_doc_can_make($type);
$listPage = $solar ? 'po_solar' : 'po_ofm';

/* ---------- new OFM PO: choose the project first */
if (!$D && !$solar && !$P) {
    if (!$can) { flash('Only Naveed (Section D) and Admin make POs.', 'warn'); redirect($listPage); }
    $PR = rows("SELECT p.id, p.unit_id, p.name, p.ofm_supplier_name, p.contractor_name, ly.value fy FROM projects p LEFT JOIN lookups ly ON ly.id = p.build_year_id WHERE p.non_budgeted = 0 AND p.is_awarded = 1 ORDER BY ly.sort_order DESC, p.name");
    ob_start(); ?>
<form method="get" class="panel pad" style="max-width:760px"><input type="hidden" name="p" value="po"><input type="hidden" name="new" value="po_ofm">
<p style="margin-top:0">An OFM PO is made inside its New Construction project, so it is charged to that project. Choose the project:</p>
<div class="fld"><label>Awarded New Construction project</label><select name="project" required><option value="">— choose —</option>
<?php foreach ($PR as $r) echo '<option value="' . (int)$r['id'] . '">' . h(($r['unit_id'] ? $r['unit_id'] . ' · ' : '') . $r['name'] . ($r['fy'] ? ' (' . $r['fy'] . ')' : '')) . '</option>'; ?></select></div>
<div class="actions" style="margin-top:10px"><button class="btn">Continue</button> <a class="btn ghost" href="<?= h(url($listPage)) ?>">Cancel</a></div></form>
<?php render_page('New OFM Purchase Order', ob_get_clean(), 'Step 1 of 2 — choose the project'); return;
}

$T = tpl_get(ERP_DOC_TYPES[$type]['tpl']);
$d = $D ? $D['d'] : [];
if (!$D) {   // starting values of a new PO
    $d = ['title' => $T['title'], 'strn' => $T['strn'], 'salutation' => $T['salutation'], 'intro' => $T['intro'], 'transport_note' => $T['transport_note'], 'terms' => $T['terms'], 'signs' => $T['signs'], 'note' => $T['note'],
          'supplier' => $P ? (string)$P['ofm_supplier_name'] : '', 'project_name' => $P ? (string)$P['name'] : '', 'project_ids' => $P ? str_replace('/', ' & ', (string)$P['unit_id']) : '',
          'site_contractor' => $P ? (string)$P['contractor_name'] : '', 'site_address' => $P ? (string)$P['name'] : '', 'lines' => [], 'transport' => 0, 'qty_label' => $solar ? '' : 'in Tons'];
}
if (!$D && !$can) { flash('POs are made by Naveed (Section D) and Admin. You can see every PO in the register.', 'warn'); redirect($listPage); }
$edit = $can && (!$D || (get('edit') && $D['status'] !== 'cancelled'));

/* ---------- save */
if (is_post() && post('action') === 'save' && $can && (!$D || $D['status'] !== 'cancelled')) {
    $txt = fn($k, $max = 400) => substr(trim(str_replace("\r", '', (string)post($k, ''))), 0, $max);
    $nd = ['title' => $txt('title', 80) ?: 'PURCHASE ORDER', 'strn' => $txt('strn', 40), 'salutation' => $txt('salutation', 80), 'intro' => $txt('intro', 600),
           'supplier' => $txt('supplier', 200), 'address' => $txt('address'), 'contact' => $txt('contact', 120), 'cell' => $txt('cell', 120), 'email' => $txt('email', 160), 'offer' => $txt('offer', 200),
           'project_name' => $txt('project_name'), 'project_ids' => $txt('project_ids', 120), 'lines' => po_lines_from_post(), 'transport' => erp_num(post('transport')), 'transport_note' => $txt('transport_note', 200), 'qty_label' => $txt('qty_label', 30),
           'terms' => $txt('terms', 12000), 'signs' => $txt('signs', 1000), 'note' => $txt('note', 1000), 'site_contractor' => $txt('site_contractor', 200), 'site_contacts' => $txt('site_contacts'), 'site_address' => $txt('site_address')];
    if ($solar) { $nd['solar_head'] = $txt('solar_head', 200); if ($D && !empty($D['d']['sp_id'])) $nd['sp_id'] = (int)$D['d']['sp_id']; }   // v2.69.0: Solar budget head; the PO's Solar project is kept
    if ($solar) $nd += ['pr_date' => $txt('pr_date', 20), 'expense_type' => $txt('expense_type', 120), 'purpose' => $txt('purpose', 400), 'advance_pct' => $txt('advance_pct', 10), 'pr_created_by' => $txt('pr_created_by', 120), 'item_code' => $txt('item_code', 40), 'pr_total' => $txt('pr_total', 30)];
    if ($solar) foreach ($nd['lines'] as &$ln_) if (trim((string)$ln_['campus']) === '' && $ln_['unit_id'] !== '') {   // region · area of the Unit ID from the school list (OMS)
        $u_ = preg_split('/[^0-9]+/', $ln_['unit_id'])[0] ?? ''; $sc_ = $u_ !== '' ? row("SELECT region, area FROM solar_schools WHERE unit_id = ? ORDER BY (unit_status = 'Active') DESC, id LIMIT 1", [$u_]) : null;
        if ($sc_) $ln_['campus'] = trim(implode(' · ', array_filter([(string)$sc_['region'], (string)$sc_['area']])));
    }
    unset($ln_);
    if ($solar) $nd['change_reason'] = $txt('change_reason', 400);   // v2.70.0: why the PO is different from the PR
    $no = $txt('doc_no', 60); $date = $txt('doc_date', 10); $amount = po_total($nd['lines'], (float)$nd['transport']);
    $err = [];
    if ($no === '') $err[] = 'PO Number is empty.';
    elseif (val("SELECT COUNT(*) FROM erp_docs WHERE doc_type IN ('po_ofm','po_solar') AND doc_no = ? AND id <> ?", [$no, $D ? (int)$D['id'] : 0])) $err[] = 'PO Number ' . $no . ' is already used.';
    if ($nd['supplier'] === '') $err[] = 'Supplier is empty.';
    if (!array_filter($nd['lines'], fn($l) => empty($l['rm']))) $err[] = 'The PO has no lines.';
    if ($D) { $byK_ = []; foreach ($nd['lines'] as $i_ => $l_) $byK_[(string)($l_['k'] ?? '')] = [$i_ + 1, $l_];   // v2.70.0: a billed line can't be removed or cut below what is billed
        foreach (po_alloc((int)$D['id']) as $k_ => $a_) {
            if ($k_ === 'T') { if (erp_num($nd['transport']) < $a_['amt'] - 0.5) $err[] = 'Transport is already billed for ' . number_format($a_['amt'], 2) . ', so it cannot be less than that.'; continue; }
            if (!isset($byK_[$k_]) || !empty($byK_[$k_][1]['rm'])) $err[] = 'A line already billed (' . erp_qty_txt($a_['qty']) . ' in ' . implode(', ', array_column($a_['bills'], 'ref')) . ') cannot be removed.';
            elseif (erp_num($byK_[$k_][1]['qty']) < $a_['qty'] - 0.00001) $err[] = 'S# ' . $byK_[$k_][0] . ': quantity cannot be less than the ' . erp_qty_txt($a_['qty']) . ' already billed.';
        } }
    if ($solar && $nd['solar_head'] === '') $err[] = 'Choose the Solar budget head.';
    $advNew_ = $solar ? erp_num($nd['advance_pct']) : 0.0; $advChg_ = $solar && $D && abs($advNew_ - erp_num($D['d']['advance_pct'] ?? 0)) > 0.00001;   // v2.70.1: the advance % can be added, changed or removed
    if ($solar && ($advNew_ < 0 || $advNew_ >= 100)) $err[] = 'Advance % must be between 0 and 99 (0 or blank = no advance).';
    elseif ($advChg_ && ($blk_ = po_adv_block($D))) $err[] = $blk_;
    if (!strtotime($date)) $err[] = 'PO Date is not a date.';
    if ($solar && $D) {   // v2.72.0: a Solar PO amount goes up only with the additional approval (invoice above the PO); a lower invoice needs no revision
        $nd['approvals'] = $D['d']['approvals'] ?? [];
        if ($amount > (float)$D['amount'] + 0.5) { $ap_ = ['reason' => $txt('appr_reason', 400)];   // v2.73.0: raised and approved by Amanullah himself — only the reason is typed
            if ($ap_['reason'] === '') $err[] = 'The PO amount goes up from ' . number_format((float)$D['amount'], 2) . ' to ' . number_format($amount, 2) . ' — type why (the additional work).';
            else $nd['approvals'][] = $ap_ + ['rev' => (int)$D['rev'] + 1, 'from' => (float)$D['amount'], 'to' => $amount, 'at' => date('Y-m-d H:i'), 'uid' => uid(), 'by' => (string)(user()['full_name'] ?? '')]; }
    }
    if ($solar && $nd['pr_total'] !== '' && $nd['change_reason'] === '' && po_pr_diff($nd)['diff']) $err[] = 'The PO (' . number_format($amount, 2) . ') is different from the PR (' . number_format(erp_num($nd['pr_total']), 2) . ') — type why, in the box under the items.';   // v2.70.0: lines can be added / removed
    if ($err) { flash(implode(' ', $err), 'err'); $d = $nd; $edit = true; $postedNo = $no; $postedDate = $date; }
    else {
        $bc = $solar ? (post('budget_class') === 'OPEX' ? 'OPEX' : 'CAPEX') : 'CAPEX';
        $newId = erp_doc_save($D, $type, ['doc_no' => $no, 'doc_date' => date('Y-m-d', strtotime($date)), 'project_id' => $P ? (int)$P['id'] : null, 'pr_no' => $solar ? $txt('pr_no', 60) : null,
            'party' => $nd['supplier'], 'amount' => $amount, 'budget_class' => $bc, 'material' => substr(po_materials($nd['lines']), 0, 120), 'tpl_ver' => (int)$T['ver']], $nd);
        if (!$D) po_no_taken($no);
        if ($solar && !empty($nd['sp_id'])) q('UPDATE solar_projects SET solar_requisition = ?, solar_awarded = ? WHERE id = ?', [$amount, $amount, (int)$nd['sp_id']]);   // v2.70.0: the PO's Solar project follows the PO amount
        if ($advChg_) po_adv_apply($D, $advNew_, $amount);   // v2.70.1: unpaid bills recover the new %; a recorded advance follows it
        flash($D ? 'PO saved' . ((int)(erp_doc($newId)['rev'] ?? 0) > (int)$D['rev'] ? ' as Revision ' . (int)erp_doc($newId)['rev'] . ' — the previous version is kept below.' : '.') : 'PO ' . $no . ' saved. It is in the PO Register now.');
        redirect('po', ['id' => $newId]);
    }
}
/* ---------- v2.70.0: make a bill from this PO — item by item, as many times as needed (OFM: Abbas; Solar: Abbas / Amanullah; Admin) */
if (is_post() && $D && post('action') === 'make_bill' && po_can_bill($D) && $D['status'] === 'issued') {
    if (!po_lines_ready()) { flash('Run the database update first: Settings → Run updates.', 'err'); redirect('po', ['id' => $D['id']]); }
    $S0 = po_status($D, po_links((int)$D['id'])); $BL0 = po_bill_lines_of($D); $AL0 = po_alloc((int)$D['id']);
    $inv = mb_substr(trim((string)post('invoice_ref')), 0, 60); $idt = trim((string)post('invoice_date')); $hdt = trim((string)post('ho_receiving_date'));
    $idt = $idt !== '' && strtotime($idt) ? date('Y-m-d', strtotime($idt)) : null; $hdt = $hdt !== '' && strtotime($hdt) ? date('Y-m-d', strtotime($hdt)) : null;
    $err = []; $pick = []; $amt = 0.0; $took = [];
    foreach ((array)($_POST['pq'] ?? []) as $k_ => $v_) {
        $k_ = (string)$k_; if (!isset($BL0[$k_]) || empty($_POST['pk'][$k_])) continue;
        $q_ = erp_num($v_); if ($q_ <= 0) continue; $ln_ = $BL0[$k_]; $left_ = erp_num($ln_['qty']) - (float)($AL0[$k_]['qty'] ?? 0);
        if ($q_ > $left_ + 0.00001) { $err[] = ($k_ === 'T' ? 'Transport' : 'S# ' . $ln_['sno']) . ': ' . erp_qty_txt($q_) . ' is more than what is left (' . erp_qty_txt(max(0, $left_)) . ').'; continue; }
        $a_ = round($q_ * erp_num($ln_['rate']), 2); $pick[] = ['k' => $k_, 'qty' => $q_, 'rate' => erp_num($ln_['rate']), 'amount' => $a_, 'unit' => (string)$ln_['unit']]; $amt += $a_; $took[$k_] = $q_;
    }
    $amt = round($amt, 2);
    if (!$pick && !$err) $err[] = 'Tick the items in this bill and their quantity.';
    if ($pick && $amt > $S0['open'] + 1) $err[] = 'This bill (' . number_format($amt, 2) . ') is more than what is still open on the PO (' . number_format($S0['open'], 2) . ').';
    if ($inv === '') $err[] = 'Type the supplier\'s invoice no.';
    if (!$idt) $err[] = 'Type the invoice date.';
    if ($inv !== '' && $type === 'po_ofm' && val("SELECT COUNT(*) FROM bills WHERE project_id = ? AND bill_type = 'ofm' AND TRIM(invoice_ref) = ?", [(int)$D['project_id'], $inv])) $err[] = 'Invoice no. ' . $inv . ' is already on an OFM bill of this project.';
    if ($inv !== '' && $type === 'po_solar' && !empty($D['d']['sp_id']) && val("SELECT COUNT(*) FROM solar_project_bills WHERE solar_project_id = ? AND TRIM(invoice_ref) = ?", [(int)$D['d']['sp_id'], $inv])) $err[] = 'Invoice no. ' . $inv . ' is already on a bill of this PO.';
    if ($err) { flash(implode(' ', $err), 'err'); redirect('po', ['id' => $D['id']]); }
    $last = true; foreach ($BL0 as $k_ => $ln_) if ((float)($AL0[$k_]['qty'] ?? 0) + ($took[$k_] ?? 0) < erp_num($ln_['qty']) - 0.00001) { $last = false; break; }   // nothing left after this bill
    try { [$src_, $bid_, $u_] = po_make_bill($D, $amt, $inv, $idt, $hdt, mb_substr(trim((string)post('wh')), 0, 40), $pick, $last); }
    catch (Throwable $e) { flash($e->getMessage(), 'err'); redirect('po', ['id' => $D['id']]); }
    $B_ = row('SELECT erp_no, bill_ref FROM ' . ($src_ === 'sp' ? 'solar_project_bills' : 'bills') . ' WHERE id = ?', [$bid_]);
    flash(($type === 'po_ofm' ? 'OFM bill ' : '') . $B_['bill_ref'] . ' · ' . $B_['erp_no'] . ' made from PO ' . $D['doc_no'] . ': ' . count($pick) . ' item(s), Rs ' . number_format($amt, 2) . ($last ? ' — this is the last bill of the PO.' : '. The rest of the PO stays open for the next bill.') . ' Move it forward from the PO page or the bill page.');
    redirect('po', ['id' => $D['id']]);
}
/* ---------- v2.70.0: Solar PO advance (Option C) — recorded on the PO's Solar project; every bill then deducts the advance % */
if (is_post() && $D && post('action') === 'adv_record' && ($type === 'po_solar' ? po_can_receive() : po_can_bill($D)) && $D['status'] === 'issued') {   // v2.71.0: the advance invoice is received by Abbas
    [$pct_, $due_] = po_advance($D); $amt = trim((string)post('amount')) !== '' ? round(erp_num(post('amount')), 2) : $due_;
    $idt = trim((string)post('invoice_date')); $idt = $idt !== '' && strtotime($idt) ? date('Y-m-d', strtotime($idt)) : null;
    $err = [];
    if ($pct_ <= 0) $err[] = 'This PO has no advance %.';
    if ($amt <= 0 || $amt > (float)$D['amount']) $err[] = 'The advance amount is not right.';
    if (!$idt) $err[] = 'Type the date of the advance invoice.';
    if (!$err) { try { $sp_ = po_solar_project($D); } catch (Throwable $e) { $err[] = $e->getMessage(); } }
    if (!$err) { $P_ = row('SELECT * FROM solar_projects WHERE id = ?', [$sp_]);
        if ((float)$P_['adv_amount'] > 0) $err[] = 'The advance is already recorded.';
        if (val('SELECT COUNT(*) FROM solar_project_bills WHERE solar_project_id = ? AND payment_date IS NOT NULL', [$sp_])) $err[] = 'A bill of this PO is already paid, so the advance can no longer be added here.'; }
    if ($err) { flash(implode(' ', $err), 'err'); redirect('po', ['id' => $D['id']]); }
    q('UPDATE solar_projects SET adv_amount = ?, adv_invoice_date = ?, updated_by = ? WHERE id = ?', [$amt, $idt, uid(), $sp_]);
    audit('solar_project', $sp_, 'update', 'adv_amount', $P_['adv_amount'], $amt); audit('solar_project', $sp_, 'update', 'adv_invoice_date', $P_['adv_invoice_date'], $idt);
    recalc_solar_project($sp_);
    flash('Advance Rs ' . number_format($amt, 2) . ' (' . erp_qty_txt($pct_) . '%) recorded on PO ' . $D['doc_no'] . '. Every bill of this PO now deducts ' . erp_qty_txt($pct_) . '% until the advance is recovered.');
    redirect('po', ['id' => $D['id']]);
}
/* ---------- v2.70.1: add / change / remove the advance % of a Solar PO from the PO page (saved as the next revision) */
if (is_post() && $D && post('action') === 'adv_pct' && erp_doc_can_make('po_solar') && $type === 'po_solar' && $D['status'] !== 'cancelled') {   // v2.71.0: the PO's advance % — Amanullah
    $new = trim((string)post('advance_pct')) === '' ? 0.0 : erp_num(post('advance_pct')); $old = erp_num($D['d']['advance_pct'] ?? 0); $err = [];
    if ($new < 0 || $new >= 100) $err[] = 'Advance % must be between 0 and 99.';
    elseif (abs($new - $old) < 0.00001) $err[] = $old > 0 ? 'The advance is already ' . erp_qty_txt($old) . '%.' : 'This PO has no advance.';
    elseif ($b_ = po_adv_block($D)) $err[] = $b_;
    if ($err) { flash(implode(' ', $err), 'err'); redirect('po', ['id' => $D['id']]); }
    $nd = $D['d']; $nd['advance_pct'] = $new > 0 ? erp_qty_txt($new) : '';
    $newId = erp_doc_save($D, $type, ['doc_no' => $D['doc_no'], 'doc_date' => $D['doc_date'], 'project_id' => $D['project_id'], 'pr_no' => $D['pr_no'], 'party' => $D['party'], 'amount' => (float)$D['amount'],
        'budget_class' => $D['budget_class'], 'material' => $D['material'], 'tpl_ver' => $D['tpl_ver']], $nd);
    po_adv_apply($D, $new, (float)$D['amount']);
    flash(($new > 0 ? 'Advance set to ' . erp_qty_txt($new) . '% (Rs ' . number_format((float)$D['amount'] * $new / 100, 2) . ').' : 'Advance removed from this PO.') . ' Saved as Revision ' . (int)(erp_doc($newId)['rev'] ?? 0) . '; bills of this PO not yet paid now deduct ' . ($new > 0 ? erp_qty_txt($new) . '%.' : 'nothing.'));
    redirect('po', ['id' => $D['id']]);
}
/* ---------- v2.70.1: change or un-record the recorded advance (before it is submitted to Finance) */
if (is_post() && $D && post('action') === 'adv_edit' && po_can_receive() && $type === 'po_solar') {   // v2.71.0: the recorded advance invoice — Abbas
    [$pct_, $due_, $P_] = po_advance($D); $clear = post('clear') === '1'; $err = [];
    if (!$P_ || (float)$P_['adv_amount'] <= 0) $err[] = 'No advance is recorded on this PO.';
    elseif ($b_ = po_adv_block($D)) $err[] = $b_;
    $amt = round(erp_num(post('amount')), 2); $idt = trim((string)post('invoice_date')); $idt = $idt !== '' && strtotime($idt) ? date('Y-m-d', strtotime($idt)) : null;
    if (!$clear && !$err) { if ($amt <= 0 || $amt > (float)$D['amount']) $err[] = 'The advance amount is not right.'; if (!$idt) $err[] = 'Type the date of the advance invoice.'; }
    if ($err) { flash(implode(' ', $err), 'err'); redirect('po', ['id' => $D['id']]); }
    $set_ = $clear ? ['adv_amount' => null, 'adv_invoice_date' => null] : ['adv_amount' => $amt, 'adv_invoice_date' => $idt];
    foreach ($set_ as $f_ => $v_) if ((string)$P_[$f_] !== (string)$v_) { q("UPDATE solar_projects SET $f_ = ?, updated_by = ? WHERE id = ?", [$v_, uid(), $P_['id']]); audit('solar_project', (int)$P_['id'], 'update', $f_, $P_[$f_], $v_); }
    recalc_solar_project((int)$P_['id']);
    flash($clear ? 'The recorded advance is taken off. Bills of this PO deduct nothing until an advance is recorded again.' : 'Advance changed to Rs ' . number_format($amt, 2) . '.');
    redirect('po', ['id' => $D['id']]);
}
/* ---------- v2.71.0: Amanullah adds the PO item details of a bill received by Abbas (the items must add up to the bill amount) */
if (is_post() && $D && $type === 'po_solar' && post('action') === 'details' && po_can_detail()) {
    $bid = (int)post('bid'); $BL0 = po_bill_lines_of($D); $AL0 = po_alloc((int)$D['id']); $own = [];
    if (po_lines_ready()) foreach (rows("SELECT line_key, SUM(qty) q FROM po_bill_lines WHERE doc_id = ? AND bill_src = 'sp' AND bill_id = ? GROUP BY line_key", [$D['id'], $bid]) as $r_) $own[$r_['line_key']] = (float)$r_['q'];
    $pick = []; $err = [];
    foreach ((array)($_POST['pq'] ?? []) as $k_ => $v_) {
        $k_ = (string)$k_; if (!isset($BL0[$k_]) || empty($_POST['pk'][$k_])) continue;
        $q_ = erp_num($v_); if ($q_ <= 0) continue; $ln_ = $BL0[$k_]; $left_ = erp_num($ln_['qty']) - (float)($AL0[$k_]['qty'] ?? 0) + ($own[$k_] ?? 0);
        if ($q_ > $left_ + 0.00001) { $err[] = ($k_ === 'T' ? 'Transport' : 'S# ' . $ln_['sno']) . ': ' . erp_qty_txt($q_) . ' is more than what is left (' . erp_qty_txt(max(0, $left_)) . ').'; continue; }
        $pick[] = ['k' => $k_, 'qty' => $q_, 'rate' => erp_num($ln_['rate']), 'amount' => round($q_ * erp_num($ln_['rate']), 2), 'unit' => (string)$ln_['unit']];
    }
    if (!$pick && !$err) $err[] = 'Tick the items of this bill.';
    if (!$err) { try { po_save_details($D, $bid, $pick); } catch (Throwable $e) { $err[] = $e->getMessage(); } }
    if ($err) { flash(implode(' ', $err), 'err'); redirect('po', ['id' => $D['id'], 'det' => $bid]); }
    $B_ = row('SELECT bill_ref, erp_no FROM solar_project_bills WHERE id = ?', [$bid]);
    flash('Items of ' . $B_['bill_ref'] . ' · ' . $B_['erp_no'] . ' saved (' . count($pick) . ' item(s)). It can now be handed over to Accounts.');
    redirect('po', ['id' => $D['id']]);
}
/* ---------- v2.71.0: the bill amount does not match the PO items -> back to Abbas with the reason */
if (is_post() && $D && $type === 'po_solar' && post('action') === 'det_return' && po_can_detail()) {
    $bid = (int)post('bid'); $lk_ = po_link_of_sp($bid); $why = mb_substr(trim((string)post('note')), 0, 400); $B_ = row('SELECT * FROM solar_project_bills WHERE id = ?', [$bid]);
    if (!$lk_ || (int)$lk_['doc_id'] !== (int)$D['id'] || !$B_) { flash('This bill is not on this PO.', 'err'); redirect('po', ['id' => $D['id']]); }
    if ($why === '') { flash('Type why the bill goes back to Abbas.', 'err'); redirect('po', ['id' => $D['id'], 'det' => $bid]); }
    if (!empty($B_['handover_date']) || !empty($B_['payment_date'])) { flash('This bill is already with Accounts.', 'err'); redirect('po', ['id' => $D['id']]); }
    q("DELETE FROM po_bill_lines WHERE doc_id = ? AND bill_src = 'sp' AND bill_id = ?", [$D['id'], $bid]);
    q('UPDATE po_links SET det_state = ?, det_note = ?, det_by = ?, det_at = NOW() WHERE id = ?', ['returned', $why, uid(), $lk_['id']]);
    audit('solar_bill', $bid, 'update', 'po_items', null, 'sent back to Abbas: ' . $why);
    flash($B_['bill_ref'] . ' is sent back to Abbas: ' . $why);
    redirect('po', ['id' => $D['id']]);
}
/* ---------- v2.70.0: move a bill of this PO to its next stage: At HO -> With Accounts -> In Finance -> Paid (Solar: Amanullah; OFM: Abbas; Admin) */
if (is_post() && $D && post('action') === 'stage') {
    $src = (string)post('src'); $bid = (int)post('bid'); $back = fn() => redirect('po', ['id' => $D['id']]);
    if ($src === 'adv') { $sp_ = (int)($D['d']['sp_id'] ?? 0); $B = $sp_ ? row('SELECT * FROM solar_projects WHERE id = ?', [$sp_]) : null; $tbl = 'solar_projects'; $ent = 'solar_project'; $steps = PO_ADV_STEPS; $bid = $sp_;
        if (!$B || (float)$B['adv_amount'] <= 0) { flash('No advance recorded on this PO.', 'err'); $back(); } }
    elseif (in_array($src, ['np', 'sp'], true) && val('SELECT COUNT(*) FROM po_links WHERE doc_id = ? AND bill_src = ? AND bill_id = ?', [$D['id'], $src, $bid])) {
        $tbl = $src === 'sp' ? 'solar_project_bills' : 'bills'; $ent = $src === 'sp' ? 'solar_bill' : 'bill'; $steps = PO_STEPS; $B = row("SELECT * FROM $tbl WHERE id = ?", [$bid]);
        if (!$B) { flash('Bill not found.', 'err'); $back(); } }
    else { flash('This bill is not on this PO.', 'err'); $back(); }
    $i = po_next_step($B, $steps);
    if ($i === null) { flash('Already paid — it is locked.', 'warn'); $back(); }
    [$col, $lab] = $steps[$i];
    if (!po_can_step($D, $src, $col)) { flash('"' . $lab . '" is entered by ' . po_step_who($D, $col) . '.', 'err'); $back(); }   // v2.70.1
    if ($src === 'sp' && $col === 'handover_date' && ($lk_ = po_link_of_sp($bid)) && po_det_state($lk_) !== 'done') { flash('The PO items of this bill are not ticked yet, so it cannot go to Accounts.', 'err'); $back(); }   // v2.71.0
    [$ok_, $dt] = parse_input((string)post('date'), 'date');
    $prev = ''; foreach (array_slice($steps, 0, $i) as [$c_]) if (!empty($B[$c_])) $prev = max($prev, (string)$B[$c_]);
    $err = [];
    if (!$ok_ || !$dt) $err[] = 'Type the date.';
    elseif ($dt > date('Y-m-d')) $err[] = 'The date cannot be in the future.';
    elseif ($prev !== '' && $dt < $prev) $err[] = 'The date cannot be before the previous stage (' . dmy($prev) . ').';
    $set = [$col => $dt];
    if ($col === 'submission_date' && trim((string)post('scan_id')) !== '') $set['scan_id'] = mb_substr(trim((string)post('scan_id')), 0, 60);
    if ($col === 'payment_date' && $B['amount_paid'] === null) {
        $net_ = $src === 'sp' ? (float)(sp_bill_net($bid) ?? $B['net_payable']) : (float)(val('SELECT net_payable FROM v_bill_paid WHERE id = ?', [$bid]) ?? $B['total_amount']);
        $ap_ = trim((string)post('amount_paid')) !== '' ? round(erp_num(post('amount_paid')), 2) : round($net_, 2);
        if ($ap_ <= 0) $err[] = 'Type the amount paid.'; else $set['amount_paid'] = $ap_;
    }
    if ($err) { flash(implode(' ', $err), 'err'); $back(); }
    foreach ($set as $f_ => $v_) { q("UPDATE $tbl SET $f_ = ?, updated_by = ? WHERE id = ?", [$v_, uid(), $bid]); audit($ent, $bid, 'update', $f_, $B[$f_], $v_); }
    if ($src === 'sp') recalc_solar_project((int)$B['solar_project_id']); elseif ($src === 'adv') recalc_solar_project($bid); else erp_fill_missing();
    $what_ = $src === 'adv' ? 'The advance' : 'Bill ' . $B['bill_ref'] . ($B['erp_no'] ? ' · ' . $B['erp_no'] : '');
    flash($what_ . ' is now: ' . $lab . ' (' . dmy($dt) . ').' . ($col === 'payment_date' && $src !== 'adv' ? ' Its items on this PO show Paid and are locked.' : ''));
    if ($col === 'payment_date' && $src !== 'adv' && ($m_ = payment_notify($ent, $bid))) flash($m_, strpos($m_, 'sent to') !== false ? 'ok' : 'warn');
    $back();
}
/* ---------- link / unlink a bill (Abbas) */
if (is_post() && $D && post('action') === 'link' && po_can_link($D)) {
    $k = (string)post('bill'); $C = po_bill_candidates($D);
    if (!isset($C[$k])) flash('Choose a bill.', 'err');
    else { [$src, $bid] = explode(':', $k); $amt = trim((string)post('amount')) !== '' ? erp_num(post('amount')) : (float)$C[$k][1];
        q('INSERT IGNORE INTO po_links (doc_id, bill_src, bill_id, amount, created_by) VALUES (?,?,?,?,?)', [$D['id'], $src, (int)$bid, round($amt, 2), uid()]);
        audit('erp_doc', (int)$D['id'], 'update', 'po_link', null, $k . ' · ' . number_format($amt, 2)); flash('Bill linked to PO ' . $D['doc_no'] . '.'); }
    redirect('po', ['id' => $D['id']]);
}
if (is_post() && $D && post('action') === 'unlink' && po_can_link($D)) {
    $l = row('SELECT * FROM po_links WHERE id = ? AND doc_id = ?', [(int)post('link'), $D['id']]);
    if ($l) { q('DELETE FROM po_links WHERE id = ?', [$l['id']]); if (po_lines_ready()) q('DELETE FROM po_bill_lines WHERE doc_id = ? AND bill_src = ? AND bill_id = ?', [$D['id'], $l['bill_src'], $l['bill_id']]); audit('erp_doc', (int)$D['id'], 'update', 'po_unlink', $l['bill_src'] . ':' . $l['bill_id'], null); flash('Link removed (the bill itself is not changed).'); }
    redirect('po', ['id' => $D['id']]);
}
if (is_post() && $D && in_array(post('action'), ['close', 'reopen'], true) && (po_can_link($D) || $can)) {
    $close = post('action') === 'close'; $note = substr(trim((string)post('note')), 0, 255);
    q('UPDATE erp_docs SET status = ?, closed_note = ?, updated_by = ?, updated_at = NOW() WHERE id = ?', [$close ? 'closed' : 'issued', $close ? $note : null, uid(), $D['id']]);
    audit('erp_doc', (int)$D['id'], 'update', 'status', $D['status'], ($close ? 'closed' : 'issued') . ($note ? ' — ' . $note : ''));
    flash($close ? 'PO closed — no more bills expected.' : 'PO opened again.'); redirect('po', ['id' => $D['id']]);
}
if (is_post() && $D && post('action') === 'cancel' && $can && $D['status'] !== 'cancelled') {
    $note = substr(trim((string)post('note')), 0, 255);
    if ($note === '') { flash('Type the reason for cancelling.', 'err'); redirect('po', ['id' => $D['id']]); }
    if (val('SELECT COUNT(*) FROM po_links WHERE doc_id = ?', [$D['id']])) { flash('This PO has bills linked to it, so it cannot be cancelled. Close it instead.', 'err'); redirect('po', ['id' => $D['id']]); }
    q("UPDATE erp_docs SET status = 'cancelled', closed_note = ?, updated_by = ?, updated_at = NOW() WHERE id = ?", [$note, uid(), $D['id']]);
    audit('erp_doc', (int)$D['id'], 'update', 'status', $D['status'], 'cancelled — ' . $note); flash('PO cancelled. It stays in the register, marked Cancelled.'); redirect('po', ['id' => $D['id']]);
}
if ($D && get('pdf')) { if (get('rev') !== null) { $R = row('SELECT * FROM erp_doc_revisions WHERE doc_id = ? AND rev = ?', [$D['id'], (int)get('rev')]); if ($R) { $D['d'] = json_decode((string)$R['data'], true) ?: []; $D['rev'] = (int)$R['rev']; $D['doc_no'] = $R['doc_no']; } }
    audit('erp_doc', (int)$D['id'], 'update', 'pdf', null, erp_doc_no_label($D)); pdf_po($D); }

/* ---------- page */
$L = $D ? po_links((int)$D['id']) : []; $S = $D ? po_status($D, $L) : null;
$no = $postedNo ?? ($D ? (string)$D['doc_no'] : po_next_no()); $date = $postedDate ?? ($D ? (string)$D['doc_date'] : date('Y-m-d'));
$sup = array_column(rows("SELECT name FROM contractors WHERE is_active = 1 ORDER BY name"), 'name');
$inp = function (string $k, string $label, string $v, string $extra = '', bool $wide = false) use ($edit) {
    return '<div class="fld' . ($edit ? ' sd' : '') . '"' . ($wide ? ' style="grid-column:span 2"' : '') . '><label>' . h($label) . '</label><input type="text" name="' . h($k) . '" value="' . h($v) . '"' . ($edit ? '' : ' readonly') . ' ' . $extra . '></div>';
};
$area = function (string $k, string $label, string $v, int $rows = 4) use ($edit) {
    return '<div class="fld' . ($edit ? ' sd' : '') . '" style="grid-column:1/-1"><label>' . h($label) . '</label><textarea name="' . h($k) . '" rows="' . $rows . '" style="width:100%;font-family:inherit;font-size:12.5px"' . ($edit ? '' : ' readonly') . '>' . h($v) . '</textarea></div>';
};
$AL = $D ? po_alloc((int)$D['id']) : [];   // v2.70.0: what is billed / paid of each line
$hasPR = $solar && trim((string)($d['pr_total'] ?? '')) !== '';
$lineRow = function (array $l) use ($edit, $solar, $hasPR, &$AL) {
    $ro = $edit ? '' : ' readonly'; $rm = !empty($l['rm']); $amt = $rm ? 0.0 : round(erp_num($l['qty'] ?? 0) * erp_num($l['rate'] ?? 0), 2);
    $k = (string)($l['k'] ?? ''); $billed = $k !== '' ? (float)($AL[$k]['qty'] ?? 0) : 0.0; $prq = array_key_exists('prq', $l) ? (float)$l['prq'] : null;
    $matOpts = PO_MATERIALS; if (!empty($l['material']) && !in_array($l['material'], $matOpts, true)) $matOpts[] = $l['material'];
    $mat = '<select name="ln_material[]"' . ($edit ? '' : ' disabled') . '><option value=""></option>'; foreach ($matOpts as $m) $mat .= '<option' . (($l['material'] ?? '') === $m ? ' selected' : '') . '>' . h($m) . '</option>'; $mat .= '</select>';
    $tags = '';
    if ($rm) $tags .= '<span class="ln-tag rm">Removed</span>';
    elseif ($hasPR && $prq === null && trim((string)($l['desc'] ?? '')) !== '') $tags .= '<span class="ln-tag add">Added · not in PR</span>';
    elseif ($prq !== null && abs($prq - erp_num($l['qty'] ?? 0)) > 0.00001) $tags .= '<span class="ln-tag chg">Qty changed ' . erp_qty_txt($prq) . ' → ' . erp_qty_txt($l['qty']) . '</span>';
    if ($billed > 0) $tags .= '<span class="ln-tag bil">Billed ' . erp_qty_txt($billed) . '</span>';
    $qty = '<input type="text" name="ln_qty[]" value="' . h(isset($l['qty']) && $l['qty'] !== '' ? erp_qty_txt($l['qty']) : '') . '" class="mono" style="width:72px;text-align:right"' . $ro . '>';
    if ($edit) $qty = '<span class="qbox"><button type="button" class="qb qm" aria-label="Reduce by one">−</button>' . $qty . '<button type="button" class="qb qp" aria-label="Increase by one">+</button></span>';
    $hid = '<input type="hidden" name="ln_k[]" value="' . h($k) . '"><input type="hidden" name="ln_prq[]" value="' . ($prq === null ? '' : h(erp_qty_txt($prq))) . '"><input type="hidden" name="ln_rm[]" value="' . ($rm ? '1' : '0') . '">';
    return '<tr' . ($rm ? ' class="ln-removed"' : '') . ' data-billed="' . h((string)$billed) . '"><td class="sno"></td><td>' . $hid . '<textarea name="ln_desc[]" rows="2" style="width:100%;min-width:260px;font-family:inherit;font-size:12.5px"' . $ro . '>' . h($l['desc'] ?? '') . '</textarea><div class="ln-tags">' . $tags . '</div></td><td>' . $mat . '</td>'
        . ($solar ? '<td><input type="text" name="ln_unit_id[]" value="' . h($l['unit_id'] ?? '') . '" style="width:64px"' . $ro . '></td><td><input type="text" name="ln_campus[]" value="' . h($l['campus'] ?? '') . '" style="width:150px"' . $ro . '></td>' : '')
        . '<td><input type="text" name="ln_unit[]" value="' . h($l['unit'] ?? '') . '" style="width:56px"' . $ro . '></td>'
        . ($solar ? '<td class="num mono muted prq">' . ($prq === null ? '—' : h(erp_qty_txt($prq))) . '</td>' : '')
        . '<td class="num">' . $qty . '</td>'
        . '<td><input type="text" name="ln_rate[]" value="' . h(isset($l['rate']) && $l['rate'] !== '' ? rtrim(rtrim(number_format(erp_num($l['rate']), 2, '.', ''), '0'), '.') : '') . '" class="mono" style="width:96px;text-align:right"' . $ro . '></td>'
        . '<td class="num mono amt">' . number_format($amt, 2) . '</td><td>' . ($edit ? '<a href="#" class="ln-rm" style="color:#b3261e;white-space:nowrap">' . ($rm ? 'Restore' : 'Remove') . '</a>' : '') . '</td></tr>';
};
$stPill = fn(array $S) => '<span style="font-weight:600;color:' . PO_ST[$S['st']][1] . '">' . h(PO_ST[$S['st']][0]) . '</span>';
ob_start(); ?>
<style>
.ln-tags{display:flex;gap:4px;flex-wrap:wrap;margin-top:2px}.ln-tag{font-size:10.5px;font-weight:600;padding:0 6px;border:1px solid;white-space:nowrap}
.ln-tag.rm{color:#b3261e;border-color:#b3261e;background:#fff}.ln-tag.add{color:#145440;border-color:#088C45;background:#E3F2EA}.ln-tag.chg{color:#7A4100;border-color:#F6921E;background:#FDEFDD}.ln-tag.bil{color:#1F3F7A;border-color:#5B7DB8;background:#E8EEF8}
tr.ln-removed td{background:#FBEDEC;color:#8A8F8C}tr.ln-removed textarea,tr.ln-removed input{text-decoration:line-through;color:#8A8F8C}
.qbox{display:inline-flex;align-items:center;gap:3px}.qb{width:24px;height:26px;border:1px solid var(--tcf-green,#088C45);background:#fff;color:#1D6D52;font-weight:600;font-size:14px;padding:0;cursor:pointer;line-height:1}
.prbox{grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:10px}.prbox .pb{border:1px solid #E6ECE8;background:#F5F7F5;padding:7px 11px}.prbox .l{font-size:11.5px;color:#4F5B55}.prbox .v{font-family:'IBM Plex Mono',monospace;font-weight:600}
.prbox .minus{background:#FBEDEC;border-color:#E8C4C1;color:#8C1D18}.prbox .plus{background:#EEF7F1;border-color:#BFDCCB;color:#145440}.prbox .po{background:#1D6D52;border-color:#1D6D52;color:#fff}.prbox .po .l{color:#D6E8DE}
.chip{font-size:11px;font-weight:600;padding:1px 7px;border:1px solid;white-space:nowrap;display:inline-block}.chip.pd{color:#145440;border-color:#088C45;background:#E3F2EA}.chip.bl,.chip.pp{color:#1F3F7A;border-color:#5B7DB8;background:#E8EEF8}.chip.nb{color:#4F5B55;border-color:#C9D3CD;background:#fff}
.steps{display:flex;gap:2px;flex-wrap:wrap}.steps span{font-size:10.5px;padding:2px 6px;border:1px solid #C9D3CD;color:#4F5B55;background:#fff;white-space:nowrap}.steps span.d{background:#088C45;border-color:#088C45;color:#fff}.steps span.c{background:#FDEFDD;border-color:#F6921E;color:#7A4100;font-weight:600}
.stf{display:flex;gap:4px;align-items:center;flex-wrap:wrap}.stf input{font-size:12px;padding:3px 5px}
</style>
<div class="actions no-print" style="margin-bottom:10px">
  <a class="btn sm ghost" href="<?= h(url($listPage)) ?>">← <?= $solar ? 'Solar POs' : 'OFM Purchase Orders' ?></a>
  <a class="btn sm ghost" href="<?= h(url('po_register')) ?>">PO Register</a>
  <?php if ($P): ?><a class="btn sm ghost" href="<?= h(url('project', ['id' => $P['id']])) ?>">Project: <?= h($P['unit_id'] ?: $P['name']) ?></a><?php endif; ?>
  <?php if ($D): ?><a class="btn sm" href="<?= h(url('po', ['id' => $D['id'], 'pdf' => 1])) ?>">Download PO (PDF)</a>
  <?php if ($can && !$edit && $D['status'] !== 'cancelled'): ?><a class="btn sm ghost" href="<?= h(url('po', ['id' => $D['id'], 'edit' => 1])) ?>">Change this PO</a><?php endif; endif; ?>
</div>
<?php if ($D): ?>
<?= kpis([['PO amount', big($D['amount']), '', [['Budget', h((string)$D['budget_class'])], ['Material', h((string)$D['material'] ?: '—')]]], ['Billed (linked bills)', big($S['billed']), 't2', [['Bills linked', (string)$S['n']]]],
          ['Paid', big($S['paid']), 't4'], ['Still open (committed)', big($S['open']), $S['open'] > 0.5 ? 't3' : 't4', array_merge([['Status', $stPill($S)]], !empty($S['saving']) ? [['Saving (invoices below the PO)', big($S['saving'])]] : [], !empty($S['over']) && $S['over'] > 0.5 ? [['Bills above the PO — revise', big($S['over'])]] : [])]]) ?>
<?php if ($D['status'] === 'cancelled'): ?><div class="flash err">Cancelled — <?= h((string)$D['closed_note']) ?></div><?php elseif ($D['status'] === 'closed'): ?><div class="flash ok">Closed<?= $D['closed_note'] ? ' — ' . h((string)$D['closed_note']) : '' ?></div><?php endif; ?>
<?php endif; ?>
<?php if ($edit): ?>
<?php if ($solar): ?>
<div class="panel pad no-print" style="margin-bottom:12px;border-top:3px solid var(--tcf-orange)"><b>Upload the approved PR (PDF)</b> — the ERP reads it on this computer and fills the PO below. <b>The PDF is not uploaded or saved anywhere</b>; only the values are put into the form.
<div style="margin-top:8px"><input type="file" id="prPdf" accept="application/pdf,.pdf" data-worker="assets/vendor/pdfjs.worker.min.js?v=3.11.174"></div></div>
<?php else: ?>
<div class="panel pad no-print" style="margin-bottom:12px;border-top:3px solid var(--tcf-orange)"><b>Upload the material Excel</b> (the PO-73 sheet layout: supplier block, item table, terms, signatures) — the ERP reads it on this computer and fills the PO below. Or type the lines by hand.
<div style="margin-top:8px"><input type="file" id="poExcel" accept=".xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"></div></div>
<?php endif; ?>
<div id="poReadMsg" class="flash" style="display:none"></div><div id="prCheck" class="flash" style="display:none"></div>
<?php endif; ?>
<form method="post" id="poForm" data-type="<?= h($type) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset style="min-width:0"><legend><?= h(ERP_DOC_TYPES[$type]['label']) ?><?= $D ? ' ' . h(erp_doc_no_label($D)) : ' — new' ?> <span class="muted" style="font-weight:400"><?= $edit ? '— every box can be changed before saving' : ($can ? '' : '— made by Naveed (Section D) or Admin') ?></span></legend>
<div class="form-grid g4">
<?= $inp('doc_no', 'PO Number' . ($D ? '' : ' (next number — you can change it)'), $no) ?>
<div class="fld<?= $edit ? ' sd' : '' ?>"><label>PO Date</label><input type="date" name="doc_date" value="<?= h($date) ?>"<?= $edit ? '' : ' readonly' ?>></div>
<div class="fld<?= $edit ? ' sd' : '' ?>" style="grid-column:span 2"><label>Supplier (M/S) — pick from the supplier list or type</label><input type="text" name="supplier" value="<?= h($d['supplier'] ?? '') ?>" list="dl_po_sup"<?= $edit ? '' : ' readonly' ?>><datalist id="dl_po_sup"><?php foreach ($sup as $s) echo '<option value="' . h($s) . '">'; ?></datalist></div>
<?= $inp('address', 'Address', (string)($d['address'] ?? ''), '', true) ?><?= $inp('contact', 'Contact Person', (string)($d['contact'] ?? '')) ?><?= $inp('cell', 'Cell #', (string)($d['cell'] ?? '')) ?>
<?= $inp('email', 'E-Mail', (string)($d['email'] ?? '')) ?><?= $inp('offer', 'Supplier Offer', (string)($d['offer'] ?? '')) ?><?= $inp('project_name', 'Project Name', (string)($d['project_name'] ?? ''), '', true) ?><?= $inp('project_ids', 'Project ID (Unit IDs)', (string)($d['project_ids'] ?? '')) ?>
<?php if ($solar): ?>
<?= $inp('pr_no', 'PR No.', (string)($D['pr_no'] ?? ($d['pr_no'] ?? ''))) ?><?= $inp('pr_date', 'PR Date', (string)($d['pr_date'] ?? '')) ?><?= $inp('expense_type', 'Expense type (from the PR)', (string)($d['expense_type'] ?? '')) ?>
<div class="fld<?= $edit ? ' sd' : '' ?>"><label>Budget</label><select name="budget_class"<?= $edit ? '' : ' disabled' ?>><?php foreach (['CAPEX' => 'CAPEX — battery / panel / inverter / new installation', 'OPEX' => 'OPEX — repair & maintenance'] as $k => $v) echo '<option value="' . $k . '"' . (($D['budget_class'] ?? (preg_match('/fixed asset|capex/i', (string)($d['expense_type'] ?? 'Fixed asset')) ? 'CAPEX' : 'OPEX')) === $k ? ' selected' : '') . '>' . h($v) . '</option>'; ?></select></div>
<div class="fld<?= $edit ? ' sd' : '' ?>" style="grid-column:span 2"><label>Solar budget head — the bill of this PO is charged here</label><select name="solar_head"<?= $edit ? '' : ' disabled' ?>><option value="">— choose —</option><?php $SH_ = po_solar_heads(); if (!empty($d['solar_head']) && !isset($SH_[$d['solar_head']])) $SH_[$d['solar_head']] = $d['solar_head']; foreach ($SH_ as $k_ => $v_) echo '<option value="' . h($k_) . '"' . (($d['solar_head'] ?? '') === $k_ ? ' selected' : '') . '>' . h($v_) . '</option>'; ?></select></div>
<?= $inp('purpose', 'Purpose (from the PR)', (string)($d['purpose'] ?? ''), '', true) ?><?= $inp('advance_pct', 'Advance %', (string)($d['advance_pct'] ?? '')) ?><?= $inp('item_code', 'Item / budget code', (string)($d['item_code'] ?? '')) ?>
<?= $inp('pr_created_by', 'PR made by', (string)($d['pr_created_by'] ?? '')) ?><input type="hidden" name="pr_total" value="<?= h((string)($d['pr_total'] ?? '')) ?>">
<?php endif; ?>
</div>
<div class="section-title" style="font-size:12px;display:flex;gap:10px;align-items:center">Items <?php if (count($d['lines'] ?? []) > 8): ?><input type="search" class="tbl-find no-print" data-target="#poLines" placeholder="Find a line by Unit ID or school…" aria-label="Find a line" style="width:240px;font-weight:400"> <span class="muted tbl-find-n" style="font-size:12px;font-weight:400"></span><?php endif; ?></div>
<div class="scrollx"><table class="ledger"><thead><tr><th>S#</th><th>Item description</th><th>Material</th><?= $solar ? '<th>Unit ID</th><th>Region · Area</th>' : '' ?><th>Unit</th><?= $solar ? '<th class="num" title="Quantity read from the approved PR">PR qty</th>' : '' ?><th class="num"><?= $solar ? 'PO qty' : 'Qty' ?></th><th class="num">Rate PKR</th><th class="num">Amount (Rs)</th><th></th></tr></thead>
<tbody id="poLines"><?php foreach (($d['lines'] ?? []) as $l) echo $lineRow($l); ?></tbody>
<tbody><tr class="total"><td colspan="<?= $solar ? 7 : 4 ?>"><?= $edit ? '<a href="#" id="poAdd">+ Add line</a>' : 'Total quantity' ?> <span class="muted" style="font-weight:400">· Total quantity <?= $edit ? '<input type="text" name="qty_label" value="' . h((string)($d['qty_label'] ?? '')) . '" style="width:70px" title="printed after Total Quantity, e.g. in Tons">' : h((string)($d['qty_label'] ?? '')) ?></span></td><td class="num mono" id="poQty"></td><td class="num">Sub-total</td><td class="num mono" id="poSub"></td><td></td></tr>
<tr><td colspan="<?= $solar ? 8 : 5 ?>"><div style="display:flex;gap:8px;align-items:center">Transportation charges — note: <input type="text" name="transport_note" value="<?= h((string)($d['transport_note'] ?? '')) ?>" style="flex:1"<?= $edit ? '' : ' readonly' ?>></div></td><td class="num">Transport</td><td class="num"><input type="text" name="transport" value="<?= h(number_format((float)($d['transport'] ?? 0), 2, '.', '')) ?>" class="mono" style="width:110px;text-align:right"<?= $edit ? '' : ' readonly' ?>></td><td></td></tr>
<tr class="total"><td colspan="<?= $solar ? 9 : 6 ?>">Total amount of order including transport &amp; GST (PKR)</td><td class="num mono" id="poGrand"></td><td></td></tr>
<tr><td colspan="<?= $solar ? 11 : 8 ?>" class="muted" id="poWords" style="font-style:italic"></td></tr></tbody></table></div>
<?php if ($solar && ($hasPR || $edit)): $PD = po_pr_diff($d); ?>
<div id="prBox" class="prbox" style="display:<?= $hasPR ? 'grid' : 'none' ?>">
<div class="pb"><div class="l">PR total (as read)</div><div class="v" id="pbPR"><?= number_format($PD['pr'], 2) ?></div></div>
<div class="pb minus"><div class="l">Removed / reduced · <span id="pbNM"><?= $PD['nm'] ?></span> line(s)</div><div class="v">− <span id="pbMinus"><?= number_format($PD['minus'], 2) ?></span></div></div>
<div class="pb plus"><div class="l">Added / increased · <span id="pbNP"><?= $PD['np'] ?></span> line(s)</div><div class="v">+ <span id="pbPlus"><?= number_format($PD['plus'], 2) ?></span></div></div>
<div class="pb po"><div class="l">PO total</div><div class="v" id="pbPO"><?= number_format($PD['po'], 2) ?></div></div>
</div>
<?php if ($edit): ?><div class="fld sd" id="prWhy" style="margin-top:8px;<?= $hasPR && $PD['diff'] ? '' : 'display:none' ?>"><label>Why the PO is different from the PR (required when it is different)</label><input type="text" name="change_reason" value="<?= h((string)($d['change_reason'] ?? '')) ?>" style="width:100%"></div>
<?php elseif (trim((string)($d['change_reason'] ?? '')) !== ''): ?><div class="muted" style="margin-top:6px">Why different from the PR: <b><?= h((string)$d['change_reason']) ?></b></div><?php endif; ?>
<?php endif; ?>
<?php if ($edit && $solar && $D): $forB_ = (int)get('for', 0); $fb_ = $forB_ ? row('SELECT bill_ref, invoice_ref, workdone_amount FROM solar_project_bills WHERE id = ?', [$forB_]) : null; $fo_ = $fb_ ? po_bill_over($D, $forB_) : 0; ?>
<fieldset id="apprBox" data-orig="<?= h((string)(float)$D['amount']) ?>" style="margin-top:10px;border:1px solid var(--tcf-orange);display:none"><legend>Additional work — the PO amount goes up (Rs <?= number_format((float)$D['amount'], 2) ?> → <span id="apprNew"></span>), raised and approved by you</legend>
<?php if ($fb_): ?><div class="flash warn" style="margin:0 0 8px">For <?= h($fb_['bill_ref']) ?> (invoice <?= h((string)$fb_['invoice_ref']) ?>, Rs <?= number_format((float)$fb_['workdone_amount'], 2) ?>): the invoice is Rs <?= number_format($fo_, 2) ?> more than what is left on the PO. Add the extra quantity / line and type why.</div><?php endif; ?>
<div class="form-grid g4"><div class="fld sd" style="grid-column:span 4"><label>Why — the additional work / quantity</label><input type="text" name="appr_reason" value="<?= h((string)post('appr_reason', $fb_ ? 'Invoice ' . $fb_['invoice_ref'] . ' (' . $fb_['bill_ref'] . ') Rs ' . number_format($fo_, 2) . ' above the PO: additional work' : '')) ?>" style="width:100%"></div></div></fieldset>
<?php endif; ?>
<template id="poLineTpl"><?= $lineRow(['unit' => $solar ? 'No.' : 'Ton']) ?></template>
<div class="form-grid g4" style="margin-top:10px">
<?= $area('terms', 'Terms and conditions — one per line', (string)($d['terms'] ?? ''), 8) ?>
<?= $area('signs', 'Signatures — one per line: Name | Title', (string)($d['signs'] ?? ''), 3) ?>
<?= $area('note', 'Note printed under the signatures', (string)($d['note'] ?? ''), 2) ?>
<?= $inp('site_contractor', 'Mobilized contractor at site', (string)($d['site_contractor'] ?? ''), '', true) ?><?= $inp('site_contacts', 'Contact persons for receipt of delivery', (string)($d['site_contacts'] ?? ''), '', true) ?>
<?= $inp('site_address', 'Project site address / site location', (string)($d['site_address'] ?? ''), '', true) ?>
<?= $inp('salutation', 'Salutation', (string)($d['salutation'] ?? 'Dear Sir,')) ?><?= $inp('strn', 'TCF STRN & NTN', (string)($d['strn'] ?? '')) ?><?= $area('intro', 'Opening sentence', (string)($d['intro'] ?? ''), 2) ?>
</div>
<?php if ($edit): ?><div class="actions" style="margin-top:12px"><button class="btn"><?= $D ? 'Save changes (makes Revision ' . ((int)$D['rev'] + 1) . ')' : 'Save PO' ?></button><?php if ($D): ?> <a class="btn ghost" href="<?= h(url('po', ['id' => $D['id']])) ?>">Cancel</a><?php endif; ?></div><?php endif; ?>
</fieldset></form>
<?php if ($D): ?>
<?php   /* ---------- v2.70.0: bills against this PO — item by item, many times; advance (Option C); stage; items paid */
$BL = po_bill_lines_of($D); [$advPct, $advDue, $SPj] = po_advance($D); $advOn = $SPj && (float)$SPj['adv_amount'] > 0;
$canBill = po_can_bill($D) && $D['status'] === 'issued'; $canStage = po_can_stage($D);
$leftOf = fn($k) => max(0.0, erp_num($BL[$k]['qty']) - (float)($AL[$k]['qty'] ?? 0));
$anyLeft = false; foreach ($BL as $k_ => $x_) if ($leftOf($k_) > 0.00001) $anyLeft = true;
$unalloc = 0.0; $allocBill = []; if (po_lines_ready()) foreach (rows('SELECT bill_src, bill_id, COUNT(*) n FROM po_bill_lines WHERE doc_id = ? GROUP BY bill_src, bill_id', [$D['id']]) as $r_) $allocBill[$r_['bill_src'] . $r_['bill_id']] = (int)$r_['n'];
foreach ($L as $l_) if ($l_['b'] && !isset($allocBill[$l_['bill_src'] . $l_['bill_id']]) && po_det_state($l_) === 'done') $unalloc += (float)$l_['amount'];   // v2.71.0: a received bill waiting for its items is not "by amount"
$stepsHtml = function (array $b, array $steps) { $n = po_next_step($b, $steps); $o = '<div class="steps">';
    foreach ($steps as $i => [$c, $lab]) $o .= '<span class="' . (!empty($b[$c]) ? 'd' : ($i === $n ? 'c' : '')) . '" title="' . h($lab) . '">' . h($lab) . (!empty($b[$c]) ? ' ' . h(date('d-M', strtotime((string)$b[$c]))) : '') . '</span>';
    return $o . '</div>'; };
$stageForm = function (string $src, int $bid, array $b, array $steps) use ($D) { $n = po_next_step($b, $steps); if ($n === null) return '<span class="chip nb">Paid — locked</span>';
    [$c, $lab] = $steps[$n];
    if ($src === 'sp' && $c === 'handover_date' && ($lk_ = po_link_of_sp($bid)) && po_det_state($lk_) !== 'done') return '<span class="muted" style="font-size:12px">' . (po_bill_over($D, $bid) > 0.5 ? 'Needs PO revision — Amanullah' : 'Items not ticked yet — Abbas') . '</span>';   // v2.73.0
    if (!po_can_step($D, $src, $c)) return '<span class="muted" style="font-size:12px">Next: ' . h($lab) . ' — by ' . h(po_step_who($D, $c)) . '</span>';   // v2.70.1
    return '<form method="post" class="stf">' . csrf_field() . '<input type="hidden" name="action" value="stage"><input type="hidden" name="src" value="' . h($src) . '"><input type="hidden" name="bid" value="' . $bid . '">'
        . '<input type="date" name="date" value="' . h(date('Y-m-d')) . '" aria-label="Date" style="width:128px">'
        . (in_array($c, ['submission_date'], true) ? '<input type="text" name="scan_id" placeholder="Bill Scan ID" value="' . h((string)($b['scan_id'] ?? '')) . '" style="width:96px">' : '')
        . ($c === 'payment_date' && $src !== 'adv' ? '<input type="text" name="amount_paid" placeholder="Amount paid" value="' . h($b['amount_paid'] !== null ? number_format((float)$b['amount_paid'], 2, '.', '') : '') . '" class="mono" style="width:104px" title="blank = the net payable">' : '')
        . '<button class="btn sm"' . ($c === 'payment_date' ? ' data-confirm="Mark this as Paid? A paid bill is locked."' : '') . '>' . h($lab) . '</button></form>'; };
?>
<?php if ($solar && $D['status'] !== 'cancelled'): $canAdv = erp_doc_can_make('po_solar'); $canAdvRec = po_can_receive(); $advBlk = po_adv_block($D); ?>
<div class="panel pad no-print" style="margin:14px 0;border-top:3px solid var(--tcf-orange)">
<div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;justify-content:space-between">
<div><b><?= $advPct > 0 ? 'Advance ' . erp_qty_txt($advPct) . '% of this PO = Rs ' . number_format($advDue, 2) : 'Advance — none on this PO' ?></b>
<?php if ($advOn): ?><span class="muted"> · recorded Rs <?= number_format((float)$SPj['adv_amount'], 2) ?> (invoice <?= h(dmy($SPj['adv_invoice_date'])) ?>) · recovered Rs <?= number_format((float)$SPj['adv_recovered'], 2) ?> · still to recover Rs <?= number_format(max(0, (float)$SPj['adv_amount'] - (float)$SPj['adv_recovered']), 2) ?></span><?php endif; ?></div>
<?php if ($canAdv && $advBlk === ''): ?>
<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
<form method="post" class="stf"><?= csrf_field() ?><input type="hidden" name="action" value="adv_pct"><label for="advPctIn" class="muted" style="font-size:12px"><?= $advPct > 0 ? 'Change advance %' : 'Add an advance %' ?></label><input id="advPctIn" type="text" name="advance_pct" value="<?= $advPct > 0 ? h(erp_qty_txt($advPct)) : '' ?>" class="mono" style="width:60px;text-align:right" placeholder="%"><button class="btn sm" data-confirm="Save the new advance % on PO <?= h($D['doc_no']) ?>? It is saved as the next revision.">Save %</button></form>
<?php if ($advPct > 0): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="adv_pct"><input type="hidden" name="advance_pct" value="0"><button class="btn sm ghost" style="color:#b3261e" data-confirm="Remove the advance from PO <?= h($D['doc_no']) ?>? Bills not yet paid will deduct nothing.">Remove advance</button></form><?php endif; ?>
</div>
<?php endif; ?>
</div>
<?php if ($advPct > 0 && !$advOn && $canAdvRec && $advBlk === '' && $D['status'] === 'issued'): ?>
<div class="muted" style="margin-top:6px">Abbas records it when the supplier's advance invoice is received at HO. From then on every bill deducts <?= erp_qty_txt($advPct) ?>% until the advance is recovered; the last bill deducts whatever is left.</div>
<form method="post" class="form-grid g4" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="adv_record">
<div class="fld sd"><label>Advance amount</label><input type="text" name="amount" class="mono" value="<?= h(number_format($advDue, 2, '.', '')) ?>"></div>
<div class="fld sd"><label>Advance invoice date</label><input type="date" name="invoice_date" required></div>
<div class="fld" style="align-self:end"><button class="btn" data-confirm="Record the advance on PO <?= h($D['doc_no']) ?>?">Record advance</button></div></form>
<?php elseif ($advOn && $canAdvRec && $advBlk === ''): ?>
<form method="post" class="form-grid g4" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="adv_edit">
<div class="fld sd"><label>Recorded advance amount</label><input type="text" name="amount" class="mono" value="<?= h(number_format((float)$SPj['adv_amount'], 2, '.', '')) ?>"></div>
<div class="fld sd"><label>Advance invoice date</label><input type="date" name="invoice_date" value="<?= h((string)$SPj['adv_invoice_date']) ?>"></div>
<div class="fld" style="align-self:end;display:flex;gap:6px"><button class="btn sm">Save advance</button><button class="btn sm ghost" name="clear" value="1" style="color:#b3261e" data-confirm="Take the recorded advance off? Bills will deduct nothing until it is recorded again.">Un-record</button></div></form>
<?php endif; ?>
<?php if (($canAdv || $canAdvRec) && $advBlk !== '' && ($advPct > 0 || $advOn)): ?><div class="muted" style="margin-top:6px"><?= h($advBlk) ?></div><?php endif; ?>
</div>
<?php endif; ?>
<?php   /* v2.71.0: Solar PO — bills received by Abbas wait here for Amanullah's item details */
$DET = []; $detB = null; $detOwn = [];
if ($solar && po_det_ready()) { foreach ($L as $l_) if ($l_['bill_src'] === 'sp' && $l_['b'] && in_array(po_det_state($l_), ['pending', 'returned'], true)) $DET[] = $l_;
    $want_ = (int)get('det', 0);
    if (po_can_detail() && $D['status'] !== 'cancelled') { foreach ($L as $l_) if ($l_['bill_src'] === 'sp' && $l_['b'] && (int)$l_['bill_id'] === $want_ && empty($l_['b']['handover_date']) && empty($l_['b']['payment_date'])) $detB = $l_;
        if (!$detB) foreach ($DET as $l_) if (po_bill_over($D, (int)$l_['bill_id']) <= 0.5) { $detB = $l_; break; } }
    if ($detB) foreach (rows("SELECT line_key, SUM(qty) q FROM po_bill_lines WHERE doc_id = ? AND bill_src = 'sp' AND bill_id = ? GROUP BY line_key", [$D['id'], $detB['bill_id']]) as $r_) $detOwn[$r_['line_key']] = (float)$r_['q']; }
if ($DET): ?>
<div class="panel pad no-print" style="margin:14px 0;border-top:3px solid var(--tcf-orange)"><b>Bills received at HO — items not ticked yet</b> <span class="muted">— Abbas ticks the PO items (Unit IDs) of each bill. A bill above the PO waits until Amanullah revises the PO.</span>
<?= ledger([['Bill', fn($r) => '<a href="' . h(url('sp_bill', ['id' => $r['bill_id']])) . '">' . h($r['b']['bill_ref'] . ' · ' . $r['b']['erp_no']) . '</a>', 'html'], ['Invoice', fn($r) => $r['b']['invoice_ref'] . ' · ' . dmy($r['b']['invoice_date'])], ['Received at HO', fn($r) => dmy($r['b']['ho_receiving_date'])], ['Bill amount', fn($r) => (float)$r['b']['total_amount'], 'money'],
    ['State', function ($r) use ($D) { if (po_det_state($r) === 'returned') return '<span class="chip bl">Sent back to Abbas</span> <span class="muted">' . h((string)$r['det_note']) . '</span>';
        $ov = po_bill_over($D, (int)$r['bill_id']); return $ov > 0.5 ? '<span class="chip nb" style="color:#b3261e;border-color:#b3261e">Needs PO revision · Rs ' . number_format($ov, 2) . ' over the PO — Amanullah</span>' . (erp_doc_can_make('po_solar') ? ' <a class="btn sm" href="' . h(url('po', ['id' => $D['id'], 'edit' => 1, 'for' => $r['bill_id']])) . '">Revise the PO</a>' : '') : '<span class="chip nb">Items not ticked yet — Abbas</span>'; }, 'html'],
    ['', fn($r) => po_can_detail() && po_det_state($r) !== 'done' && po_bill_over($D, (int)$r['bill_id']) <= 0.5 ? '<a class="btn sm" href="' . h(url('po', ['id' => $D['id'], 'det' => $r['bill_id']])) . '#mbForm">Tick the items</a>' : '', 'html']], $DET, '', false) ?>
</div>
<?php endif; ?>
<?php if (($canBill && $S['open'] > 0.5 && $anyLeft) || $detB): $detMode = (bool)$detB; $detAmt = $detB ? (float)$detB['b']['total_amount'] : 0.0; ?>
<?php if (!po_lines_ready()): ?><div class="flash warn">To bill this PO item by item, run the database update first (Settings → Run updates).</div><?php else: ?>
<form method="post" id="mbForm" class="panel pad no-print" style="margin:14px 0;border-top:3px solid var(--tcf-orange)" data-adv="<?= $advOn ? h((string)$advPct) : '0' ?>"<?= $detMode ? ' data-target="' . h((string)$detAmt) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= $detMode ? 'details' : 'make_bill' ?>"><?php if ($detMode): ?><input type="hidden" name="bid" value="<?= (int)$detB['bill_id'] ?>"><?php endif; ?>
<?php if ($detMode): ?><b>Tick the PO items of <?= h($detB['b']['bill_ref'] . ' · ' . $detB['b']['erp_no']) ?> — invoice <?= h((string)$detB['b']['invoice_ref']) ?>, bill amount Rs <?= number_format($detAmt, 2) ?></b> <span class="muted">— paste the Unit IDs from the invoice and check the quantities. Items worth more than the invoice: fine, the difference is a saving. Items worth less: the invoice is above the PO — Amanullah revises the PO first.</span><?php $ov_ = po_bill_over($D, (int)$detB['bill_id']); if ($ov_ > 0.5): ?><div class="flash err" style="margin:8px 0 0">This invoice is Rs <?= number_format($ov_, 2) ?> more than what is left on the PO. <?php if (erp_doc_can_make('po_solar')): ?><a href="<?= h(url('po', ['id' => $D['id'], 'edit' => 1, 'for' => $detB['bill_id']])) ?>">Revise the PO</a> first.<?php else: ?>Amanullah must revise the PO first.<?php endif; ?></div><?php endif; ?>
<?php else: ?>
<b>Make a bill from this PO</b> <span class="muted">— tick the items in the supplier's invoice and their quantity; the amount comes from the PO rates. The PO can be billed again and again until nothing is left. <?= $solar ? 'Solar bills go under ' . h((string)($d['solar_head'] ?? '(choose the Solar budget head on the PO first)')) . '.' : 'The OFM bill is added to project ' . h(($P['unit_id'] ?? '') . ' ' . ($P['name'] ?? '')) . '.' ?></span><?php endif; ?>
<?php if ($unalloc > 0.5): ?><div class="flash warn" style="margin:8px 0 0">Rs <?= number_format($unalloc, 2) ?> was billed on this PO by amount (not item by item). Those bills are not tied to items — make sure the items below were not in them.</div><?php endif; ?>
<div class="mb-find" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:10px">
<input type="search" id="mbFind" placeholder="Search Unit ID or school…" aria-label="Search the items" style="width:220px">
<?php if ($solar): ?><input type="text" id="mbIds" placeholder="Paste Unit IDs to tick, e.g. 5433, 5344 3720" aria-label="Unit IDs to tick" style="width:300px"><button type="button" class="btn sm" id="mbTickIds">Tick these Unit IDs</button><?php endif; ?>
<button type="button" class="btn sm ghost" id="mbTickShown">Tick all shown</button><button type="button" class="btn sm ghost" id="mbClear">Clear ticks</button>
<label style="font-size:12.5px;display:inline-flex;gap:4px;align-items:center"><input type="checkbox" id="mbOnly"> Show ticked only</label>
<span id="mbCount" class="muted" style="margin-left:auto;font-size:12.5px"></span></div>
<div id="mbMsg" style="font-size:12.5px;margin-top:4px"></div>
<div class="scrollx" style="margin-top:6px"><table class="ledger"><thead><tr><th></th><th>S#</th><th>Item</th><?= $solar ? '<th>Unit ID</th>' : '' ?><th class="num">PO qty</th><th class="num">Billed</th><th class="num">Left</th><th class="num">This bill qty</th><th class="num">Rate</th><th class="num">This bill Rs</th></tr></thead><tbody>
<?php foreach ($BL as $k_ => $x_): $own_ = $detOwn[$k_] ?? 0.0; $lf_ = $leftOf($k_) + $own_; $st_ = po_line_state(erp_num($x_['qty']), $AL[$k_] ?? []); ?>
<tr class="mb-row" data-uid="<?= h(trim(preg_replace('/\D+/', ' ', (string)($x_['unit_id'] ?? '')))) ?>" data-sno="<?= h((string)$x_['sno']) ?>"<?= $lf_ <= 0.00001 ? ' data-done="1" style="color:#8A8F8C"' : '' ?>><td><?php if ($lf_ > 0.00001): ?><input type="checkbox" name="pk[<?= h($k_) ?>]" value="1" class="mb-k" aria-label="Bill this item"<?= $own_ > 0 ? ' checked' : '' ?>><?php endif; ?></td><td><?= h((string)$x_['sno']) ?></td><td><?= h(mb_strimwidth((string)$x_['desc'], 0, 90, '…')) ?></td><?= $solar ? '<td>' . h((string)$x_['unit_id']) . '</td>' : '' ?>
<td class="num mono"><?= erp_qty_txt($x_['qty']) ?></td><td class="num mono"><?= erp_qty_txt((float)($AL[$k_]['qty'] ?? 0) - $own_) ?></td><td class="num mono"><?= erp_qty_txt($lf_) ?></td>
<td class="num"><?php if ($lf_ > 0.00001): ?><input type="text" name="pq[<?= h($k_) ?>]" value="<?= h(erp_qty_txt($own_ > 0 ? $own_ : $lf_)) ?>" data-max="<?= h((string)$lf_) ?>" data-rate="<?= h((string)erp_num($x_['rate'])) ?>" class="mono mb-q" style="width:76px;text-align:right" aria-label="Quantity in this bill"><?php else: ?><span class="chip <?= $st_[1] ?>"><?= h($st_[0]) ?></span><?php endif; ?></td>
<td class="num mono"><?= number_format(erp_num($x_['rate']), 2) ?></td><td class="num mono mb-a">—</td></tr>
<?php endforeach; ?>
<tr class="total"><td colspan="<?= $solar ? 9 : 8 ?>">This bill<?= $advOn ? ' · less advance ' . erp_qty_txt($advPct) . '% ≈ Rs <span id="mbAdv">0.00</span>' : '' ?><?= $detMode ? ' · bill amount Rs ' . number_format($detAmt, 2) . ' · <span id="mbDiff"></span>' : '' ?></td><td class="num mono" id="mbTot">0.00</td></tr></tbody></table></div>
<?php if ($detMode): ?><div class="actions" style="margin-top:8px"><button class="btn" id="mbSave" data-confirm="Save the items of <?= h($detB['b']['bill_ref']) ?>?">Save items</button> <a class="btn sm ghost" href="<?= h(url('po_receive')) ?>">Bill amount or PO wrong? Correct it on Solar PO Bills</a></div></form>
<?php else: ?>
<div class="form-grid g4" style="margin-top:8px">
<div class="fld sd"><label>Supplier's invoice no.</label><input type="text" name="invoice_ref" required></div>
<div class="fld sd"><label>Invoice date</label><input type="date" name="invoice_date" required></div>
<div class="fld sd"><label>HO receiving date</label><input type="date" name="ho_receiving_date" value="<?= h(date('Y-m-d')) ?>"></div>
<?php if (!$solar): ?><div class="fld sd"><label>W.H # (optional)</label><input type="text" name="wh"></div><?php endif; ?>
</div><div class="actions" style="margin-top:8px"><button class="btn" data-confirm="Make the bill for the ticked items and link it to PO <?= h($D['doc_no']) ?>?">Make bill</button> <span class="muted">Still open on the PO: Rs <?= number_format($S['open'], 2) ?></span></div></form>
<?php endif; endif; endif; ?>
<div class="section-title">Bills against this PO <span class="muted" style="font-weight:400;font-size:11px">— where each bill is; move it to the next stage here or on the bill page. <?= $solar ? 'Abbas receives the bill, tags it to the PO and ticks its items (At HO), then hands it to Accounts; Amanullah revises the PO only when an invoice is above it; Irfan makes the sheets, In Finance and Paid.' : 'As in the ERP: Abbas — At HO, With Accounts; Accounts — In Finance, Paid.' ?> Paid bills are locked.</span></div>
<?php $SR = []; if ($advOn) $SR[] = ['adv' => 1, 'src' => 'adv', 'id' => (int)$SPj['id'], 'b' => $SPj, 'ref' => 'Advance ' . erp_qty_txt($advPct) . '% · Rs ' . number_format((float)$SPj['adv_amount'], 2), 'amount' => null, 'inv' => '', 'items' => '—', 'ded' => null];
foreach ($L as $l_) $SR[] = ['adv' => 0, 'src' => $l_['bill_src'], 'id' => (int)$l_['bill_id'], 'b' => $l_['b'], 'ref' => $l_['b'] ? $l_['b']['bill_ref'] . ($l_['b']['erp_no'] ? ' · ' . $l_['b']['erp_no'] : '') : '', 'amount' => (float)$l_['amount'], 'inv' => $l_['b']['invoice_ref'] ?? '', 'items' => (isset($allocBill[$l_['bill_src'] . $l_['bill_id']]) && po_det_state($l_) === 'done' && preg_match('/saving (Rs [\d,.]+)/', (string)($l_['det_note'] ?? ''), $sv_) ? $allocBill[$l_['bill_src'] . $l_['bill_id']] . ' · saving ' . $sv_[1] : null) ?? (string)($allocBill[$l_['bill_src'] . $l_['bill_id']] ?? ($l_['bill_src'] === 'sp' && po_det_state($l_) !== 'done' ? (po_det_state($l_) === 'returned' ? 'sent back to Abbas' : 'waiting for details') : 'by amount')), 'ded' => $l_['b']['adv_deduction'] ?? null, 'link' => (int)$l_['id'], 'det' => po_det_state($l_)];
echo ledger(array_values(array_filter([['Bill', fn($r) => $r['adv'] ? '<b>' . h($r['ref']) . '</b>' : ($r['b'] ? '<a href="' . h(url($r['src'] === 'sp' ? 'sp_bill' : 'bill', ['id' => $r['id']])) . '">' . h($r['ref']) . '</a>' : '<span class="muted">bill no longer in the ERP</span>'), 'html'],
    ['Invoice', 'inv'], ['Items', 'items'], ['Amount', 'amount', 'money'], $solar ? ['Advance deducted', fn($r) => $r['ded'], 'money'] : null,
    ['Stage', fn($r) => $r['b'] ? $stepsHtml($r['b'], $r['adv'] ? PO_ADV_STEPS : PO_STEPS) : '', 'html'],
    ['', fn($r) => $r['b'] ? $stageForm($r['src'], $r['id'], $r['b'], $r['adv'] ? PO_ADV_STEPS : PO_STEPS) : '', 'html'],
    $solar && sp_doc_can() ? ['Sheets', fn($r) => $r['b'] && ($r['adv'] || $r['src'] === 'sp') && ($r['adv'] || ($r['det'] ?? '') === 'done') ? '<a class="btn sm ghost" href="' . h(url('sp_doc', $r['adv'] ? ['adv' => $r['id']] : ['id' => $r['id']])) . '">Certificate &amp; statement</a>' : '', 'html'] : null,
    ['', fn($r) => !$r['adv'] && po_can_link($D) ? '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="unlink"><input type="hidden" name="link" value="' . (int)$r['link'] . '"><button class="btn sm ghost" data-confirm="Remove this link? The bill itself stays as it is; its items become open on the PO again.">Unlink</button></form>' : '', 'html']])),
    $SR, 'No bill yet — the PO is open.') ?>
<?php if (po_lines_ready()): $sum = ['pd' => [0, 0.0], 'bl' => [0, 0.0], 'nb' => [0, 0.0]]; $IR = [];
foreach ($BL as $k_ => $x_) { $q_ = erp_num($x_['qty']); $r_ = erp_num($x_['rate']); $a_ = $AL[$k_] ?? []; $st_ = po_line_state($q_, $a_);
    $pa_ = (float)($a_['pamt'] ?? 0); $ba_ = (float)($a_['amt'] ?? 0) - $pa_; $na_ = max(0.0, round(($q_ - (float)($a_['qty'] ?? 0)) * $r_, 2));
    if ($pa_ > 0) { $sum['pd'][0]++; $sum['pd'][1] += $pa_; } if ($ba_ > 0.004) { $sum['bl'][0]++; $sum['bl'][1] += $ba_; } if ($na_ > 0.004) { $sum['nb'][0]++; $sum['nb'][1] += $na_; }
    $IR[] = ['sno' => $x_['sno'], 'desc' => $x_['desc'], 'unit_id' => $x_['unit_id'] ?? '', 'qty' => $q_, 'amt' => round($q_ * $r_, 2), 'bq' => (float)($a_['qty'] ?? 0), 'bills' => implode(', ', array_unique(array_column($a_['bills'] ?? [], 'ref'))), 'st' => $st_]; } ?>
<div class="section-title">Items of this PO — billed and paid <span class="muted" style="font-weight:400;font-size:11px">— an item turns Paid when the bill it is in is paid</span></div>
<?= kpis([['Paid', big($sum['pd'][1]), 't4', [['Items', (string)$sum['pd'][0]]]], ['Billed, not paid yet', big($sum['bl'][1]), 't2', [['Items', (string)$sum['bl'][0]]]], ['Not billed yet', big($sum['nb'][1]), 't3', [['Items', (string)$sum['nb'][0]]]], ['PO total', big($D['amount']), '', [['Items', (string)count($BL)]]]]) ?>
<div style="margin:6px 0"><input type="search" class="tbl-find" data-target="#poItems" placeholder="Search Unit ID or school…" aria-label="Search the items" style="width:240px"> <span class="muted tbl-find-n" style="font-size:12px"></span></div>
<div id="poItems"><?= ledger(array_merge([['S#', 'sno']], [['Item', fn($r) => mb_strimwidth((string)$r['desc'], 0, 90, '…')]], $solar ? [['Unit ID', 'unit_id']] : [], [['Qty', fn($r) => erp_qty_txt($r['qty']), 'html'], ['Amount', 'amt', 'money'], ['Billed qty', fn($r) => erp_qty_txt($r['bq']), 'html'], ['Bill(s)', 'bills'],
    ['Status', fn($r) => '<span class="chip ' . $r['st'][1] . '">' . h($r['st'][0]) . '</span>', 'html']]), $IR, 'No lines.') ?></div>
<?php if ($unalloc > 0.5): ?><div class="muted" style="margin-top:4px">Rs <?= number_format($unalloc, 2) ?> was billed by amount (before item-wise billing) and is not shown against items.</div><?php endif; ?>
<?php endif; ?>
<?php if (po_can_link($D) && $D['status'] === 'issued'): $C = po_bill_candidates($D); ?>
<form method="post" class="panel pad no-print" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="link">
<div class="form-grid g4"><div class="fld sd" style="grid-column:span 3"><label>Link a bill (<?= $solar ? 'solar bills' : 'OFM / material bills of this project' ?>)</label><select name="bill"><option value="">— choose the bill —</option><?php foreach ($C as $k => [$lab, $a]) echo '<option value="' . h($k) . '">' . h($lab) . '</option>'; ?></select></div>
<div class="fld sd"><label>Amount against this PO (blank = the bill amount)</label><input type="text" name="amount" class="mono" inputmode="decimal"></div></div>
<div class="actions" style="margin-top:8px"><button class="btn sm">Link bill</button><?= !$C ? ' <span class="muted">No bill to link yet — add the supplier\'s bill on the project first (as today).</span>' : '' ?></div></form>
<?php endif; ?>
<?php if ((po_can_link($D) || $can) && $D['status'] !== 'cancelled'): ?>
<form method="post" class="no-print" style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?>
<?php if ($D['status'] === 'issued'): ?><input type="hidden" name="action" value="close"><input type="text" name="note" placeholder="Why close (e.g. supply complete, no more bills)" style="min-width:320px"><button class="btn sm ghost">Close PO</button>
<?php else: ?><input type="hidden" name="action" value="reopen"><button class="btn sm ghost">Open the PO again</button><?php endif; ?></form>
<?php endif; ?>
<?php if ($can && $D['status'] === 'issued' && !$L): ?>
<form method="post" class="no-print" style="margin-top:8px;display:flex;gap:8px;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="text" name="note" placeholder="Reason for cancelling" style="min-width:320px"><button class="btn sm danger" data-confirm="Cancel this PO? It stays in the register, marked Cancelled.">Cancel PO</button></form>
<?php endif; ?>
<?php if ($solar && !empty($d['approvals'])): ?>
<div class="section-title">PO increases for additional work <span class="muted" style="font-weight:400;font-size:11px">— a Solar PO goes up only when an invoice is above the PO; a lower invoice needs no revision</span></div>
<?= ledger([['Revision', fn($a) => 'Rev ' . (int)$a['rev']], ['PO amount', fn($a) => number_format((float)$a['from'], 2) . ' → ' . number_format((float)$a['to'], 2)], ['Increase', fn($a) => (float)$a['to'] - (float)$a['from'], 'money'],
    ['Raised & approved by', fn($a) => trim(($a['by'] ?? '') . (!empty($a['ref']) ? ' · approval ' . $a['ref'] : ''))], ['On', fn($a) => dmy(substr((string)($a['at'] ?? ''), 0, 10))], ['Why', 'reason']], array_reverse($d['approvals']), '', false) ?>
<?php endif; ?>
<?php $REV = rows('SELECT r.*, u.full_name byname FROM erp_doc_revisions r LEFT JOIN users u ON u.id = r.saved_by WHERE r.doc_id = ? ORDER BY r.rev DESC', [$D['id']]); if ($REV): ?>
<div class="section-title">Previous versions</div>
<?= ledger([['Version', fn($r) => 'Rev ' . (int)$r['rev'] . ((int)$r['rev'] === 0 ? ' (first issue)' : '')], ['PO No.', 'doc_no'], ['Amount', 'amount', 'money'], ['Replaced on', 'saved_at', 'date'], ['By', 'byname'],
    ['', fn($r) => '<a href="' . h(url('po', ['id' => $D['id'], 'pdf' => 1, 'rev' => (int)$r['rev']])) . '">PDF of this version</a>', 'html']], $REV, '', false) ?>
<?php endif; endif; ?>
<?php if ($edit): ?>
<script src="assets/vendor/<?= $solar ? 'pdfjs.min.js?v=3.11.174' : 'xlsx.full.min.js?v=0.18.5' ?>"></script>
<script src="assets/<?= $solar ? 'pr_parse.js' : 'po_excel.js' ?>?v=<?= APP_VERSION ?>"></script>
<?php endif; ?>
<script src="assets/po.js?v=<?= APP_VERSION ?>"></script>
<?php render_page(($D ? 'PO ' . erp_doc_no_label($D) : 'New ' . ERP_DOC_TYPES[$type]['label']), ob_get_clean(), ($solar ? 'Solar · ' . ($D['budget_class'] ?? 'CAPEX / OPEX by the PR') : 'New Construction OFM · ' . ($P ? $P['name'] : '')) . ($D ? ' · ' . ($D['party'] ?? '') : ''));
