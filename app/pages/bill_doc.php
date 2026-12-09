<?php
/**
 * Sheets of a bill: Statement of Account and IPC (Certificate of Payment).
 *   k=np&id=<bill>   New Projects running / final / retention / material bill
 *   k=adv&id=<adv>   New Projects mobilization advance
 *   k=rm&id=<bill>   School Building R&M bill (IPC only)
 * The sheet is edited here on screen and downloaded as PDF only. New Projects: Section B + Admin. R&M: Section E + Admin.
 */
require_once APP_DIR . '/lib/DocSpec.php';
$k = (string)get('k', 'np'); if (!in_array($k, ['np', 'adv', 'rm'], true)) $k = 'np';
$id = (int)get('id', 0);
if (!doc_can_edit($k)) { flash('These sheets are for ' . ($k === 'rm' ? 'Section E (R&M bill details)' : 'Section B (bill details)') . ' and Admin.', 'warn'); redirect($k === 'rm' ? 'maint_projects' : 'projects'); }
$load = function () use ($k, $id) {
    if ($k === 'adv') return np_adv_doc($id);
    if ($k === 'rm') return rm_ipc_doc($id);
    $t = val('SELECT bill_type FROM bills WHERE id = ?', [$id]);
    return $t === 'material' ? np_mat_doc($id) : ($t === 'retention' ? np_ret_doc($id) : np_rb_doc($id));
};
$D = $load();
if (!$D) { flash('This bill has no sheet (sheets are for Running, Escalation, Final, Retention and Material bills, the Mobilization advance, and R&M bills).', 'warn'); redirect($k === 'rm' ? 'maint_projects' : 'projects'); }
$kind = $D['kind']; $self = ['k' => $k, 'id' => $id];
$SC = in_array($kind, ['rb', 'mat'], true) ? stmt_cfg($kind, !empty($D['ofm_on'])) : null;   // editable Statement of Account (running / final and material bills)
$pid = $k === 'rm' ? (int)$D['B']['maint_project_id'] : (int)($D['B']['project_id'] ?? $D['A']['project_id']);
$CAP = in_array($kind, ['rb', 'ret'], true) ? 'services' : ($kind === 'mat' ? 'material' : '');   // which contract the additions of this sheet belong to
$paid = $k !== 'adv' && !empty($D['B']['payment_date']); $locked = $paid && !is_admin();   // a paid bill: only Admin changes its figures
$bEnt = $k === 'rm' ? 'rm_bill' : ($k === 'adv' ? 'np_adv' : 'np_bill');
$specs = function (array $D) use ($bEnt, $id): array {
    switch ($D['kind']) {
        case 'rb':  $S = ['statement' => stmt_spec_rb($D), 'ipc' => ipc_spec_rb($D)]; break;
        case 'ret': $S = ['statement' => stmt_spec_simple($D), 'ipc' => ipc_spec_ret($D)]; break;
        case 'adv': $S = ['statement' => stmt_spec_simple($D), 'ipc' => ipc_spec_adv($D)]; break;
        case 'mat': $S = ['statement' => stmt_spec_mat($D), 'ipc' => ipc_spec_mat($D)]; break;
        default:    $S = ['ipc' => ipc_spec_rm($D)];
    }
    $S['ipc'] = ipc_apply_edits($S['ipc'], doc_get($bEnt, $id), $D['extras'] ?? []);   // own wording and added lines
    // Engineering Ref Code of the bill on the certificate and on the statement
    $code = $D['kind'] === 'adv' ? '' : (string)val('SELECT erp_no FROM ' . ($D['kind'] === 'rm' ? 'maint_bills' : 'bills') . ' WHERE id = ?', [$id]);
    if ($code !== '') { array_unshift($S['ipc']['head'], ['Engineering Ref Code:', $code]); if (isset($S['statement'])) array_unshift($S['statement']['side'], ['Engineering Ref Code:', $code]); }
    $S['ipc'] = ipc_apply_own($S['ipc'], doc_get($bEnt, $id));   // header, project, bill / stages, contractor, box and signatures typed for this certificate
    // a project with two LOAs (Services + Material Supply): the statement also shows how much of the second LOA is paid
    if ($D['kind'] === 'rb' && isset($S['statement'], $D['pj']['P']) && (float)($D['pj']['P']['award_material'] ?? 0) > 0) {
        $P_ = $D['pj']['P']; $am = (float)$P_['award_material'];
        $mp = (float)val("SELECT IFNULL(SUM(workdone_amount),0) FROM bills WHERE project_id = ? AND bill_type = 'material' AND payment_date IS NOT NULL", [$P_['id']]);
        $S['statement']['side'][] = ['2nd LOA (Material) Awarded:', $am];
        $S['statement']['side'][] = ['2nd LOA Paid to date:', $mp];
        $S['statement']['side'][] = ['2nd LOA Paid %:', number_format($am > 0 ? $mp / $am * 100 : 0, 1) . '%'];
        if (trim((string)($P_['loa_no_material'] ?? '')) !== '') $S['statement']['side'][] = ['2nd LOA #:', (string)$P_['loa_no_material']];
    }
    return $S;
};
$STB = $k === 'adv' ? null : row('SELECT * FROM ' . ($k === 'rm' ? 'maint_bills' : 'bills') . ' WHERE id = ?', [$id]);   // v2.65.0: sales tax treatment of the bill
/* ---------- PDF download ---------- */
if (($pdf = (string)get('pdf', '')) !== '') {
    if (st_pdf_blocked($STB)) { flash('The sales tax treatment of this bill (' . $STB['st_auth'] . ', ' . strtolower(ST_REG[$STB['st_reg']] ?? '') . ', ' . ($STB['st_method'] === 'R' ? 'reverse' : 'straight') . ') is waiting for Admin approval. The PDFs can be downloaded once Admin approves it.', 'warn'); redirect('bill_doc', $self); }
    if ($pdf === 'tax') { $TS = st_sheet_spec($k === 'rm' ? 'rm' : 'np', $id); if (!$TS) { flash('This bill does not use the SRB / PRA calculation.', 'warn'); redirect('bill_doc', $self); }
        audit($k === 'rm' ? 'maint_bill' : 'bill', $id, 'update', 'sheet_pdf', null, 'sales_tax_sheet'); st_sheet_pdf($TS); }
    $S = $specs($D);
    if (!isset($S[$pdf])) { flash('That sheet is not available for this bill.', 'warn'); redirect('bill_doc', $self); }
    require_once APP_DIR . '/lib/DocPdf.php';
    audit($k === 'rm' ? 'maint_bill' : ($k === 'adv' ? 'advance' : 'bill'), $id, 'update', 'sheet_pdf', null, $pdf);
    $pdf === 'ipc' ? pdf_ipc($S['ipc']) : pdf_statement($S['statement']);
}
/* ---------- fields that can be edited on the sheet ---------- */
$PF = $k === 'rm'
    ? ['st_name' => ['Sales tax name (SRB / PRA ...)', 'text'], 'st_pct' => ['Sales tax % (blank = the bill\'s Tax %)', 'num'], 'loa_no' => ['LOA Reference', 'text'], 'loa_date' => ['LOA Date', 'date'], 'completion_date' => ['Expected Completion Date', 'date'],
       'location' => ['Location', 'text'], 'subject' => ['Subject', 'text'], 'crf_amount' => ['Additional Approval (CRF) amount', 'num'], 'crf_label' => ['Additional Approval — wording', 'text'],
       'srb_method' => ['SRB working on the IPC', 'sel', ['' => 'Amount × SRB % (e.g. × 8%)', 'incl' => 'Amount × SRB/(100+SRB) (e.g. × 8/108)']]]
    : ['project_title' => ['Project title (e.g. TCF Secondary School (1S))', 'text'], 'subject' => ['Subject', 'text'], ($kind === 'mat' ? 'loa_no_mat' : 'loa_no') => ['L.O.A # — ' . ($kind === 'mat' ? 'Material Supply' : 'Services') . ' (blank = from the project award)', 'text'], ($kind === 'mat' ? 'loa_date_mat' : 'loa_date') => ['L.O.A Date (blank = from the project award)', 'date'], 'completion_date' => ['Expected Completion Date', 'date'], 'school_id' => ['School I.D', 'text'],
       'st_name' => ['Sales tax name (PRA / SRB ...)', 'text'], 'st_pct' => ['Sales tax % (blank = from the award / bill)', 'num'], 'wht_pct' => ['Withholding tax %', 'num'], 'stw_pct' => ['Sales tax withheld %', 'num'],
       'po_no' => ['P.O # of the project (only for bills with no P.O lines)', 'text'], 'wh_no' => ['W.H # of the project (only for bills with no P.O lines)', 'text'], 'atc_no' => ['A.T.C #', 'text']];
