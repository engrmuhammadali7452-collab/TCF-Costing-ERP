<?php
/**
 * Statement of Account and IPC (Certificate of Payment) sheets.
 *  - New Projects: Running / Final / Retention bills and the Mobilization advance -> Statement of Account + IPC (linked: same figures)
 *  - New Projects Material bills -> Material IPC (the accounting sheet is the material statement already in the ERP)
 *  - School Building R&M bills -> IPC only
 * Everything is calculated from the bills in the ERP; the few extra items typed on a sheet are kept in bill_docs.
 */
function doc_get(string $entity, int $ref): array
{
    $j = val('SELECT data FROM bill_docs WHERE entity = ? AND ref_id = ?', [$entity, $ref]);
    $a = $j ? json_decode((string)$j, true) : [];
    return is_array($a) ? $a : [];
}
function doc_set(string $entity, int $ref, array $data): void
{
    $cur = doc_get($entity, $ref);
    foreach ($data as $k => $v) { if ($v === null || $v === '') unset($cur[$k]); else $cur[$k] = $v; }
    $j = json_encode($cur, JSON_UNESCAPED_UNICODE);
    if (val('SELECT id FROM bill_docs WHERE entity = ? AND ref_id = ?', [$entity, $ref])) q('UPDATE bill_docs SET data = ?, updated_by = ?, updated_at = NOW() WHERE entity = ? AND ref_id = ?', [$j, uid(), $entity, $ref]);
    else q('INSERT INTO bill_docs (entity, ref_id, data, updated_by, updated_at) VALUES (?,?,?,?,NOW())', [$entity, $ref, $j, uid()]);
}
/** The 13 standard payment stages. Every New Project gets them; Section B can reword them, type the amounts and add more. */
const STD_STAGES = ['On completion of Foundation', 'On completion of Plinth', 'For Bitumen & Dewatering if required', 'On completion of GF Masonary & Slab', 'On completion of FF Masonary & Slab',
    'On completion of staircase slab & parapet & Boundary wall', 'On completion of Structure work of UGWT, Canteen & Guard Room',
    'On completion of internal plaster, door & windows frame fixing, internal electrical wiring works, internal piping works of floor and wall tile fixing including class rooms, corridor, toilet on Ground floor',
    'On completion of internal plaster, door & windows frame fixing, internal electrical wiring works, internal piping works of floor and wall tile fixing including class rooms, corridor, toilet on First floor',
    'On completion of UGWT, Canteen & Guard Room', 'On completion of roof screeding, external pigment plaster including projections plaster, plinth protection plaster etc',
    'On completion of paint works (02 Coats), grinding & polishing works, skirting fixing, door fixing, construction of Soakage Pit, main holes, Sump Pit, if required', 'On completion of works in all respects and handing over'];
