<?php
/** One opex claim (person x head x month; several claims of a person in a month / on one day are allowed, each with its claim date and details).
 *  Name/Head/FY/Month + HO/Handover = Section C (adds claims); Submission/Payment/Amount = E.
 *  v2.67: category — Self Expense Claim (reimb) or Advance Settlement (settle, linked to one advance); claimed amount (C) vs verified Amount (E);
 *  expense breakdown lines; receipts count; leftover choice on a settlement (keep open / employee refunds). An Advance Request is entered on opex_advance. */
$id = (int)get('id', 0);
$C = $id ? row('SELECT * FROM opex_claims WHERE id = ?', [$id]) : null;
if ($id && !$C) { flash('Claim not found.', 'err'); redirect('opex_claims'); }
$ready = oadv_ready();
$fy = $C['financial_year'] ?? (in_array(get('fy'), fy_list(), true) ? (string)get('fy') : cur_fy()); $y = (int)substr($fy, 0, 4);
$monthOpts = [sprintf('%04d-07-01', $y) . '|1' => 'Jul–Sep (opening, counts as paid)'];
for ($m = 10; $m <= 18; $m++) { $d = sprintf('%04d-%02d-01', $m > 12 ? $y + 1 : $y, $m > 12 ? $m - 12 : $m); $monthOpts[$d . '|0'] = date('F Y', strtotime($d)); }
$heads = array_column(rows("SELECT name FROM budget_heads WHERE grp='opex' AND financial_year = ? ORDER BY sort_order", [$fy]), 'name');
$staff = array_column(rows('SELECT name FROM opex_staff WHERE is_active = 1 ORDER BY name'), 'name');
if ($C && $C['staff_name'] !== null && !in_array($C['staff_name'], $staff, true)) $staff[] = $C['staff_name'];
$canWrite = in_array(role(), ['admin', 'section_c', 'section_e'], true);
if (bill_lock($C)) $canWrite = false;
bill_return_handle('opex_claim', $C, 'opex_claim', 'opex_claim');
if (!$C && !can_create_bill('opex')) { flash('Only the person who enters the HO Receiving date can add a claim.', 'warn'); redirect('opex_claims'); }
$type = $ready ? (string)($C['claim_type'] ?? get('type', '')) : 'reimb';

/* ---------- New entry: choose the category first ---------- */
if (!$C && $ready && !isset(OCLAIM_TYPES[$type])) {
    ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('opex_claims', ['fy' => $fy])) ?>">← All claims</a> <a class="btn sm ghost" href="<?= h(url('opex_advances')) ?>">Staff Advances</a></div>
<p style="margin:0 0 12px">What is this employee bill? Pick one — the form then shows only the fields that category needs.</p>
<div class="oc-choose">
  <a class="oc-card" href="<?= h(url('opex_claim', ['new' => 1, 'type' => 'reimb', 'fy' => $fy])) ?>"><b>1. Self Expense Claim</b><span>Reimbursement. The employee spent from own pocket and received <u>no advance</u> for it. Charged to the OPEX head when paid.</span></a>
  <a class="oc-card" href="<?= h(url('opex_advance', ['new' => 1])) ?>"><b>2. Advance Request</b><span>The employee asks for money <u>before</u> spending. Recorded as an advance (Finance gives the Advance Code). Not charged to the budget.</span></a>
  <a class="oc-card" href="<?= h(url('opex_claim', ['new' => 1, 'type' => 'settle', 'fy' => $fy])) ?>"><b>3. Advance + Self Expense Claim</b><span>Settlement. The employee already received an advance and now submits the expenses against it (plus any extra spent). Pick the advance.</span></a>
</div>
<style>.oc-choose{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;max-width:1000px}.oc-card{display:block;border:1px solid var(--line);border-radius:8px;padding:16px;background:#fff;color:inherit;text-decoration:none}.oc-card:hover{border-color:#088C45;box-shadow:0 1px 6px rgba(0,0,0,.08)}.oc-card b{display:block;font-size:15px;margin-bottom:6px;color:#1D6D52}.oc-card span{font-size:12.5px;color:var(--ink-soft)}@media(max-width:800px){.oc-choose{grid-template-columns:1fr}}</style>
<?php render_page('New employee entry', ob_get_clean(), 'Departmental Opex · choose the category');
    return;
}