$BF = ['issue_date' => ['Issue Date (blank = today)', 'date']];
if ($kind === 'rb') $BF += ['esc_adj' => ['Adj. of Escalation / Savings (deducted)', 'num'], 'b_wht_pct' => ['Withholding tax % for this bill only (blank = project rate)', 'num'], 'b_stw_pct' => ['Sales tax withheld % for this bill only (blank = project rate)', 'num']];
if ($kind === 'ret' || $kind === 'adv') $BF += ['b_wht_pct' => ['Withholding tax % on this payment (blank = none)', 'num']];
if ($kind === 'rm') $BF += ['inv_ref' => ['Inv Ref # (blank = the bill\'s Invoice Ref)', 'text'], 'accrual_note' => ['Line at the top (e.g. Accrual Booked 25-26)', 'text'],
    'civil' => ['Civil Work — this bill', 'num'], 'external' => ['External Development — this bill', 'num'], 'electrical' => ['Electrical Work — this bill', 'num'], 'plumbing' => ['Plumbing Work — this bill', 'num']];
$pEnt = $k === 'rm' ? 'rm_project' : 'np_project';
$clean = function (array $defs): array { $o = [];
    foreach ($defs as $f => $df_) { [$lab, $t] = $df_; if (!array_key_exists($f, $_POST)) continue; $v = trim((string)post($f));
        if ($v === '') { $o[$f] = null; continue; }
        if ($t === 'num') { $o[$f] = (string)doc_num($v); } elseif ($t === 'sel') { $o[$f] = array_key_exists($v, $defs[$f][2]) ? $v : null; } elseif ($t === 'date') { $ts = strtotime($v); $o[$f] = $ts ? date('Y-m-d', $ts) : null; } else $o[$f] = mb_substr($v, 0, 250); }
    return $o; };
