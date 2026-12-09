<?php
/** Builds the lines of each sheet once; the on-screen preview and the PDF both print the same lines, so they always agree. */
function ds_date($d): string { return $d ? date('d-M-y', strtotime((string)$d)) : ''; }
function ds_unit(array $P): string { return trim((string)($P['unit_id'] ?? '')); }
const DOC_SIGNS_NP = ['Manager Accounts (Eng)', 'A.M C&B (Eng)', 'Sr. Manager C&B (Eng)', 'SMP (Engg)', 'D.M P&P', 'HOD/VP (Engg)'];
const DOC_SIGNS_RM = ['AM Accounts', 'AM C & B', 'Sr Manager C & B', 'PME', 'D.M P&P', 'HOD/VP'];

/** Common header of a New Projects certificate. */
function ds_np_head(array $pj, string $billLabel, string $issue, string $valuation, bool $material = false): array
{
    $P = $pj['P']; $d = $pj['d'];
    if ($material) { $d['loa_no'] = $d['loa_no_mat'] ?? ''; $d['loa_date'] = $d['loa_date_mat'] ?? ''; }   // material bills carry the Material Supply LOA
    $r = [];
    if (!empty($d['loa_no'])) $r[] = ['L.O.A #:', (string)$d['loa_no']];
    if (!empty($d['school_id'])) $r[] = ['School I.D:', (string)$d['school_id']];
    $r[] = ['Unit I.D:', 'TCF (' . ds_unit($P) . ') ' . $billLabel];
    if (!empty($d['loa_date'])) $r[] = ['L.O.A Date:', ds_date($d['loa_date'])];
    if (!empty($d['completion_date'])) $r[] = ['Expected Project Completion Date:', ds_date($d['completion_date'])];
    $r[] = ['Issue Date:', ds_date($issue)];   // Valuation Date (Q.S) no longer printed (v2.53.1)
    return $r;
}

/** Section A of a services certificate: the contract, its additions (Additional Work / Escalation / CRF) and the revised total (v2.64.0). */
function ds_contract_lines(array $pj, ?array $R, string $st): array
{
    if (!$R || empty($R['has'])) return [['A.', 'Amount of Contract:', $pj['contract'], ''], ['', $st, $pj['contract_tax'], ''], ['', 'Total Amount of Contract:', $pj['contract_total'], 'T']];
    $L = [['A.', 'Amount of Contract (original):', $R['orig'], '']];
    $oth = $R['oth'] ?? $R['adds']; $crf = $R['crf'] ?? [];   // v2.65.5: Additional Work / Escalation before the tax; CRF (tax inclusive) after the contract with tax
    foreach ($oth as $a) $L[] = ['', 'Add: ' . np_add_label($a), (float)$a['amount'], ''];
    if ($oth) $L[] = ['', 'Revised Amount of Contract:', $R['orig'] + (float)($R['oth_sum'] ?? $R['add_sum']), ''];
    $L[] = ['', $st, $R['rev_tax'], ''];
    if ($crf) { $stn = (string)($pj['d']['st_name'] ?? 'Sales Tax');
        $L[] = ['', 'Amount of Contract with ' . $stn, $R['rev_total'] - (float)$R['crf_sum'], 'N'];   // sub-total: printed, not counted again
        foreach ($crf as $a) $L[] = ['', 'Add: ' . np_add_label($a) . ' (incl. ' . $stn . ')', (float)$a['amount'], '']; }
    $L[] = ['', 'Total Amount of Contract (revised):', $R['rev_total'], 'T'];
    return $L;
}
/** Total of the contract shown on a certificate / statement: revised when there are additions. */
function ds_contract_total(array $D): float { return !empty($D['rev']['has']) ? (float)$D['rev']['rev_total'] : (float)($D['kind'] === 'mat' ? $D['contract'] : $D['pj']['contract_total']); }
/** The P.O's of one bill as a header line of the IPC ([] when the bill has none). */
function ds_po_head(int $billId): array { $P = bill_pos($billId); $t = bill_pos_text($P); $w = bill_wh_text($P); return array_merge($t !== '' ? [['P.O #:', $t]] : [], $w !== '' ? [['W.H #:', $w]] : []); }
/** W.H # in the box on the right of a Statement: the W.H # of this bill's P.O lines, else the one typed for the project. */
function ds_wh_side(int $billId, array $d): string { $t = bill_wh_text(bill_pos($billId)); return $t !== '' ? $t : (string)($d['wh_no'] ?? ''); }
/** P.O # in the box on the right of a Statement: the P.O's of this bill, else the one typed for the project. */
function ds_po_side(int $billId, array $d): string { $t = bill_pos_text(bill_pos($billId)); return $t !== '' ? $t : (string)($d['po_no'] ?? ''); }
/** Box on the right of a Statement: awarded (original, additions, revised when there are additions), work done, remaining. */
function ds_award_side(float $origTotal, ?array $R, float $done, string $awLabel, string $doneLabel): array
{
    if (!$R || empty($R['has'])) return [[$awLabel, $origTotal], [$doneLabel, $done], ['Remaining Amount:', $origTotal - $done]];
    return [['Original ' . $awLabel, $origTotal], ['Additions (CRF / Esc. / Add. Work):', $R['add_total']], ['Revised ' . $awLabel, $R['rev_total']], [$doneLabel, $done], ['Remaining Amount:', $R['rev_total'] - $done]];
}