/** Makes sure a (budgeted) New Project has its stages: adds the 13 standard ones when it has none. */
function stages_ensure(int $pid): void
{
    if ($pid <= 0) return;
    // a stage whose bill was deleted is free again (it must not count as billed)
    q('UPDATE project_stages s LEFT JOIN bills b ON b.id = s.bill_id SET s.bill_id = NULL WHERE s.project_id = ? AND s.bill_id IS NOT NULL AND b.id IS NULL', [$pid]);
    if (val('SELECT 1 FROM project_stages WHERE project_id = ? LIMIT 1', [$pid])) return;
    if ((int)val('SELECT non_budgeted FROM projects WHERE id = ?', [$pid]) === 1) return;   // Pitchlist projects: consultancy bills only
    foreach (STD_STAGES as $i => $n) q('INSERT INTO project_stages (project_id, sort_no, stage_name, amount) VALUES (?,?,?,0)', [$pid, $i + 1, $n]);
}
/** After a stage amount of a billed (not yet paid) stage is changed: the Workdone of that bill follows its stages again. */
function stages_resync_bill(int $billId): void
{
    $b = row('SELECT id, project_id, workdone_amount, payment_date FROM bills WHERE id = ?', [$billId]);
    if (!$b || !empty($b['payment_date'])) return;
    $sum = (float)val('SELECT IFNULL(SUM(amount),0) FROM project_stages WHERE bill_id = ?', [$billId]);
    if ($sum > 0 && abs((float)$b['workdone_amount'] - $sum) > 0.004) {
        q('UPDATE bills SET workdone_amount = ?, tax_amount = ROUND(? * IFNULL(tax_pct,0), 2), updated_by = ? WHERE id = ?', [$sum, $sum, uid(), $billId]);
        audit('bill', $billId, 'update', 'workdone_amount', $b['workdone_amount'], $sum);
        recalc_project_advances((int)$b['project_id']);
    }
}
/** Who enters the payment stages and their amounts: Section B (Irfan), and Admin. */
function stages_can_edit(): bool { return np_b(); }
/** Ticks the stages billed with a Running / Final bill. Returns the total of the ticked stages (0 = none ticked); the Workdone of the bill is set to it. */
function stages_apply(int $billId, int $pid, array $pick): float
{
    $pick = array_values(array_filter(array_map('intval', $pick)));
    q('UPDATE project_stages SET bill_id = NULL WHERE bill_id = ?', [$billId]);
    if ($pick) q('UPDATE project_stages SET bill_id = ? WHERE project_id = ? AND (bill_id IS NULL OR bill_id = ?) AND id IN (' . rtrim(str_repeat('?,', count($pick)), ',') . ')', array_merge([$billId, $pid, $billId], $pick));
    $sum = (float)val('SELECT IFNULL(SUM(amount),0) FROM project_stages WHERE bill_id = ?', [$billId]);
    if ($sum > 0) { $old = val('SELECT workdone_amount FROM bills WHERE id = ?', [$billId]);
        if (abs((float)$old - $sum) > 0.004) { q('UPDATE bills SET workdone_amount = ?, tax_amount = ROUND(? * IFNULL(tax_pct,0), 2), updated_by = ? WHERE id = ?', [$sum, $sum, uid(), $billId]); audit('bill', $billId, 'update', 'workdone_amount', $old, $sum); } }
    return $sum;
}
/** Lines added by hand on an IPC: [{label, amount, effect: info | add | deduct, after: key of the line it follows ('' = usual place)}]. */
function doc_extras(array $bd): array
{
    $o = [];
    foreach ((array)($bd['ipc_extra'] ?? []) as $x) {
        if (!is_array($x)) continue;
        $lab = trim((string)($x['label'] ?? '')); if ($lab === '') continue;
        $eff = in_array($x['effect'] ?? '', ['add', 'deduct'], true) ? $x['effect'] : 'info';
        $amt = doc_num($x['amount'] ?? 0);
        $o[] = ['label' => $lab, 'amount' => $eff === 'info' ? $amt : abs($amt), 'effect' => $eff, 'after' => (string)($x['after'] ?? '')];
    }
    return $o;
}
/** Net effect of the added lines on the amount payable (add - deduct; information-only lines count nothing). */
function doc_extras_net(array $bd): float
{
    $n = 0.0;
    foreach (doc_extras($bd) as $x) $n += $x['effect'] === 'add' ? $x['amount'] : ($x['effect'] === 'deduct' ? -$x['amount'] : 0);
    return $n;
}
function doc_can_edit(string $kind): bool { return $kind === 'rm' ? (is_admin() || role() === 'section_e') : np_b(); }
function doc_num($v): float { $n = preg_replace('/[^0-9.\-]/', '', (string)$v); return $n === '' || $n === '-' ? 0.0 : (float)$n; }
function doc_pct_label(float $frac): string { return rtrim(rtrim(number_format($frac * 100, 2, '.', ''), '0'), '.') . '%'; }

/** 2,430,000 -> "Two Million Four Hundred Thirty Thousand Only" */
function amount_words(float $n): string
{
    $n = (int)round($n);
    if ($n === 0) return 'Zero Only';
    $neg = $n < 0; $n = abs($n);
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $h = function (int $x) use ($ones, $tens): string {
        $s = '';
        if ($x >= 100) { $s .= $ones[intdiv($x, 100)] . ' Hundred'; $x %= 100; if ($x) $s .= ' '; }
        if ($x >= 20) { $s .= $tens[intdiv($x, 10)]; if ($x % 10) $s .= ' ' . $ones[$x % 10]; } elseif ($x > 0) $s .= $ones[$x];
        return $s;
    };
    $parts = [];
    foreach ([[1000000000, 'Billion'], [1000000, 'Million'], [1000, 'Thousand'], [1, '']] as [$u, $lab]) {
        $q = intdiv($n, $u); $n %= $u;
        if ($q) $parts[] = trim($h($q) . ' ' . $lab);
    }
    return ($neg ? 'Minus ' : '') . implode(' ', $parts) . ' Only';
}