if (is_post() && post('action') === 'save') {
    doc_set($pEnt, $pid, $clean($PF));
    $bv = $clean($BF);
    foreach (['wht_pct', 'stw_pct'] as $f) if (array_key_exists('b_' . $f, $bv)) { $bv[$f] = $bv['b_' . $f]; unset($bv['b_' . $f]); }   // bill-only rates are kept under the plain names
    if ($locked) foreach (['esc_adj', 'civil', 'external', 'electrical', 'plumbing', 'wht_pct', 'stw_pct'] as $f) unset($bv[$f]);   // figures of a paid bill stay as they are
    /* IPC: own wording of the standard lines, own sentences, and lines added by hand */
    $before = doc_get($bEnt, $id); $lbl = [];
    foreach ((array)($_POST['lblk'] ?? []) as $i => $key) { $t = mb_substr(trim((string)($_POST['lbl'][$i] ?? '')), 0, 250); if ($t !== '' && is_string($key) && $key !== '') $lbl[$key] = $t; }
    $bv['ipc_lbl'] = $lbl ?: null;
    foreach (['ipc_intro', 'ipc_pay_note'] as $f) { $t = mb_substr(trim((string)post($f, '')), 0, 400); $bv[$f] = $t === '' ? null : $t; }
    if (!$locked) {   // added lines can change the amount payable, so on a paid bill they stay as they are
        $xl = [];
        foreach ((array)($_POST['xl'] ?? []) as $r) { if (!is_array($r) || !empty($r['del'])) continue; $t = mb_substr(trim((string)($r['label'] ?? '')), 0, 250); if ($t === '') continue;
            $eff = in_array($r['effect'] ?? '', ['add', 'deduct'], true) ? $r['effect'] : 'info';
            $xl[] = ['label' => $t, 'amount' => (string)doc_num($r['amount'] ?? 0), 'effect' => $eff, 'after' => mb_substr((string)($r['after'] ?? ''), 0, 200)]; }
        $bv['ipc_extra'] = $xl ? array_slice($xl, 0, 30) : null;
    }
    if ($SC) {   // Statement of Account: figures and wording changed on this page (kept with this bill)
        $NEG = $SC['neg'];   // shown as on the printed statement (deductions in minus)
        $pnum = function ($v): float { $s = (string)$v; $n = doc_num($s); return (str_contains($s, '(') && $n > 0) ? -$n : $n; };
        if (!empty($_POST['st_reset'])) { $bv['st_edit'] = null; $bv['st_lbl'] = null; }
        else {
            if (!$locked) { $ed = []; $SH = []; foreach ($SC['rows']($D, true, true) as $r_) $SH[$r_['key']] = $r_; $PE = (array)($D['st_edit'] ?? []);   // as shown on the page before this save
                foreach ($SC['rows']($D, false) as $r) { $in = $_POST['st'][$r['key']] ?? null; if (!is_array($in)) continue;
                    foreach ($SC['fields'] as $f => $lab_) { if (!array_key_exists($f, $in)) continue; $v = trim((string)$in[$f]);
                        if (in_array($f, ['date', 'ref', 'inv'], true)) { if ($f === 'date' && $v !== '') { $ts = strtotime($v); $v = $ts ? date('Y-m-d', $ts) : ''; } if ($v !== (string)$r[$f]) $ed[$r['key']][$f] = mb_substr($v, 0, 60); }
                        elseif ($v === '') { continue; }   // empty box = the ERP figure
                        else { $n = $pnum($v); if (isset($NEG[$f])) $n = -$n;
                            if (isset($SH[$r['key']]) && abs($n - (float)$SH[$r['key']][$f]) < 0.501) { if (isset($PE[$r['key']][$f])) $ed[$r['key']][$f] = $PE[$r['key']][$f]; }   // not touched: a worked-out figure (tax withheld, WHT) keeps following
                            elseif (abs($n - (float)$r[$f]) >= 0.501) $ed[$r['key']][$f] = round($n, 2); } }
                }   // shown rounded, so a change under 1 rupee is not a change
                $bv['st_edit'] = $ed ?: null;
                /* rows added [+] / deleted [-]: kept on the project, so they carry to this bill's sheet and every later one */
                $pd_ = doc_get('np_project', $pid); $ADD = array_values(array_filter((array)($pd_[$SC['add']] ?? []), 'is_array')); $DEL = (array)($pd_[$SC['del']] ?? []);
                $rb0 = json_encode([$ADD, $DEL]);
                $fill = function (array $m, array $in, ?array $shown) use ($pnum, $NEG, $SC): array {
                    foreach ($SC['fields'] as $f => $lab_) { if (!array_key_exists($f, $in)) continue; $v = trim((string)$in[$f]);
                        if (in_array($f, ['date', 'ref', 'inv'], true)) { if ($f === 'date' && $v !== '') { $ts = strtotime($v); $v = $ts ? date('Y-m-d', $ts) : ''; } $m[$f] = mb_substr($v, 0, 60); continue; }
                        $n = $v === '' ? null : $pnum($v); if ($n !== null && isset($NEG[$f])) $n = -$n;
                        if (in_array($f, $SC['auto'], true)) {   // tax withheld / WHT: worked out unless typed
                            if ($n === null) $m[$f] = null; elseif ($shown && abs($n - (float)$shown[$f]) < 0.501) $m[$f] = $m[$f] ?? null; else $m[$f] = round($n, 2);
                            continue; }
                        $m[$f] = round((float)$n, 2); }
                    return $m; };
                foreach ($ADD as $i_ => $m) { $key_ = 'm' . preg_replace('/[^a-z0-9]/', '', (string)$m['id']); $in = $_POST['st'][$key_] ?? null; if (!is_array($in)) continue;
                    if (($in['del'] ?? '') === '1') { unset($ADD[$i_]); continue; }
                    $ADD[$i_] = $fill($m, $in, $SH[$key_] ?? null); }
                foreach ((array)($_POST['stn'] ?? []) as $in) { if (!is_array($in)) continue;
                    $any = false; foreach ($SC['fields'] as $f => $lab_) if (trim((string)($in[$f] ?? '')) !== '' && trim((string)($in[$f] ?? '')) !== '0') $any = true;
                    if (!$any) continue;
                    $ADD[] = $fill(['id' => bin2hex(random_bytes(4)), 'from' => (string)$id, 'after' => mb_substr((string)($in['after'] ?? (string)$id), 0, 20)] + array_fill_keys($SC['auto'], null), $in, null); }
                foreach ($SC['rows']($D, false) as $r) { if ($r['key'] === (string)$id) continue; $v_ = $_POST['st'][$r['key']]['del'] ?? null; $wasDel = !empty($SH[$r['key']]['del']);
                    if ($v_ === '1' && !isset($DEL[$r['key']])) $DEL[$r['key']] = (string)$id;
                    if ($v_ === '0' && $wasDel) { unset($DEL[$r['key']]); unset($bv['st_edit'][$r['key']]['del']); } }
                $ADD = array_values($ADD);
                if (json_encode([$ADD, $DEL]) !== $rb0) { doc_set('np_project', $pid, [$SC['add'] => $ADD ?: null, $SC['del'] => $DEL ?: null]);
                    audit('project', $pid, 'update', 'statement_rows', mb_substr((string)$rb0, 0, 250), mb_substr((string)json_encode([$ADD, $DEL], JSON_UNESCAPED_UNICODE), 0, 250)); }
            }
            $D0 = $D; $D0['st_lbl'] = []; $D0['extras'] = []; $base0 = array_column($SC['spec']($D0)['summary'], 1); $ll = [];
            foreach ((array)($_POST['stl'] ?? []) as $i => $txt) { $txt = mb_substr(trim((string)$txt), 0, 250); if ($txt !== '' && isset($base0[(int)$i]) && $txt !== $base0[(int)$i]) $ll[(int)$i] = $txt; }
            $bv['st_lbl'] = $ll ?: null;
        }
    }
    /* IPC: header, Project, Subject, Bill / stages, Contractor, figures, box on the right and signatures typed on this page */
    $IC = $specs($D)['ipc'];   // as printed now
    $pnum2 = function ($v): float { $s_ = (string)$v; $n_ = doc_num($s_); return (str_contains($s_, '(') && $n_ > 0) ? -$n_ : $n_; };
    // typed = shown -> keep what was saved before; typed blank or = ERP -> ERP; else -> own
    $own = function (?array $prev, array $items, bool $num = false) use ($pnum2): ?array { $o = [];
        foreach ($items as $key => [$shown, $orig, $typed]) {
            if ($typed === null) { if (isset($prev[$key])) $o[$key] = $prev[$key]; continue; }
            $typed = trim((string)$typed);
            if ($num) { if ($typed === '') continue; $n_ = $pnum2($typed);
                if (abs($n_ - (float)$shown) < 0.501) { if (isset($prev[$key])) $o[$key] = $prev[$key]; }   // shown rounded to the rupee: a half rupee is not a change
                elseif (abs($n_ - (float)$orig) >= 0.501) $o[$key] = round($n_, 2); continue; }
            if ($typed === trim((string)$shown)) { if (isset($prev[$key])) $o[$key] = $prev[$key]; }
            elseif ($typed !== '' && $typed !== trim((string)$orig)) $o[$key] = mb_substr($typed, 0, $key === 'bill' ? 2000 : 250);
        }
        return $o ?: null; };
    if (!empty($_POST['ipc_reset'])) {
        foreach (['ipc_head', 'ipc_txt', 'ipc_side', 'ipc_signs', 'ipc_lbl', 'ipc_intro', 'ipc_pay_note', 'bill_desc'] as $f) $bv[$f] = null;
        if (!$locked) $bv['ipc_amt'] = null;
    } else {
        $it = []; foreach ($IC['orig']['head'] as $i => [$l, $v]) $it[$l] = [$IC['head'][$i][1] ?? $v, $v, $_POST['ih'][$i] ?? null];
        $bv['ipc_head'] = $own($before['ipc_head'] ?? null, $it);
        $cur_ = ['project0' => $IC['project'][0], 'project1' => $IC['project'][1], 'subject' => $IC['subject'], 'bill' => $IC['bill'], 'contractor' => $IC['contractor']];
        $it = []; foreach (IPC_TXT as $f => $lab_) $it[$f] = [$cur_[$f], $IC['orig']['txt'][$f], $_POST['it'][$f] ?? null];
        $bv['ipc_txt'] = $own($before['ipc_txt'] ?? null, $it);
        $it = []; foreach ($IC['orig']['signs'] as $j => $l) $it[$j] = [$IC['signs'][$j], $l, $_POST['isg'][$j] ?? null];
        $bv['ipc_signs'] = $own($before['ipc_signs'] ?? null, $it);
        if (!$locked) {
            $it = []; foreach ($IC['orig']['side'] as $j => [$l, $v]) if (is_numeric($v)) $it[$l] = [$IC['side'][$j][1], $v, $_POST['isd'][$j] ?? null];
            $bv['ipc_side'] = $own($before['ipc_side'] ?? null, $it, true);
            $it = []; foreach ($IC['base'] as $i => $bl) if ($bl['f'] !== 'H') $it[$bl['key']] = [$bl['vp'] ?? 0, $bl['v'] ?? 0, $_POST['iamt'][$i] ?? null];
            $bv['ipc_amt'] = $own($before['ipc_amt'] ?? null, $it, true);
        }
    }
    if ($kind === 'mat') $bv['ipc_show_esc'] = null;   // v2.65.3: no escalation lines on the Material IPC (an old tick is removed)
    doc_set($bEnt, $id, $bv);
    $after = doc_get($bEnt, $id);
    $ipcJ = fn(array $x): string => (string)json_encode([$x['ipc_head'] ?? null, $x['ipc_txt'] ?? null, $x['ipc_amt'] ?? null, $x['ipc_side'] ?? null, $x['ipc_signs'] ?? null], JSON_UNESCAPED_UNICODE);
    if ($ipcJ($before) !== $ipcJ($after)) audit($k === 'rm' ? 'maint_bill' : ($k === 'adv' ? 'advance' : 'bill'), $id, 'update', 'ipc_certificate', mb_substr($ipcJ($before), 0, 250), mb_substr($ipcJ($after), 0, 250));
    if ($SC && json_encode($before['st_edit'] ?? null) . json_encode($before['st_lbl'] ?? null) !== json_encode($after['st_edit'] ?? null) . json_encode($after['st_lbl'] ?? null))
        audit('bill', $id, 'update', 'statement_of_account', mb_substr((string)json_encode([$before['st_edit'] ?? null, $before['st_lbl'] ?? null], JSON_UNESCAPED_UNICODE), 0, 250), mb_substr((string)json_encode([$after['st_edit'] ?? null, $after['st_lbl'] ?? null], JSON_UNESCAPED_UNICODE), 0, 250));
    foreach (['ipc_lbl' => 'ipc_wording', 'ipc_extra' => 'ipc_added_lines'] as $f => $what) if (json_encode($before[$f] ?? null) !== json_encode($after[$f] ?? null))
        audit($k === 'rm' ? 'maint_bill' : ($k === 'adv' ? 'advance' : 'bill'), $id, 'update', $what, mb_substr((string)json_encode($before[$f] ?? null, JSON_UNESCAPED_UNICODE), 0, 250), mb_substr((string)json_encode($after[$f] ?? null, JSON_UNESCAPED_UNICODE), 0, 250));
    $note = '';
    if ($k === 'np' && np_b() && !$locked && post('po_shown') === '1') { $npo_ = bill_pos_save($id, (array)($_POST['po'] ?? [])); if ($npo_) $note .= ' ' . $npo_ . ' P.O line(s) saved.'; }   // P.O lines of the bill (same as on the bill page)
    if ($kind === 'rb' && !$locked && ($D['B']['bill_type'] ?? '') !== 'escalation') {   // stages billed with this bill -> Workdone of the bill
        $sum = stages_apply($id, $pid, (array)($_POST['stages'] ?? []));
        if ($sum > 0) { $note = ' Workdone of the bill is ' . rs($sum) . ' (the stages ticked).'; recalc_project_advances($pid); }
    }
    if ($kind === 'rb' && ($D['B']['bill_type'] ?? '') !== 'escalation' && isset($_POST['it']['bill'])) {   // Bill = names of the stages ticked -> stays automatic (follows the stages)
        $nm = array_column(rows('SELECT stage_name FROM project_stages WHERE bill_id = ? ORDER BY sort_no, id', [$id]), 'stage_name');
        $auto = $nm ? implode(' + ', $nm) : (string)$D['B']['bill_ref'];
        if (trim((string)$_POST['it']['bill']) === trim($auto)) { $x = doc_get($bEnt, $id); $tx = (array)($x['ipc_txt'] ?? []); unset($tx['bill']); doc_set($bEnt, $id, ['ipc_txt' => $tx ?: null, 'bill_desc' => null]); }
    }
    if ($k === 'np' && $kind === 'rb' && empty($D['B']['payment_date']) && bill_fill_from_cert((int)$id)) $note .= ' Workdone and tax of the bill are filled from this certificate, so the bill shows its amount on the Billing Dashboard.';   // v2.69.0
    if ($kind === 'rm' && !$locked && !st_on($STB) && (isset($bv['civil']) || isset($bv['external']) || isset($bv['electrical']) || isset($bv['plumbing']))) {   // split typed -> Workdone of the R&M bill
        $x = doc_get('rm_bill', $id); $sum = 0.0; foreach (RM_PARTS as $k_ => $l_) $sum += doc_num($x[$k_] ?? 0);
        if ($sum > 0) { $old = $D['B']['workdone_amount'];
            if (abs((float)$old - $sum) > 0.004) { q('UPDATE maint_bills SET workdone_amount = ?, tax_amount = ROUND(? * IFNULL(tax_pct,0), 2), updated_by = ? WHERE id = ?', [$sum, $sum, uid(), $id]); audit('maint_bill', $id, 'update', 'workdone_amount', $old, $sum); $note = ' Workdone of the bill is now ' . rs($sum) . ' (Civil + External + Electrical + Plumbing).'; maint_fund_sync($pid); } }
    }
    if ($kind === 'rm' && !$locked && !st_on($STB) && isset($_POST['taxp']) && is_array($_POST['taxp'])) {   // SRB of each part changed on the IPC -> kept on the bill; the bill's Tax amount follows
        $D2 = rm_ipc_doc($id); $tp = [];
        foreach (RM_PARTS as $k_ => $l_) { $v_ = trim((string)($_POST['taxp'][$k_] ?? '')); if ($v_ === '') continue; $n_ = doc_num($v_);
            $sh_ = $D['parts'][$k_] ?? ['tax' => null, 'own' => false];   // as shown on the page before this save
            if ($sh_['tax'] !== null && abs($n_ - $sh_['tax']) < 0.5) { if ($sh_['own']) $tp[$k_] = $sh_['tax']; }
            elseif (abs($n_ - $D2['parts'][$k_]['auto']) >= 0.5) $tp[$k_] = round($n_, 2); }
        $old_ = doc_get('rm_bill', $id)['tax_parts'] ?? null;
        doc_set('rm_bill', $id, ['tax_parts' => $tp ?: null]);
        if (json_encode($old_) !== json_encode($tp ?: null)) audit('maint_bill', $id, 'update', 'ipc_tax_parts', mb_substr((string)json_encode($old_), 0, 250), mb_substr((string)json_encode($tp ?: null), 0, 250));
        $D2 = rm_ipc_doc($id); $own_ = $tp || $D2['method'] === 'incl';
        if ($own_) { if (abs((float)$D2['B']['tax_amount'] - $D2['this_tax']) >= 0.005) { q('UPDATE maint_bills SET tax_amount = ?, updated_by = ? WHERE id = ?', [$D2['this_tax'], uid(), $id]); audit('maint_bill', $id, 'update', 'tax_amount', $D2['B']['tax_amount'], $D2['this_tax']); $note .= ' Tax amount of the bill is now ' . rs($D2['this_tax']) . ' (as the IPC).'; }
            doc_set('rm_bill', $id, ['tax_own' => 1]); }
        elseif (!empty(doc_get('rm_bill', $id)['tax_own'])) { doc_set('rm_bill', $id, ['tax_own' => null]); if (!tax_locked($D2['B'])) q('UPDATE maint_bills SET tax_amount = ROUND(IFNULL(workdone_amount,0) * IFNULL(tax_pct,0), 2) WHERE id = ?', [$id]); }
        maint_fund_sync($pid);
    }
    if ($kind === 'rm' && rm_can_status($D['B']) && ($ns = (string)post('rm_status', '')) !== '') {   // bill status set from the sheet page (Section E: after the bill is received at HO)
        $dt = (string)post('rm_status_date', ''); $ts = strtotime($dt); $dt = $ts ? date('Y-m-d', $ts) : date('Y-m-d'); $B_ = $D['B']; $set = [];
        if ($ns === 'back') $set = ['submission_date' => null, 'payment_date' => null];
        elseif ($ns === 'finance') $set = ['submission_date' => $dt, 'payment_date' => null];
        elseif ($ns === 'paid') { $set = ['payment_date' => $dt]; if (empty($B_['submission_date'])) $set['submission_date'] = $dt;
            $ap = trim((string)post('rm_amount_paid', '')); if ($ap !== '') $set['amount_paid'] = doc_num($ap); }
        $nch = 0; foreach ($set as $f_ => $v_) { $o_ = $B_[$f_] ?? null; if ((string)$o_ === (string)$v_ || ($o_ !== null && $v_ !== null && is_numeric($o_) && abs((float)$o_ - (float)$v_) < 0.005)) continue;
            q("UPDATE maint_bills SET $f_ = ?, updated_by = ? WHERE id = ?", [$v_, uid(), $id]); audit('maint_bill', $id, 'update', $f_, $o_, $v_); $nch++; }
        if ($nch) { maint_fund_sync($pid); $note .= ' Bill status: ' . (string)val('SELECT stage FROM maint_bills WHERE id = ?', [$id]) . '.';
            if ($ns === 'paid' && ($m = payment_notify('maint_bill', $id))) $note .= ' ' . $m; }
    }
    if ($CAP && np_b() && !$locked && post('ca_shown') === '1') {   // contract additions (Additional Work / Escalation / CRF) -> revised contract (v2.64.0)
        $in_ = (array)($_POST['ca'] ?? []);
        if (!empty($_POST['ca_esc']) && !empty($D['is_esc'])) $in_[] = ['type' => 'Escalation', 'ref' => (string)$D['B']['bill_ref'], 'date' => (string)($D['B']['invoice_date'] ?? ''), 'desc' => 'Escalation bill ' . $D['B']['bill_ref'], 'amount' => (string)(float)$D['B']['workdone_amount']];
        $nc_ = np_adds_save($pid, $CAP, $id, $in_); if ($nc_) $note .= ' ' . $nc_ . ' contract addition line(s) saved — the revised contract amount is on the IPC and the Statement.';
    }
    flash('Sheet saved.' . $note); redirect('bill_doc', $self);
}
$S = $specs($D); $pd = doc_get($pEnt, $pid); $bd = doc_get($bEnt, $id);
foreach (['wht_pct', 'stw_pct'] as $f) if (isset($bd[$f])) $bd['b_' . $f] = $bd[$f];
if ($k !== 'rm') $pd += ['st_name' => 'PRA', 'subject' => 'Civil, Plumbing, Electric Works', 'project_title' => 'TCF School', 'wht_pct' => 8, 'stw_pct' => 20]; else $pd += ['st_name' => 'SRB', 'subject' => 'Repair & Maintenance Work'];
$inp = function (string $f, array $def, array $vals, bool $ro = false) { [$lab, $t] = $def; $v = $vals[$f] ?? '';
    if ($t === 'sel') { $o_ = ''; foreach ($def[2] as $ok => $ol) $o_ .= '<option value="' . h($ok) . '"' . ((string)$v === (string)$ok ? ' selected' : '') . '>' . h($ol) . '</option>'; return '<div class="fld"><label>' . h($lab) . '</label><select name="' . h($f) . '">' . $o_ . '</select></div>'; }
    return '<div class="fld"><label>' . h($lab) . '</label><input type="' . ($t === 'date' ? 'date' : 'text') . '" name="' . h($f) . '" value="' . h($v) . '"' . ($ro ? ' readonly' : '') . ($t === 'num' ? ' inputmode="decimal" class="mono"' : '') . '></div>'; };