/** IPC of a Running / Final bill. */
function ipc_spec_rb(array $D): array
{
    $D = stmt_ipc_link($D);   // same figures as the Statement of Account (with what was changed / removed there)
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d']; $st = $d['st_name'] . ' ' . doc_pct_label($pj['st_pct']); $c = $D['cur'];
    $advAmt = round((float)$pj['adv_amount'] + (float)($D['adv_paid_delta'] ?? 0), 2);
    $advPct = $pj['contract_total'] > 0 ? $advAmt / $pj['contract_total'] : 0;
    $cPct = doc_pct_label($pj['st_pct']);
    if (st_on($D['st'] ?? null) && abs((float)$D['cum_wd']) > 0.5) $cPct = doc_pct_label(round((float)$D['cum_tax'] / (float)$D['cum_wd'], 4));   // v2.65.0: the real rate of the work done (bills on the SRB / PRA calculation)
    $L = array_merge(ds_contract_lines($pj, $D['rev'] ?? null, $st), [
          ['B.', 'Mobilization Advance ' . ($advAmt > 0 ? doc_pct_label(round($advPct, 4)) : ''), $advAmt > 0 ? $advAmt : null, ''],
          ['C.', 'Value of work done:', $D['cum_wd'], ''], ['', $d['st_name'] . ' (' . $cPct . ')', $D['cum_tax'], ''], ['', 'Total Value of Work done Including ' . $d['st_name'] . ' (' . $cPct . ')', $D['cum_gross'], 'T']]);
    if (!empty($D['is_esc'])) {   // an escalation bill: the escalation inside the work done above (v2.64.0)
        $L[] = ['', 'of which Escalation bills to date (' . (int)$D['esc_n'] . ' bill' . ((int)$D['esc_n'] === 1 ? '' : 's') . ', incl. this bill) with ' . $d['st_name'], $D['esc_cum'], 'N'];
        $L[] = ['', 'of which this Escalation bill (' . $D['B']['bill_ref'] . ') with ' . $d['st_name'], (float)$c['gross'], 'N'];
    }
    $L = array_merge($L, st_cert_lines($D['st'] ?? null), [['D.', 'Deduction:', null, 'H'], ['I', 'Retention money 5% of C', $D['cum_ret'], ''], ['II', 'Amount paid up to last requisition', $D['paid_prev'], ''],
          ['III', 'Mobilization Advance ' . ($c['rec_pct'] > 0 ? doc_pct_label($c['rec_pct']) . ' of C' : 'recovered'), $D['cum_adv'], '']]);
    $ofmX = !empty($D['ofm_on']) ? (float)($D['cum_ofm'] ?? 0) : 0.0;   // OFM steel bought by TCF and cut from the contractor (after tax, like the advance)
    if (!empty($D['ofm_on'])) $L[] = ['IV', 'OFM Steel issued by TCF (cost deducted)', $ofmX, ''];
    $escX = $D['cum_esc'] + ($D['adj'] ?? 0);   // without the lines added on this certificate: those are printed as their own lines
    if (abs($escX) > 0.5) $L[] = [!empty($D['ofm_on']) ? 'V' : 'IV', 'Adjustment of Escalation / Savings', $escX, ''];
    $ded = $D['cum_ret'] + $D['paid_prev'] + $D['cum_adv'] + $ofmX + $escX;
    $L[] = ['', 'Total Deduction (D)', -$ded, 'T']; $L[] = ['E', 'Amount Payable (C-D)', $c['pay'], 'G'];
    $ct = ds_contract_total($D);
    return ['title' => 'CERTIFICATE OF PAYMENT', 'head' => array_merge(ds_np_head($pj, $D['B']['bill_ref'], $D['issue_date'], $D['valuation_date']), ds_po_head((int)$D['B']['id'])),
        'project' => [(string)$d['project_title'], (string)$P['name']], 'subject' => (string)$d['subject'], 'bill' => $D['bill_desc'], 'contractor' => (string)$P['contractor_name'],
        'side' => [['Amount of Contract:', $ct], ['Work Done with this bill:', $D['cum_gross']], ['Remaining Amount:', $ct - $D['cum_gross']]],
        'pct' => $ct > 0 ? $D['cum_gross'] / $ct : null, 'lines' => $L, 'payable' => $c['pay'], 'payee' => (string)$P['contractor_name'], 'signs' => DOC_SIGNS_NP, 'recalc' => true,
        'file' => 'IPC_' . ds_unit($P) . '_' . $D['B']['bill_ref']];
}
/** IPC of the Mobilization advance. */
function ipc_spec_adv(array $D): array
{
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d'];
    $L = [['A.', 'Amount of Contract:', $pj['contract'], ''], ['', $d['st_name'] . ' ' . doc_pct_label($pj['st_pct']), $pj['contract_tax'], ''], ['', 'Total Amount of Contract:', $pj['contract_total'], 'T'],
          ['B.', 'Mobilization Advance ' . doc_pct_label(round($D['adv_pct'], 4)) . ' of A', $D['this'], ''], ['C.', 'Value of work done:', 0, ''], ['D.', 'Deduction:', 0, ''], ['E', 'Amount Payable (Mobilization Advance)', $D['pay'], 'G']];
    return ['title' => 'CERTIFICATE OF PAYMENT', 'head' => ds_np_head($pj, 'M.A', $D['issue_date'], $D['valuation_date']), 'project' => [(string)$d['project_title'], (string)$P['name']], 'subject' => (string)$d['subject'],
        'bill' => $D['bill_desc'], 'contractor' => (string)$P['contractor_name'], 'side' => [['Amount of Contract:', $pj['contract_total']], ['Mobilization Advance:', $D['this']]], 'pct' => null,
        'lines' => $L, 'payable' => $D['pay'], 'payee' => (string)$P['contractor_name'], 'signs' => DOC_SIGNS_NP, 'file' => 'IPC_' . ds_unit($P) . '_Mobilization_Advance'];
}
/** IPC of a Retention bill (release of retention money). */
function ipc_spec_ret(array $D): array
{
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d'];
    $L = array_merge(ds_contract_lines($pj, $D['rev'] ?? null, $d['st_name'] . ' ' . doc_pct_label($pj['st_pct'])), [
          ['B.', 'Total value of work done (all bills, with ' . $d['st_name'] . '):', $D['cum_gross'], ''], ['C.', 'Retention money held (5%):', $D['held'], 'T'],
          ['D.', 'Deduction:', null, 'H'], ['I', 'Retention released up to last bill', $D['prev'], ''], ['II', 'Retention still held after this bill', $D['balance'], ''], ['', 'Total Deduction (D)', -($D['prev'] + $D['balance']), 'T'],
          ['E', 'Amount Payable (C-D) — retention released with this bill', $D['pay'], 'G']]);
    return ['title' => 'CERTIFICATE OF PAYMENT', 'head' => array_merge(ds_np_head($pj, $D['B']['bill_ref'], $D['issue_date'], $D['valuation_date']), ds_po_head((int)$D['B']['id'])), 'project' => [(string)$d['project_title'], (string)$P['name']], 'subject' => (string)$d['subject'],
        'bill' => $D['bill_desc'], 'contractor' => (string)$P['contractor_name'], 'side' => [['Amount of Contract:', ds_contract_total($D)], ['Retention held:', $D['held']], ['Released with this bill:', $D['this']]], 'pct' => null,
        'lines' => $L, 'payable' => $D['pay'], 'payee' => (string)$P['contractor_name'], 'signs' => DOC_SIGNS_NP, 'file' => 'IPC_' . ds_unit($P) . '_' . $D['B']['bill_ref']];
}
/** Material IPC (as the paper certificate). */
function ipc_spec_mat(array $D): array
{
    $D = stmt_ipc_link_mat($D);   // same figures as the material Statement of Account
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d']; $c = $D['c']; $g = doc_pct_label($D['gst_pct']);
    $R = $D['rev'] ?? null; $ct = ds_contract_total($D);
    if ($R && !empty($R['has'])) { $L = [['A.', 'Amount of Contract (original):', $D['contract'], '']];   // v2.64.0: additions (CRF / Escalation / Additional Work) -> revised contract
        foreach ($R['adds'] as $a) $L[] = ['', 'Add: ' . np_add_label($a), (float)$a['amount'], ''];
        $L[] = ['', 'Total Amount of Contract (revised):', $ct, 'T']; }
    else $L = [['A.', 'Amount of Contract:', $D['contract'], ''], ['', 'Total Amount of Contract:', $D['contract'], 'T']];
    $L = array_merge($L, [
          ['B', 'Mobilization Advance' . ($D['mat_adv'] > 0 && $D['contract'] > 0 ? ' ' . doc_pct_label(round($D['mat_adv'] / $D['contract'], 4)) : ''), $D['mat_adv'] > 0 ? $D['mat_adv'] : null, ''],
          ['C.', 'Value of Invoice (Material):', $c['mat'], ''], ['', 'GST (' . $g . ')', $c['gst'], ''], ['', 'Value of Invoice (Transportation):', $c['tr'], '']],
          [['', 'Escalation (This Bill):', $D['esc_this'] ?: null, 'N'], ['', 'De-Escalation (This Bill):', $D['deesc_this'] ? -$D['deesc_this'] : null, 'N'],   // v2.65.4: as the user's template — shown, never counted (information lines)
           ['', 'Escalation (Previous Bills):', $D['esc_prev'] ?: null, 'N'], ['', 'De-Escalation (Previous Bills):', $D['deesc_prev'] ? -$D['deesc_prev'] : null, 'N']], [
          ['', 'Total Value of Invoice Including GST (' . $g . ')', $c['inv'], 'T'],
          ['D.', 'Deduction:', null, 'H'], ['I', 'Amount paid up to last requisition', $D['paid_prev'], ''], ['II', 'Mobilization Advance ' . ($D['rec_pct'] > 0 ? doc_pct_label($D['rec_pct']) . ' of C' : ''), $c['adv'] ?: null, '']]);
    if (abs($c['esc']) > 0.5) $L[] = ['III', 'Adjustment of Escalation / Savings', $c['esc'], ''];
    $L[] = ['', 'Total Deduction (D)', -($D['paid_prev'] + $c['adv'] + $c['esc']), 'T']; $L[] = ['E', 'Amount Payable (C-D)', $D['pay'], 'G'];
    $head = array_merge(ds_np_head($pj, $D['B']['bill_ref'], $D['issue_date'], $D['valuation_date'], true), array_slice(ds_po_head((int)$D['B']['id']), 0, 1));   // as the template: P.O # only (no W.H # line on the material certificate)
    if (!empty($P['contractor_name'])) array_unshift($head, ['Service Contractor:', (string)$P['contractor_name']]);
    return ['title' => 'CERTIFICATE OF PAYMENT', 'head' => $head, 'project' => [(string)$d['project_title'], (string)$P['name']], 'subject' => (string)$d['subject'], 'bill' => $D['bill_desc'], 'contractor' => (string)$D['supplier'],
        'side' => [['Amount of Contract:', $ct], ['Work Done with this bill:', $c['inv']], ['Remaining Amount:', $ct - $c['inv']]], 'pct' => $ct > 0 ? $c['inv'] / $ct : null,
        'lines' => $L, 'payable' => $D['pay'], 'payee' => (string)$D['supplier'], 'signs' => DOC_SIGNS_NP, 'recalc' => true, 'file' => 'Material_IPC_' . ds_unit($P) . '_' . $D['B']['bill_ref']];
}
/** R&M IPC. */
function ipc_spec_rm(array $D): array
{
    $P = $D['P']; $d = $D['d']; $B = $D['B']; $bd = $D['doc']; $st = $d['st_name'] . ' ' . doc_pct_label($D['st_pct']);
    $head = [];
    $inv = trim((string)($bd['inv_ref'] ?? '')) ?: (string)$B['invoice_ref']; if ($inv !== '') $head[] = ['Inv Ref #', $inv];
    if (trim((string)($bd['accrual_note'] ?? '')) !== '') array_unshift($head, ['', trim((string)$bd['accrual_note'])]);
    $head[] = ['Date:', ds_date($D['issue_date'])];
    if (!empty($d['loa_no'])) $head[] = ['LOA Ref:', (string)$d['loa_no']]; if (!empty($d['loa_date'])) $head[] = ['LOA Date:', ds_date($d['loa_date'])];
    $pr = trim((string)($B['pr_no'] ?: ($P['pr_no'] ?? ''))); if ($pr !== '') $head[] = ['PR #', $pr];
    $uid_ = trim((string)($B['bill_unit_id'] ?? '')) ?: (string)($P['unit_ids'] ?? ''); $sid_ = trim((string)($B['bill_school_id'] ?? '')) ?: (string)($P['school_ids'] ?? '');
    if ($uid_ !== '') $head[] = ['Unit I.D:', $uid_]; if ($sid_ !== '') $head[] = ['School I.D:', $sid_];
    if (!empty($P['region'])) $head[] = ['Region:', (string)$P['region']];
    if (!empty($d['completion_date'])) $head[] = ['Expected Project Completion Date:', ds_date($d['completion_date'])];
    $L = [['A.', 'Amount of Contract:', $D['contract'], ''], ['', $st, $D['contract_tax'], '']];
    if ($D['crf'] > 0) { $L[] = ['', 'Amount of Contract with ' . $d['st_name'], $D['contract'] + $D['contract_tax'], '']; $L[] = ['', trim((string)($d['crf_label'] ?? '')) ?: 'Additional Approval (CRF)', $D['crf'], '']; }
    $L[] = ['', 'Total Amount of Contract:', $D['contract_total'], 'T'];
    $L[] = ['', 'Breakup of the work done', null, 'BRK'];   // the breakup table (Civil / External / Electrical / Plumbing) is drawn here
    $L[] = ['B.', 'Value of work done:', $D['gross'], 'T'];
    $L[] = ['C.', 'Deduction:', null, 'H'];
    if ($D['prev']) foreach ($D['prev'] as $pv) $L[] = ['', $pv['ref'], $pv['amount'], ''];
    else $L[] = ['', 'Certified up to the last bill', 0.0, ''];
    if (!empty($D['ofm'])) $L[] = ['', $D['ofm_label'], $D['ofm'], ''];   // v2.66.0: OFM material (paint, steel …) bought by TCF, recovered from this bill
    $L[] = ['', 'Total Deduction', -($D['prev_gross'] + (float)($D['ofm'] ?? 0)), 'T'];
    $rom = ['i', 'ii', 'iii', 'iv', 'v']; $n = 0; $brk = []; $fm = [];
    $pl = doc_pct_label($D['st_pct']); $pn_ = rtrim(rtrim(number_format($D['st_pct'] * 100, 2), '0'), '.'); $how = $D['method'] === 'incl' ? $pn_ . '/' . rtrim(rtrim(number_format(100 + $D['st_pct'] * 100, 2), '0'), '.') : $pl;
    foreach ($D['parts'] as $k => $pt) { if ($k === 'external' && abs($pt['amount']) < 0.5 && abs($pt['tax']) < 0.5) continue;
        $brk[] = [$rom[$n++] ?? '', $pt['label'] . ' with ' . $st, $pt['amount'], $pt['tax'], $pt['total']];
        $fm[] = $pt['label'] . ': ' . rs($pt['amount']) . ' x ' . $how . ' = ' . rs($pt['auto']) . ($pt['own'] ? ' (changed to ' . rs($pt['tax']) . ')' : ''); }
    $tA = array_sum(array_column($brk, 2)); $tT = array_sum(array_column($brk, 3));
    foreach (st_cert_lines($B) as $l_) $L[] = $l_;   // v2.65.0 sales tax of this bill
    $L[] = ['D', 'Amount Payable (B-C)', $D['pay'], 'G'];
    $name = trim((string)($B['bill_campus'] ?? '')) ?: (string)($P['campus'] ?? '');
    return ['title' => 'CERTIFICATE OF PAYMENT', 'head' => $head, 'project' => [$name, trim((string)($d['location'] ?? ''))], 'subject' => (string)$d['subject'], 'bill' => (string)$B['bill_ref'], 'contractor' => (string)($P['contractor_name'] ?? ''),
        'side' => [['Amount of Contract:', $D['contract_total']], ['Work done to date:', $D['gross']], ['Remaining Amount:', $D['contract_total'] - $D['gross']]], 'pct' => $D['pct_done'],
        'breakup' => ['head' => ['Description', 'Amount', $st, 'With ' . $d['st_name']], 'rows' => $brk, 'total' => ['', 'Total', $tA, $tT, $tA + $tT]],
        'formula' => $d['st_name'] . ' working (' . ($D['method'] === 'incl' ? 'amount x ' . $how : 'amount x ' . $pl) . ') - ' . implode('; ', $fm) . '.',
        'lines' => $L, 'payable' => $D['pay'], 'payee' => (string)($P['contractor_name'] ?? ''), 'signs' => DOC_SIGNS_RM, 'recalc' => true, 'file' => 'RM_IPC_' . preg_replace('/[^A-Za-z0-9]+/', '_', $name) . '_' . $B['bill_ref']];
}