/* ------------------------------------------------------------------ New Projects: project-level sheet settings */
function np_doc_project(int $pid): array
{
    $P = row('SELECT * FROM projects WHERE id = ?', [$pid]) ?: [];
    $d = doc_get('np_project', $pid);
    $build = (float)($P['award_building'] ?? 0); $tax = (float)($P['award_tax'] ?? 0);
    $adv = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'mobilization'", [$pid]) ?: [];
    $d += ['st_name' => 'PRA', 'subject' => 'Civil, Plumbing, Electric Works', 'project_title' => 'TCF School', 'wht_pct' => 8, 'stw_pct' => 20];
    // LOA of each award comes from the project (Award section); a value typed on the sheet overrides it
    if (empty($d['loa_no']) && !empty($P['loa_no_services'])) $d['loa_no'] = $P['loa_no_services'];
    $awd = ($P['award_date'] ?? null) ?: (($P['loa_date_services'] ?? null) ?: ($P['loa_date_material'] ?? null));   // one Award Date serves both LOAs
    if (empty($d['loa_date']) && $awd) $d['loa_date'] = $awd;
    if (empty($d['loa_no_mat']) && !empty($P['loa_no_material'])) $d['loa_no_mat'] = $P['loa_no_material'];
    if (empty($d['loa_date_mat']) && $awd) $d['loa_date_mat'] = $awd;
    $stPct = isset($d['st_pct']) && $d['st_pct'] !== '' ? doc_num($d['st_pct']) / 100 : ($build > 0 && $tax > 0 ? $tax / $build : 0);
    if (!$stPct) { $t = val("SELECT tax_amount / NULLIF(workdone_amount,0) FROM bills WHERE project_id = ? AND bill_type IN ('running','escalation','final') AND tax_amount IS NOT NULL ORDER BY seq_no LIMIT 1", [$pid]); $stPct = (float)$t; }
    $ctax = $tax > 0 ? $tax : round($build * $stPct, 2);
    return ['P' => $P, 'd' => $d, 'contract' => $build, 'st_pct' => $stPct, 'contract_tax' => $ctax, 'contract_total' => $build + $ctax,
            'adv' => $adv, 'adv_amount' => (float)($adv['amount'] ?? 0)];
}