if (is_post() && post('action') === 'delete' && can_delete_bill('opex', '', $C)) {
    audit('opex_claim', $id, 'delete', null, $C['staff_name'] . ' ' . $C['period_month'], null);
    if ($ready) q('DELETE FROM opex_claim_lines WHERE claim_id = ?', [$id]);
    q('DELETE FROM opex_claims WHERE id = ?', [$id]);
    recalc_opex_pair((string)$C['staff_name'], $C['head_name']); if ($ready && $C['advance_id']) { recalc_opex_adv((int)$C['advance_id']); oadv_recalc((int)$C['advance_id']); }
    flash('Claim deleted.'); redirect('opex_claims');
}
if (is_post() && post('action') === 'save' && $canWrite) {
    $vals = []; $err = []; $warn = [];
    if (can_edit('opex_claim', 'staff_name')) { $v = trim((string)post('staff_name')); $vals['staff_name'] = $v === '' ? null : $v; }
    if (can_edit('opex_claim', 'head_name')) { $v = (string)post('head_name'); if (in_array($v, $heads, true)) $vals['head_name'] = $v; else $err[] = 'Budget Head'; }
    if (can_edit('opex_claim', 'financial_year')) { $v = (string)post('month'); if (isset($monthOpts[$v])) { [$vals['period_month'], $vals['is_lump']] = explode('|', $v); $vals['financial_year'] = $fy; } else $err[] = 'Month'; }
    $f2 = ['claim_date' => 'date', 'claim_details' => 'text', 'pr_no' => 'text', 'ho_receiving_date' => 'date', 'handover_date' => 'date', 'submission_date' => 'date', 'scan_id' => 'text', 'payment_date' => 'date', 'amount_paid' => 'money', 'amount' => 'money', 'recovery_pct' => 'pct'];
    if ($ready) $f2 += ['claimed_amount' => 'money', 'docs_count' => 'int'];
    foreach ($f2 as $f => $t) {
        if (!can_edit('opex_claim', $f) || !array_key_exists($f, $_POST)) continue; [$ok, $v] = parse_input(post($f), $t); if (!$ok) $err[] = $f; else $vals[$f] = $v; }
    if (!empty($vals['claim_details'])) $vals['claim_details'] = mb_substr((string)$vals['claim_details'], 0, 255);
    if (isset($vals['docs_count']) && $vals['docs_count'] !== null && ($vals['docs_count'] < 0 || $vals['docs_count'] > 999)) $err[] = 'Receipts attached (0–999)';
    $pm_ = $vals['period_month'] ?? ($C['period_month'] ?? null); $lump_ = (int)($vals['is_lump'] ?? ($C['is_lump'] ?? 0));
    if (!empty($vals['claim_date']) && $pm_ && !$lump_ && substr((string)$vals['claim_date'], 0, 7) !== substr((string)$pm_, 0, 7)) $err[] = 'Claim date (' . dmy($vals['claim_date']) . ') is not in the Month chosen (' . date('F Y', strtotime((string)$pm_)) . ')';
    if ($ready) {
        // category
        $newType = $C['claim_type'] ?? $type;
        if (can_edit('opex_claim', 'claim_type') && isset(OCLAIM_TYPES[(string)post('claim_type')])) $newType = (string)post('claim_type');
        if (!$C || $newType !== $C['claim_type']) $vals['claim_type'] = $newType;
        // advance link (settlement only)
        $advId = $C ? (int)$C['advance_id'] : 0;
        if (can_edit('opex_claim', 'advance_id') && array_key_exists('advance_id', $_POST)) $advId = (int)post('advance_id');
        if ($newType !== 'settle') $advId = 0;
        $who = array_key_exists('staff_name', $vals) ? $vals['staff_name'] : ($C['staff_name'] ?? null);
        if ($newType === 'settle') {
            if (!$advId) { if (!$C || array_key_exists('advance_id', $_POST)) $err[] = 'Pick the advance this claim settles (Advance Code)'; else $warn[] = 'Category changed to Advance Settlement — now pick the advance this claim settles.'; }
            else {
                $A = oadv_one($advId);
                $pick = oadv_pick(null, $C && (int)$C['advance_id'] === $advId ? $advId : 0);
                if (!$A || !isset($pick[$advId])) $err[] = 'That advance is closed, cancelled or not found — pick an open advance';
                elseif ($who === null || $who === '') { if (can_edit('opex_claim', 'staff_name') || !$C) $vals['staff_name'] = $who = $A['staff_name']; }
                elseif ($who !== $A['staff_name']) $err[] = 'The advance ' . $A['label'] . ' belongs to ' . $A['staff_name'] . ', not ' . $who;
            }
        }
        if (!$C || $advId !== (int)$C['advance_id']) $vals['advance_id'] = $advId ?: null;
        if (can_edit('opex_claim', 'settle_final') && array_key_exists('settle_final', $_POST)) { $v = (string)post('settle_final'); $vals['settle_final'] = $newType === 'settle' && $v !== '' ? (int)($v === '1') : null; }
        elseif ($newType !== 'settle' && $C && $C['settle_final'] !== null) $vals['settle_final'] = null;
        // possible duplicate (warning only)
        $cd = $vals['claim_date'] ?? ($C['claim_date'] ?? null); $ca = array_key_exists('claimed_amount', $vals) ? $vals['claimed_amount'] : ($C['claimed_amount'] ?? null);
        if ($who && $cd && $ca !== null && ($d = row('SELECT id, erp_no FROM opex_claims WHERE staff_name = ? AND claim_date = ? AND claimed_amount = ? AND id <> ? LIMIT 1', [$who, $cd, $ca, $id])))
            $warn[] = 'Possible duplicate: claim ' . ($d['erp_no'] ?: '#' . $d['id']) . ' has the same person, claim date and claimed amount.';
        $pr = $vals['pr_no'] ?? null;
        if ($pr && ($d = row('SELECT id, erp_no FROM opex_claims WHERE pr_no = ? AND id <> ? LIMIT 1', [$pr, $id]))) $warn[] = 'PR No. ' . $pr . ' is also on claim ' . ($d['erp_no'] ?: '#' . $d['id']) . '.';
    }
    if ($err) { flash('Please check: ' . implode(', ', $err), 'err'); redirect('opex_claim', $C ? ['id' => $id] : ['new' => 1, 'fy' => $fy, 'type' => $type]); }
    try {
        if (!$C) {
            if (empty($vals['head_name']) || empty($vals['period_month'])) { flash('Budget Head and Month are needed.', 'err'); redirect('opex_claim', ['new' => 1, 'fy' => $fy, 'type' => $type]); }
            $cols = array_keys($vals);
            q('INSERT INTO opex_claims (' . implode(',', $cols) . ', created_by) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ',?)', array_merge(array_values($vals), [uid()]));
            $id = (int)db()->lastInsertId(); audit('opex_claim', $id, 'create', null, null, ($vals['staff_name'] ?? '') . ' ' . $vals['period_month'] . ($ready ? ' · ' . OCLAIM_SHORT[$vals['claim_type'] ?? 'reimb'] : ''));
        } else {
            foreach ($vals as $f => $v) { $o = $C[$f]; if ((string)$o === (string)$v || (is_numeric($o) && is_numeric($v) && abs((float)$o - (float)$v) < 0.00005)) continue;
                q("UPDATE opex_claims SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]); audit('opex_claim', $id, 'update', $f, $o, $v); }
        }
        // expense breakdown lines
        if ($ready) {
            $cC = can_edit('opex_claim', 'line_claimed'); $cE = can_edit('opex_claim', 'line_verified');
            $old = array_column(oclaim_lines($id), null, 'id');
            $ids = (array)($_POST['ln_id'] ?? []); $n = 0;
            foreach ($ids as $i => $lid) {
                $lid = (int)$lid; $L = $lid ? ($old[$lid] ?? null) : null; if ($lid && !$L) continue;
                $row_ = [];
                if ($cC) { [$o1, $dt] = parse_input($_POST['ln_date'][$i] ?? '', 'date'); [$o2, $cl] = parse_input($_POST['ln_claimed'][$i] ?? '', 'money');
                    if (!$o1 || !$o2) { $warn[] = 'Breakdown line ' . ($i + 1) . ' has a wrong date or amount — not saved'; continue; }
                    $row_ += ['line_date' => $dt, 'description' => mb_substr(trim((string)($_POST['ln_desc'][$i] ?? '')), 0, 255) ?: null, 'claimed' => $cl]; }
                if ($cE) { [$o3, $vf] = parse_input($_POST['ln_verified'][$i] ?? '', 'money'); if (!$o3) { $warn[] = 'Breakdown line ' . ($i + 1) . ' verified amount is not a number — not saved'; continue; } $row_['verified'] = $vf; }
                if (!$row_) continue;
                $empty = ($row_['line_date'] ?? ($L['line_date'] ?? null)) === null && ($row_['description'] ?? ($L['description'] ?? null)) === null && ($row_['claimed'] ?? ($L['claimed'] ?? null)) === null && ($row_['verified'] ?? ($L['verified'] ?? null)) === null;
                if (!$L) { if ($empty) continue; $row_['sort_order'] = ++$n + count($old); $cols = array_keys($row_);
                    q('INSERT INTO opex_claim_lines (claim_id,' . implode(',', $cols) . ', created_by) VALUES (?,' . rtrim(str_repeat('?,', count($cols)), ',') . ',?)', array_merge([$id], array_values($row_), [uid()]));
                    audit('opex_claim', $id, 'update', 'breakdown line added', null, trim(($row_['description'] ?? '') . ' ' . ($row_['claimed'] ?? $row_['verified'] ?? ''))); continue; }
                if ($empty && $cC) { q('DELETE FROM opex_claim_lines WHERE id = ?', [$lid]); audit('opex_claim', $id, 'update', 'breakdown line removed', trim($L['description'] . ' ' . $L['claimed']), null); continue; }
                foreach ($row_ as $f => $v) if ((string)$L[$f] !== (string)$v && !(is_numeric($L[$f]) && is_numeric($v) && abs((float)$L[$f] - (float)$v) < 0.005)) {
                    q("UPDATE opex_claim_lines SET $f = ?, updated_by = ?, updated_at = NOW() WHERE id = ?", [$v, uid(), $lid]); audit('opex_claim', $id, 'update', 'line ' . $f, $L[$f], $v); }
            }
            // the lines' totals fill the claimed / verified amounts
            $LL = oclaim_lines($id); $cur = row('SELECT claimed_amount, amount FROM opex_claims WHERE id = ?', [$id]);
            if ($LL) {
                $hasC = array_filter($LL, fn($l) => $l['claimed'] !== null); $hasV = array_filter($LL, fn($l) => $l['verified'] !== null);
                if ($hasC) { $s = round(array_sum(array_column($hasC, 'claimed')), 2); if ($cur['claimed_amount'] === null || abs((float)$cur['claimed_amount'] - $s) > 0.004) { q('UPDATE opex_claims SET claimed_amount = ? WHERE id = ?', [$s, $id]); audit('opex_claim', $id, 'update', 'claimed_amount (from breakdown)', $cur['claimed_amount'], $s); } }
                if ($hasV) { $s = round(array_sum(array_column($hasV, 'verified')), 2); if ($cur['amount'] === null || abs((float)$cur['amount'] - $s) > 0.004) { q('UPDATE opex_claims SET amount = ? WHERE id = ?', [$s, $id]); audit('opex_claim', $id, 'update', 'amount (from breakdown)', $cur['amount'], $s); } }
            }
        }
    } catch (PDOException $e) { error_log('[TCF-ERP opex] ' . $e->getMessage()); flash('The claim could not be saved (' . $e->getMessage() . ').', 'err'); redirect('opex_claims'); }
    $n = row('SELECT * FROM opex_claims WHERE id = ?', [$id]);
    if ($C && ($C['staff_name'] !== $n['staff_name'] || $C['head_name'] !== $n['head_name'])) recalc_opex_pair((string)$C['staff_name'], $C['head_name']);
    recalc_opex_pair((string)$n['staff_name'], $n['head_name']);
    if ($ready) {
        if ($C && (int)$C['advance_id'] && (int)$C['advance_id'] !== (int)$n['advance_id']) { recalc_opex_adv((int)$C['advance_id']); oadv_recalc((int)$C['advance_id']); }
        if ((int)$n['advance_id']) oadv_recalc((int)$n['advance_id']);
        elseif ($n['claim_type'] === 'settle' && $n['adv_adjusted'] !== null) q('UPDATE opex_claims SET adv_adjusted = NULL WHERE id = ?', [$id]);
        $n = row('SELECT * FROM opex_claims WHERE id = ?', [$id]);
        if ($n['claim_type'] === 'settle' && $n['amount'] !== null && $n['advance_id']) {
            $A = oadv_one((int)$n['advance_id']); $np = (float)$n['amount'] - (float)$n['adv_adjusted'];
            if ($A && $A['out'] > 0.5 && $n['settle_final'] === null) $warn[] = 'Advance ' . $A['label'] . ' still has Rs ' . rs($A['out']) . ' left — Section E: choose "Keep open for the next claim" or "Close – employee refunds the balance".';
            if ($np <= 0.004 && !$n['payment_date']) $warn[] = 'Nothing is payable to the employee on this claim — Section E enters the settled date in "Payment / settled date" so it counts in the budget.';
        }
    }
    erp_fill_missing();
    if ($m = payment_notify('opex_claim', (int)$id)) flash($m, strpos($m, 'sent to') !== false ? 'ok' : 'warn');
    foreach ($warn ?? [] as $w) flash($w, 'warn');
    flash('Claim saved.'); redirect('opex_claim', ['id' => $id]);
}

/* ---------- page ---------- */
$cur = $C ? $C['period_month'] . '|' . $C['is_lump'] : '';
$A = ($ready && $C && $C['advance_id']) ? oadv_one((int)$C['advance_id']) : null;
$lines = $C ? oclaim_lines($id) : [];
$isSettle = $type === 'settle';
$tone = $isSettle ? '#6B4FA0' : '#1D6D52';
ob_start(); echo bill_lock_note(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('opex_claims', ['fy' => $fy])) ?>">← All claims</a><?php if ($ready): ?> <a class="btn sm ghost" href="<?= h(url('opex_advances')) ?>">Staff Advances</a><?php endif; ?></div>
<?php if ($ready && !$isSettle && ($open = oadv_open_of($C['staff_name'] ?? null))): ?>
<div class="flash warn" style="margin:0 0 10px"><b><?= h($C['staff_name']) ?></b> has an open advance: <?= implode(', ', array_map(fn($a) => '<a href="' . h(url('opex_advance', ['id' => $a['id']])) . '">' . h($a['label']) . '</a> (' . h(OADV_ST[$a['st']]) . ($a['paid_date'] ? ', Rs ' . rs($a['out']) . ' left, ' . (int)$a['days'] . ' days' : '') . ')', $open)) ?>. If this claim is against that advance, change the Category to <b>Advance Settlement</b>.</div>
<?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><?php if (!$C && $ready): ?><input type="hidden" name="claim_type" value="<?= h($type) ?>"><?php endif; ?>
<fieldset><legend><?php if ($ready): ?><span class="chip" style="background:<?= $tone ?>;color:#fff;margin-right:6px"><?= h(OCLAIM_SHORT[$type] ?? 'Claim') ?></span><?php endif; ?>Claim — FY <?= h($fy) ?> <span class="muted" style="font-weight:400">orange = Abbas (C), teal = Ammad (E)</span></legend><?php if (!empty($C['erp_no'])): ?><div class="flash" style="margin:0 0 10px;display:inline-block">Engineering Ref Code <b class="mono"><?= h($C['erp_no']) ?></b></div><?php endif; ?>
<div class="form-grid g4">
<?php if ($ready && $C) echo field('opex_claim', 'claim_type', 'Category', $C['claim_type'], 'select', OCLAIM_TYPES); ?>
<?= field('opex_claim', 'staff_name', 'Name', $C['staff_name'] ?? null, 'select', array_combine($staff, $staff)) ?>
<?php if ($ready && $isSettle):
    $pick = oadv_pick(null, (int)($C['advance_id'] ?? 0)); $ed = can_edit('opex_claim', 'advance_id'); $rows_ = $pick ? oadv_rows('a.id IN (' . implode(',', array_keys($pick)) . ')') : []; $own = array_column($rows_, 'staff_name', 'id'); ?>
<div class="fld<?= $ed ? (role() === 'section_e' ? ' se' : ' sc') : '' ?>" style="grid-column:span 2"><label for="f_advance_id">Advance being settled (Advance Code)</label><select id="f_advance_id" name="advance_id"<?= $ed ? '' : ' disabled' ?>><option value="">— pick the advance —</option>
<?php foreach ($pick as $k => $v): ?><option value="<?= (int)$k ?>" data-staff="<?= h($own[$k] ?? '') ?>"<?= (int)($C['advance_id'] ?? get('adv', 0)) === (int)$k ? ' selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
<?php endif; ?>
<?= field('opex_claim', 'head_name', 'Budget Head', $C['head_name'] ?? null, 'select', array_combine($heads, $heads)) ?>
<?= str_replace('name="financial_year"', 'name="month"', field('opex_claim', 'financial_year', 'Month (when the expense happened)', $cur, 'select', $monthOpts)) ?>
<?= field('opex_claim', 'claim_date', 'Claim date (several claims on one day are fine)', $C['claim_date'] ?? null, 'date') ?>
<?= field('opex_claim', 'claim_details', 'Claim details (what this claim is for)', $C['claim_details'] ?? null, 'text') ?>
<?php if ($ready): ?><?= field('opex_claim', 'claimed_amount', 'Claimed Amount (as submitted)', $C['claimed_amount'] ?? null, 'money') ?><?= field('opex_claim', 'docs_count', 'Receipts attached (count)', $C['docs_count'] ?? null, 'int') ?><?php endif; ?>
<?= field('opex_claim', 'pr_no', 'PR No.', $C['pr_no'] ?? null, 'text') ?>
<?= field('opex_claim', 'ho_receiving_date', 'HO Receiving', $C['ho_receiving_date'] ?? null, 'date') ?>
<?= field('opex_claim', 'handover_date', 'Handover to Accounts', $C['handover_date'] ?? null, 'date') ?>
<?= field('opex_claim', 'submission_date', 'Submission in Finance', $C['submission_date'] ?? null, 'date') ?>
<?= field('opex_claim', 'scan_id', 'Scan ID (accounts)', $C['scan_id'] ?? null, 'text') ?>
<?= field('opex_claim', 'amount', $ready ? 'Verified Amount (counts in budget)' : 'Claim Amount', $C['amount'] ?? null, 'money') ?>
<?= field('opex_claim', 'payment_date', $isSettle ? 'Payment / settled date' : 'Payment transfer date', $C['payment_date'] ?? null, 'date') ?>
<?= field('opex_claim', 'amount_paid', 'Amount Paid (optional)', $C['amount_paid'] ?? null, 'money') ?>
<?php if (!$ready || (!$isSettle && $C && $C['recovery_pct'] !== null)): ?><?= field('opex_claim', 'recovery_pct', 'Advance Recovery % (old method)', $C['recovery_pct'] ?? null, 'pct') ?><?php endif; ?>
<?php if ($ready && $isSettle): ?><?= field('opex_claim', 'settle_final', 'Advance left over after this claim', ($C['settle_final'] ?? null) === null ? '' : (string)(int)$C['settle_final'], 'select', ['0' => 'Keep open for the next claim', '1' => 'Close – employee refunds the balance']) ?><?php endif; ?>
<?= calc_field('Advance Adjusted (auto)', $C ? rs($C['adv_adjusted']) : '—') ?><?= calc_field('Net Payable to employee (auto)', $C ? rs((float)$C['amount'] - (float)$C['adv_adjusted']) : '—') ?><?= calc_field('Stage (auto)', (string)($C['stage'] ?? '—')) ?>
</div>
<?php if ($ready): $cC = can_edit('opex_claim', 'line_claimed'); $cE = can_edit('opex_claim', 'line_verified'); $blank = ($cC && $canWrite) ? 3 : 0; ?>
<div class="section-title" style="margin-top:14px">Expense breakdown <span class="muted" style="font-weight:400;font-size:11.5px">optional · the lines' totals fill Claimed and Verified Amount · clear a line to remove it</span></div>
<div class="panel scrollx"><table class="ledger oc-lines" style="font-size:12px"><thead><tr><th style="width:130px">Date</th><th>Description</th><th class="num" style="width:150px">Claimed</th><th class="num" style="width:150px">Verified</th></tr></thead><tbody>
<?php foreach (array_merge($lines, array_fill(0, $blank, null)) as $L): ?><tr><td><input type="hidden" name="ln_id[]" value="<?= (int)($L['id'] ?? 0) ?>"><input type="date" name="ln_date[]" value="<?= h($L['line_date'] ?? '') ?>"<?= $cC && $canWrite ? '' : ' readonly' ?> class="<?= $cC ? 'sc' : '' ?>"></td>
<td><input type="text" name="ln_desc[]" maxlength="255" value="<?= h($L['description'] ?? '') ?>"<?= $cC && $canWrite ? '' : ' readonly' ?> style="width:100%" class="<?= $cC ? 'sc' : '' ?>"></td>
<td class="num"><input type="text" inputmode="decimal" class="mono<?= $cC ? ' sc' : '' ?>" name="ln_claimed[]" value="<?= $L && $L['claimed'] !== null ? number_format((float)$L['claimed'], 2) : '' ?>"<?= $cC && $canWrite ? '' : ' readonly' ?> style="text-align:right;width:100%"></td>
<td class="num"><input type="text" inputmode="decimal" class="mono<?= $cE ? ' se' : '' ?>" name="ln_verified[]" value="<?= $L && $L['verified'] !== null ? number_format((float)$L['verified'], 2) : '' ?>"<?= $cE && $canWrite ? '' : ' readonly' ?> style="text-align:right;width:100%"></td></tr>
<?php endforeach; ?>
<?php if ($lines): ?><tr class="total"><td colspan="2">Total (<?= count($lines) ?> lines)</td><td class="num"><?= rs(array_sum(array_map(fn($l) => (float)$l['claimed'], $lines))) ?></td><td class="num"><?= rs(array_sum(array_map(fn($l) => (float)$l['verified'], $lines))) ?></td></tr><?php elseif (!$blank): ?><tr><td colspan="4" class="muted">No breakdown lines.</td></tr><?php endif; ?>
</tbody></table></div>
<style>.oc-lines input{border:1px solid var(--line);border-radius:3px;padding:4px 6px;font-size:12px}.oc-lines input.sc{background:#FCE4D6}.oc-lines input.se{background:#D9F2F0}.oc-lines input[readonly]{background:#F2F0EA;border-style:dashed}</style>
<?php endif; ?>
<?php if ($canWrite): ?><div class="actions" style="margin-top:12px"><button class="btn">Save claim</button></div><?php endif; ?></fieldset></form>
<?php if ($A): $others = (float)$A['settled'] - (float)$C['adv_adjusted']; ?>
<div class="panel pad" style="margin-top:12px;border-left:4px solid #6B4FA0"><div class="section-title" style="margin-top:0">Advance <a href="<?= h(url('opex_advance', ['id' => $A['id']])) ?>"><?= h($A['label']) ?></a> <?= oadv_chip($A['st']) ?></div>
<div class="form-grid g4">
<?= calc_field('Advance issued', $A['paid_date'] ? rs($A['issued']) . ' on ' . dmy($A['paid_date']) : 'Not paid yet') ?>
<?= calc_field('Settled by other claims', rs($others)) ?>
<?= calc_field('Adjusted on this claim', rs($C['adv_adjusted'])) ?>
<?= calc_field('Refunded by employee', rs($A['refunded'])) ?>
<?= calc_field('Advance left (outstanding)', rs($A['out'])) ?>
<?= calc_field('Extra payable to employee (this claim)', rs(max(0, (float)$C['amount'] - (float)$C['adv_adjusted']))) ?>
<?= calc_field('Refund due to TCF', $A['st'] === 'refund' ? rs($A['out']) : '—') ?>
<?= calc_field('Days since advance paid', $A['days'] === null ? '—' : (string)$A['days']) ?>
</div></div>
<?php elseif ($ready && $isSettle && $C): ?><div class="flash warn" style="margin-top:12px">This settlement claim is not linked to an advance yet — pick the Advance Code above.</div><?php endif; ?>
<?php if ($ready && $isSettle): ?><script>(function(){var s=document.getElementById('f_staff_name'),a=document.getElementById('f_advance_id');if(!s||!a)return;function f(){var v=s.value;[].forEach.call(a.options,function(o){if(!o.value)return;var ok=!v||o.getAttribute('data-staff')===v;o.hidden=!ok;if(!ok&&o.selected)a.value='';});}s.addEventListener('change',f);f();a.addEventListener('change',function(){var o=a.options[a.selectedIndex];if(o&&o.value&&!s.value&&!s.disabled)s.value=o.getAttribute('data-staff');});})();</script><?php endif; ?>
<?= bill_return_box('opex_claim', $C, 'opex_claim') ?>
<?php if (can_delete_bill('opex', '', $C)): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm danger" data-confirm="Delete this claim?">Delete claim</button></form><?php endif;
render_page($C ? 'Opex claim — ' . ($C['staff_name'] ?? '') : 'New ' . ($ready ? OCLAIM_SHORT[$type] : 'opex claim'), ob_get_clean());