/** Statement of Account of a Running / Final bill: the summary (A-H) and one line per bill so far. */
/** Fields of a Statement of Account line that can be changed on the sheet page. */
const STMT_MAT_FIELDS = ['date' => 'Date', 'ref' => 'R.B. #', 'inv' => 'Invoice #', 'mat' => 'Material', 'tr' => 'Transportation', 'gst' => 'GST', 'adv' => 'Material Advance', 'esc' => 'Adj. of Escalation / Savings', 'gwh' => 'GST withheld', 'tmat' => 'Tax on material + GST', 'ttr' => 'Tax on transportation'];
const STMT_EDIT_FIELDS = ['date' => 'Date', 'ref' => 'R.B. #', 'inv' => 'Invoice #', 'wd' => 'Value of work done', 'tax' => 'Sales tax', 'ret' => 'Retention', 'adv' => 'Mobilization Advance', 'esc' => 'Adj. of Escalation / Savings', 'stw' => 'Sales tax withheld', 'wht' => 'Withholding Tax'];
/** The lines of the Statement of Account of a running / final bill: the advance paid, the opening (before the ERP), every bill up to this one.
 *  Each line has a key ('adv', 'open' or the bill id); changes typed on the sheet page ($D['st_edit']) are applied unless $withEdits is false.
 *  Gross = work done + tax; payable = gross - retention - advance - adjustment; net = payable - tax withheld - withholding tax. */