/** Running / Final bill: rows of every bill up to this one + the figures of the Statement and the IPC. */
function np_rb_doc(int $billId): ?array
{
    $B = row('SELECT * FROM v_bills_enriched WHERE id = ?', [$billId]);
    if (!$B || !in_array($B['bill_type'], ['running', 'final', 'escalation'], true)) return null;
    $pj = np_doc_project((int)$B['project_id']); $d = $pj['d'];
    $isEsc = $B['bill_type'] === 'escalation';
    if ($isEsc) {   // v2.64.0: an escalation bill shows the whole history of the services contract — every running / final bill processed before it, the earlier escalation bills, then this bill
        $prevB = array_values(array_filter(rows("SELECT * FROM v_bills_enriched WHERE project_id = ? AND bill_type IN ('running','final','escalation') AND id <> ?", [$B['project_id'], $billId]),
            fn($b) => ((float)$b['workdone_amount'] != 0.0 || !empty($b['invoice_date']))   // an empty bill (not yet processed) is left out
                && ($b['bill_type'] === 'escalation' ? (int)$b['seq_no'] < (int)$B['seq_no']
                : ((int)$b['id'] < $billId || (!empty($b['invoice_date']) && !empty($B['invoice_date']) && $b['invoice_date'] <= $B['invoice_date'])))));
        $ord = ['running' => 1, 'escalation' => 2, 'final' => 3];
        usort($prevB, fn($a, $b) => [$a['invoice_date'] ?: '9999-12-31', $ord[$a['bill_type']], (int)$a['seq_no']] <=> [$b['invoice_date'] ?: '9999-12-31', $ord[$b['bill_type']], (int)$b['seq_no']]);
        $all = array_merge($prevB, [$B]);
    } else $all = rows("SELECT * FROM v_bills_enriched WHERE project_id = ? AND bill_type IN ('running','final') ORDER BY FIELD(bill_type,'running','final'), seq_no", [$B['project_id']]);
    $rowsX = []; $cur = null;
    $STM = []; foreach (rows('SELECT id, st_auth, st_reg, st_method, st_rate, st_gross, st_wh_pct, st_suggested, st_ok_at, st_ok_by, workdone_amount, bill_ref FROM bills WHERE project_id = ?', [$B['project_id']]) as $s_) $STM[(int)$s_['id']] = $s_;   // v2.65.0 sales tax treatment of each bill
    $stB = $STM[$billId] ?? null;
    if (st_on($stB) && in_array($stB['st_auth'], ['SRB', 'PRA'], true) && !isset(doc_get('np_project', (int)$B['project_id'])['st_name'])) $pj['d']['st_name'] = $stB['st_auth'];   // tax name from the bill when not typed for the project
    $op = (int)($pj['P']['is_closed'] ?? 0) !== 1 ? (float)($pj['P']['paid_aug_services'] ?? 0) : 0.0;   // services workdone before the ERP
    if ($op > 0) { $oTax = round($op * (float)($pj['P']['open_tax_pct'] ?? 0), 2); $oRet = round($op * retention_rate(), 2); $oAdv = (float)($pj['adv']['opening_recovered'] ?? 0); $oPay = $op + $oTax - $oRet - $oAdv;
        $rowsX[] = ['id' => 0, 'date' => np_open_date(), 'ref' => 'Opening', 'inv' => 'Till ' . date('j M', strtotime(np_open_date())), 'wd' => $op, 'tax' => $oTax, 'gross' => $op + $oTax, 'ret' => $oRet, 'adv' => $oAdv, 'ofm' => 0.0, 'esc' => 0.0, 'adj' => 0.0,
        'pay' => $oPay, 'stw_pct' => doc_num($d['stw_pct']) / 100, 'wht_pct' => doc_num($d['wht_pct']) / 100, 'rec_pct' => 0.0, 'doc' => []];
        $k_ = count($rowsX) - 1; $rowsX[$k_]['stw'] = round($oTax * $rowsX[$k_]['stw_pct'], 2); $rowsX[$k_]['wht'] = round($oPay * $rowsX[$k_]['wht_pct'], 2); $rowsX[$k_]['net'] = $oPay - $rowsX[$k_]['stw'] - $rowsX[$k_]['wht']; }   // PRA withheld and withholding tax on the opening too, at the project rates   // the first line: workdone, tax, retention and advance till then; counted in "paid upto last bill"
    foreach ($all as $b) {
        $bd = doc_get('np_bill', (int)$b['id']);
        $wht = (isset($bd['wht_pct']) ? doc_num($bd['wht_pct']) : doc_num($d['wht_pct'])) / 100; $stw = (isset($bd['stw_pct']) ? doc_num($bd['stw_pct']) : doc_num($d['stw_pct'])) / 100;
        if (!isset($bd['stw_pct']) && st_on($STM[(int)$b['id']] ?? null)) $stw = (float)$STM[(int)$b['id']]['st_wh_pct'];   // withheld share saved with the bill's sales tax treatment
        $wd = (float)$b['workdone_amount']; $tax = (float)$b['tax_amount']; $ret = (float)$b['retention_amount']; $adv = (float)$b['adv_deduction']; $adj = doc_extras_net($bd);
        $ofm = (float)($b['ofm_deduct'] ?? 0);   // OFM steel bought by TCF, cut from this bill (after tax, like the advance)
        $esc = doc_num($bd['esc_adj'] ?? 0) - $adj;   // a line added on the IPC (add / deduct) counts like an adjustment, so the statement stays in step
        $pay = $wd + $tax - $ret - $adv - $ofm - $esc;
        $r = ['id' => (int)$b['id'], 'bt' => (string)$b['bill_type'], 'date' => $b['invoice_date'], 'ref' => $b['bill_ref'], 'inv' => $b['invoice_ref'], 'wd' => $wd, 'tax' => $tax, 'gross' => $wd + $tax, 'ret' => $ret, 'adv' => $adv, 'ofm' => $ofm, 'esc' => $esc, 'adj' => $adj, 'pay' => $pay,
              'stw' => round($tax * $stw, 2), 'wht' => round($pay * $wht, 2), 'stw_pct' => $stw, 'wht_pct' => $wht, 'rec_pct' => (float)$b['recovery_pct'], 'doc' => $bd];
        $r['net'] = $r['pay'] - $r['stw'] - $r['wht'];
        $rowsX[] = $r;
        if ((int)$b['id'] === $billId) { $cur = $r; break; }
    }
    $sum = fn(string $k) => array_sum(array_column($rowsX, $k));
    $prev = array_slice($rowsX, 0, -1);
    $stages = array_column(rows('SELECT stage_name FROM project_stages WHERE bill_id = ? ORDER BY sort_no, id', [$billId]), 'stage_name');
    $advIss = (float)($pj['adv']['amount'] ?? 0);   // the mobilization advance paid to the contractor: shown on the Statement so issued - recovered = 0 once recovered (escalation bills too, since v2.64.0)
    $advDoc = !empty($pj['adv']['id']) ? doc_get('np_adv', (int)$pj['adv']['id']) : [];
    $rev = np_contract_rev($pj['contract'], $pj['contract_tax'], $pj['st_pct'], np_adds_for((int)$B['project_id'], 'services', $B));   // contract additions -> revised contract
    $escRows = array_values(array_filter($rowsX, fn($r) => (int)$r['id'] > 0 && ($r['bt'] ?? '') === 'escalation'));
    return ['kind' => 'rb', 'B' => $B, 'pj' => $pj, 'rows' => $rowsX, 'cur' => $cur, 'adv_issued' => $advIss, 'rev' => $rev, 'is_esc' => $isEsc, 'st' => $stB,
        'esc_cum' => array_sum(array_column($escRows, 'gross')), 'esc_n' => count($escRows), 'adv_issue_date' => (string)($pj['adv']['issue_date'] ?? ''), 'adv_wht_pct' => doc_num($advDoc['wht_pct'] ?? 0) / 100,
        'st_edit' => (array)($cur['doc']['st_edit'] ?? []), 'st_lbl' => (array)($cur['doc']['st_lbl'] ?? []), 'adj' => (float)($cur['adj'] ?? 0), 'extras' => doc_extras($cur['doc'] ?? []),
        'cum_wd' => $sum('wd'), 'cum_tax' => $sum('tax'), 'cum_gross' => $sum('gross'), 'cum_ret' => $sum('ret'), 'cum_adv' => $sum('adv'), 'cum_ofm' => $sum('ofm'), 'cum_esc' => $sum('esc'),
        'ofm_on' => !empty($pj['P']['ofm_from_services']) || abs($sum('ofm')) > 0.004, 'cum_pay' => $sum('pay'),
        'paid_prev' => array_sum(array_column($prev, 'pay')),
        'bill_desc' => trim((string)($cur['doc']['bill_desc'] ?? '')) ?: ($stages ? implode(' + ', $stages) : $B['bill_ref']),
        'issue_date' => $cur['doc']['issue_date'] ?? date('Y-m-d'), 'valuation_date' => $cur['doc']['valuation_date'] ?? ($B['invoice_date'] ?: date('Y-m-d'))];
}

