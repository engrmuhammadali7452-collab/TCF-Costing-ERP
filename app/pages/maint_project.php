<?php
/** One maintenance project: details (Section D), campus lookup, bills. */
$id = (int)get('id', 0); $isNew = (bool)get('new');
$P = $id ? row('SELECT * FROM v_maint_projects WHERE id = ?', [$id]) : null;
if ($id && !$P) { flash('Maintenance project not found.', 'err'); redirect('maint_projects'); }
if ($isNew && !in_array(role(), ['admin', 'section_d'], true)) redirect('maint_projects');
$FUND = $P ? (bool)(int)val('SELECT is_fund FROM maint_projects WHERE id = ?', [$id]) : ($isNew && (bool)get('fund'));   // head-only project: just the budget head and its bills
$cat = (string)($P['budget_category'] ?? '');
$extraBills = (stripos($cat, 'special') !== false ? ['consultancy' => '+ Consultancy bill'] : []) + (stripos($cat, 'solar') !== false ? ['solar_maint' => '+ Solar maintenance bill'] : []);
$F = ['budget_category' => ['Budget category', 'select'], 'school_ids' => ['School ID(s) — more than one: 6481 & 6482', 'text'], 'unit_ids' => ['Unit ID(s) — more than one: 6481 & 6482', 'text'],
      'financial_year' => ['Current Maintenance FY', 'select'], 'contractor_name' => ['Contractor Name (Running & Final bills)', 'text'], 'supplier_name' => ['Material Supplier Name (Material bills)', 'text'],
      'pr_date' => ['PR Date', 'date'], 'pr_no' => ['PR No.', 'text'], 'pr_amount' => ['PR Amount (with all taxes) — this is the L.E', 'money'],
      'loa_date' => ['LOA Date', 'date'], 'loa_no' => ['LOA No. (does not start with 0)', 'text'],
      'award_wo_tax' => ['Awarded Amount W/O Tax', 'money'], 'award_tax' => ['Tax Amount', 'money'],
      'manual_campus' => ['Campus / Description (used when ID not in campus list)', 'text'], 'manual_region' => ['Region (used when ID not in campus list)', 'text'], 'remarks' => ['Remarks', 'text'],
      'status_manual' => ['Status by hand (blank = automatic; On Hold / Cancelled always show; others only when further on than automatic — a Final Bill With Accounts / In Finance / Paid is always Closed)', 'select']];
$cats = array_column(rows("SELECT DISTINCT name FROM budget_heads WHERE grp='maintenance' ORDER BY sort_order"), 'name');
if (!in_array('Non-Budgeted', $cats, true)) $cats[] = 'Non-Budgeted';   // extra works outside the budget
/* live campus lookup: type a Unit ID or a School ID and the campus details show at once */
if (get('lookup')) {
    $lines = maint_id_details(get('u', ''), get('s', ''));
    $found = array_values(array_filter($lines, fn($L) => $L['found']));
    $out = ['found' => (bool)$found, 'lines' => $lines, 'same' => maint_same_ids(get('u', ''), get('s', ''), (int)get('id', 0))];
    if ($found) $out += ['campus' => maint_join($found, 'campus', '  &  '), 'region' => $found[0]['region'], 'regions' => maint_join($found, 'region'),
        'last' => maint_join($found, 'last'), 'est' => maint_join($found, 'est'), 'compound' => maint_join($found, 'compound'),
        'unit_ids' => maint_join($found, 'unit_id'), 'school_ids' => maint_join($found, 'school_id')];
    header('Content-Type: application/json'); echo json_encode($out); exit;
}
$opts = ['budget_category' => array_combine($cats, $cats), 'financial_year' => array_combine(fy_list(), fy_list()), 'status_manual' => array_combine(MAINT_STATUSES, MAINT_STATUSES)];
if ($FUND) {
    $regs = array_column(rows("SELECT DISTINCT region FROM maint_campuses WHERE region IS NOT NULL AND region <> '' UNION SELECT DISTINCT region FROM maint_projects WHERE region IS NOT NULL AND region <> '' ORDER BY 1"), 'region');
    if (!empty($P['manual_region']) && !in_array($P['manual_region'], $regs, true)) $regs[] = $P['manual_region'];
    $opts['manual_region'] = array_combine($regs, $regs);
    $F = ['budget_category' => ['Budget head', 'select'], 'financial_year' => ['Financial Year', 'select'], 'manual_region' => ['Region (needed only for a Regional head)', 'select'], 'remarks' => ['Remarks', 'text'], 'status_manual' => ['Status by hand (blank = automatic; On Hold / Cancelled always show; others only when further on than automatic — a Final Bill With Accounts / In Finance / Paid is always Closed)', 'select']];
}

/* Campuses of the award: Budget category, School ID, Unit ID, Amount without tax, Tax Amount - as many lines as needed */
$L5 = ['budget_category', 'school_ids', 'unit_ids', 'award_wo_tax', 'award_tax'];
$canLn = !$FUND; foreach ($L5 as $f_) if (!can_edit('maint_project', $f_)) $canLn = false;
$LINES = (!$FUND && $P) ? maint_lines($id) : [];