function stmt_rows_rb(array $D, bool $withEdits = true, bool $keepRemoved = false): array
{
    $AI = round((float)($D['adv_issued'] ?? 0), 2); $rows = [];
    if ($AI > 0) $rows[] = ['key' => 'adv', 'date' => $D['adv_issue_date'] ?? '', 'ref' => 'Mob. Advance', 'inv' => 'paid', 'wd' => 0.0, 'tax' => 0.0, 'ret' => 0.0, 'adv' => -$AI, 'ofm' => 0.0, 'esc' => 0.0, 'stw_pct' => 0.0, 'wht_pct' => (float)($D['adv_wht_pct'] ?? 0)];
    foreach ($D['rows'] as $r) $rows[] = ['key' => (int)$r['id'] > 0 ? (string)(int)$r['id'] : 'open', 'date' => (string)$r['date'], 'ref' => (string)$r['ref'], 'inv' => (string)$r['inv'], 'wd' => (float)$r['wd'], 'tax' => (float)$r['tax'],
        'ret' => (float)$r['ret'], 'adv' => (float)$r['adv'], 'ofm' => (float)($r['ofm'] ?? 0), 'esc' => (float)$r['esc'], 'stw_pct' => (float)$r['stw_pct'], 'wht_pct' => (float)$r['wht_pct'], 'stw_0' => (float)$r['stw'], 'wht_0' => (float)$r['wht']];
    return stmt_rows_apply($rows, $D, $withEdits, $keepRemoved, stmt_cfg('rb', !empty($D['ofm_on'])));
}
/** Settings of the editable Statement of Account of each kind of bill: running / final ('rb') and material ('mat'). */
function stmt_cfg(string $kind, bool $ofm = false): array
{
    if ($kind === 'mat') return ['fields' => STMT_MAT_FIELDS, 'figs' => ['mat', 'tr', 'gst', 'adv', 'esc'], 'auto' => ['gwh', 'tmat', 'ttr'], 'neg' => ['adv' => 1, 'esc' => 1, 'gwh' => 1, 'ttr' => 1, 'tmat' => 1],
        'add' => 'mst_rows_add', 'del' => 'mst_rows_del', 'rows' => 'stmt_rows_mat', 'spec' => 'stmt_spec_mat',
        'pcts' => fn(array $PD, array $D): array => ['gwh_pct' => (float)($D['B']['mat_gst_wh_pct'] ?? 0), 'ttr_pct' => (float)($D['B']['mat_trans_tax_pct'] ?? 0), 'tmat_pct' => (float)($D['B']['mat_tax_pct'] ?? 0)],   // rows added by hand: the rates of this bill
        'calc' => function (array &$r): void { $r['invv'] = round($r['mat'] + $r['tr'] + $r['gst'], 2); $r['pay'] = round($r['invv'] - $r['adv'] - $r['esc'], 2);
            $r['_auto'] = ['gwh' => round($r['gst'] * $r['gwh_pct'], 2), 'ttr' => round($r['tr'] * $r['ttr_pct'], 2), 'tmat' => round(($r['mat'] + $r['gst']) * $r['tmat_pct'], 2)]; },
        'net' => fn(array $r): float => round($r['pay'] - $r['gwh'] - $r['ttr'] - $r['tmat'], 2)];
    $fields = STMT_EDIT_FIELDS;   // OFM steel cut from the contractor: its own column only on projects that use it
    if ($ofm) { $fields = []; foreach (STMT_EDIT_FIELDS as $k_ => $v_) { $fields[$k_] = $v_; if ($k_ === 'adv') $fields['ofm'] = 'OFM Steel (deducted)'; } }
    return ['fields' => $fields, 'figs' => ['wd', 'tax', 'ret', 'adv', 'ofm', 'esc'], 'auto' => ['stw', 'wht'], 'neg' => ['ret' => 1, 'adv' => 1, 'ofm' => 1, 'esc' => 1, 'stw' => 1, 'wht' => 1],
        'add' => 'st_rows_add', 'del' => 'st_rows_del', 'rows' => 'stmt_rows_rb', 'spec' => 'stmt_spec_rb',
        'pcts' => fn(array $PD, array $D): array => ['stw_pct' => doc_num($PD['stw_pct'] ?? 20) / 100, 'wht_pct' => doc_num($PD['wht_pct'] ?? 8) / 100],
        'calc' => function (array &$r): void { $r['gross'] = round($r['wd'] + $r['tax'], 2); $r['pay'] = round($r['gross'] - $r['ret'] - $r['adv'] - (float)($r['ofm'] ?? 0) - $r['esc'], 2);
            $r['_auto'] = ['stw' => round($r['tax'] * $r['stw_pct'], 2), 'wht' => round($r['pay'] * $r['wht_pct'], 2)]; },
        'net' => fn(array $r): float => round($r['pay'] - $r['stw'] - $r['wht'], 2)];
}
/** Common part of the editable statements: rows added [+] / deleted [-] (kept on the project, carried to later bills), figures typed on the sheet, worked-out columns. */
function stmt_rows_apply(array $rows, array $D, bool $withEdits, bool $keepRemoved, array $cfg): array
{
    $E = $withEdits ? (array)($D['st_edit'] ?? []) : [];
    $cur = (string)(int)($D['B']['id'] ?? 0); $PD = (array)($D['pj']['d'] ?? []); $PDel = []; $pc = ($cfg['pcts'])($PD, $D);
    if ($withEdits) {   // rows added / removed with [+] [-] on any sheet of this project: carried to that sheet and every later one
        $have = array_flip(array_column($rows, 'key'));
        foreach ((array)($PD[$cfg['del']] ?? []) as $k_ => $from) if (isset($have[(string)$from]) && (string)$k_ !== $cur) $PDel[(string)$k_] = true;
        $ins = [];
        foreach ((array)($PD[$cfg['add']] ?? []) as $m) {
            if (!is_array($m) || !isset($have[(string)($m['from'] ?? '')])) continue;   // added on a later bill: not on this sheet
            $x = ['key' => 'm' . preg_replace('/[^a-z0-9]/', '', (string)$m['id']), 'manual' => true, 'date' => (string)($m['date'] ?? ''), 'ref' => (string)($m['ref'] ?? ''), 'inv' => (string)($m['inv'] ?? '')] + $pc;
            foreach ($cfg['figs'] as $f) $x[$f] = (float)($m[$f] ?? 0);
            foreach ($cfg['auto'] as $f) $x['own_' . $f] = $m[$f] ?? null;
            $ins[(string)($m['after'] ?? '')][] = $x;
        }
        if ($ins) { $out = [];
            foreach ($rows as $r) { if ($r['key'] === $cur) { foreach ($ins[$cur] ?? [] as $x) $out[] = $x; }   // added above this bill's own line
                $out[] = $r; if ($r['key'] !== $cur) foreach ($ins[$r['key']] ?? [] as $x) $out[] = $x; }
            $rows = $out; }
    }
    foreach ($rows as &$r) {
        $e = (array)($E[$r['key']] ?? []);
        if (!empty($r['manual'])) foreach ($cfg['auto'] as $f) if ($r['own_' . $f] !== null) $e[$f] = (float)$r['own_' . $f];
        foreach (['date', 'ref', 'inv'] as $f) if (array_key_exists($f, $e)) $r[$f] = (string)$e[$f];
        foreach ($cfg['figs'] as $f) if (array_key_exists($f, $e)) $r[$f] = (float)$e[$f];
        ($cfg['calc'])($r);
        $figEdited = (bool)array_intersect($cfg['figs'], array_keys($e));
        foreach ($cfg['auto'] as $f) $r[$f] = array_key_exists($f, $e) ? (float)$e[$f] : (isset($r[$f . '_0']) && !$figEdited ? (float)$r[$f . '_0'] : $r['_auto'][$f]);
        $r['net'] = ($cfg['net'])($r);
        $r['del'] = (!empty($e['del']) || isset($PDel[$r['key']])) && $r['key'] !== $cur;   // whole line removed on the sheet page (never this bill's own line)
    } unset($r);
    return $keepRemoved ? $rows : array_values(array_filter($rows, fn($r) => !$r['del']));
}
/** The lines of the material Statement of Account: the material advance paid, the opening material memo (before the ERP), every material bill up to this one. */
function stmt_rows_mat(array $D, bool $withEdits = true, bool $keepRemoved = false): array
{
    $AI = round((float)($D['adv_issued'] ?? 0), 2); $rows = [];
    if ($AI > 0) $rows[] = ['key' => 'adv', 'date' => $D['adv_issue_date'] ?? '', 'ref' => 'Mat. Advance', 'inv' => 'paid', 'mat' => 0.0, 'tr' => 0.0, 'gst' => 0.0, 'adv' => -$AI, 'esc' => 0.0, 'gwh_pct' => 0.0, 'ttr_pct' => 0.0, 'tmat_pct' => 0.0];
    foreach ($D['srows'] as $r) $rows[] = $r;
    return stmt_rows_apply($rows, $D, $withEdits, $keepRemoved, stmt_cfg('mat'));
}
/** Statement of Account of a material bill (as the services one, with the material columns). */
function stmt_spec_mat(array $D): array
{
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d']; $rowsD = stmt_rows_mat($D);
    $sumOf = fn(string $k, ?callable $f = null) => array_sum(array_map(fn($r) => (float)$r[$k], $f ? array_filter($rowsD, $f) : $rowsD));
    $c = end($rowsD) ?: ['pay' => 0, 'gwh' => 0, 'ttr' => 0, 'tmat' => 0, 'net' => 0, 'gst' => 0, 'tr' => 0, 'mat' => 0, 'gwh_pct' => 0, 'ttr_pct' => 0, 'tmat_pct' => 0];
    $AI = -$sumOf('adv', fn($r) => $r['key'] === 'adv'); $rec = $sumOf('adv', fn($r) => $r['key'] !== 'adv');
    $cumInv = $sumOf('invv'); $cumPay = $sumOf('pay');
    $sum = [['A', 'Value of invoices with GST (material + transportation + GST)', $cumInv, ''], ['B', 'Deductions', null, 'H'],
            ['', $AI > 0 ? 'i) Material Advance — paid ' . rs($AI) . ', recovered ' . rs($rec) . ' (balance)' : 'i) Material Advance', $AI - $rec, ''],
            ['', 'ii) Cost effect of escalation / savings', -$sumOf('esc'), ''], ['C', 'Total Amount payable (A+B)', $cumPay, 'T'],
            ['D', 'Less: Amount paid upto last bill' . ($AI > 0 ? ' (incl. material advance)' : ''), -($cumPay - (float)$c['pay']), ''], ['E', 'Amount Payable (C-D)', $c['pay'], 'T'],
            ['F', 'Less: GST withheld — on GST Rs. ' . rs($c['gst']) . ' @ ' . doc_pct_label($c['gwh_pct']), -$c['gwh'], ''],
            ['G', 'Less: Tax on material + GST — on Rs. ' . rs($c['mat'] + $c['gst']) . ' @ ' . doc_pct_label($c['tmat_pct']), -$c['tmat'], ''],
            ['H', 'Less: Tax on transportation — on Rs. ' . rs($c['tr']) . ' @ ' . doc_pct_label($c['ttr_pct']), -$c['ttr'], ''], ['I', 'NET AMOUNT PAYABLE (E-F-G-H)', $c['net'], 'G']];
    foreach ((array)($D['st_lbl'] ?? []) as $i => $txt) if (isset($sum[(int)$i]) && trim((string)$txt) !== '') $sum[(int)$i][1] = (string)$txt;
    $sum = stmt_with_extras($sum, $D['extras'] ?? [], 4, 'included in ii) — this bill: ');
    $xE = array_sum(array_map(fn($r) => (float)($r['xesc'] ?? 0), $rowsD)); $xD = array_sum(array_map(fn($r) => (float)($r['xdeesc'] ?? 0), $rowsD));   // v2.65.3: escalation / de-escalation — shown here (information), never counted; not on the Payment Certificate
    if (abs($xE) > 0.5 || abs($xD) > 0.5) $sum[] = ['', 'For information (not counted above): Escalation to date ' . rs($xE) . ' · De-Escalation to date ' . rs($xD) . ' · this bill: escalation ' . rs((float)($c['xesc'] ?? 0)) . ', de-escalation ' . rs((float)($c['xdeesc'] ?? 0)), null, 'N'];
    $head = ['Date', 'R.B. #', 'Invoice #', 'Material', 'Transportation', 'GST', 'Invoice with GST', 'Material Advance', 'Adj. of Escalation / Savings', 'Amount Payable', 'GST withheld', 'Tax on material + GST', 'Tax on transport', 'Net Amount', 'Escalation (info only)', 'De-Esc. (info only)'];
    $rowsT = []; $tot = array_fill(3, 13, 0.0);
    foreach ($rowsD as $r) { $v = [$r['mat'], $r['tr'], $r['gst'], $r['invv'], -$r['adv'], -$r['esc'], $r['pay'], -$r['gwh'], -$r['tmat'], -$r['ttr'], $r['net'], (float)($r['xesc'] ?? 0), -(float)($r['xdeesc'] ?? 0)];
        $rowsT[] = array_merge([ds_date($r['date']), $r['ref'], (string)$r['inv']], $v); foreach ($v as $i => $x) $tot[$i + 3] += $x; }
    foreach ($tot as $k_ => $x_) $tot[$k_] = abs($x_) < 0.5 ? 0.0 : round($x_, 2);
    $ct = $D['contract'];
    return ['title' => 'Statement of Account — Material Supply', 'project' => (string)$P['name'], 'unit' => ds_unit($P), 'contractor' => (string)$D['supplier'], 'work' => 'Material Supply', 'summary' => $sum,
        'side' => array_merge(ds_award_side($ct, $D['rev'] ?? null, $cumInv, 'Material Supply Awarded:', 'Supplied Till Date:'), [['P.O #', ds_po_side((int)$D['B']['id'], $d)], ['W.H #', ds_wh_side((int)$D['B']['id'], $d)], ['A.T.C #', (string)($d['atc_no'] ?? '')]]),
        'pct' => ds_contract_total($D) > 0 ? $cumInv / ds_contract_total($D) : null,
        'tables' => ds_stmt_tables($D, $rowsD, adds_table($D['rev'] ?? [], '', false)), 'thead' => $head, 'trows' => $rowsT, 'ttotal' => array_merge(['Total', '', ''], array_values($tot)),
        'tw' => [15, 15, 20, 19, 19, 15, 19, 16, 17, 18, 16, 17, 16, 19, 15, 17], 'file' => 'Material_Statement_' . ds_unit($P) . '_' . $D['B']['bill_ref']];
}
/** The Material IPC follows the material Statement of Account (figures changed, rows added or deleted there). */
function stmt_ipc_link_mat(array $D): array
{
    if (empty($D['st_edit']) && empty($D['pj']['d']['mst_rows_add']) && empty($D['pj']['d']['mst_rows_del'])) return $D;
    $a = stmt_rows_mat($D, false); $b = stmt_rows_mat($D, true); $cur = (string)(int)$D['B']['id'];
    $S = function (array $rows, string $f, string $m = '') use ($cur): float { $s = 0.0;
        foreach ($rows as $r) { $isAdv = $r['key'] === 'adv';
            if ($m === 'advpaid') { if ($isAdv) $s -= (float)$r['adv']; continue; }
            if ($isAdv || ($m === 'prev' && $r['key'] === $cur) || ($m === 'cur' && $r['key'] !== $cur)) continue;
            $s += (float)$r[$f]; }
        return $s; };
    $d = fn(string $f, string $m = '') => $S($b, $f, $m) - $S($a, $f, $m);
    foreach (['mat' => 'mat', 'gst' => 'gst', 'tr' => 'tr', 'inv' => 'invv', 'adv' => 'adv', 'esc' => 'esc'] as $k => $f) $D['c'][$k] += $d($f);
    $D['paid_prev'] += $d('pay', 'prev'); $D['pay'] += $d('pay', 'cur'); $D['mat_adv'] += $d('adv', 'advpaid');
    return $D;
}
/** The IPC follows the Statement of Account: what is changed or removed there (work done, tax, retention, advance, adjustment, payable)
 *  is carried into the certificate, so both show the same figures. */
