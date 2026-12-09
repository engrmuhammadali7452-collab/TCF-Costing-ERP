<?php
/** One employee advance (v2.67). Request = Section C (Abbas); Finance submission, Advance Code, payment, refund = Section E (Ammad).
 *  Settled by Advance Settlement claims linked to it. Never counted in the OPEX budget. Cancel (with a reason) instead of delete. */
if (!oadv_ready()) { flash('Please run Settings → Run updates first (update 067).', 'warn'); redirect('opex_advances'); }
$id = (int)get('id', 0);
$E = $id ? row('SELECT * FROM opex_advances WHERE id = ?', [$id]) : null;
if ($id && !$E) { flash('Advance not found.', 'err'); redirect('opex_advances'); }
$A = $E ? oadv_one($id) : null;
$heads = array_column(rows("SELECT DISTINCT name FROM budget_heads WHERE grp='opex' ORDER BY sort_order"), 'name');
$staff = array_column(rows('SELECT name FROM opex_staff WHERE is_active = 1 ORDER BY name'), 'name');
if ($E && !in_array($E['staff_name'], $staff, true)) $staff[] = $E['staff_name'];
if ($E && !in_array($E['head_name'], $heads, true)) $heads[] = $E['head_name'];
$canWrite = in_array(role(), ['admin', 'section_c', 'section_e'], true);
if (!$E && !can_create_bill('opex')) { flash('Advance requests are entered by Section C (Abbas) or Admin.', 'warn'); redirect('opex_advances'); }
$closed = $A && in_array($A['st'], ['settled', 'refunded', 'cancelled'], true);
if ($closed && !is_admin()) { $canWrite = false; $GLOBALS['BILL_LOCKED'] = true; }
$linked = $E ? rows("SELECT c.*, (SELECT COUNT(*) FROM opex_claim_lines l WHERE l.claim_id = c.id) AS n_lines FROM opex_claims c WHERE c.advance_id = ? ORDER BY c.period_month, c.claim_date, c.id", [$id]) : [];

/* ---------- cancel / restore / delete ---------- */
if (is_post() && $E && in_array(post('action'), ['cancel', 'restore', 'delete'], true)) {
    $act = (string)post('action');
    if ($act === 'cancel') {
        $ok = is_admin() || role() === 'section_e' || (role() === 'section_c' && $E['adv_code'] === null && !$E['paid_date']);
        $why = trim((string)post('reason'));
        if (!$ok) flash('Only Ammad (E) or Admin can cancel an advance that has an Advance Code or is paid.', 'err');
        elseif ($why === '') flash('Please write the reason for cancelling.', 'err');
        elseif ($E['paid_date']) flash('This advance is paid. A paid advance is cleared by settlement claims or a refund, not cancelled. (If the payment was entered by mistake, clear the Paid date first.)', 'err');
        elseif ($linked) flash('This advance has ' . count($linked) . ' settlement claim(s). Move or re-categorise them first.', 'err');
        elseif ((int)$E['cancelled']) flash('Already cancelled.', 'warn');
        else { q('UPDATE opex_advances SET cancelled = 1, cancel_reason = ?, cancelled_by = ?, cancelled_at = NOW(), updated_by = ? WHERE id = ?', [mb_substr($why, 0, 255), uid(), uid(), $id]);
            audit('opex_advance', $id, 'update', 'cancelled', '0', '1 — ' . $why); oadv_recalc($id); flash('Advance cancelled. It stays in the record.'); }
    } elseif ($act === 'restore' && is_admin() && (int)$E['cancelled']) {
        q('UPDATE opex_advances SET cancelled = 0, updated_by = ? WHERE id = ?', [uid(), $id]); audit('opex_advance', $id, 'update', 'cancelled', '1', '0 (restored)'); oadv_recalc($id); flash('Advance restored.');
    } elseif ($act === 'delete' && is_admin()) {
        if ($E['adv_code'] !== null || $linked) flash('An advance with an Advance Code or with settlement claims is never deleted — cancel it instead.', 'err');
        else { audit('opex_advance', $id, 'delete', null, $E['staff_name'] . ' ' . $E['amount'], null); q('DELETE FROM opex_advances WHERE id = ?', [$id]); recalc_opex_pair($E['staff_name'], $E['head_name']); flash('Advance deleted.'); redirect('opex_advances'); }
    }
    redirect('opex_advance', ['id' => $id]);
}

