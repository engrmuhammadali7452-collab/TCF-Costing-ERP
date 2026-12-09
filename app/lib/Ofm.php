<?php
/**
 * OFM material on School Building R&M projects (v2.66.0).
 *  - Naveed (D), Inam (A) and Admin record OFM material issued to an awarded project (paint, steel …): supplier, DC No., quantity, value.
 *  - The supplier is paid through the project's OFM bill (bill type 'ofm'), as before.
 *  - Ammad (E) deducts the OFM from the contractor's running / final bill (maint_bills.ofm_deduct, after tax). Suggested amount =
 *    paid to the supplier (else the supplier's bill, else the issued value) minus what earlier bills already deducted. He may deduct less (with a note).
 *  - Log book: paid to supplier vs recovered from contractors, per project.
 * Entries are never deleted: an issue is cancelled with a reason.
 */
declare(strict_types=1);

const OFM_ROLES = ['admin', 'section_a', 'section_d'];   // Inam, Naveed (+ Admin)
const OFM_MATERIALS = ['Paint', 'Steel', 'Tiles', 'Sanitary fittings', 'Electrical fittings', 'Doors / windows', 'Other'];
const OFM_UNITS = ['Gallon', 'Litre', 'Drum', 'Kg', 'Ton', 'Bag', 'Sq.ft', 'No.', 'Set', 'Lot'];

/** true once migration 066 has been run. Before that, everything works as before (no OFM). */
function ofm_ready(): bool
{
    static $ok = null;
    if ($ok === null) $ok = (int)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'maint_bills' AND COLUMN_NAME = 'ofm_deduct'") === 1
        && (int)val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'maint_ofm'") === 1;
    return $ok;
}
/** SQL for the OFM deducted on a maint_bills row ('0' before migration 066). */
function ofm_col(string $alias = ''): string { return ofm_ready() ? 'IFNULL(' . $alias . 'ofm_deduct,0)' : '0'; }
function ofm_can_issue(): bool { return ofm_ready() && in_array(role(), OFM_ROLES, true); }