function stmt_ipc_link(array $D): array
{
    if (empty($D['st_edit']) && empty($D['pj']['d']['st_rows_add']) && empty($D['pj']['d']['st_rows_del'])) return $D;
    $a = stmt_rows_rb($D, false); $b = stmt_rows_rb($D, true); $cur = (string)(int)$D['B']['id'];
    $S = function (array $rows, string $f, string $m = '') use ($cur): float { $s = 0.0;
        foreach ($rows as $r) { $isAdv = $r['key'] === 'adv';
            if ($m === 'advpaid') { if ($isAdv) $s -= (float)$r['adv']; continue; }
            if ($isAdv || ($m === 'prev' && $r['key'] === $cur) || ($m === 'cur' && $r['key'] !== $cur)) continue;
            $s += (float)$r[$f]; }
        return $s; };
    $d = fn(string $f, string $m = '') => $S($b, $f, $m) - $S($a, $f, $m);
    foreach (['cum_wd' => 'wd', 'cum_tax' => 'tax', 'cum_gross' => 'gross', 'cum_ret' => 'ret', 'cum_adv' => 'adv', 'cum_ofm' => 'ofm', 'cum_esc' => 'esc'] as $k => $f) $D[$k] = (float)($D[$k] ?? 0) + $d($f);
    $D['paid_prev'] += $d('pay', 'prev'); $D['cur']['pay'] = (float)$D['cur']['pay'] + $d('pay', 'cur');
    $D['adv_paid_delta'] = $d('adv', 'advpaid');
    return $D;
}
function stmt_spec_rb(array $D): array
{
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d']; $st = $d['st_name'];
    $rowsD = stmt_rows_rb($D);
    $sumOf = fn(string $k, ?callable $f = null) => array_sum(array_map(fn($r) => (float)$r[$k], $f ? array_filter($rowsD, $f) : $rowsD));
    $c = end($rowsD) ?: ['pay' => 0, 'wht' => 0, 'stw' => 0, 'tax' => 0, 'net' => 0, 'wht_pct' => 0, 'stw_pct' => 0];   // this bill = the last line
    $AI = -$sumOf('adv', fn($r) => $r['key'] === 'adv');   // advance paid (its own line)
    $rec = $sumOf('adv', fn($r) => $r['key'] !== 'adv');    // recovered
    $cumGross = $sumOf('gross'); $cumPay = $sumOf('pay');
    $sum = [['A', 'Gross value of work done', $cumGross, ''], ['B', 'Deductions', null, 'H'], ['', 'i) Retention Money @ 5%', -$sumOf('ret'), ''],
            ['', $AI > 0 ? 'ii) Mobilization Advance — paid ' . rs($AI) . ', recovered ' . rs($rec) . ' (balance)' : 'ii) Mobilization Advance', $AI - $rec, ''],
            ['', 'iii) Cost effect of escalation / savings', -$sumOf('esc'), ''], ['C', 'Total Amount payable (A+B)', $cumPay, 'T'], ['D', 'Less: Amount paid upto last running bill' . ($AI > 0 ? ' (incl. mobilization advance)' : ''), -($cumPay - (float)$c['pay']), ''],
            ['E', 'Amount Payable (C-D)', $c['pay'], 'T'], ['F', 'Less: Withholding tax on amount payable — on Rs. ' . rs($c['pay']) . ' @ ' . doc_pct_label($c['wht_pct']), -$c['wht'], ''],
            ['G', 'Less: ' . $st . ' withheld — on ' . $st . ' Rs. ' . rs($c['tax']) . ' @ ' . doc_pct_label($c['stw_pct']), -$c['stw'], ''], ['H', 'NET AMOUNT PAYABLE (E-F-G)', $c['net'], 'G']];
    $ofmOn = !empty($D['ofm_on']);   // OFM steel bought by TCF and cut from the contractor (after tax, like the advance)
    if ($ofmOn) array_splice($sum, 5, 0, [['', 'iv) OFM steel issued by TCF (cost deducted)', -$sumOf('ofm'), '']]);
    foreach ((array)($D['st_lbl'] ?? []) as $i => $txt) if (isset($sum[(int)$i]) && trim((string)$txt) !== '') $sum[(int)$i][1] = (string)$txt;   // own wording typed on the sheet page
    $sum = stmt_with_extras($sum, $D['extras'] ?? [], $ofmOn ? 6 : 5, 'included in iii) — this bill: ');
    foreach (st_cert_lines($D['st'] ?? null) as $l_) $sum[] = $l_;   // v2.65.0 sales tax of this bill
    $head = ['Date', 'R.B. #', 'Invoice #', 'Value of work done', $st . ' ' . doc_pct_label($pj['st_pct']), 'Net value with ' . $st, 'Retention Money 5%', 'Mobilization Advance', 'Adj. of Escalation / Savings', 'Amount Payable', $st . ' withheld', 'Withholding Tax', 'Net Amount'];
    if ($ofmOn) array_splice($head, 8, 0, ['OFM Steel (deducted)']);
    $rowsT = []; $tot = array_fill(3, $ofmOn ? 11 : 10, 0.0);
    foreach ($rowsD as $r) { $v = $ofmOn ? [$r['wd'], $r['tax'], $r['gross'], -$r['ret'], -$r['adv'], -$r['ofm'], -$r['esc'], $r['pay'], -$r['stw'], -$r['wht'], $r['net']]
                                   : [$r['wd'], $r['tax'], $r['gross'], -$r['ret'], -$r['adv'], -$r['esc'], $r['pay'], -$r['stw'], -$r['wht'], $r['net']];
        $rowsT[] = array_merge([ds_date($r['date']), $r['ref'], (string)$r['inv']], $v); foreach ($v as $i => $x) $tot[$i + 3] += $x; }
    foreach ($tot as $k_ => $x_) $tot[$k_] = abs($x_) < 0.5 ? 0.0 : round($x_, 2);   // no "(0)" from rounding
    return ['title' => 'Statement of Account', 'project' => (string)$P['name'], 'unit' => ds_unit($P), 'contractor' => (string)$P['contractor_name'], 'work' => 'Civil Work', 'summary' => $sum,
        'side' => array_merge(ds_award_side($pj['contract_total'], $D['rev'] ?? null, $cumGross, 'Awarded Amount:', 'Work Done Till Date:'), [['P.O #', ds_po_side((int)$D['B']['id'], $d)], ['W.H #', ds_wh_side((int)$D['B']['id'], $d)], ['A.T.C #', (string)($d['atc_no'] ?? '')]]),
        'pct' => ds_contract_total($D) > 0 ? $cumGross / ds_contract_total($D) : null,
        'tables' => ds_stmt_tables($D, $rowsD, adds_table($D['rev'] ?? [], $st, true)), 'thead' => $head, 'trows' => $rowsT, 'ttotal' => array_merge(['Total', '', ''], array_values($tot)),
        'file' => 'Statement_' . ds_unit($P) . '_' . $D['B']['bill_ref']];
}
/** Statement of Account of the Mobilization advance or of a Retention bill (a short one). */
function stmt_spec_simple(array $D): array
{
    $pj = $D['pj']; $P = $pj['P']; $d = $pj['d']; $isAdv = $D['kind'] === 'adv';
    $sum = $isAdv
        ? [['A', 'Total Amount of Contract', $pj['contract_total'], ''], ['B', 'Mobilization Advance ' . doc_pct_label(round($D['adv_pct'], 4)) . ' of contract', $D['this'], 'T']]
        : [['A', 'Retention money held (5% of work done)', $D['held'], ''], ['B', 'Less: Retention released up to last bill', -$D['prev'], ''], ['C', 'Retention released with this bill', $D['this'], 'T'], ['', 'Retention still held', $D['balance'], 'N']];
    $ex = $D['extras'] ?? [];
    if ($ex) { $sum = stmt_with_extras($sum, $ex, count($sum), ''); if (abs($D['adj'] ?? 0) > 0.004) $sum[] = ['', 'Amount payable with the lines above', $D['pay'], 'T']; }
    $sum[] = [$isAdv ? 'C' : 'D', 'Less: Withholding tax — on Rs. ' . rs($D['pay']) . ' @ ' . doc_pct_label($D['wht_pct']), -$D['wht'], ''];
    $sum[] = [$isAdv ? 'D' : 'E', 'NET AMOUNT PAYABLE', $D['net'], 'G'];
    $ref = $isAdv ? 'Mobilization_Advance' : $D['B']['bill_ref'];
    return ['title' => 'Statement of Account', 'project' => (string)$P['name'], 'unit' => ds_unit($P), 'contractor' => (string)$P['contractor_name'], 'work' => $isAdv ? 'Mobilization Advance' : 'Retention Money', 'summary' => $sum,
        'side' => [['Awarded Amount:', $isAdv ? $pj['contract_total'] : ds_contract_total($D)], ['P.O #', $isAdv ? (string)($d['po_no'] ?? '') : ds_po_side((int)$D['B']['id'], $d)], ['W.H #', $isAdv ? (string)($d['wh_no'] ?? '') : ds_wh_side((int)$D['B']['id'], $d)], ['A.T.C #', (string)($d['atc_no'] ?? '')]], 'pct' => null,
        'thead' => [], 'trows' => [], 'ttotal' => [], 'file' => 'Statement_' . ds_unit($P) . '_' . $ref];
}