/* ---------- save ---------- */
if (is_post() && post('action') === 'save' && $canWrite) {
    $vals = []; $err = []; $warn = [];
    if (can_edit('opex_advance', 'staff_name')) { $v = (string)post('staff_name'); if (in_array($v, $staff, true)) $vals['staff_name'] = $v; else $err[] = 'Name'; }
    if (can_edit('opex_advance', 'head_name')) { $v = (string)post('head_name'); if (in_array($v, $heads, true)) $vals['head_name'] = $v; else $err[] = 'Expected OPEX head'; }
    foreach (['request_date' => 'date', 'requested_amount' => 'money', 'purpose' => 'text', 'ho_receiving_date' => 'date', 'submission_date' => 'date', 'adv_code' => 'text', 'paid_date' => 'date', 'amount' => 'money', 'refund_amount' => 'money', 'refund_date' => 'date'] as $f => $t) {
        if (!can_edit('opex_advance', $f) || !array_key_exists($f, $_POST)) continue; [$ok, $v] = parse_input(post($f), $t); if (!$ok) $err[] = $f; else $vals[$f] = $v; }
    if (array_key_exists('adv_code', $vals) && $vals['adv_code'] !== null) {
        $vals['adv_code'] = mb_substr(preg_replace('/\s+/', ' ', trim((string)$vals['adv_code'])), 0, 40);
        if ($d = row('SELECT id, staff_name FROM opex_advances WHERE adv_code = ? AND id <> ?', [$vals['adv_code'], $id])) $err[] = 'Advance Code ' . $vals['adv_code'] . ' is already used on the advance of ' . $d['staff_name'] . ' — the same code cannot be used twice';
    }
    $g = fn($f) => array_key_exists($f, $vals) ? $vals[$f] : ($E[$f] ?? null);
    if ($g('paid_date') && $g('amount') === null) $err[] = 'Amount issued is needed with the Paid date';
    if ($g('amount') !== null && (float)$g('amount') < 0) $err[] = 'Amount issued cannot be negative';
    if ($g('refund_amount') !== null && !$g('refund_date')) $err[] = 'Refund date is needed with the refund amount';
    if ($g('refund_amount') !== null && $E) { $room = (float)$g('amount') - (float)$E['adjusted_amount']; if ((float)$g('refund_amount') - $room > 0.5) $err[] = 'Refund (' . rs($g('refund_amount')) . ') is more than the advance left (' . rs($room) . ')'; }
    if ($g('paid_date') && !$g('adv_code')) $warn[] = 'Paid without an Advance Code — enter the Finance Advance Code when you have it.';
    if (!$E && empty($vals['staff_name'])) $err[] = 'Name';
    if (!$E && empty($vals['head_name'])) $err[] = 'Expected OPEX head';
    if ($E && array_key_exists('staff_name', $vals) && $vals['staff_name'] !== $E['staff_name'] && $linked) $err[] = 'Name cannot change: settlement claims of ' . $E['staff_name'] . ' are linked';
    if ($err) { flash('Please check: ' . implode(', ', array_unique($err)), 'err'); redirect('opex_advance', $E ? ['id' => $id] : ['new' => 1]); }
    if (!$E) {
        $cols = array_keys($vals);
        q('INSERT INTO opex_advances (' . implode(',', $cols) . ', created_by) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ',?)', array_merge(array_values($vals), [uid()]));
        $id = (int)db()->lastInsertId(); audit('opex_advance', $id, 'create', null, null, $vals['staff_name'] . ' · advance request ' . ($vals['requested_amount'] ?? ''));
    } else {
        foreach ($vals as $f => $v) { $o = $E[$f]; if ((string)$o === (string)$v || (is_numeric($o) && is_numeric($v) && abs((float)$o - (float)$v) < 0.005)) continue;
            q("UPDATE opex_advances SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]); audit('opex_advance', $id, 'update', $f, $o, $v); }
        if (($vals['head_name'] ?? $E['head_name']) !== $E['head_name'] || ($vals['staff_name'] ?? $E['staff_name']) !== $E['staff_name']) recalc_opex_pair($E['staff_name'], $E['head_name']);
    }
    oadv_recalc($id);
    foreach ($warn as $w) flash($w, 'warn');
    flash('Advance saved.'); redirect('opex_advance', ['id' => $id]);
}

/* ---------- page ---------- */
$hist = $E ? rows("SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity = 'opex_advance' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 60", [$id]) : [];
ob_start(); if ($closed && !is_admin()) echo '<div class="flash warn" style="margin-bottom:10px">This advance is <b>' . h(OADV_ST[$A['st']]) . '</b> and locked. Only Admin can change it now.</div>'; ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('opex_advances')) ?>">← Staff Advances</a><?php if ($E && $A && in_array($A['st'], ['requested', 'finance', 'issued', 'partial'], true) && can_create_bill('opex')): ?> <a class="btn sm" href="<?= h(url('opex_claim', ['new' => 1, 'type' => 'settle', 'adv' => $id])) ?>">+ Settlement claim against this advance</a><?php endif; ?></div>
<?php if ($A): ?>
<?= kpis([['Status', oadv_chip($A['st']), ''], ['Advance issued', big($A['issued']), 't2', [['Paid', $A['paid_date'] ? dmy($A['paid_date']) : '—']]], ['Settled by claims', big($A['settled']), 't3', [['Claims', (string)count($linked)]]],
    ['Refunded', big($A['refunded']), 't4'], ['Outstanding', big($A['out']), 't5', [['Days', $A['days'] === null ? '—' : (string)$A['days'] . ($A['overdue'] ? ' · overdue' : '')]]]], 'k5') ?>
<?php if ((int)$E['cancelled']): ?><div class="flash warn" style="margin-top:10px">Cancelled on <?= dmy($E['cancelled_at']) ?> — <?= h($E['cancel_reason']) ?></div><?php endif; ?>
<?php endif; ?>
<form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend><span class="chip" style="background:#A6611A;color:#fff;margin-right:6px">Advance Request</span><?= $E ? h($A['label']) : 'New advance request' ?> <span class="muted" style="font-weight:400">orange = Abbas (C), teal = Ammad (E)</span></legend>
<div class="form-grid g4">
<?= field('opex_advance', 'staff_name', 'Name', $E['staff_name'] ?? null, 'select', array_combine($staff, $staff)) ?>
<?= field('opex_advance', 'head_name', 'Expected OPEX head (for reporting)', $E['head_name'] ?? null, 'select', array_combine($heads, $heads)) ?>
<?= field('opex_advance', 'request_date', 'Request date', $E['request_date'] ?? null, 'date') ?>
<?= field('opex_advance', 'requested_amount', 'Requested amount', $E['requested_amount'] ?? null, 'money') ?>
<?= field('opex_advance', 'purpose', 'Purpose (e.g. site visit, place, dates)', $E['purpose'] ?? null, 'text') ?>
<?= field('opex_advance', 'ho_receiving_date', 'HO Receiving', $E['ho_receiving_date'] ?? null, 'date') ?>
<?= field('opex_advance', 'submission_date', 'Submission in Finance', $E['submission_date'] ?? null, 'date') ?>
<?= field('opex_advance', 'adv_code', 'Advance Code (from Finance)', $E['adv_code'] ?? null, 'text') ?>
<?= field('opex_advance', 'paid_date', 'Advance Paid date', $E['paid_date'] ?? null, 'date') ?>
<?= field('opex_advance', 'amount', 'Amount issued', $E['amount'] ?? null, 'money') ?>
<?= field('opex_advance', 'refund_amount', 'Refund deposited by employee', $E['refund_amount'] ?? null, 'money') ?>
<?= field('opex_advance', 'refund_date', 'Refund date', $E['refund_date'] ?? null, 'date') ?>
</div><?php if ($canWrite): ?><div class="actions" style="margin-top:12px"><button class="btn">Save advance</button></div><?php endif; ?></fieldset></form>
<?php if ($E): ?>
<div class="section-title">Settlement claims against this advance</div>
<?= ledger([['Ref', fn($c) => '<a href="' . h(url('opex_claim', ['id' => $c['id']])) . '">' . h($c['erp_no'] ?: '#' . $c['id']) . '</a>', 'html'], ['Budget head', 'head_name'], ['Month', fn($c) => date('M-y', strtotime($c['period_month']))], ['Claim date', 'claim_date', 'date'],
    ['Claimed', 'claimed_amount', 'money'], ['Verified', 'amount', 'money'], ['Advance adjusted', 'adv_adjusted', 'money'], ['Extra payable', fn($c) => $c['amount'] === null ? null : max(0, (float)$c['amount'] - (float)$c['adv_adjusted']), 'money'],
    ['Leftover choice', fn($c) => $c['settle_final'] === null ? '—' : ((int)$c['settle_final'] ? 'Close – employee refunds' : 'Keep open'), 'text'], ['Stage', 'stage']], $linked, 'No settlement claim yet.') ?>
<?php if ($A['st'] === 'refund'): ?><div class="flash warn" style="margin-top:8px">Refund Pending: Rs <?= rs($A['out']) ?> to be deposited by <?= h($E['staff_name']) ?>. Section E records it above (Refund deposited + Refund date).</div><?php endif; ?>
<div class="grid2" style="margin-top:16px"><div>
<div class="section-title">History</div>
<?= ledger([['When', fn($r) => date('d-M-y H:i', strtotime($r['created_at']))], ['By', 'full_name'], ['What', fn($r) => $r['action'] . ($r['field_name'] ? ' · ' . $r['field_name'] : '')], ['From', 'old_value'], ['To', 'new_value']], $hist, 'No history.', false) ?>
</div><div>
<?php if (!(int)$E['cancelled'] && !$linked && !$E['paid_date'] && (is_admin() || role() === 'section_e' || (role() === 'section_c' && $E['adv_code'] === null && !$E['paid_date']))): ?>
<div class="section-title">Cancel this advance</div><form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><div class="fld"><label>Reason (required)</label><input type="text" name="reason" maxlength="255" style="width:100%"></div><div class="actions" style="margin-top:8px"><button class="btn sm danger" data-confirm="Cancel this advance? It stays in the record as Cancelled.">Cancel advance</button></div></form>
<?php endif; ?>
<?php if ((int)$E['cancelled'] && is_admin()): ?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><button class="btn sm ghost">Restore (undo cancel)</button></form><?php endif; ?>
<?php if (is_admin() && $E['adv_code'] === null && !$linked): ?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm danger" data-confirm="Delete this advance? (Only possible with no Advance Code and no claims.)">Delete advance</button></form><?php endif; ?>
</div></div>
<?php endif;
render_page($E ? 'Advance — ' . $E['staff_name'] : 'New advance request', ob_get_clean(), $E ? OADV_ST[$A['st']] . ($E['adv_code'] ? ' · ' . $E['adv_code'] : '') : 'Departmental Opex · Advance Request');