/** Retention bill: release of retention money. */
function np_ret_doc(int $billId): ?array
{
    $B = row('SELECT * FROM v_bills_enriched WHERE id = ?', [$billId]);
    if (!$B || $B['bill_type'] !== 'retention') return null;
    $pj = np_doc_project((int)$B['project_id']); $bd = doc_get('np_bill', $billId);
    $isOpenP = (int)($pj['P']['is_closed'] ?? 0) !== 1;   // not closed: retention before the ERP = 5% of the workdone till the opening date
    $held = (float)val("SELECT IFNULL(SUM(retention_amount),0) FROM v_bills_enriched WHERE project_id = ? AND bill_type IN ('running','escalation','final')", [$B['project_id']]) + ($isOpenP ? round((float)($pj['P']['paid_aug_services'] ?? 0) * retention_rate(), 2) : (float)($pj['P']['opening_retention_held'] ?? 0));
    $prev = (float)val("SELECT IFNULL(SUM(workdone_amount),0) FROM bills WHERE project_id = ? AND bill_type = 'retention' AND seq_no < ?", [$B['project_id'], $B['seq_no']]);
    $rel = (float)$B["workdone_amount"]; $wht = doc_num($bd['wht_pct'] ?? 0) / 100;
    $cumWd = (float)val("SELECT IFNULL(SUM(workdone_amount + IFNULL(tax_amount,0)),0) FROM bills WHERE project_id = ? AND bill_type IN ('running','escalation','final')", [$B['project_id']]);
    $adj = doc_extras_net($bd); $pay = $rel + $adj;   // lines added on the IPC
    $rev = np_contract_rev($pj['contract'], $pj['contract_tax'], $pj['st_pct'], np_adds_for((int)$B['project_id'], 'services', $B));
    return ['kind' => 'ret', 'B' => $B, 'pj' => $pj, 'doc' => $bd, 'rev' => $rev, 'held' => $held, 'prev' => $prev, 'this' => $rel, 'balance' => $held - $prev - $rel, 'cum_gross' => $cumWd,
        'adj' => $adj, 'extras' => doc_extras($bd), 'pay' => $pay, 'wht_pct' => $wht, 'wht' => round($pay * $wht, 2), 'net' => $pay - round($pay * $wht, 2),
        'bill_desc' => trim((string)($bd['bill_desc'] ?? '')) ?: 'Release of Retention Money (' . $B['bill_ref'] . ')',
        'issue_date' => $bd['issue_date'] ?? date('Y-m-d'), 'valuation_date' => $bd['valuation_date'] ?? ($B['invoice_date'] ?: date('Y-m-d'))];
}

/** Mobilization advance: the advance payment itself. */
function np_adv_doc(int $advId): ?array
{
    $A = row("SELECT * FROM advances WHERE id = ? AND advance_type = 'mobilization'", [$advId]);
    if (!$A) return null;
    $pj = np_doc_project((int)$A['project_id']); $bd = doc_get('np_adv', $advId);
    $amt = (float)$A['amount']; $wht = doc_num($bd['wht_pct'] ?? 0) / 100;
    $adj = doc_extras_net($bd); $pay = $amt + $adj;   // lines added on the IPC
    return ['kind' => 'adv', 'A' => $A, 'pj' => $pj, 'doc' => $bd, 'this' => $amt, 'adv_pct' => $pj['contract_total'] > 0 ? $amt / $pj['contract_total'] : 0,
        'adj' => $adj, 'extras' => doc_extras($bd), 'pay' => $pay, 'wht_pct' => $wht, 'wht' => round($pay * $wht, 2), 'net' => $pay - round($pay * $wht, 2),
        'bill_desc' => trim((string)($bd['bill_desc'] ?? '')) ?: 'Mobilization Advance',
        'issue_date' => $bd['issue_date'] ?? date('Y-m-d'), 'valuation_date' => $bd['valuation_date'] ?? ($A['invoice_date'] ?: ($A['issue_date'] ?: date('Y-m-d')))];
}