/** Small tables printed under a Statement of Account: the P.O's of the bills on it, the contract additions, and (material) what was supplied. */
function ds_stmt_tables(array $D, array $rowsD, ?array ...$more): array
{
    $ids = []; $refs = [];
    foreach ($rowsD as $r) if (ctype_digit((string)$r['key'])) { $ids[] = (int)$r['key']; $refs[(int)$r['key']] = (string)$r['ref']; }
    $pm = bill_pos_map($ids); $pos = []; foreach ($ids as $i) foreach ($pm[$i] ?? [] as $p) $pos[] = $p;
    return array_values(array_filter(array_merge([po_table($pos, $refs)], $more)));
}
/** Puts the lines added on the IPC into a statement summary at position $at (add shown +, deduct shown in brackets, information as typed). */
function stmt_with_extras(array $sum, array $extras, int $at, string $prefix): array
{
    $ins = [];
    foreach ($extras as $x) { $v = $x['effect'] === 'deduct' ? -$x['amount'] : ($x['effect'] === 'info' && !$x['amount'] ? null : $x['amount']);
        $ins[] = ['', $prefix . $x['label'], $v, 'N']; }
    array_splice($sum, $at, 0, $ins);
    return $sum;
}

/* ---------------------------------------------------------------- wording changed and lines added on the sheet page */
/** A steady key for every standard IPC line (section + its standard wording without figures), so a changed wording stays with its line. */
function ipc_line_keys(array $lines): array
{
    $keys = []; $sec = ''; $seen = [];
    foreach ($lines as $l) {
        $a = trim((string)$l[0], ' .');
        if ($a !== '' && !preg_match('/^(i{1,3}|iv|v|vi)$/i', $a)) $sec = strtoupper($a);
        $k = $sec . '|' . preg_replace('/[^a-z]/', '', strtolower((string)$l[1]));
        if (isset($seen[$k])) { $seen[$k]++; $k .= '#' . $seen[$k]; } else $seen[$k] = 1;
        $keys[] = $k;
    }
    return $keys;
}
/**
 * Applies what the user changed on the sheet page to an IPC: own wording of a line ($bd['ipc_lbl'][key]), the added lines ($extras),
 * and own opening / payment sentences. The totals printed on the certificate follow the added lines; the amount payable already includes them.
 * $S['base'] lists the standard lines for the edit form.
 */