if (is_post() && post('action') === 'delete' && is_admin() && $P) {
    audit('maint_project', $id, 'delete', null, $P['pr_no'] ?: $P['campus'], null);
    try { q('DELETE FROM maint_project_lines WHERE maint_project_id = ?', [$id]); } catch (Throwable $e) {}
    q('DELETE FROM maint_projects WHERE id = ?', [$id]);
    flash('Maintenance project deleted.'); redirect('maint_projects');
}
if (is_post() && post('action') === 'save') {
    $vals = []; $err = [];
    foreach ($F as $f => [$lab, $t]) {
        if (!can_edit('maint_project', $f) || !array_key_exists($f, $_POST)) continue;
        if ($t === 'select') { $v = trim((string)post($f)); $vals[$f] = $v === '' ? null : (isset($opts[$f][$v]) ? $v : null); continue; }
        [$ok, $v] = parse_input(post($f), $t === 'text' ? 'text' : $t);
        if (!$ok) $err[] = $lab; else $vals[$f] = $v;
    }
    if ($err) { flash('Please check: ' . implode(', ', $err), 'err'); redirect('maint_project', $P ? ['id' => $id] : ['new' => 1]); }
    $LN = null;   // campus lines typed in the table
    if ($canLn && isset($_POST['ln']) && is_array($_POST['ln'])) {
        $LN = []; $i_ = 0;
        foreach ($_POST['ln'] as $l) {
            if (!is_array($l)) continue; $i_++;
            $c = trim((string)($l['cat'] ?? '')); $c = isset($opts['budget_category'][$c]) ? $c : null;
            $si = implode(' & ', split_ids($l['sid'] ?? '')); $ui = implode(' & ', split_ids($l['uid'] ?? ''));
            [$ok1, $am] = parse_input($l['amt'] ?? '', 'money'); [$ok2, $tx] = parse_input($l['tax'] ?? '', 'money');
            if (!$ok1 || !$ok2) $err[] = 'amount on campus line ' . $i_;
            if ($c === null && $si === '' && $ui === '' && $am === null && $tx === null) continue;   // an empty line
            $LN[] = ['budget_category' => $c, 'school_ids' => $si ?: null, 'unit_ids' => $ui ?: null, 'award_wo_tax' => $am, 'award_tax' => $tx];
        }
        if ($err) { flash('Please check: ' . implode(', ', $err), 'err'); redirect('maint_project', $P ? ['id' => $id] : ['new' => 1]); }
        if (count($LN) >= 2) foreach ($LN as $i_ => $l) if (!$l['budget_category']) { flash('Not saved: choose the Budget category on campus line ' . ($i_ + 1) . '.', 'err'); redirect('maint_project', $P ? ['id' => $id] : ['new' => 1]); }
        if (count($LN) <= 1) {   // one campus: the project itself carries the five values, as before
            $one = $LN[0] ?? array_fill_keys($L5, null);
            foreach ($L5 as $f_) $vals[$f_] = $one[$f_];
        } else {                 // several campuses: the project carries the first category, all the IDs and the SUM of the amounts
            $sw = array_sum(array_map(fn($l) => (float)$l['award_wo_tax'], $LN)); $stx = array_sum(array_map(fn($l) => (float)$l['award_tax'], $LN));
            $vals['budget_category'] = $LN[0]['budget_category'];
            $vals['school_ids'] = implode(' & ', split_ids(implode(' ', array_column($LN, 'school_ids')))) ?: null;
            $vals['unit_ids'] = implode(' & ', split_ids(implode(' ', array_column($LN, 'unit_ids')))) ?: null;
            $vals['award_wo_tax'] = $sw > 0 ? round($sw, 2) : null; $vals['award_tax'] = $stx > 0 ? round($stx, 2) : null;
            foreach (['school_ids', 'unit_ids'] as $k_) if (strlen((string)$vals[$k_]) > 600) { flash('Not saved: too many IDs for one award.', 'err'); redirect('maint_project', $P ? ['id' => $id] : ['new' => 1]); }
        }
    }
    foreach (['unit_ids', 'school_ids'] as $k_) if (!empty($vals[$k_]) && ($ids_ = split_ids($vals[$k_]))) $vals[$k_] = implode(' & ', $ids_);   // several IDs are kept as 6481 & 6482
    if (isset($vals['loa_no'])) { $z = ltrim(trim((string)$vals['loa_no']), '0'); $vals['loa_no'] = trim($z) === '' ? null : trim($z); }   // an LOA No. does not start with 0
    if ($FUND) {   // one head-only project per head and year (per region for a Regional head)
        $fc = $vals['budget_category'] ?? ($P['budget_category'] ?? null); $ffy = $vals['financial_year'] ?? ($P['financial_year'] ?? null) ?: cur_fy(); $fr = array_key_exists('manual_region', $vals) ? $vals['manual_region'] : ($P['manual_region'] ?? null);
        $back = $P ? ['id' => $id] : ['new' => 1, 'fund' => 1];
        if (!$fc) { flash('Choose the Budget head.', 'err'); redirect('maint_project', $back); }
        $isReg = maint_budget_group($fc) === 'Regional';
        if ($isReg && !$fr) { flash('"' . $fc . '" is a Regional head — choose the Region.', 'err'); redirect('maint_project', $back); }
        if (!$isReg) $fr = null;
        $dup = val("SELECT id FROM maint_projects WHERE is_fund = 1 AND budget_category = ? AND financial_year = ? AND IFNULL(manual_region,'') = ? AND id <> ? LIMIT 1", [$fc, $ffy, (string)$fr, $id]);
        if ($dup) { flash('A head-only project for "' . $fc . '"' . ($fr ? ' — ' . $fr : '') . ' already exists for ' . $ffy . '. It is opened below; add the bills there.', 'warn'); redirect('maint_project', ['id' => (int)$dup]); }
        $vals['financial_year'] = $ffy; $vals['manual_region'] = $fr; $vals['manual_campus'] = $fc . ($fr ? ' — ' . $fr : '') . ' (head)';
        if (!$P) $vals['is_fund'] = 1;
    }
    if (!$P) {
        $vals = array_filter($vals, fn($v) => $v !== null);
        if (!$vals) { flash('Enter at least one value.', 'warn'); redirect('maint_project', ['new' => 1]); }
        q('INSERT INTO maint_projects (' . implode(',', array_keys($vals)) . ', created_by) VALUES (' . rtrim(str_repeat('?,', count($vals)), ',') . ',?)', array_merge(array_values($vals), [uid()]));
        $id = (int)db()->lastInsertId(); q('UPDATE maint_projects SET serial_no = id WHERE id = ?', [$id]);
        audit('maint_project', $id, 'create', null, null, $vals['pr_no'] ?? 'maintenance');
        foreach ($vals as $f => $v) audit('maint_project', $id, 'update', $f, null, $v);
        flash('Maintenance project created.');
    } else {
        $cur = row('SELECT * FROM maint_projects WHERE id = ?', [$id]); $n = 0;
        foreach ($vals as $f => $v) {
            $o = $cur[$f];
            if (($o === null && $v === null) || ($o !== null && $v !== null && (is_numeric($o) && is_numeric($v) ? abs((float)$o - (float)$v) < 0.005 : (string)$o === (string)$v))) continue;
            q("UPDATE maint_projects SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]); audit('maint_project', $id, 'update', $f, $o, $v); $n++;
        }
        flash($n ? "$n field(s) saved." : 'Nothing changed.', $n ? 'ok' : 'warn');
    }
    if ($LN !== null) {   // keep the campus lines (only when there are two or more)
        $sig = fn($a) => json_encode(array_map(fn($l) => [(string)$l['budget_category'], (string)$l['school_ids'], (string)$l['unit_ids'], round((float)$l['award_wo_tax'], 2), round((float)$l['award_tax'], 2)], $a));
        $old = maint_lines($id); $new = count($LN) >= 2 ? $LN : [];
        if ($sig($old) !== $sig($new)) {
            q('DELETE FROM maint_project_lines WHERE maint_project_id = ?', [$id]);
            foreach ($new as $i_ => $l) q('INSERT INTO maint_project_lines (maint_project_id, sort_order, budget_category, school_ids, unit_ids, award_wo_tax, award_tax) VALUES (?,?,?,?,?,?,?)',
                [$id, $i_ + 1, $l['budget_category'], $l['school_ids'], $l['unit_ids'], $l['award_wo_tax'], $l['award_tax']]);
            $txt = fn($a) => $a ? implode(' | ', array_map(fn($l) => $l['budget_category'] . ': ' . ($l['unit_ids'] ?: $l['school_ids'] ?: '-') . ' = ' . number_format((float)$l['award_wo_tax'] + (float)$l['award_tax']), $a)) : null;
            audit('maint_project', $id, 'update', 'campus_lines', $txt($old), $txt($new));
            if ($old || $new) flash(count($new) ? count($new) . ' campus lines saved — each one hits its own budget category.' : 'Campus lines removed — the project is a single campus again.');
        }
    }
    recalc_maint_project($id); maint_fund_sync($id);
    redirect('maint_project', ['id' => $id]);
}
/* v2.66.0 OFM material issued to this project (Naveed, Inam, Admin). Never deleted: cancelled with a reason. */
if ($P && is_post() && in_array((string)post('action'), ['ofm_add', 'ofm_cancel'], true)) {
    if (!ofm_can_issue()) { flash('Only Naveed, Inam or Admin can record OFM material.', 'err'); redirect('maint_project', ['id' => $id]); }
    if (post('action') === 'ofm_add') {
        $mat = trim((string)post('material')); if ($mat === 'Other' && trim((string)post('material_other')) !== '') $mat = trim((string)post('material_other'));
        [$okQ, $qty] = parse_input(post('qty'), 'money'); [$okV, $val] = parse_input(post('value'), 'money'); [$okD, $dt] = parse_input(post('issue_date'), 'date');
        if ((float)($P['award_total'] ?? 0) <= 0) flash('OFM can be recorded on an awarded project only.', 'warn');
        elseif ($mat === '' || !$okQ || !$okV || !$okD || $val === null || (float)$val <= 0) flash('Please enter the material, a value (Rs) and valid numbers / date.', 'err');
        else { q('INSERT INTO maint_ofm (maint_project_id, material, supplier, dc_no, qty, unit, value, issue_date, remarks, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                 [$id, mb_substr($mat, 0, 60), mb_substr(trim((string)post('supplier')), 0, 160) ?: null, mb_substr(trim((string)post('dc_no')), 0, 60) ?: null, $qty, mb_substr(trim((string)post('unit')), 0, 20) ?: null, $val, $dt, mb_substr(trim((string)post('remarks')), 0, 300) ?: null, uid()]);
               audit('maint_project', $id, 'update', 'ofm_issue', null, $mat . ' Rs ' . number_format((float)$val) . (post('dc_no') ? ' DC ' . post('dc_no') : '')); flash('OFM recorded: ' . $mat . ' — Rs ' . number_format((float)$val) . '. It will be suggested for deduction on the contractor\'s next bill.'); }
    } else {
        $o = row("SELECT * FROM maint_ofm WHERE id = ? AND maint_project_id = ? AND status = 'active'", [(int)post('ofm_id'), $id]); $why = trim((string)post('reason'));
        if (!$o) flash('OFM entry not found.', 'warn'); elseif (mb_strlen($why) < 3) flash('Please write why it is cancelled.', 'err');
        else { q("UPDATE maint_ofm SET status = 'cancelled', cancel_reason = ?, cancelled_by = ?, cancelled_at = NOW() WHERE id = ?", [mb_substr($why, 0, 300), uid(), $o['id']]);
               audit('maint_project', $id, 'update', 'ofm_issue', $o['material'] . ' Rs ' . number_format((float)$o['value']), 'cancelled: ' . $why); flash('OFM entry cancelled (kept in the history).'); }
    }
    redirect('maint_project', ['id' => $id]);
}
$bills = $P ? rows('SELECT * FROM maint_bills WHERE maint_project_id = ? ORDER BY FIELD(bill_type,"running","final","material","ofm"), seq_no', [$id]) : [];
$canBill = can_create_bill('rm');   // only the HO Receiving person (Section C) adds R&M bills
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('maint_projects')) ?>">← All R&M projects</a><?php if ($P && !$FUND): ?> <a class="btn sm" href="<?= h(url('maint_loa', ['id' => $id])) ?>">Letter of Award (LOA)</a><?php endif; ?></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend><?= $FUND ? 'Head-only project <span class="muted" style="font-weight:400">— only the budget head; all the money goes through its bills</span>' : 'Project details <span class="muted" style="font-weight:400">(purple = Section D)</span>' ?></legend>
<?php if ($FUND): ?><p class="muted" style="font-size:12px;margin:0 0 10px">Use this for Special Projects, Solar R&amp;M and Regional funds. There is one such project per head and year (one per region for a Regional head), so it counts as 1. No Unit ID, campus or award is typed: add the bills below, and Awarded, L.E and Paid follow the bills.</p><?php endif; ?>
<?php if (!$FUND):
  $shown = count($LINES) >= 2 ? $LINES : [['budget_category' => $P['budget_category'] ?? null, 'school_ids' => $P['school_ids'] ?? null, 'unit_ids' => $P['unit_ids'] ?? null, 'award_wo_tax' => $P['award_wo_tax'] ?? null, 'award_tax' => $P['award_tax'] ?? null, 'campus' => $P['campus'] ?? null, 'region' => $P['region'] ?? null]];
  $leBy = []; if ($P && count($LINES) >= 2) foreach (maint_split([$P]) as $x) $leBy[$x['_line']] = $x['le_amount'];
  $dis = $canLn ? '' : ' disabled'; $ro = $canLn ? '' : ' readonly';
  $lnRow = function ($i, array $l) use ($opts, $dis, $ro, $leBy, $P, $canLn) {
      $fc = $canLn ? 'fld sd' : 'fld';   // purple only for the person who may fill it
      $o = '<option value="">—</option>'; foreach ($opts['budget_category'] as $k => $v) $o .= '<option value="' . h($k) . '"' . ((string)($l['budget_category'] ?? '') === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>';
      $m = fn($v) => $v === null || $v === '' ? '' : number_format((float)$v, 2);
      $le = isset($l['id'], $leBy[(int)$l['id']]) ? rs($leBy[(int)$l['id']]) : ($P && !isset($l['id']) ? rs($P['le_amount']) : '');
      return '<tr class="ln"><td class="ln-no"></td>'
        . '<td><div class="' . $fc . '"><select name="ln[' . $i . '][cat]"' . $dis . '>' . $o . '</select></div></td>'
        . '<td><div class="' . $fc . '"><input type="text" class="ln-sid" name="ln[' . $i . '][sid]" value="' . h((string)($l['school_ids'] ?? '')) . '" maxlength="120"' . $ro . '></div></td>'
        . '<td><div class="' . $fc . '"><input type="text" class="ln-uid" name="ln[' . $i . '][uid]" value="' . h((string)($l['unit_ids'] ?? '')) . '" maxlength="120"' . $ro . '></div></td>'
        . '<td class="au ln-campus">' . h((string)($l['campus'] ?? '')) . '</td><td class="au ln-region">' . h((string)($l['region'] ?? '')) . '</td>'
        . '<td><div class="' . $fc . '"><input type="text" inputmode="decimal" class="mono ln-amt" name="ln[' . $i . '][amt]" value="' . $m($l['award_wo_tax'] ?? null) . '"' . $ro . '></div></td>'
        . '<td><div class="' . $fc . '"><input type="text" inputmode="decimal" class="mono ln-tax" name="ln[' . $i . '][tax]" value="' . $m($l['award_tax'] ?? null) . '"' . $ro . '></div></td>'
        . '<td class="au num mono ln-tot"></td><td class="au num ln-n"></td><td class="au num mono ln-le">' . h($le) . '</td>'
        . '<td>' . ($canLn ? '<a href="#" class="ln-del" title="Remove this line" style="color:#b3261e;text-decoration:none">✕</a>' : '') . '</td></tr>';
  }; ?>
<style>#lnT{width:100%;border-collapse:collapse;font-size:12.5px;margin-bottom:6px}#lnT th{background:#f1f5f3;text-align:left;padding:6px 8px;font-size:11px;font-weight:600}#lnT td{padding:4px 6px;border-bottom:1px solid #e3e8e5;vertical-align:middle}
#lnT .fld{margin:0}#lnT td.au{background:#FFF2CC}#lnT .num{text-align:right}#lnT th.num{text-align:right}#lnT tfoot td{font-weight:700;background:#f1f5f3}#lnT input.ln-sid{min-width:70px}#lnT input.ln-uid{min-width:110px}#lnT input.mono{text-align:right;min-width:110px}</style>
<div style="font-weight:600;color:#0F4634;margin-bottom:6px">Campuses in this award / PR <span class="muted" style="font-weight:400">— one line per campus; add as many as needed. Each campus hits its own budget category. One Unit ID = one project.</span></div>
<div class="scrollx"><table id="lnT"><thead><tr><th>#</th><th>Budget category</th><th>School ID</th><th>Unit ID</th><th>Campus (auto)</th><th>Region (auto)</th><th class="num">Amount without tax</th><th class="num">Tax Amount</th><th class="num">Total (auto)</th><th class="num">Projects</th><th class="num">L.E hit (auto)</th><th></th></tr></thead>
<tbody><?php foreach ($shown as $i => $l) echo $lnRow($i, $l); ?></tbody>
<tfoot><tr><td colspan="6">Total of the award (auto) — this is the Awarded Amount W/O Tax and the Tax Amount</td><td class="num mono" id="lnSA"></td><td class="num mono" id="lnST"></td><td class="num mono" id="lnSS"></td><td class="num" id="lnSN"></td><td class="num mono"><?= $P ? h(rs($P['le_amount'])) : '' ?></td><td></td></tr></tfoot></table></div>
<?php if ($canLn): ?><div style="margin:4px 0 14px"><a href="#" class="btn sm ghost" id="lnAdd">+ Add campus line</a> <span class="muted" style="font-size:11.5px">The L.E is the PR Amount. It is divided between the campuses in proportion to their amounts (equally while no amounts are typed).</span></div>
<template id="lnTpl"><?= $lnRow('__I__', []) ?></template><?php else: ?><div style="height:10px"></div><?php endif; ?>
<?php endif; ?>
<div class="form-grid g4">
<?php foreach ($F as $f => [$lab, $t]) { if (!$FUND && in_array($f, $L5, true)) continue; echo field('maint_project', $f, $lab, $P[$f] ?? null, $t, $opts[$f] ?? []); } ?>
</div>
<style>#campusHint table{width:100%;border-collapse:collapse;font-size:12.5px}#campusHint th,#campusHint td{padding:5px 10px;text-align:left;border-bottom:1px solid #e3e8e5;vertical-align:top}#campusHint th{background:#f1f5f3}#campusHint .num{text-align:right}</style>
<div id="campusHint" class="flash" style="display:none;margin-top:10px"></div>
<script>
(function () {
  var T = document.getElementById('lnT'), box = document.getElementById('campusHint'), pid = <?= (int)($id ?? 0) ?>;
  if (!T || !box) return;
  var tb = T.tBodies[0], next = tb.rows.length;
  function esc(x) { var d = document.createElement('div'); d.textContent = x == null ? '' : String(x); return d.innerHTML; }
  function num(v) { v = parseFloat(String(v || '').replace(/,/g, '')); return isNaN(v) ? 0 : v; }
  function fmt(v) { return v ? Math.round(v).toLocaleString('en-US') : ''; }
  function ids(v) { var m = String(v || '').match(/\d+/g) || [], o = []; m.forEach(function (x) { x = String(parseInt(x, 10)); if (x !== '0' && o.indexOf(x) < 0) o.push(x); }); return o; }
  function totals() {
    var a = 0, t = 0, n = 0;
    Array.prototype.forEach.call(tb.rows, function (r, i) {
      r.querySelector('.ln-no').textContent = i + 1;
      var x = num(r.querySelector('.ln-amt').value), y = num(r.querySelector('.ln-tax').value), u = ids(r.querySelector('.ln-uid').value).length;
      var used = x || y || u || r.querySelector('.ln-sid').value.trim() || r.querySelector('select').value;
      r.querySelector('.ln-tot').textContent = fmt(x + y); r.querySelector('.ln-n').textContent = used ? Math.max(1, u) : '';
      a += x; t += y; n += used ? Math.max(1, u) : 0;
    });
    document.getElementById('lnSA').textContent = fmt(a); document.getElementById('lnST').textContent = fmt(t); document.getElementById('lnSS').textContent = fmt(a + t); document.getElementById('lnSN').textContent = n || '';
  }
  function all(cls) { return Array.prototype.map.call(tb.querySelectorAll(cls), function (e) { return e.value; }).join(' '); }
  function lookRow(r) {   // campus and region of one line
    var u = r.querySelector('.ln-uid'), s = r.querySelector('.ln-sid');
    if (!u.value.trim() && !s.value.trim()) { r.querySelector('.ln-campus').textContent = ''; r.querySelector('.ln-region').textContent = ''; return; }
    fetch('index.php?p=maint_project&lookup=1&id=' + pid + '&u=' + encodeURIComponent(u.value) + '&s=' + encodeURIComponent(s.value), {credentials: 'same-origin'})
      .then(function (x) { return x.json(); }).then(function (d) {
        r.querySelector('.ln-campus').textContent = d.found ? d.campus : 'ID not found'; r.querySelector('.ln-region').textContent = d.found ? (d.region || '') : '';
        if (d.found) { if (!u.value.trim() && d.unit_ids) u.value = d.unit_ids; if (!s.value.trim() && d.school_ids) s.value = d.school_ids; totals(); }
      }).catch(function () {});
  }
  function look() {       // the details of every ID of the award
    var uu = all('.ln-uid'), ss = all('.ln-sid');
    if (!uu.trim() && !ss.trim()) { box.style.display = 'none'; return; }
    fetch('index.php?p=maint_project&lookup=1&id=' + pid + '&u=' + encodeURIComponent(uu) + '&s=' + encodeURIComponent(ss), {credentials: 'same-origin'})
      .then(function (r) { return r.json(); }).then(function (d) {
        var L = d.lines || [], miss = L.filter(function (x) { return !x.found; }), h = '';
        box.style.display = 'block';
        if (!d.found) { box.className = 'flash warn'; box.innerHTML = (L.length > 1 ? 'These IDs are' : 'This ID is') + ' not in the Campus List or the OMS list. Check the number, or type the campus and region in the two "used when ID not in campus list" boxes.'; return; }
        box.className = miss.length ? 'flash warn' : 'flash';
        h = '<b>Campus:</b> ' + esc(d.campus) + ' &nbsp;·&nbsp; <b>Region:</b> ' + esc(d.regions || d.region || '—') + ' &nbsp;·&nbsp; <b>Last maintained:</b> ' + esc(d.last || '—') + ' &nbsp;·&nbsp; <b>School est. year:</b> ' + esc(d.est || '—') + ' <span class="muted">(filled automatically when you save)</span>';
        if (L.length > 1 || miss.length) {
          h += '<table style="margin-top:8px;background:#fff"><thead><tr><th>ID typed</th><th>Campus</th><th>Region</th><th>E-compound</th><th>Unit ID</th><th>School ID</th><th>Last maintained</th><th>Est. year</th><th>Found in</th></tr></thead><tbody>';
          L.forEach(function (x) {
            h += '<tr><td><b>' + esc(x.kind + ' ' + x.id) + '</b></td>' + (x.found
              ? '<td>' + esc(x.campus) + '</td><td>' + esc(x.region || '—') + '</td><td>' + esc(x.compound || '—') + '</td><td>' + esc(x.unit_id || '—') + '</td><td>' + esc(x.school_id || '—') + '</td><td>' + esc(x.last || '—') + '</td><td>' + esc(x.est || '—') + '</td><td>' + esc(x.src) + '</td>'
              : '<td colspan="8" style="color:#b3261e">Not found — check this number</td>') + '</tr>';
          });
          h += '</tbody></table>';
          if (tb.rows.length < 2 && d.regions && d.regions.indexOf(' & ') > -1) h += '<div style="margin-top:6px;color:#b3261e">These IDs are in different regions (' + esc(d.regions) + '). The project is counted under the first one: <b>' + esc(d.region) + '</b>. Please check the numbers, or put each campus on its own line.</div>';
        }
        if (d.same && d.same.length) {
          h += '<div style="margin-top:8px"><b>Other R&amp;M projects on the same ID(s):</b></div><table style="margin-top:4px;background:#fff"><thead><tr><th>Same ID</th><th>FY</th><th>Campus</th><th>Contractor</th><th>LOA No.</th><th>Status</th><th class="num">L.E</th></tr></thead><tbody>';
          d.same.forEach(function (x) { h += '<tr><td>' + esc(x.ids) + '</td><td>' + esc(x.fy || '—') + '</td><td><a href="index.php?p=maint_project&id=' + x.id + '">' + esc(x.campus || '—') + '</a></td><td>' + esc(x.contractor || '—') + '</td><td>' + esc(x.loa || '—') + '</td><td>' + esc(x.status || '') + '</td><td class="num mono">' + Math.round(x.le).toLocaleString('en-US') + '</td></tr>'; });
          h += '</tbody></table>';
        }
        box.innerHTML = h;
      }).catch(function () {});
  }
  T.addEventListener('input', totals);
  T.addEventListener('change', function (e) { if (e.target.classList.contains('ln-uid') || e.target.classList.contains('ln-sid')) { lookRow(e.target.closest('tr')); setTimeout(look, 400); } totals(); });
  T.addEventListener('click', function (e) {
    var a = e.target.closest('.ln-del'); if (!a) return; e.preventDefault();
    var r = a.closest('tr');
    if (tb.rows.length > 1) r.remove(); else { r.querySelectorAll('input').forEach(function (i) { i.value = ''; }); r.querySelector('select').value = ''; r.querySelector('.ln-campus').textContent = ''; r.querySelector('.ln-region').textContent = ''; }
    totals(); look();
  });
  var add = document.getElementById('lnAdd'), tpl = document.getElementById('lnTpl');
  if (add && tpl) add.addEventListener('click', function (e) { e.preventDefault(); var d = document.createElement('tbody'); d.innerHTML = tpl.innerHTML.replace(/__I__/g, 'n' + (next++)); var r = d.rows[0]; tb.appendChild(r); totals(); r.querySelector('select').focus(); });
  totals(); if (pid) look();
})();
</script>
<?php if ($P): ?><div class="form-grid g4" style="margin-top:10px">
<?php if ($FUND): ?><?= calc_field('Bills entered = Awarded (auto)', rs($P['award_total'])) ?><?= calc_field('Budget Head group (auto)', (string)($P['budget_group'] ?? '—')) ?>
<?php else: ?><?= calc_field('Region (auto)', (string)($P['region'] ?? '—')) ?><?= calc_field('Campus (auto)', (string)($P['campus'] ?? '—')) ?>
<?= calc_field('Last Maintained Year (auto)', (string)($P['last_maintained_year'] ?? '—')) ?><?= calc_field('School Establishment Year (auto)', (string)($P['school_est_year'] ?? '—')) ?>
<?= calc_field('Budget Head (auto)', (string)($P['budget_group'] ?? '—')) ?><?= calc_field('Awarded Total (auto)', rs($P['award_total'])) ?><?php endif; ?>
<?= calc_field('Closed Actual (auto)', $P['closed_actual'] !== null ? rs($P['closed_actual']) : '— (when the Final Bill is With Accounts, In Finance or Paid)') ?><?= calc_field('L.E Amount (auto) — ' . ($P['closed_actual'] !== null ? 'actual' : ($FUND ? 'bills entered' : ((float)($P['pr_amount'] ?? 0) > 0 ? 'PR amount' : 'no PR Amount yet'))), rs($P['le_amount'])) ?>
<?= calc_field('Paid to Date (auto)', rs($P['paid_to_date'])) ?><?= calc_field('Last Payment (auto)', dmy($P['last_payment_date'])) ?><?= calc_field('Status (automatic)', (string)($P['status_auto'] ?? $P['status'])) ?><?= !empty($P['status_manual']) ? calc_field('Status shown everywhere', $P['status'] . ($P['status'] === $P['status_manual'] ? ' (set by hand)' : ' (automatic — further on than "' . $P['status_manual'] . '" set by hand)')) : '' ?>
</div><?php endif; ?>
<?php if (in_array(role(), ['admin', 'section_d'], true)): ?><div class="actions" style="margin-top:12px"><button class="btn"><?= $P ? 'Save changes' : ($FUND ? 'Create head-only project' : 'Create project') ?></button></div><?php endif; ?>
</fieldset></form>
<?php if ($P): ?>
<div class="section-title">Bills <span class="muted" style="font-weight:400;font-size:11px">no retention in maintenance</span></div>
<?php if ($canBill): ?><div class="actions no-print" style="margin-bottom:8px">
<?php foreach (['running' => '+ Running bill', 'final' => '+ Final bill', 'material' => '+ Material bill', 'ofm' => '+ OFM bill'] + $extraBills as $t => $l): ?>
<a class="btn sm ghost" href="<?= h(url('maint_bill', ['project' => $id, 'type' => $t])) ?>"><?= $l ?></a><?php endforeach; ?></div><?php endif; ?>
<?= ledger(array_merge([['Bill', fn($b) => '<a href="' . h(url('maint_bill', ['id' => $b['id']])) . '">' . h($b['bill_ref']) . '</a>', 'html'], ['Engineering Ref Code', 'erp_no']], $FUND ? [['Campus', 'bill_campus'], ['Unit ID', 'bill_unit_id'], ['School ID', 'bill_school_id'], ['PR No.', 'pr_no']] : [], [['Supplier', 'supplier_name'], ['HO Receiving', 'ho_receiving_date', 'date'],
    ['Handover', 'handover_date', 'date'], ['Invoice', 'invoice_date', 'date'], ['Invoice Ref', 'invoice_ref'], ['Submission', 'submission_date', 'date'], ['Payment', 'payment_date', 'date'],
    ['Workdone', 'workdone_amount', 'money'], ['Tax', 'tax_amount', 'money'], ['Total', 'total_amount', 'money']], ofm_ready() ? [['OFM deducted', fn($b) => (float)($b['ofm_deduct'] ?? 0) ? rs($b['ofm_deduct']) : '', 'html']] : [], [['Stage', fn($b) => stage_stamp($b['stage']), 'html']]), $bills, 'No bills yet.') ?>
<?php if (ofm_ready() && !$FUND): $OX = ofm_ledger($id); $OI = $OX['issues'] ?? []; ?>
<div class="section-title">OFM material (supplied by TCF) <span class="muted" style="font-weight:400;font-size:11px">paid to the supplier through the OFM bill and recovered from the contractor's bills</span></div>
<?php if ($OX): $os = OFM_ST[$OX['st']]; ?><div class="panel pad" style="font-size:13px;background:<?= $os[2] ?>;border-color:<?= $os[2] ?>">
  <b style="color:<?= $os[1] ?>"><?= h($os[0]) ?></b> — Issued <b><?= rs($OX['issued']) ?></b> · Supplier billed <b><?= rs($OX['sup_billed']) ?></b> · Paid to supplier <b><?= rs($OX['sup_paid']) ?></b> · Recovered from contractor <b><?= rs($OX['rec']) ?></b> · Balance <b><?= rs($OX['bal']) ?></b>
  <span class="muted">(to recover = <?= h($OX['basis_src']) ?>)</span></div><?php endif; ?>
<?= ledger([['Date', 'issue_date', 'date'], ['Material', 'material'], ['Supplier', 'supplier'], ['DC No.', 'dc_no'], ['Qty', fn($o) => $o['qty'] !== null ? rtrim(rtrim(number_format((float)$o['qty'], 3), '0'), '.') . ' ' . h((string)$o['unit']) : '', 'html'], ['Value', 'value', 'money'], ['Remarks', 'remarks'],
    ['Entered by', 'byname'], ['Status', fn($o) => $o['status'] === 'active' ? 'Active' . (ofm_can_issue() ? ' <form method="post" style="display:inline-flex;gap:4px;margin-left:6px">' . csrf_field() . '<input type="hidden" name="action" value="ofm_cancel"><input type="hidden" name="ofm_id" value="' . (int)$o['id'] . '"><input name="reason" placeholder="reason to cancel" required minlength="3" style="width:140px;font-size:11px;padding:2px 4px"><button class="btn sm ghost" style="padding:1px 6px;font-size:11px">Cancel</button></form>' : '')
      : '<span class="muted">Cancelled ' . h(dmy($o['cancelled_at'])) . ' by ' . h((string)$o['cname']) . ' — ' . h((string)$o['cancel_reason']) . '</span>', 'html']], $OI, 'No OFM material recorded on this project.', false) ?>
<?php if (ofm_can_issue() && (float)($P['award_total'] ?? 0) > 0): ?>
<form method="post" class="panel pad no-print" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="ofm_add">
<div style="font-weight:600;margin-bottom:6px">+ Issue OFM material to this project</div>
<div class="form-grid g4">
  <div class="fld"><label>Material</label><select name="material"><?php foreach (OFM_MATERIALS as $m_) echo '<option>' . h($m_) . '</option>'; ?></select></div>
  <div class="fld"><label>Other material (if "Other")</label><input name="material_other" maxlength="60"></div>
  <div class="fld"><label>Supplier</label><input name="supplier" maxlength="160" list="ofm-sup" placeholder="e.g. Nelson Paints"><datalist id="ofm-sup"><?php foreach (array_column(rows("SELECT DISTINCT supplier FROM maint_ofm WHERE supplier IS NOT NULL UNION SELECT DISTINCT supplier_name FROM maint_bills WHERE bill_type = 'ofm' AND supplier_name IS NOT NULL"), 'supplier') as $s_) echo '<option value="' . h($s_) . '">'; ?></datalist></div>
  <div class="fld"><label>DC No. (delivery challan)</label><input name="dc_no" maxlength="60"></div>
  <div class="fld"><label>Quantity</label><input name="qty" inputmode="decimal"></div>
  <div class="fld"><label>Unit</label><input name="unit" list="ofm-unit" maxlength="20"><datalist id="ofm-unit"><?php foreach (OFM_UNITS as $u_) echo '<option value="' . h($u_) . '">'; ?></datalist></div>
  <div class="fld"><label>Value (Rs) — to recover from the contractor</label><input name="value" inputmode="decimal" required></div>
  <div class="fld"><label>Issue date</label><input type="date" name="issue_date" value="<?= h(date('Y-m-d')) ?>"></div>
  <div class="fld" style="grid-column:1/-1"><label>Remarks</label><input name="remarks" maxlength="300"></div>
</div><button class="btn sm">Save OFM issue</button>
<span class="muted" style="font-size:11.5px;margin-left:8px">The supplier is paid through the "+ OFM bill" above. Ammad deducts the amount on the contractor's running / final bill.</span></form>
<?php endif; endif; ?>
<?php if (is_admin()): ?><form method="post" class="no-print" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<button class="btn sm danger" data-confirm="Delete this R&M project and its bills? This is recorded in the audit log.">Delete project</button></form><?php endif; ?>
<?php endif;
render_page($P ? 'R&M: ' . ($P['campus'] ?: $P['pr_no'] ?: '#' . $id) : ($FUND ? 'New head-only R&M project' : 'New School Building R&M project'), ob_get_clean(), $P ? ($P['budget_category'] ?? '') . ' · FY ' . ($P['financial_year'] ?? '—') . ($FUND ? ' · head-only project' : '') : ($FUND ? 'Special Projects · Solar R&M · Regional funds — one per head, bills only' : 'Type Unit ID or School ID — campus details fill automatically'));