/** Material bill: Material IPC (cumulative invoices, as on the paper certificate). */
function np_mat_doc(int $billId): ?array
{
    $B = row('SELECT * FROM bills WHERE id = ?', [$billId]);
    if (!$B || $B['bill_type'] !== 'material') return null;
    $pj = np_doc_project((int)$B['project_id']); $bd = doc_get('np_bill', $billId);
    $all = rows("SELECT * FROM bills WHERE project_id = ? AND bill_type = 'material' AND seq_no <= ? ORDER BY seq_no", [$B['project_id'], $B['seq_no']]);
    $c = ['mat' => 0.0, 'gst' => 0.0, 'tr' => 0.0, 'inv' => 0.0, 'adv' => 0.0, 'esc' => 0.0]; $prevPay = 0.0; $escPrev = 0.0; $deescPrev = 0.0;
    $SR = [];   // lines of the material Statement of Account
    if ((int)($pj['P']['is_closed'] ?? 0) !== 1 && mat_has_details(np_open_mat_bill($pj['P']))) {   // material supply before the ERP (till the opening date), like a material bill: counted as previous
        $omA = row("SELECT opening_recovered FROM advances WHERE project_id = ? AND advance_type = 'material'", [$B['project_id']]) ?: [];
        $om = mat_calc(np_open_mat_bill($pj['P'], $omA)); $omEsc = (float)($pj['P']['open_mat_esc_adj'] ?? 0);
        $c['mat'] += (float)$pj['P']['open_mat_material']; $c['gst'] += $om['gst']; $c['tr'] += (float)($pj['P']['open_mat_transport'] ?? 0); $c['inv'] += $om['invoice']; $c['adv'] += $om['adv']; $c['esc'] += $omEsc;
        $prevPay += $om['invoice'] - $om['adv'] - $omEsc; $escPrev += (float)($pj['P']['open_mat_esc'] ?? 0); $deescPrev += (float)($pj['P']['open_mat_deesc'] ?? 0);
        $P_ = $pj['P']; $SR[] = ['key' => 'open', 'date' => np_open_date(), 'ref' => 'Opening', 'inv' => 'Till ' . date('j M', strtotime(np_open_date())), 'mat' => (float)$P_['open_mat_material'], 'tr' => (float)($P_['open_mat_transport'] ?? 0), 'gst' => $om['gst'],
            'adv' => $om['adv'], 'esc' => $omEsc, 'gwh_pct' => (float)($P_['open_mat_gst_wh_pct'] ?? 0), 'ttr_pct' => (float)($P_['open_mat_trans_tax_pct'] ?? 0), 'tmat_pct' => (float)($P_['open_mat_tax_pct'] ?? 0),
            'gwh_0' => $om['gst_wh'], 'ttr_0' => $om['tax_trans'], 'tmat_0' => $om['tax_mat'], 'xesc' => (float)($P_['open_mat_esc'] ?? 0), 'xdeesc' => (float)($P_['open_mat_deesc'] ?? 0)];
    }
    foreach ($all as $b) {
        if ((int)$b['id'] !== $billId) { $x = doc_get('np_bill', (int)$b['id']); $escPrev += $b['mat_esc_amount'] !== null ? (float)$b['mat_esc_amount'] : doc_num($x['escalation'] ?? 0); $deescPrev += (float)($b['mat_deesc_amount'] ?? 0); }
        $det = mat_has_details($b); $inv = (float)$b['workdone_amount'];
        $c['mat'] += $det ? (float)$b['mat_material_amount'] : $inv; $c['gst'] += (float)($b['mat_gst_amount'] ?? 0); $c['tr'] += (float)($b['mat_transport_amount'] ?? 0);
        $c['inv'] += $inv; $c['adv'] += (float)$b['adv_deduction']; $c['esc'] += (float)($b['mat_esc_adj'] ?? 0);
        if ((int)$b['id'] !== $billId) $prevPay += $inv - (float)$b['adv_deduction'] - (float)($b['mat_esc_adj'] ?? 0);
        $mc = $det ? mat_calc($b) : ['gst_wh' => 0.0, 'tax_trans' => 0.0, 'tax_mat' => 0.0];
        $SR[] = ['key' => (string)(int)$b['id'], 'date' => (string)($b['invoice_date'] ?? ''), 'ref' => (string)$b['bill_ref'], 'inv' => (string)($b['invoice_ref'] ?? ''),
            'mat' => $det ? (float)$b['mat_material_amount'] : $inv, 'tr' => (float)($b['mat_transport_amount'] ?? 0), 'gst' => $det ? (float)($b['mat_gst_amount'] ?? $mc['gst'] ?? 0) : 0.0,
            'adv' => (float)$b['adv_deduction'], 'esc' => (float)($b['mat_esc_adj'] ?? 0), 'gwh_pct' => (float)($b['mat_gst_wh_pct'] ?? 0), 'ttr_pct' => (float)($b['mat_trans_tax_pct'] ?? 0), 'tmat_pct' => (float)($b['mat_tax_pct'] ?? 0),
            'gwh_0' => (float)($b['mat_gst_wh_amount'] ?? $mc['gst_wh']), 'ttr_0' => (float)($b['mat_trans_tax_amount'] ?? $mc['tax_trans']), 'tmat_0' => (float)($b['mat_tax_amount'] ?? $mc['tax_mat']),
            'xesc' => $b['mat_esc_amount'] !== null ? (float)$b['mat_esc_amount'] : doc_num(doc_get('np_bill', (int)$b['id'])['escalation'] ?? 0), 'xdeesc' => (float)($b['mat_deesc_amount'] ?? 0)];   // escalation / de-escalation of the bill: shown on the statement, never counted
    }
    $ma = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'material'", [$B['project_id']]) ?: [];
    $contract = (float)($pj['P']['award_material'] ?? 0);
    $adj = doc_extras_net($bd);   // lines added on the IPC
    $pay = $c['inv'] - $prevPay - $c['adv'] - $c['esc'] + $adj;
    $rev = np_contract_rev($contract, 0.0, 0.0, np_adds_for((int)$B['project_id'], 'material', $B));   // contract additions -> revised Material Supply contract
    $ids = array_map('intval', array_column($all, 'id')); $refs = array_column($all, 'bill_ref', 'id'); $mm_ = bill_mat_items_map($ids); $itemsAll = []; foreach ($ids as $i_) foreach ($mm_[$i_] ?? [] as $r_) $itemsAll[] = $r_;
    return ['kind' => 'mat', 'B' => $B, 'pj' => $pj, 'doc' => $bd, 'adj' => $adj, 'rev' => $rev, 'items' => bill_mat_items($billId), 'items_all' => $itemsAll, 'bill_refs' => $refs, 'srows' => $SR, 'adv_issued' => (float)($ma['amount'] ?? 0), 'adv_issue_date' => (string)($ma['issue_date'] ?? ''),
        'st_edit' => (array)($bd['st_edit'] ?? []), 'st_lbl' => (array)($bd['st_lbl'] ?? []), 'extras' => doc_extras($bd), 'contract' => $contract, 'c' => $c, 'paid_prev' => $prevPay, 'pay' => $pay,
        'gst_pct' => (float)($B['mat_gst_pct'] ?? 0.18), 'rec_pct' => (float)($B['recovery_pct'] ?? 0), 'mat_adv' => (float)($ma['amount'] ?? 0),
        'esc_this' => $B['mat_esc_amount'] !== null ? (float)$B['mat_esc_amount'] : doc_num($bd['escalation'] ?? 0), 'deesc_this' => (float)($B['mat_deesc_amount'] ?? 0), 'esc_prev' => $escPrev, 'deesc_prev' => $deescPrev,
        'supplier' => ($pj['P']['supplier_name'] ?? '') ?: ($pj['P']['contractor_name'] ?? ''),
        'bill_desc' => trim((string)($bd['bill_desc'] ?? '')) ?: 'On Supply of Material',
        'issue_date' => $bd['issue_date'] ?? date('Y-m-d'), 'valuation_date' => $bd['valuation_date'] ?? ($B['invoice_date'] ?: date('Y-m-d'))];
}