function ipc_apply_edits(array $S, array $bd, array $extras): array
{
    $L = $S['lines']; $keys = ipc_line_keys($L); $lbl = (array)($bd['ipc_lbl'] ?? []); $S['base'] = [];
    foreach ($L as $i => $l) {
        $S['base'][] = ['key' => $keys[$i], 'a' => $l[0], 'label' => $l[1], 'v' => $l[2], 'f' => $l[3]];
        $own = trim((string)($lbl[$keys[$i]] ?? ''));
        $L[$i] = [$l[0], ($own !== '' ? $own : $l[1]) . ($l[4] ?? ''), $l[2], $l[3]];
    }
    /* amounts typed on the certificate (print only): the totals and the Amount Payable follow, unless typed too */
    $amt = (array)($bd['ipc_amt'] ?? []);
    if ($amt) {
        $re = !empty($S['recalc']); $gs = 0.0; $hSeen = false; $addTd = 0.0; $dedTd = 0.0; $dedDone = false; $tOld = [];
        foreach ($L as $i => $l) {
            $f = $l[3]; $has = array_key_exists($keys[$i], $amt); $old = $l[2];
            if ($f === 'H') { $hSeen = true; $gs = 0.0; continue; }
            if ($f !== 'T' && $f !== 'G' && preg_match('/^[A-H]\.?$/', trim((string)$l[0]))) $gs = 0.0;   // a new section (A, B, C ...)
            if ($f === 'T') {
                $new = $has ? (float)$amt[$keys[$i]] : ($re ? (float)$old + ($hSeen ? -$gs : $gs) : (float)$old);
                $d = $new - (float)$old; $tOld[] = [(float)$old, $new]; $L[$i][2] = $new; $gs = 0.0;
                if (!$hSeen) $addTd = $d; elseif (!$dedDone) { $dedTd = $d; $dedDone = true; }
                continue;
            }
            if ($f === 'G') { $L[$i][2] = $has ? (float)$amt[$keys[$i]] : ($re ? (float)$old + $addTd + $dedTd : (float)$old); continue; }
            if ($has) { if ($f !== 'N') $gs += (float)$amt[$keys[$i]] - (float)($old ?? 0); $L[$i][2] = (float)$amt[$keys[$i]]; }   // v2.65.1: an information line (escalation / de-escalation, sales tax ...) prints the figure typed but never changes the totals or the Amount Payable
        }
        foreach ($L as $l) if ($l[3] === 'G' && $l[2] !== null) $S['payable'] = (float)$l[2];
        if ($re) {   // the box on the right follows the totals
            foreach ($S['side'] as $j => [$sl, $sv]) if (is_numeric($sv)) foreach ($tOld as [$o, $n]) if (abs((float)$sv - $o) < 0.5) { $S['side'][$j][1] = $n; break; }
            ipc_side_follow($S);
        }
    }
    foreach ($L as $i => $l) $S['base'][$i]['vp'] = $l[2];   // as printed (before the added lines)
    $h = null; foreach ($L as $i => $l) if ($l[3] === 'H') { $h = $i; break; }
    $addT = null; $dedT = null; $g = null;
    foreach ($L as $i => $l) { if ($l[3] === 'T' && $h !== null && $i < $h) $addT = $i; if ($l[3] === 'T' && $h !== null && $i > $h && $dedT === null) $dedT = $i; if ($l[3] === 'G') $g = $i; }
    $ins = [];
    foreach ($extras as $x) {
        if ($x['effect'] === 'add' && $addT !== null) $L[$addT][2] += $x['amount'];
        if ($x['effect'] === 'deduct' && $dedT !== null) $L[$dedT][2] -= $x['amount'];
        $pos = null;
        if ($x['after'] !== '') { $j = array_search($x['after'], $keys, true); if ($j !== false) $pos = $j + 1; }
        if ($pos === null) $pos = $x['effect'] === 'add' && $addT !== null ? $addT : ($x['effect'] === 'deduct' && $dedT !== null ? $dedT : ($g ?? count($L)));
        $ins[$pos][] = ['', $x['label'], $x['effect'] === 'info' && !$x['amount'] ? null : $x['amount'], 'X'];
    }
    $out = [];
    for ($i = 0, $n = count($L); $i <= $n; $i++) { foreach ($ins[$i] ?? [] as $x) $out[] = $x; if ($i < $n) $out[] = $L[$i]; }
    $S['lines'] = $out;
    if (trim((string)($bd['ipc_intro'] ?? '')) !== '') $S['intro'] = trim((string)$bd['ipc_intro']);
    if (trim((string)($bd['ipc_pay_note'] ?? '')) !== '') $S['pay_note'] = trim((string)$bd['ipc_pay_note']);
    return $S;
}
/** Remaining Amount and % of Work done follow the first two figures of the box on the right. */
function ipc_side_follow(array &$S, array $own = []): void
{
    $sd = $S['side']; if (count($sd) < 2 || !is_numeric($sd[0][1]) || !is_numeric($sd[1][1])) return;
    foreach ($sd as $j => [$sl, $sv]) if (str_starts_with((string)$sl, 'Remaining') && !array_key_exists($sl, $own)) $S['side'][$j][1] = (float)$sd[0][1] - (float)$sd[1][1];
    if ($S['pct'] !== null) $S['pct'] = (float)$sd[0][1] > 0 ? (float)$sd[1][1] / (float)$sd[0][1] : null;
}
/** Header, Project, Subject, Bill, Contractor, the box on the right and the signatures typed for this certificate. */
const IPC_TXT = ['project0' => 'Project', 'project1' => 'Project (2nd line)', 'subject' => 'Subject', 'bill' => 'Bill', 'contractor' => 'Contractor'];
function ipc_apply_own(array $S, array $bd): array
{
    $S['orig'] = ['head' => $S['head'], 'side' => $S['side'], 'signs' => $S['signs'], 'txt' => ['project0' => $S['project'][0], 'project1' => $S['project'][1], 'subject' => $S['subject'], 'bill' => $S['bill'], 'contractor' => $S['contractor']]];
    $hd = (array)($bd['ipc_head'] ?? []); foreach ($S['head'] as $i => [$l, $v]) if (isset($hd[$l])) $S['head'][$i][1] = (string)$hd[$l];
    $tx = (array)($bd['ipc_txt'] ?? []);
    if (isset($tx['project0'])) $S['project'][0] = (string)$tx['project0']; if (isset($tx['project1'])) $S['project'][1] = (string)$tx['project1'];
    foreach (['subject', 'bill'] as $f) if (isset($tx[$f])) $S[$f] = (string)$tx[$f];
    if (isset($tx['contractor'])) { $S['contractor'] = (string)$tx['contractor']; if ($S['payee'] === $S['orig']['txt']['contractor']) $S['payee'] = $S['contractor']; }
    $sd = (array)($bd['ipc_side'] ?? []);
    if ($sd) { foreach ($S['side'] as $j => [$l, $v]) if (array_key_exists($l, $sd)) $S['side'][$j][1] = (float)$sd[$l]; ipc_side_follow($S, $sd); }
    $sg = (array)($bd['ipc_signs'] ?? []); foreach ($S['signs'] as $j => $l) if (isset($sg[$j])) $S['signs'][$j] = (string)$sg[$j];
    return $S;
}
/** R&M bill status from the sheet page: Admin, or Section E (Ammad) once the bill is received at Head Office (receiving / with accounts is Section C). */
function rm_can_status(array $B): bool
{
    if (is_admin()) return true;
    return role() === 'section_e' && (!empty($B['ho_receiving_date']) || !empty($B['handover_date']) || !empty($B['submission_date']) || !empty($B['payment_date']));
}
const IPC_INTRO = 'In accordance with the mutually agreed mode of payment for the construction of above-mentioned project, payment as under:';
function ipc_pay_note(array $S): string { return $S['pay_note'] ?? ('Kindly make payment in the name of ' . $S['payee'] . '; also please deduct govt taxes.'); }