$back = $k === 'rm' ? url('maint_bill', ['id' => $id]) : ($k === 'adv' ? url('project', ['id' => $pid, 'tab' => 'advances']) : url('bill', ['id' => $id]));
$title = $k === 'adv' ? 'Mobilization Advance' : $D['B']['bill_ref'];
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h($back) ?>">← Back to <?= $k === 'adv' ? 'advances' : 'the bill' ?></a>
<?php if (isset($S['statement'])): ?><a class="btn sm" href="<?= h(url('bill_doc', $self + ['pdf' => 'statement'])) ?>">Download Statement of Account (PDF)</a><?php endif; ?>
<a class="btn sm" href="<?= h(url('bill_doc', $self + ['pdf' => 'ipc'])) ?>">Download IPC (PDF)</a>
<?php if (st_on($STB)): ?><a class="btn sm" href="<?= h(url('bill_doc', $self + ['pdf' => 'tax'])) ?>">Download Sales Tax Sheet (PDF)</a><?php endif; ?>
<?php if ($kind === 'mat'): ?><a class="btn sm ghost" href="<?= h(url('project', ['id' => $pid, 'tab' => 'bills'])) ?>">Material statement of account (on the project page)</a><?php endif; ?></div>
<?php $S0_ = $specs($D);   // v2.65.1: the IPC and the Statement must pay the same amount
if (isset($S0_['statement']) && in_array($kind, ['rb', 'mat'], true)) { $stPay_ = null; foreach ($S0_['statement']['summary'] as $l_) if ($l_[0] === 'E') { $stPay_ = (float)$l_[2]; break; }
    if ($stPay_ !== null && abs((float)$S0_['ipc']['payable'] - $stPay_) >= 1): ?><div class="flash err" style="margin-bottom:10px"><b>The IPC and the Statement of Account do not agree.</b> IPC Amount Payable <b><?= rs($S0_['ipc']['payable']) ?></b> · Statement Amount Payable (E) <b><?= rs($stPay_) ?></b> · difference <b><?= rs((float)$S0_['ipc']['payable'] - $stPay_) ?></b>.
 A figure typed on the IPC changes only the IPC. Look for an orange box in "Change the wording or the figure of a line" below and empty it, or make the same change on the Statement / the bill. <?= $kind === 'mat' ? 'Escalation / de-escalation lines are for information; the escalation effect on the payment is "Adj. of Escalation / Savings" on the bill.' : '' ?></div><?php endif; } ?>