/** Parts of the work of an R&M bill (breakup on the IPC). */
const RM_PARTS = ['civil' => 'Civil Work', 'external' => 'External Development', 'electrical' => 'Electrical Work', 'plumbing' => 'Plumbing Work'];
/** School Building R&M bill: IPC with the work done split into Civil / Electrical / Plumbing (cumulative). */
function rm_ipc_doc(int $billId): ?array
{
    $B = row('SELECT * FROM maint_bills WHERE id = ?', [$billId]);
    if (!$B) return null;
    $P = row('SELECT * FROM v_maint_projects WHERE id = ?', [$B['maint_project_id']]) ?: [];
    $d = doc_get('rm_project', (int)$B['maint_project_id']) + ['st_name' => 'SRB', 'subject' => 'Repair & Maintenance Work'];
    $bd = doc_get('rm_bill', $billId);
    $contract = (float)($P['award_wo_tax'] ?? 0);
    $stPct = isset($d['st_pct']) && $d['st_pct'] !== '' ? doc_num($d['st_pct']) / 100 : ((float)($B['tax_pct'] ?? 0) ?: ($contract > 0 && (float)($P['award_tax'] ?? 0) > 0 ? (float)$P['award_tax'] / $contract : 0.08));
    $all = rows("SELECT * FROM maint_bills WHERE maint_project_id = ? AND bill_type IN ('running','final') ORDER BY FIELD(bill_type,'running','final'), seq_no", [$B['maint_project_id']]);
    $method = ($d['srb_method'] ?? '') === 'incl' ? 'incl' : 'pct';   // SRB worked out as amount x 8% ('pct') or amount x 8/108 ('incl', as the paper certificate)
    if (st_on($B)) { $method = 'pct'; if ($B['st_auth'] !== 'NA') { $stPct = (float)$B['st_rate']; if (!isset(doc_get('rm_project', (int)$B['maint_project_id'])['st_name'])) $d['st_name'] = $B['st_auth']; } else $stPct = 0.0; }   // v2.65.0: the bill's own treatment (its Workdone is the basic amount)
    $rate = $method === 'incl' ? $stPct / (1 + $stPct) : $stPct;
    $Z = array_fill_keys(array_keys(RM_PARTS), 0.0); $cum = $Z; $prev = []; $found = false; $prevTax = 0.0;
    foreach ($all as $b) {
        $x = doc_get('rm_bill', (int)$b['id']); $has = false; foreach (RM_PARTS as $k => $l_) if (isset($x[$k])) $has = true;
        $part = $Z; if ($has) foreach (RM_PARTS as $k => $l_) $part[$k] = doc_num($x[$k] ?? 0); else $part['civil'] = (float)$b['workdone_amount'];
        foreach ($part as $k => $v) $cum[$k] += $v;
        if ((int)$b['id'] === $billId) { $found = true; break; }
        $w_ = array_sum($part); $t_ = $b['tax_amount'] !== null ? (float)$b['tax_amount'] : round($w_ * $rate, 2); $prevTax += $t_;
        $prev[] = ['ref' => (string)$b['bill_ref'], 'amount' => round($w_ + $t_, 2)];   // certified with that bill
    }
    if (!$found) { $cum = $Z; foreach (RM_PARTS as $k => $l_) $cum[$k] = doc_num($bd[$k] ?? ($k === 'civil' ? $B['workdone_amount'] : 0)); $prev = []; $prevTax = 0.0; }
    $own = (array)($bd['tax_parts'] ?? []); $parts = [];
    foreach (RM_PARTS as $k => $lab) { $auto = round($cum[$k] * $rate, 2); $tx = array_key_exists($k, $own) ? (float)$own[$k] : $auto;
        $parts[$k] = ['label' => $lab, 'amount' => $cum[$k], 'tax' => $tx, 'auto' => $auto, 'own' => array_key_exists($k, $own), 'total' => round($cum[$k] + $tx, 2)]; }
    $crf = doc_num($d['crf_amount'] ?? 0);
    $ofmD = round((float)($B['ofm_deduct'] ?? 0), 2); $ofmL = '';
    if ($ofmD != 0.0) { $ox = ofm_ledger((int)$B['maint_project_id']); $ofmL = 'OFM material recovered' . ($ox && $ox['mat'] ? ' (' . implode(', ', array_keys($ox['mat'])) . ')' : ''); }
    $wd = array_sum($cum); $taxCum = array_sum(array_column($parts, 'tax')); $gross = round($wd + $taxCum, 2); $prevGross = round(array_sum(array_column($prev, 'amount')), 2);
    $total = round($contract * (1 + $stPct), 2) + $crf;
    return ['kind' => 'rm', 'B' => $B, 'P' => $P, 'd' => $d, 'doc' => $bd, 'contract' => $contract, 'st_pct' => $stPct, 'contract_tax' => round($contract * $stPct, 2), 'crf' => $crf, 'contract_total' => $total,
        'cum' => $cum, 'parts' => $parts, 'method' => $method, 'rate' => $rate, 'prev' => $prev, 'this_tax' => round($taxCum - $prevTax, 2),
        'wd' => $wd, 'gross' => $gross, 'prev_gross' => $prevGross, 'adj' => doc_extras_net($bd), 'extras' => doc_extras($bd), 'pct_done' => $total > 0 ? $gross / $total : null,
        'ofm' => $ofmD, 'ofm_label' => $ofmL, 'pay' => $gross - $prevGross + doc_extras_net($bd) - $ofmD,   // v2.66.0: OFM material recovered from this bill (after tax)
        'has_split' => (bool)array_intersect(array_keys(RM_PARTS), array_keys($bd)),
        'issue_date' => $bd['issue_date'] ?? date('Y-m-d')];
}