/* ---------------------------------------------------------------- on-screen preview (same lines as the PDF) */
function doc_money($v): string { if ($v === null || $v === '') return ''; $v = (float)$v; return $v < 0 ? '(' . number_format(abs($v)) . ')' : number_format($v); }
/** The breakup table of an R&M IPC (Civil / External / Electrical / Plumbing: amount, tax, with tax) inside the IPC lines (preview). */
function ipc_brk_html(array $S): string
{
    if (empty($S['breakup'])) return ''; $B = $S['breakup'];
    $h = '<tr><td></td><td colspan="3" style="padding:6px 0"><table style="width:100%;font-size:12px;border-collapse:collapse"><tr class="muted">'; foreach ($B['head'] as $i => $t) $h .= '<td' . ($i ? ' style="text-align:right"' : '') . '>' . h($t) . '</td>'; $h .= '</tr>';
    foreach (array_merge($B['rows'], [$B['total']]) as $j => $r) { $tot = $j === count($B['rows']);
        $h .= '<tr style="' . ($tot ? 'font-weight:700;border-top:1px solid #ccc' : '') . '"><td>' . h(trim($r[0] . '  ' . $r[1])) . '</td><td class="mono" style="text-align:right">' . doc_money($r[2]) . '</td><td class="mono" style="text-align:right">' . doc_money($r[3]) . '</td><td class="mono" style="text-align:right">' . doc_money($r[4]) . '</td></tr>'; }
    return $h . '</table></td></tr>';
}
function ipc_html(array $S): string
{
    $h = '<div class="panel" style="padding:18px 22px;max-width:900px"><div style="text-align:center;font-weight:700;letter-spacing:.5px;margin-bottom:10px">' . h($S['title']) . '</div><div style="display:flex;justify-content:space-between;gap:20px;font-size:12px"><div>CFO<br>The Citizens Foundation<br>Plot #20, Sector 14<br>Korangi Industrial Zone<br>Karachi</div><table style="font-size:12px">';
    foreach ($S['head'] as [$l, $v]) $h .= '<tr><td style="text-align:right;padding-right:8px" class="muted">' . h($l) . '</td><td><b>' . h($v) . '</b></td></tr>';
    $h .= '</table></div><div style="display:flex;justify-content:space-between;gap:20px;font-size:12.5px;margin-top:12px"><table style="font-size:12.5px"><tr><td class="muted" style="padding-right:10px">Project:</td><td><b>' . h($S['project'][0]) . '</b><br>' . h($S['project'][1]) . '</td></tr><tr><td class="muted">Subject:</td><td>' . h($S['subject']) . '</td></tr><tr><td class="muted">Bill:</td><td><b>' . h($S['bill']) . '</b></td></tr><tr><td class="muted">Contractor:</td><td><b>' . h($S['contractor']) . '</b></td></tr></table><table style="font-size:12px">';
    foreach ($S['side'] as [$l, $v]) $h .= '<tr><td style="text-align:right;padding-right:8px" class="muted">' . h($l) . '</td><td class="mono" style="text-align:right">' . doc_money($v) . '</td></tr>';
    if ($S['pct'] !== null) $h .= '<tr><td style="text-align:right;padding-right:8px" class="muted">% of Work done</td><td class="mono" style="text-align:right">' . number_format($S['pct'] * 100, 1) . '%</td></tr>';
    $h .= '</table></div>' . (!empty($S['mtable']) ? doc_tables_html([$S['mtable']]) : '') . '<p style="font-size:12px;margin:12px 0 0">' . h($S['intro'] ?? IPC_INTRO) . '</p><table class="ledger" style="margin-top:8px"><tbody>';
    foreach ($S['lines'] as [$a, $t, $v, $f]) { if ($f === 'BRK') { $h .= ipc_brk_html($S); continue; } $b = in_array($f, ['T', 'G', 'H'], true);
        $h .= '<tr' . ($f === 'G' ? ' class="total"' : '') . '><td style="width:40px">' . ($b ? '<b>' : '') . h($a) . ($b ? '</b>' : '') . '</td><td>' . ($b ? '<b>' : '') . h($t) . ($b ? '</b>' : '') . '</td><td style="width:36px" class="muted">' . ($v === null ? '' : 'Rs.') . '</td><td class="num" style="width:150px">' . ($b ? '<b>' : '') . doc_money($v) . ($b ? '</b>' : '') . '</td></tr>'; }
    $h .= '</tbody></table><p style="font-size:12.5px;margin:12px 0 2px"><b>RUPEES:</b> ' . h(amount_words((float)$S['payable'])) . ' <span class="muted">(Inclusive of govt. tax)</span></p><p style="font-size:12.5px;margin:2px 0">' . (isset($S['pay_note']) ? h($S['pay_note']) : 'Kindly make payment in the name of <b>' . h($S['payee']) . '</b>; also please deduct govt taxes.') . '</p>' . (!empty($S['formula']) ? '<p class="muted" style="font-size:11.5px;margin:8px 0 0">' . h($S['formula']) . '</p>' : '') . '</div>';
    return $h;
}
function stmt_html(array $S): string
{
    $h = '<div class="panel" style="padding:18px 22px"><div style="text-align:center"><b>The Citizens Foundation</b><br>' . h($S['project']) . ' · Unit I.D ' . h($S['unit']) . '<br><b>' . h($S['title']) . '</b></div><div style="display:flex;justify-content:space-between;gap:24px;margin-top:10px;flex-wrap:wrap"><table class="ledger" style="max-width:640px"><tbody>';
    foreach ($S['summary'] as [$a, $t, $v, $f]) { $b = in_array($f, ['T', 'G', 'H'], true);
        $h .= '<tr' . ($f === 'G' ? ' class="total"' : '') . '><td style="width:30px">' . ($b ? '<b>' : '') . h($a) . ($b ? '</b>' : '') . '</td><td>' . ($b ? '<b>' : '') . h($t) . ($b ? '</b>' : '') . '</td><td class="num" style="width:140px">' . ($b ? '<b>' : '') . doc_money($v) . ($b ? '</b>' : '') . '</td></tr>'; }
    $h .= '</tbody></table><table style="font-size:12px;align-self:flex-start">';
    foreach ($S['side'] as [$l, $v]) $h .= '<tr><td style="text-align:right;padding-right:8px" class="muted">' . h($l) . '</td><td class="mono" style="text-align:right">' . (is_string($v) ? h($v) : doc_money($v)) . '</td></tr>';
    if ($S['pct'] !== null) $h .= '<tr><td style="text-align:right;padding-right:8px" class="muted">Work done</td><td class="mono" style="text-align:right">' . number_format($S['pct'] * 100, 1) . '%</td></tr>';
    $h .= '</table></div>';
    if ($S['trows']) { $h .= '<p style="margin:14px 0 6px"><b>' . h($S['contractor']) . '</b> · ' . h($S['work']) . '</p><div class="scrollx"><table class="ledger"><thead><tr>';
        foreach ($S['thead'] as $i => $t) $h .= '<th' . ($i > 2 ? ' class="num"' : '') . '>' . h($t) . '</th>';
        $h .= '</tr></thead><tbody>';
        foreach ($S['trows'] as $r) { $h .= '<tr>'; foreach ($r as $i => $v) $h .= $i > 2 ? '<td class="num">' . doc_money($v) . '</td>' : '<td>' . h($v) . '</td>'; $h .= '</tr>'; }
        $h .= '<tr class="total">'; foreach ($S['ttotal'] as $i => $v) $h .= $i > 2 ? '<td class="num">' . doc_money($v) . '</td>' : '<td>' . h($v) . '</td>'; $h .= '</tr></tbody></table></div>'; }
    if (!empty($S['tables'])) $h .= doc_tables_html($S['tables']);
    return $h . '</div>';
}