<?php if (st_on($STB)): ?><div class="flash <?= empty($STB['st_ok_at']) ? 'warn' : 'ok' ?>" style="margin-bottom:10px">Sales tax: <b><?= h($STB['st_auth']) ?></b><?= $STB['st_auth'] !== 'NA' ? ' ' . h(st_pct_txt((float)$STB['st_rate'])) . ' · contractor ' . h(strtolower(ST_REG[$STB['st_reg']] ?? '')) . ' · ' . ($STB['st_method'] === 'R' ? 'Reverse (gross ' . rs($STB['st_gross'], 2) . ' includes the tax)' : 'Straight (tax added)') . ' · withheld ' . h(st_pct_txt((float)$STB['st_wh_pct'])) . ' of the tax' : '' ?> — <?= empty($STB['st_ok_at']) ? '<b>waiting for Admin approval</b>' . (is_admin() ? ' (approve it on the <a href="' . h(url($k === 'rm' ? 'maint_bill' : 'bill', ['id' => $id])) . '">bill page</a>)' : '; the PDFs can be downloaded once approved') : 'approved' ?>. Change it on the bill page.<?php if ($kind === 'rm'): ?> The breakup below does not change the bill's Workdone: the basic amount comes from the Sales tax box.<?php endif; ?></div><?php endif; ?>
<?php if ($locked): ?><div class="flash warn" style="margin-bottom:10px">This bill is paid: its figures are locked. You can still change the wording and dates, and download the PDFs.</div><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<?php if ($kind === 'rb' && ($D['B']['bill_type'] ?? '') !== 'escalation'): $ST = rows('SELECT s.*, b.bill_ref FROM project_stages s LEFT JOIN bills b ON b.id = s.bill_id WHERE s.project_id = ? ORDER BY s.sort_no, s.id', [$pid]); ?>
<fieldset><legend>Stages billed with <?= h($D['B']['bill_ref']) ?> <span class="muted" style="font-weight:400">— tick one or more; the Workdone of the bill becomes their total</span></legend>
<?php if (!$ST): ?><p class="muted" style="font-size:12px;margin:0">No stages are entered for this project yet. Add them on the <a href="<?= h(url('project', ['id' => $pid, 'tab' => 'stages'])) ?>">project's Stages tab</a>, or leave this empty and keep the Workdone typed on the bill.</p>
<?php else: ?><div class="panel scrollx"><table class="ledger"><thead><tr><th></th><th>#</th><th>Stage</th><th class="num">Amount</th><th>Billed in</th></tr></thead><tbody>
<?php foreach ($ST as $s): $mine = (int)$s['bill_id'] === $id; $other = $s['bill_id'] && !$mine; ?><tr><td><input type="checkbox" class="stg" data-name="<?= h($s['stage_name']) ?>" name="stages[]" value="<?= (int)$s['id'] ?>"<?= $mine ? ' checked' : '' ?><?= $other || $locked ? ' disabled' : '' ?>><?= $mine && $locked ? '<input type="hidden" name="stages[]" value="' . (int)$s['id'] . '">' : '' ?></td>
<td><?= (int)$s['sort_no'] ?></td><td><?= h($s['stage_name']) ?></td><td class="num"><?= rs($s['amount']) ?></td><td><?= $mine ? '<b>this bill</b>' : h($s['bill_ref'] ?? '—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></fieldset>
<?php endif; ?>
<fieldset><legend>This <?= $k === 'adv' ? 'advance' : 'bill' ?> — <?= h($title) ?></legend><div class="form-grid g4">
<?php foreach ($BF as $f => $def) echo $inp($f, $def, $bd, $locked && in_array($f, ['esc_adj', 'civil', 'external', 'electrical', 'plumbing', 'b_wht_pct', 'b_stw_pct'], true)); ?></div>
<?php if ($kind === 'rm'): ?><p class="muted" style="font-size:11.5px;margin:8px 0 0">Type the Civil, External Development, Electrical and Plumbing work of <b>this bill</b> (without SRB). The IPC shows the totals to date, and the Workdone of the bill becomes their sum. An earlier bill with no split is counted under Civil.</p><?php endif; ?></fieldset>
<?php if ($kind === 'rm'): $RP = $D['parts']; $stn_ = (string)($D['d']['st_name'] ?? 'SRB'); ?>
<fieldset><legend>Breakup on the IPC — <?= h($stn_) ?> of each part <span class="muted" style="font-weight:400">— to date; type a different <?= h($stn_) ?> where needed</span></legend>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Description</th><th class="num">Amount to date</th><th class="num"><?= h($stn_) ?> worked out</th><th class="num" style="width:170px"><?= h($stn_) ?> on the IPC</th><th class="num">With <?= h($stn_) ?></th></tr></thead><tbody>
<?php foreach ($RP as $k_ => $pt): ?><tr><td><?= h($pt['label']) ?></td><td class="num"><?= rs($pt['amount']) ?></td><td class="num muted"><?= rs($pt['auto']) ?></td>
<td class="num"><input type="text" class="mono" name="taxp[<?= $k_ ?>]" value="<?= h(number_format($pt['tax'], 0, '.', ',')) ?>" style="width:150px;text-align:right;<?= $pt['own'] ? 'outline:2px solid #F6921E;' : '' ?>"<?= $locked ? ' readonly' : '' ?><?= $pt['own'] ? ' title="Changed here — worked out: ' . h(rs($pt['auto'])) . '"' : '' ?>></td><td class="num"><?= rs($pt['total']) ?></td></tr><?php endforeach; ?>
<tr class="total"><td>Total</td><td class="num"><?= rs(array_sum(array_column($RP, 'amount'))) ?></td><td class="num"><?= rs(array_sum(array_column($RP, 'auto'))) ?></td><td class="num"><?= rs(array_sum(array_column($RP, 'tax'))) ?></td><td class="num"><?= rs(array_sum(array_column($RP, 'total'))) ?></td></tr></tbody></table></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">Worked out as <b><?= $D['method'] === 'incl' ? 'amount × ' . h($stn_) . '/(100+' . h($stn_) . ')' : 'amount × ' . h($stn_) . ' %' ?></b> (change it in "SRB working on the IPC" below). An orange box is typed here; empty it to go back. The IPC prints this table in the middle and the working at the bottom. The bill's Tax amount in the ERP follows the IPC: this bill's <?= h($stn_) ?> = <?= rs($D['this_tax']) ?>.</p>
</fieldset>
<?php $SBt = $D['B']; $canSt_ = rm_can_status($SBt); ?>
<fieldset><legend>Bill status — <?= stage_stamp($SBt['stage']) ?: '—' ?></legend>
<?php if ($canSt_): ?><div class="form-grid g4">
<div class="fld"><label>Change the status to</label><select name="rm_status"><option value="">— no change —</option><option value="finance">In Process with Finance (bill submitted to Finance)</option><option value="paid">Paid</option><?= (!empty($SBt['submission_date']) || !empty($SBt['payment_date'])) ? '<option value="back">Not yet submitted (back to With Accounts)</option>' : '' ?></select></div>
<div class="fld"><label>Date (submitted / paid)</label><input type="date" name="rm_status_date" value="<?= h(date('Y-m-d')) ?>"></div>
<div class="fld"><label>Amount paid (for Paid; blank = keep)</label><input type="text" class="mono" name="rm_amount_paid" value="<?= $SBt['amount_paid'] !== null ? h(number_format((float)$SBt['amount_paid'], 2)) : '' ?>"></div>
<div class="fld"><label>Dates now</label><div class="muted" style="font-size:12px;padding-top:6px">Received at HO <?= dmy($SBt['ho_receiving_date']) ?> · With Accounts <?= dmy($SBt['handover_date']) ?> · To Finance <?= dmy($SBt['submission_date']) ?> · Paid <?= dmy($SBt['payment_date']) ?></div></div></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">Receiving at Head Office and handing over to Accounts are done by Section C. From here: submitted to Finance, and Paid.</p>
<?php else: ?><p class="muted" style="font-size:12px;margin:0"><?= in_array(role(), ['section_e'], true) ? 'The status can be changed here once Section C has received the bill at Head Office.' : 'Bill status is set by Section E (Ammad) and Admin.' ?></p><?php endif; ?>
</fieldset>
<?php endif; ?>
<?php if ($k === 'np'): $PO = bill_pos($id); $canPo = np_b() && !$locked; $poRows = $PO; if ($canPo) for ($i_ = 0; $i_ < 3; $i_++) $poRows[] = ['id' => 0, 'po_no' => '', 'wh_no' => '', 'po_date' => null, 'amount' => null]; ?>
<fieldset><legend>P.O's of this bill <span class="muted" style="font-weight:400">— as many as needed; the same list as on the bill page. They print on the IPC and the Statement of Account.</span></legend>
<?php if ($canPo): ?><input type="hidden" name="po_shown" value="1"><?php endif; ?>
<div class="panel scrollx" style="max-width:900px"><table class="ledger"><thead><tr><th style="width:34px">#</th><th>P.O #</th><th style="width:150px">W.H # (warehouse)</th><th style="width:160px">P.O Date</th><th class="num" style="width:170px">P.O Amount (Rs)</th><th style="width:64px">Remove</th></tr></thead><tbody>
<?php foreach ($poRows as $i_ => $r_): $new_ = !(int)$r_['id']; $ro_ = $canPo ? '' : ' readonly'; ?><tr><td><?= $i_ + 1 ?><input type="hidden" name="po[<?= $i_ ?>][id]" value="<?= (int)$r_['id'] ?>"></td>
<td><input type="text" maxlength="60" style="width:100%" class="mono" name="po[<?= $i_ ?>][no]" value="<?= h($r_['po_no']) ?>"<?= $ro_ ?> placeholder="<?= $new_ ? 'P.O number' : '' ?>"></td>
<td><input type="text" maxlength="40" style="width:140px" class="mono" name="po[<?= $i_ ?>][wh]" value="<?= h((string)($r_['wh_no'] ?? '')) ?>"<?= $ro_ ?> placeholder="<?= $new_ ? 'W.H number' : '' ?>"></td>
<td><input type="date" name="po[<?= $i_ ?>][date]" value="<?= h((string)$r_['po_date']) ?>"<?= $ro_ ?>></td>
<td class="num"><input type="text" class="mono" inputmode="decimal" style="width:150px;text-align:right" name="po[<?= $i_ ?>][amount]" value="<?= $r_['amount'] !== null ? h(number_format((float)$r_['amount'], 2)) : '' ?>"<?= $ro_ ?>></td>
<td><?= $new_ || !$canPo ? '' : '<input type="checkbox" name="po[' . $i_ . '][del]" value="1">' ?></td></tr><?php endforeach; ?>
<?php if ($PO): ?><tr class="total"><td colspan="4"><?= count($PO) ?> P.O(s)</td><td class="num"><?= rs(array_sum(array_map(fn($r) => (float)$r['amount'], $PO))) ?></td><td></td></tr><?php endif; ?></tbody></table></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 0"><?= $PO ? 'These P.O\'s are printed. The project P.O # / W.H # boxes below are not used for this bill.' : 'No P.O lines yet: the sheets print the project P.O # / W.H # typed below (if any).' ?></p></fieldset>
<?php endif; ?>
<fieldset><legend>The project — same on every sheet of this project</legend><div class="form-grid g4">
<?php foreach ($PF as $f => $def) echo $inp($f, $def, $pd); ?></div></fieldset>
<?php if ($k !== 'rm'): $lk = $kind === 'mat' ? ['loa_no_material', 'award_date', 'Material Supply'] : ['loa_no_services', 'award_date', 'Services']; $PP = $D['pj']['P']; ?><p class="muted" style="font-size:11.5px">LOA on the project award (<?= $lk[2] ?>): <b><?= h($PP[$lk[0]] ?? '') ?: '— not typed yet' ?></b><?= !empty($PP[$lk[1]]) ? ' · Award Date ' . dmy($PP[$lk[1]]) : '' ?>. It is typed by Section A in the project's Award section and prints on the sheet unless you type a different one above.</p><?php endif; ?>
<?php if ($CAP): $CA = np_adds_all($pid, $CAP); $canCA = np_b() && !$locked; $caRows = $CA; if ($canCA) for ($i_ = 0; $i_ < 3; $i_++) $caRows[] = ['id' => 0, 'add_type' => 'CRF', 'ref_no' => '', 'add_date' => null, 'description' => '', 'amount' => null, 'from_ref' => null];
    $RV = $D['rev']; $stn_ = (string)($D['pj']['d']['st_name'] ?? 'PRA'); $svc_ = $CAP === 'services';
    $escDone = !empty($D['is_esc']) && (bool)array_filter($CA, fn($a) => (string)$a['ref_no'] === (string)$D['B']['bill_ref'] && $a['add_type'] === 'Escalation'); ?>
<fieldset><legend>Contract additions — Additional Work / Escalation / CRF (<?= $svc_ ? 'Services contract' : 'Material Supply contract' ?>) <span class="muted" style="font-weight:400">— revised contract = original + additions</span></legend>
<?php if ($canCA): ?><input type="hidden" name="ca_shown" value="1"><?php endif; ?>
<div class="panel scrollx"><table class="ledger"><thead><tr><th style="width:150px">Type</th><th style="width:120px">Ref # (CRF / approval)</th><th style="width:150px">Date</th><th>Description</th><th class="num" style="width:160px">Amount (Rs)<?= $svc_ ? '<div class="muted" style="font-weight:400;font-size:10.5px">CRF: with ' . h($stn_) . ' · others: without</div>' : '' ?></th><th style="width:90px">Added on</th><th style="width:64px">Remove</th></tr></thead><tbody>
<?php foreach ($caRows as $i_ => $a_): $new_ = !(int)$a_['id']; $ed_ = $canCA && ($new_ || np_add_can_change($a_)); $ro_ = $ed_ ? '' : ' readonly'; ?><tr>
<td><input type="hidden" name="ca[<?= $i_ ?>][id]" value="<?= (int)$a_['id'] ?>"><select name="ca[<?= $i_ ?>][type]"<?= $ed_ ? '' : ' disabled' ?>><?php foreach (NP_ADD_TYPES as $t_) echo '<option' . ($a_['add_type'] === $t_ ? ' selected' : '') . '>' . h($t_) . '</option>'; ?></select></td>
<td><input type="text" maxlength="60" style="width:110px" name="ca[<?= $i_ ?>][ref]" value="<?= h((string)$a_['ref_no']) ?>"<?= $ro_ ?>></td>
<td><input type="date" name="ca[<?= $i_ ?>][date]" value="<?= h((string)$a_['add_date']) ?>"<?= $ro_ ?>></td>
<td><input type="text" maxlength="250" style="width:100%" name="ca[<?= $i_ ?>][desc]" value="<?= h((string)$a_['description']) ?>"<?= $ro_ ?> placeholder="<?= $new_ ? 'e.g. Boundary wall extension' : '' ?>"></td>
<td class="num"><input type="text" class="mono" inputmode="decimal" style="width:145px;text-align:right" name="ca[<?= $i_ ?>][amount]" value="<?= $a_['amount'] !== null ? h(number_format((float)$a_['amount'], 2)) : '' ?>"<?= $ro_ ?>></td>
<td class="mono" style="font-size:11.5px"><?= $new_ ? '<span class="muted">this bill</span>' : h((string)($a_['from_ref'] ?? '—')) ?></td>
<td><?= $new_ || !$ed_ ? '' : '<input type="checkbox" name="ca[' . $i_ . '][del]" value="1">' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if (!empty($D['is_esc']) && $canCA && !$escDone): ?><label style="font-size:12.5px;display:block;margin-top:8px"><input type="checkbox" name="ca_esc" value="1"> Add this escalation bill to the contract as an <b>Escalation</b> line (<?= h($D['B']['bill_ref']) ?>, Rs <?= rs($D['B']['workdone_amount']) ?> without <?= h($stn_) ?>)</label><?php endif; ?>
<div class="panel pad" style="margin-top:8px;max-width:620px;font-size:12.5px"><table style="width:100%">
<tr><td>Original contract<?= $svc_ ? ' (with ' . h($stn_) . ')' : '' ?></td><td class="num mono"><?= rs($svc_ ? $RV['orig_total'] : $RV['orig']) ?></td></tr>
<tr><td>Additions shown on this bill<?= $svc_ ? ' (with ' . h($stn_) . ' — no tax added on CRF)' : '' ?></td><td class="num mono"><?= rs($RV['add_total']) ?></td></tr>
<tr><td><b>Revised contract amount</b></td><td class="num mono"><b><?= rs($RV['rev_total']) ?></b></td></tr></table></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">An addition prints on the IPC (section A: original, each addition, revised total) and on the Statement of Account (box on the right and a table), for this bill, every later bill and every bill not yet paid. <?= $svc_ ? 'Type a CRF amount with ' . h($stn_) . ' (tax inclusive): no ' . h($stn_) . ' is added on it, it is added after the contract with ' . h($stn_) . '. Type Additional Work / Escalation without ' . h($stn_) . ': the ' . h($stn_) . ' is added at the project rate. ' : '' ?>Amount 0 or Remove deletes a line. A line already shown on a paid bill can only be changed by Admin. The bills' own amounts do not change.<?= $locked ? ' This bill is paid, so this list is read-only here.' : '' ?></p>
</fieldset>
<?php endif; ?>
<?php if ($SC): $SR = $SC['rows']($D, true, true); $SA = []; foreach ($SC['rows']($D, false) as $r_) $SA[$r_['key']] = $r_; $NEGF = $SC['neg']; $SFD = $SC['fields'];
    $D0 = $D; $D0['st_lbl'] = []; $D0['extras'] = []; $SL0 = $SC['spec']($D0)['summary']; $SLown = (array)($bd['st_lbl'] ?? []); $SEown = (array)($bd['st_edit'] ?? []); ?>
<fieldset><legend>Statement of Account — change any figure or wording, add or delete rows <span class="muted" style="font-weight:400">— the totals, A–H, the IPC and the PDFs follow what you save</span></legend>
<style>.strows td.ra{white-space:nowrap;width:62px}.strows .rabtn{visibility:hidden;width:24px;height:24px;padding:0;border:1px solid #c9d6cf;border-radius:5px;background:#fff;cursor:pointer;font-weight:700;line-height:1}
.strows tr:hover .rabtn,.strows tr.new .rabtn{visibility:visible}.strows .rabtn.add{color:#1C7C54}.strows .rabtn.del{color:#B3261E}.strows tr.gone td:not(.ra){opacity:.45;text-decoration:line-through}.strows tr.manual td:not(.ra){background:#FFF8EC}.strows tr.new td:not(.ra){background:#EEF8F2}</style>
<div class="scrollx"><table class="ledger strows" style="font-size:12px"><thead><tr><th title="Point at a row: + adds a row below it, − deletes the row">Row</th><?php foreach ($SFD as $f => $lab_) echo '<th' . (in_array($f, ['date', 'ref', 'inv'], true) ? '' : ' class="num"') . '>' . h($lab_) . '</th>'; ?><th class="num">Amount Payable</th><th class="num">Net</th></tr></thead><tbody id="stBody">
<?php foreach ($SR as $r_): $own_ = (array)($SEown[$r_['key']] ?? []); $isCur = $r_['key'] === (string)$id; $isMan = !empty($r_['manual']);
    $anch = $isMan ? '' : $r_['key']; if ($isMan) foreach ((array)($D['pj']['d'][$SC['add']] ?? []) as $m_) if ('m' . preg_replace('/[^a-z0-9]/', '', (string)($m_['id'] ?? '')) === $r_['key']) $anch = (string)($m_['after'] ?? ''); ?>
<tr data-key="<?= h($r_['key']) ?>" data-anchor="<?= h($anch) ?>"<?= $isCur ? ' data-cur="1"' : '' ?> class="<?= $r_['del'] ? 'gone' : '' ?><?= $isMan ? ' manual' : '' ?>">
<td class="ra"><?php if (!$locked): ?><button type="button" class="rabtn add" title="Add a row <?= $isCur ? 'above this bill' : 'below' ?>">+</button><?php if (!$isCur): ?> <button type="button" class="rabtn del" title="<?= $r_['del'] ? 'Bring this row back' : 'Delete this row' ?>"><?= $r_['del'] ? '↺' : '−' ?></button><input type="hidden" name="st[<?= h($r_['key']) ?>][del]" value="<?= $r_['del'] ? '1' : '0' ?>"><?php endif; ?><?php endif; ?></td>
<?php foreach ($SFD as $f => $lab_): $val_ = in_array($f, ['date', 'ref', 'inv'], true) ? (string)$r_[$f] : number_format(isset($NEGF[$f]) ? -(float)$r_[$f] : (float)$r_[$f], 0, '.', ','); $ch_ = !$isMan && array_key_exists($f, $own_); ?>
<td><input type="<?= $f === 'date' ? 'date' : 'text' ?>" name="st[<?= h($r_['key']) ?>][<?= $f ?>]" value="<?= h($val_) ?>" style="width:<?= $f === 'date' ? 130 : (in_array($f, ['ref', 'inv'], true) ? 110 : 105) ?>px;<?= in_array($f, ['date', 'ref', 'inv'], true) ? '' : 'text-align:right;' ?><?= $ch_ ? 'outline:2px solid #F6921E;' : '' ?>" class="<?= in_array($f, ['date', 'ref', 'inv'], true) ? '' : 'mono' ?>"<?= $locked ? ' readonly' : '' ?><?= $ch_ ? ' title="Changed here — the ERP figure is ' . h(in_array($f, ['date', 'ref', 'inv'], true) ? (string)($SA[$r_['key']][$f] ?? '') : number_format(isset($NEGF[$f]) ? -(float)($SA[$r_['key']][$f] ?? 0) : (float)($SA[$r_['key']][$f] ?? 0))) . '"' : '' ?>></td>
<?php endforeach; ?><td class="num mono"><?= rs($r_['pay']) ?></td><td class="num mono"><?= rs($r_['net']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<template id="stNew"><tr class="new" data-anchor="__A__"><td class="ra"><button type="button" class="rabtn add" title="Add a row below">+</button> <button type="button" class="rabtn del" title="Delete this row">−</button><input type="hidden" name="stn[__N__][after]" value="__A__"></td>
<?php foreach ($SFD as $f => $lab_): ?><td><input type="<?= $f === 'date' ? 'date' : 'text' ?>" name="stn[__N__][<?= $f ?>]" value="" placeholder="<?= in_array($f, ['date', 'ref', 'inv'], true) ? '' : '0' ?>" style="width:<?= $f === 'date' ? 130 : (in_array($f, ['ref', 'inv'], true) ? 110 : 105) ?>px;<?= in_array($f, ['date', 'ref', 'inv'], true) ? '' : 'text-align:right;' ?>" class="<?= in_array($f, ['date', 'ref', 'inv'], true) ? '' : 'mono' ?>"></td><?php endforeach; ?><td class="num muted" colspan="2" style="font-size:11px">new — Save sheet</td></tr></template>
<script>(function () {   // [+] adds a row, [−] deletes a row (saved at once, so the Statement, A–H and the IPC update)
  var tb = document.getElementById('stBody'), tpl = document.getElementById('stNew'), n = 0; if (!tb || !tpl) return;
  tb.addEventListener('click', function (e) {
    var b = e.target.closest('.rabtn'); if (!b) return; var tr = b.closest('tr');
    if (b.classList.contains('add')) {
      var cur = tr.hasAttribute('data-cur'), prev = tr.previousElementSibling, a = cur ? (prev ? (prev.getAttribute('data-anchor') || prev.getAttribute('data-key')) : tr.getAttribute('data-key')) : (tr.getAttribute('data-anchor') || tr.getAttribute('data-key'));
      var t = document.createElement('tbody'); t.innerHTML = tpl.innerHTML.replace(/__N__/g, 'r' + (n++)).replace(/__A__/g, a); var r = t.firstElementChild;
      tr.parentNode.insertBefore(r, cur ? tr : tr.nextSibling); r.querySelector('input[type=date]').focus(); return;
    }
    if (tr.classList.contains('new')) { tr.remove(); return; }
    var h = tr.querySelector('input[type=hidden][name$="[del]"]'); if (!h) return;
    if (h.value === '1') { h.value = '0'; } else { if (!confirm('Delete this row from the Statement of Account and the IPC (this bill and the later bills)?')) return; h.value = '1'; }
    var f = tr.closest('form'); if (f.requestSubmit) f.requestSubmit(); else f.submit();
  });
})();</script>
<p class="muted" style="font-size:11.5px;margin:6px 0 10px"><b>Point at a row:</b> <b>+</b> adds a new row below it (type it, then Save sheet), <b>−</b> deletes the row at once (↺ brings an ERP row back). Added and deleted rows carry to the later bills of this project. <b>The IPC follows this table:</b> its work done, tax, retention, advance, amount paid up to last requisition and Amount Payable are the same as here. Type the figures as the statement prints them: deductions in minus (e.g. -750,000). Amount Payable and Net work out from the line. An orange box is changed here; hover it to see the ERP figure. <?= $locked ? 'This bill is paid, so its figures stay as they are; the wording can still be changed.' : '' ?></p>
<div class="section-title" style="margin-top:0">Wording of A–H</div>
<div class="form-grid g2"><?php foreach ($SL0 as $i_ => $l_): if ($l_[1] === null || $l_[1] === '') continue; ?><div class="fld"><label><?= h(($l_[0] !== '' ? $l_[0] . ' · ' : '') . 'standard: ' . $l_[1]) ?></label><input type="text" maxlength="250" name="stl[<?= $i_ ?>]" value="<?= h($SLown[$i_] ?? $l_[1]) ?>"></div><?php endforeach; ?></div>
<label style="font-size:12px;display:block;margin-top:8px"><input type="checkbox" name="st_reset" value="1"> Remove all changes on this Statement of Account (back to the ERP figures)</label>
</fieldset>
<?php endif; ?>
<?php $base = $S['ipc']['base']; $own = (array)($bd['ipc_lbl'] ?? []); $XL = (array)($bd['ipc_extra'] ?? []); $effs = ['info' => 'Information only (no effect)', 'add' => 'Add to the amount payable', 'deduct' => 'Deduct from the amount payable']; ?>
<fieldset><legend>IPC (Certificate of Payment) — change anything <span class="muted" style="font-weight:400">— what you save here is exactly what the PDF prints</span></legend>
<?php $IC = $S['ipc']; $OR = $IC['orig']; $chg = fn($a, $b): string => trim((string)$a) !== trim((string)$b) ? 'outline:2px solid #F6921E;' : '';
$tip = fn($a, $b): string => trim((string)$a) !== trim((string)$b) ? ' title="Changed here — the ERP has: ' . h((string)$b) . '"' : '';
$nf = fn($v): string => $v === null || $v === '' ? '' : number_format((float)$v, 0, '.', ','); $cur_ = ['project0' => $IC['project'][0], 'project1' => $IC['project'][1], 'subject' => $IC['subject'], 'bill' => $IC['bill'], 'contractor' => $IC['contractor']]; ?>
<div class="section-title" style="margin-top:0">Top of the certificate</div>
<div class="form-grid g4"><?php foreach ($OR['head'] as $i => [$l, $v]): $cv = $IC['head'][$i][1] ?? $v; ?><div class="fld"><label><?= h(rtrim($l, ':')) ?></label><input type="text" maxlength="250" name="ih[<?= $i ?>]" value="<?= h($cv) ?>" style="<?= $chg($cv, $v) ?>"<?= $tip($cv, $v) ?>></div><?php endforeach; ?></div>
<div class="form-grid g4" style="margin-top:6px"><?php foreach (['project0', 'project1', 'subject', 'contractor'] as $f): ?><div class="fld"><label><?= h(IPC_TXT[$f]) ?></label><input type="text" maxlength="250" name="it[<?= $f ?>]" value="<?= h($cur_[$f]) ?>" style="<?= $chg($cur_[$f], $OR['txt'][$f]) ?>"<?= $tip($cur_[$f], $OR['txt'][$f]) ?>></div><?php endforeach; ?></div>
<div class="fld" style="margin-top:6px"><label>Bill — bill no. / stages (prints across the full page)</label><textarea id="ipcBill" data-ref="<?= h($D['B']['bill_ref'] ?? '') ?>" name="it[bill]" rows="4" maxlength="2000" style="width:100%;<?= $chg($cur_['bill'], $OR['txt']['bill']) ?>"<?= $tip($cur_['bill'], $OR['txt']['bill']) ?>><?= h($cur_['bill']) ?></textarea></div>
<div class="form-grid g4" style="margin-top:6px"><?php foreach ($OR['side'] as $j => [$l, $v]): if (!is_numeric($v)) continue; $cv = $IC['side'][$j][1]; ?><div class="fld"><label><?= h(rtrim($l, ':')) ?> (box on the right)</label><input type="text" class="mono" style="text-align:right;<?= abs((float)$cv - (float)$v) >= 0.5 ? 'outline:2px solid #F6921E;' : '' ?>" name="isd[<?= $j ?>]" value="<?= h($nf($cv)) ?>"<?= $locked ? ' readonly' : '' ?>></div><?php endforeach; ?></div>
<div class="section-title">Signatures</div>
<div class="form-grid" style="grid-template-columns:repeat(3,1fr)"><?php foreach ($OR['signs'] as $j => $l): ?><div class="fld"><label>Signature <?= $j + 1 ?></label><input type="text" maxlength="80" name="isg[<?= $j ?>]" value="<?= h($IC['signs'][$j]) ?>" style="<?= $chg($IC['signs'][$j], $l) ?>"></div><?php endforeach; ?></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 12px">A changed box turns orange (point at it to see what the ERP has). Leave a box empty to go back to the ERP wording.</p>
<div class="section-title" style="margin-top:0">Add a line</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Wording of the line</th><th class="num" style="width:150px">Amount (Rs)</th><th style="width:230px">Effect</th><th style="width:250px">Place it after</th><th style="width:70px">Remove</th></tr></thead><tbody>
<?php $rowsX = $XL; if (!$locked) for ($i = 0; $i < 3; $i++) $rowsX[] = ['label' => '', 'amount' => '', 'effect' => 'info', 'after' => ''];
foreach (array_values($rowsX) as $i => $x): $isNew = $i >= count($XL); ?><tr>
<td><input type="text" style="width:100%" maxlength="250" name="xl[<?= $i ?>][label]" value="<?= h($x['label'] ?? '') ?>"<?= $locked ? ' readonly' : '' ?> placeholder="<?= $isNew ? 'New line — type its wording' : '' ?>"></td>
<td class="num"><input type="text" class="mono" style="width:130px;text-align:right" name="xl[<?= $i ?>][amount]" value="<?= ($x['amount'] ?? '') !== '' && (float)$x['amount'] != 0 ? h(number_format((float)$x['amount'], 2)) : '' ?>"<?= $locked ? ' readonly' : '' ?>></td>
<td><select name="xl[<?= $i ?>][effect]"<?= $locked ? ' disabled' : '' ?>><?php foreach ($effs as $ek => $el) echo '<option value="' . $ek . '"' . (($x['effect'] ?? 'info') === $ek ? ' selected' : '') . '>' . h($el) . '</option>'; ?></select></td>
<td><select name="xl[<?= $i ?>][after]" style="max-width:240px"<?= $locked ? ' disabled' : '' ?>><option value="">(usual place)</option><?php foreach ($base as $bl) echo '<option value="' . h($bl['key']) . '"' . (($x['after'] ?? '') === $bl['key'] ? ' selected' : '') . '>' . h(trim($bl['a'] . ' ' . mb_strimwidth($bl['label'], 0, 46, '…'))) . '</option>'; ?></select></td>
<td><?= $isNew || $locked ? '' : '<input type="checkbox" name="xl[' . $i . '][del]" value="1">' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 12px">Any number of lines can be added: three more blank rows appear after each save. "Add" and "Deduct" change the Amount Payable on the IPC<?= isset($S['statement']) ? ' and on the Statement of Account' : '' ?>; "Information only" just prints the line. Usual place: an added amount goes under the work done, a deduction under the deductions, an information line just above the Amount Payable. The bill's own amounts in the ERP stay as entered on the bill.</p>
<div class="section-title">Change the wording or the figure of a line</div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th style="width:40px"></th><th style="width:34%">Standard wording</th><th>Your wording <span class="muted" style="font-weight:400">(blank = standard)</span></th><th class="num" style="width:150px">Amount (Rs)</th></tr></thead><tbody>
<?php foreach ($base as $i => $bl): if ($bl['f'] === 'BRK') continue; $vp_ = $bl['vp'] ?? $bl['v']; $ch_ = $bl['f'] !== 'H' && abs((float)$vp_ - (float)$bl['v']) >= 0.5; ?><tr><td><?= h($bl['a']) ?></td><td><?= h($bl['label']) ?></td>
<td><input type="hidden" name="lblk[<?= $i ?>]" value="<?= h($bl['key']) ?>"><input type="text" style="width:100%" maxlength="250" name="lbl[<?= $i ?>]" value="<?= h($own[$bl['key']] ?? '') ?>"></td>
<td class="num"><?php if ($bl['f'] === 'H'): ?><?php else: ?><input type="text" class="mono" style="width:135px;text-align:right;<?= $ch_ ? 'outline:2px solid #F6921E;' : '' ?>" name="iamt[<?= $i ?>]" value="<?= h($nf($vp_)) ?>"<?= $locked ? ' readonly' : '' ?><?= $ch_ ? ' title="Changed here — the ERP figure is ' . h($nf($bl['v'])) . '"' : '' ?>><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">Type a figure to print a different amount on this IPC (deductions as they print). <?= !empty($IC['recalc']) ? 'The totals, the Amount Payable, the words and the box on the right follow by themselves, unless you type them too.' : 'Type the totals and the Amount Payable too.' ?> The bill's own amounts in the ERP do not change.<?= $locked ? ' This bill is paid, so its figures stay as they are.' : '' ?></p>
<div class="form-grid" style="grid-template-columns:1fr;margin-top:10px">
<div class="fld"><label>Opening sentence (blank = standard)</label><input type="text" maxlength="400" name="ipc_intro" value="<?= h($bd['ipc_intro'] ?? '') ?>" placeholder="<?= h(IPC_INTRO) ?>"></div>
<div class="fld"><label>Payment sentence (blank = standard)</label><input type="text" maxlength="400" name="ipc_pay_note" value="<?= h($bd['ipc_pay_note'] ?? '') ?>" placeholder="Kindly make payment in the name of <?= h($S['ipc']['payee']) ?>; also please deduct govt taxes."></div>
</div>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">A standard wording updates by itself (percentages, tax name). Your own wording is printed exactly as typed, so type the percentage in it if you want one.</p>
<label style="font-size:12px;display:block;margin-top:8px"><input type="checkbox" name="ipc_reset" value="1"> Remove all changes on this IPC (back to the ERP wording and figures; added lines stay)</label>
</fieldset>
<div class="actions" style="margin:12px 0 18px"><button class="btn">Save sheet</button> <span class="muted" style="font-size:12px">Save first, then download: the PDF always shows the saved sheet. Amounts come from the bills; change those on the bill itself.</span></div>
</form>
<?php if (isset($S['statement'])): ?><div class="section-title">Statement of Account — preview</div><?= stmt_html($S['statement']) ?><?php endif; ?>
<script>(function () {   // ticking a stage writes the Bill box (names of the stages ticked); it can still be typed over
  var t = document.getElementById('ipcBill'), bx = document.querySelectorAll('input.stg'); if (!t || !bx.length) return;
  bx.forEach(function (b) { b.addEventListener('change', function () {
    var n = []; bx.forEach(function (c) { if (c.checked) n.push(c.getAttribute('data-name')); });
    t.value = n.length ? n.join(' + ') : t.getAttribute('data-ref'); t.style.outline = '2px solid #2E9E6A'; }); });
})();</script>
<div class="section-title" style="margin-top:18px">IPC (Certificate of Payment) — preview</div><?= ipc_html($S['ipc']) ?>
<?php render_page('Sheets — ' . $title, ob_get_clean(), ($k === 'rm' ? (string)($D['P']['campus'] ?? '') : (string)$D['pj']['P']['name']) . ' · ' . (isset($S['statement']) ? 'Statement of Account and IPC' : 'IPC') . ' · PDF only');