/** OFM position of R&M projects: [project id => ledger]. Only projects with an OFM issue, an OFM bill or an OFM deduction appear. $pids null = all projects. */
function ofm_ledgers(?array $pids = null): array
{
    if (!ofm_ready()) return [];
    $w = $pids === null ? '' : ($pids ? ' AND maint_project_id IN (' . implode(',', array_map('intval', $pids)) . ')' : ' AND 1 = 0');
    $L = []; $FIN = [];
    $new = fn() => ['issues' => [], 'issued' => 0.0, 'mat' => [], 'sup' => [], 'sup_billed' => 0.0, 'sup_paid' => 0.0, 'deds' => [], 'rec' => 0.0, 'final' => null];
    foreach (rows("SELECT o.*, u.full_name byname, c.full_name cname FROM maint_ofm o LEFT JOIN users u ON u.id = o.created_by LEFT JOIN users c ON c.id = o.cancelled_by WHERE 1 = 1" . str_replace('maint_project_id', 'o.maint_project_id', $w) . ' ORDER BY o.issue_date, o.id') as $o) {
        $p = (int)$o['maint_project_id']; $L[$p] ??= $new(); $L[$p]['issues'][] = $o;
        if ($o['status'] === 'active') { $L[$p]['issued'] += (float)$o['value']; $L[$p]['mat'][trim($o['material'] . ($o['supplier'] ? ' – ' . $o['supplier'] : ''))] = true; }
    }
    foreach (rows("SELECT id, maint_project_id, bill_type, bill_ref, erp_no, supplier_name, total_amount, payment_date, stage, invoice_date, ofm_deduct, ofm_note FROM maint_bills
                   WHERE stage IS NOT NULL AND (bill_type IN ('ofm', 'final') OR IFNULL(ofm_deduct, 0) <> 0)" . $w . ' ORDER BY id') as $b) {
        $p = (int)$b['maint_project_id'];
        if ($b['bill_type'] === 'ofm') { $L[$p] ??= $new(); $L[$p]['sup'][] = $b; $L[$p]['sup_billed'] += (float)$b['total_amount']; if ($b['payment_date']) $L[$p]['sup_paid'] += (float)$b['total_amount'];
            if ($b['supplier_name']) $L[$p]['mat']['OFM – ' . $b['supplier_name']] ??= true; }
        if ((float)$b['ofm_deduct'] != 0) { $L[$p] ??= $new(); $L[$p]['deds'][] = $b; $L[$p]['rec'] += (float)$b['ofm_deduct']; }
        if ($b['bill_type'] === 'final') $FIN[$p] = $b;
    }
    foreach ($L as $p => &$x) {
        $x['final'] = $FIN[$p] ?? null;
        // amount to recover from the contractor: what was paid to the supplier; until then the supplier's bill; until then the issued value
        if ($x['sup_paid'] > 0) { $x['basis'] = $x['sup_paid']; $x['basis_src'] = 'paid to supplier'; }
        elseif ($x['sup_billed'] > 0) { $x['basis'] = $x['sup_billed']; $x['basis_src'] = 'supplier bill (not paid yet)'; }
        else { $x['basis'] = $x['issued']; $x['basis_src'] = 'issued value (supplier bill not in ERP)'; }
        $x['bal'] = round($x['basis'] - $x['rec'], 2);
        $x['sup_state'] = !$x['sup'] ? 'nobill' : ($x['sup_billed'] > $x['sup_paid'] + 0.5 ? 'unpaid' : ($x['sup_billed'] > 0 ? 'paid' : 'zero'));
        if ($x['basis'] <= 0 && $x['rec'] <= 0) $x['st'] = 'novalue';
        elseif ($x['bal'] > 0.5) $x['st'] = $x['final'] ? 'short' : 'pending';
        elseif ($x['bal'] < -0.5) $x['st'] = 'over';
        else $x['st'] = 'done';
        $x['label'] = implode(', ', array_keys($x['mat'])) ?: 'OFM material';
    } unset($x);
    return $L;
}
function ofm_ledger(int $pid): ?array { return ofm_ledgers([$pid])[$pid] ?? null; }
const OFM_ST = ['pending' => ['Recovery pending', '#B05E05', '#FEF4E6'], 'short' => ['Final bill done — not fully recovered', '#B0281A', '#FBECE9'], 'over' => ['Recovered more than paid', '#245A80', '#E4EEF6'],
                'done' => ['Recovered in full', '#0B6B37', '#E3F2EA'], 'novalue' => ['No amount yet', '#4F5B55', '#EEF1EF']];

/** Suggested OFM deduction for a contractor bill: the balance still to recover, leaving out what this bill itself already deducts. */
function ofm_suggest(array $x, ?array $bill): float
{
    $own = $bill ? (float)($bill['ofm_deduct'] ?? 0) : 0.0;
    return max(0.0, round($x['basis'] - ($x['rec'] - $own), 2));
}

/** The box shown on an R&M bill / IPC screen: OFM position and warnings. $bill = the contractor bill being worked on (or null). */
function ofm_box_html(int $pid, ?array $bill): string
{
    $x = ofm_ledger($pid); if (!$x) return '';
    $sug = ofm_suggest($x, $bill); $own = $bill ? (float)($bill['ofm_deduct'] ?? 0) : 0.0; $isFinal = $bill && $bill['bill_type'] === 'final';
    $warn = [];
    if ($x['sup_state'] === 'nobill') $warn[] = 'The OFM supplier\'s bill is <b>not in the ERP yet</b> — the amount below is the issued value entered by Naveed / Inam. Check it before deducting.';
    elseif ($x['sup_state'] === 'unpaid') $warn[] = 'The OFM supplier\'s bill is in the ERP but <b>not paid yet</b> — the amount below is the supplier\'s bill.';
    elseif ($x['sup_state'] === 'zero') $warn[] = 'The OFM supplier\'s bill is in the ERP with <b>amount 0</b> — enter the supplier\'s amount on the OFM bill.';
    if ($bill && abs($own - $sug) > 0.5) $warn[] = 'This bill deducts <b>Rs ' . number_format($own) . '</b>; the balance to recover is <b>Rs ' . number_format($sug) . '</b>' . ($own < $sug ? ' — please give the reason in "OFM note"' : '') . '.';
    if ($isFinal && $x['bal'] > 0.5) $warn[] = '<b>Final bill:</b> Rs ' . number_format($x['bal']) . ' of OFM is still not recovered from the contractor.';
    $c = $warn ? 'background:#FBECE9;border:2px solid #E5B2AA' : 'background:#EAF5EE;border:1px solid #BFE0CC';
    $h = '<div style="' . $c . ';border-radius:10px;padding:10px 14px;margin:0 0 12px;font-size:13px"><div style="font-weight:700;margin-bottom:4px">OFM material on this project: ' . h($x['label']) . '</div>'
       . '<div>Issued value <b>Rs ' . number_format($x['issued']) . '</b> · Supplier billed <b>Rs ' . number_format($x['sup_billed']) . '</b> · Paid to supplier <b>Rs ' . number_format($x['sup_paid']) . '</b> · '
       . 'Recovered from contractor bills <b>Rs ' . number_format($x['rec']) . '</b> · <b style="color:' . ($x['bal'] > 0.5 ? '#B0281A' : '#0B6B37') . '">Balance Rs ' . number_format($x['bal']) . '</b> <span class="muted">(based on ' . h($x['basis_src']) . ')</span></div>';
    if ($bill && in_array($bill['bill_type'], ['running', 'final'], true)) $h .= '<div style="margin-top:4px">Suggested OFM deduction on this bill: <b>Rs ' . number_format($sug) . '</b> (after tax, shown on the IPC as "OFM material recovered").</div>';
    foreach ($warn as $w_) $h .= '<div style="margin-top:4px;color:#B0281A">⚠ ' . $w_ . '</div>';
    return $h . '</div>';
}
