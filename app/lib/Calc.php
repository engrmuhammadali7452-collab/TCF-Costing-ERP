<?php
/**
 * Business rules shared by every module.
 * Everything here mirrors a formula that exists in the Excel workbook.
 */
declare(strict_types=1);

const STAGES = ['Invoice Received', 'In Queue at HO', 'With Accounts', 'In Process with Finance', 'Paid'];
const PENDING_STAGES = ['Invoice Received', 'In Queue at HO', 'With Accounts', 'In Process with Finance'];

/**
 * Bill types: label, reference prefix, fields in form order.
 * Field keys = columns of the `bills` table.
 */
function bill_types(): array
{
    $std = ['ho_receiving_date', 'handover_date', 'invoice_date', 'invoice_ref', 'submission_date', 'scan_id', 'payment_date', 'amount_paid', 'workdone_amount'];
    return [
        'running'     => ['label' => 'Running Bill',  'group' => 'Running',     'prefix' => 'RB',     'fields' => array_merge($std, ['tax_pct', 'tax_amount', 'recovery_pct', 'ofm_deduct'])],
        'escalation'  => ['label' => 'Escalation Bill', 'group' => 'Escalation', 'prefix' => 'ESC', 'fields' => array_merge($std, ['tax_pct', 'tax_amount', 'recovery_pct', 'ofm_deduct'])],   // same as a running bill; counted inside Building awarded
        'final'       => ['label' => 'Final Bill',    'group' => 'Final',       'prefix' => 'FINAL',  'single' => true,
                          'fields' => ['ho_receiving_date', 'handover_date', 'apm_verified_amount', 'ho_verified_amount', 'submission_date', 'scan_id', 'payment_date', 'amount_paid', 'workdone_amount', 'tax_pct', 'tax_amount', 'ofm_deduct', 'remarks']],
        'material'    => ['label' => 'Material Bill', 'group' => 'Material',    'prefix' => 'MRB',    'fields' => $std,
                          'mat_fields' => ['mat_grn_amount', 'mat_deesc_amount', 'mat_esc_amount', 'mat_material_amount', 'mat_transport_amount', 'mat_gst_pct', 'recovery_pct', 'mat_esc_adj', 'mat_gst_wh_pct', 'mat_tax_pct', 'mat_trans_tax_pct']],
        'ofm'         => ['label' => 'OFM Bill',      'group' => 'OFM',         'prefix' => 'OFM',    'fields' => array_merge(['supplier_name', 'pr_no', 'pr_date', 'qty_mt', 'po_no', 'wh_no'], $std)],   // OFM steel bought by TCF (Steel Procurement)
        'consultancy' => ['label' => 'Consultancy',   'group' => 'Consultancy', 'prefix' => '',       'fields' => array_merge(['supplier_name', 'pr_no'], $std),
                          'names' => ['Structural Design Bill', 'BBS Bill', 'Topographical Survey', 'Soil Testing', 'BOQ Bill', 'Structural Assessment Bill']],
        'retention'   => ['label' => 'Retention Bill','group' => 'Retention',   'prefix' => 'RM',     'max' => 2, 'fields' => $std],
        'solar'       => ['label' => 'Solar Bill',    'group' => 'Solar',       'prefix' => 'Solar',  'fields' => array_merge(['supplier_name'], $std, ['recovery_pct'])],
        'solar_final' => ['label' => 'Solar Final',   'group' => 'Solar',       'prefix' => 'Solar Final', 'single' => true, 'fields' => $std],
    ];
}

function bill_field_labels(): array
{
    return [
        'supplier_name' => 'Contractor / Supplier', 'ho_receiving_date' => 'HO Receiving', 'handover_date' => 'Handover to Accounts',
        'invoice_date' => 'Invoice Date', 'invoice_ref' => 'Invoice Ref No.', 'submission_date' => 'Submission in Finance',
        'payment_date' => 'Payment Transfer Date', 'workdone_amount' => 'Workdone Amount', 'tax_amount' => 'Tax Amount',
        'apm_verified_amount' => 'Contractor / APM Verified', 'ho_verified_amount' => 'HO Verified', 'remarks' => 'Remarks',
        'recovery_pct' => 'Advance Recovery %', 'tax_pct' => 'Tax % (blank = no tax)', 'scan_id' => 'Scan ID (accounts)', 'pr_no' => 'PR No.', 'amount_paid' => 'Amount Paid to Contractor (optional)',
        'mat_grn_amount' => 'GRN Amount', 'mat_deesc_amount' => 'De-Escalation (this bill)', 'mat_esc_amount' => 'Escalation (this bill)', 'mat_material_amount' => 'Invoice Amount — Material',
        'mat_transport_amount' => 'Invoice Amount — Transportation', 'mat_gst_pct' => 'GST % (on material)', 'mat_esc_adj' => 'Adj. of Escalation / Savings (deducted)',
        'mat_gst_wh_pct' => 'GST withheld %', 'mat_tax_pct' => 'Tax % on material + GST', 'mat_trans_tax_pct' => 'Tax % on transportation',
        'ofm_deduct' => 'Less: OFM steel cut from this bill (after tax, like the advance)', 'pr_date' => 'P.R Date', 'qty_mt' => 'Quantity (M.Tons)', 'po_no' => 'P.O #', 'wh_no' => 'W.H #',
    ];
}

function bill_ref(string $type, int $seq): string
{
    $t = bill_types()[$type];
    if ($type === 'final') return 'FINAL';
    if ($type === 'solar_final') return $seq > 1 ? 'Solar Final ' . sprintf('%02d', $seq) : 'Solar Final';   // one Solar Final per contractor when a project has several solar contractors
    if ($type === 'consultancy') return $t['names'][$seq - 1] ?? ('Consultancy ' . $seq);
    if ($type === 'solar') return 'Solar ' . sprintf('%02d', $seq);
    return $t['prefix'] . ' ' . sprintf('%02d', $seq);
}

/** Consultancy bills: the 6 standard ones (seq 1-6, once each per project); from seq 7 on, extra consultancy bills (v2.64.1)
 *  — Architectural Works or any other consultancy whose name is typed — as many as needed; their name is the bill ref. */
const CONSULT_FIXED_MAX = 6;
const CONSULT_EXTRA = ['arch' => 'Architectural Works', 'other' => 'Other consultancy (type the name)'];
/** Name of a new extra consultancy bill: "Architectural Works", then "Architectural Works 02" ...; a typed name gets " 02" ... when already used on the project. */
function consult_extra_ref(int $pid, string $name): string
{
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', $name)), 0, 34);
    $used = array_map('strtolower', array_column(rows("SELECT bill_ref FROM bills WHERE project_id = ? AND bill_type = 'consultancy'", [$pid]), 'bill_ref'));
    if (!in_array(strtolower($name), $used, true)) return $name;
    for ($i = 2; $i < 100; $i++) { $r = $name . ' ' . sprintf('%02d', $i); if (!in_array(strtolower($r), $used, true)) return $r; }
    return $name . ' ' . uniqid();
}

/** Default percentages offered on a new material bill (the user can change them on every bill). */
const MAT_DEFAULTS = ['mat_gst_pct' => 0.18, 'mat_gst_wh_pct' => 1.0, 'mat_tax_pct' => 0.055, 'mat_trans_tax_pct' => 0.045];

/** Has this material bill the memo-style details (Material / Transportation amounts)? */
function mat_has_details(?array $b): bool
{
    return $b && (($b['mat_material_amount'] ?? null) !== null || ($b['mat_transport_amount'] ?? null) !== null);
}

/**
 * Material bill working — same lines as the material payment memo:
 *   GST = Material x GST %          Invoice with GST = Material + Transportation + GST
 *   Amount Payable = Invoice with GST - Advance deduction - Escalation / Savings adjustment
 *   Net = Amount Payable - GST withheld (GST x %) - Tax on (Material + GST) - Tax on Transportation
 */
function mat_calc(array $b): array
{
    $m = (float)($b['mat_material_amount'] ?? 0); $t = (float)($b['mat_transport_amount'] ?? 0);
    $gst = round($m * (float)($b['mat_gst_pct'] ?? 0), 2);
    $inv = round($m + $t + $gst, 2);
    $adv = (float)($b['adv_deduction'] ?? 0);
    $payable = round($inv - $adv - (float)($b['mat_esc_adj'] ?? 0), 2);
    $wh = round($gst * (float)($b['mat_gst_wh_pct'] ?? 0), 2);
    $tm = round(($m + $gst) * (float)($b['mat_tax_pct'] ?? 0), 2);
    $tt = round($t * (float)($b['mat_trans_tax_pct'] ?? 0), 2);
    $grn = ($b['mat_grn_amount'] ?? null) === null ? null : round((float)$b['mat_grn_amount'] - (float)($b['mat_deesc_amount'] ?? 0), 2);
    return ['gst' => $gst, 'invoice' => $inv, 'adv' => $adv, 'payable' => $payable, 'gst_wh' => $wh, 'tax_mat' => $tm, 'tax_trans' => $tt,
            'net' => round($payable - $wh - $tm - $tt, 2), 'grn_net' => $grn];
}

/** The material supply typed on a project (not closed) before the ERP, as a material bill row for mat_calc(). */
function np_open_mat_bill(array $P, array $matAdv = []): array
{
    return ['mat_material_amount' => $P['open_mat_material'] ?? null, 'mat_transport_amount' => $P['open_mat_transport'] ?? null, 'mat_gst_pct' => $P['open_mat_gst_pct'] ?? null,
            'adv_deduction' => $matAdv['opening_recovered'] ?? null, 'mat_esc_adj' => $P['open_mat_esc_adj'] ?? null, 'mat_gst_wh_pct' => $P['open_mat_gst_wh_pct'] ?? null,
            'mat_tax_pct' => $P['open_mat_tax_pct'] ?? null, 'mat_trans_tax_pct' => $P['open_mat_trans_tax_pct'] ?? null, 'mat_grn_amount' => $P['open_mat_grn'] ?? null, 'mat_deesc_amount' => $P['open_mat_deesc'] ?? null];
}

/** Same rule as the generated `stage` column — used before a row is saved. */
function stage_of(array $b): ?string
{
    if (!empty($b['payment_date'])) return 'Paid';
    if (!empty($b['submission_date'])) return 'In Process with Finance';
    if (!empty($b['handover_date'])) return 'With Accounts';
    if (!empty($b['ho_receiving_date'])) return 'In Queue at HO';
    if (!empty($b['invoice_date'])) return 'Invoice Received';
    return null;
}

function stage_stamp(?string $stage, string $prefix = ''): string
{
    if (!$stage) return '<span class="muted">—</span>';
    $cls = ['Invoice Received' => 'ink', 'In Queue at HO' => 'navy', 'With Accounts' => 'teal',
            'In Process with Finance' => 'amber', 'Paid' => 'moss', 'All Paid' => 'moss'][$stage] ?? 'ink';
    return '<span class="stamp stamp-' . $cls . '">' . h(($prefix ? $prefix . ' · ' : '') . $stage) . '</span>';
}

/**
 * Working days between two dates, both ends included (Excel NETWORKDAYS).
 * Weekend days come from settings (default Sat, Sun).
 */
function workdays(?string $from, ?string $to = null): ?int
{
    if (!$from) return null;
    static $weekend = null;
    if ($weekend === null) {
        $map = ['Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6, 'Sun' => 7];
        $weekend = [];
        foreach (explode(',', (string)setting('weekend_days', 'Sat,Sun')) as $d) {
            $d = ucfirst(strtolower(trim($d)));
            if (isset($map[$d])) $weekend[$map[$d]] = true;
        }
    }
    $a = new DateTimeImmutable(substr($from, 0, 10));
    $b = new DateTimeImmutable($to ? substr($to, 0, 10) : 'today');
    $sign = 1;
    if ($b < $a) { [$a, $b] = [$b, $a]; $sign = -1; }
    $days = (int)$a->diff($b)->days + 1;
    $full = intdiv($days, 7);
    $count = $full * (7 - count($weekend));
    $d = $a->add(new DateInterval('P' . ($full * 7) . 'D'));
    for ($i = 0; $i < $days % 7; $i++) {
        if (empty($weekend[(int)$d->format('N')])) $count++;
        $d = $d->add(new DateInterval('P1D'));
    }
    return $sign * $count;
}

/** Aging for one bill row: [from invoice, from HO receiving] to payment date or today. */
function bill_aging(array $b): array
{
    $end = $b['payment_date'] ?: null;
    return [workdays($b['invoice_date'] ?? null, $end), workdays($b['ho_receiving_date'] ?? null, $end)];
}

/**
 * Project "Bill Status" (Excel column D): the oldest pending bill as
 * "Reference - Stage". Paid bills are skipped. "All Paid" when every bill
 * is paid, "-" when the project has no bills.
 * $bills = rows of one project (need bill_ref, stage, invoice_date, ho_receiving_date, payment_date)
 */
function project_bill_status(array $bills): array
{
    $best = null; $bestAge = -1; $any = false;
    foreach ($bills as $b) {
        if (empty($b['stage'])) continue;
        $any = true;
        if ($b['stage'] === 'Paid') continue;
        [$ai, $ah] = bill_aging($b);
        $age = $ai ?? $ah ?? 0;
        if ($age > $bestAge) { $bestAge = $age; $best = $b; }
    }
    if ($best) return ['ref' => $best['bill_ref'], 'stage' => $best['stage'], 'text' => $best['bill_ref'] . ' - ' . $best['stage'], 'age' => $bestAge];
    return $any ? ['ref' => '', 'stage' => 'All Paid', 'text' => 'All Paid', 'age' => null]
                : ['ref' => '', 'stage' => null, 'text' => '-', 'age' => null];
}

/** Bill status for many projects at once: [project_id => status array] */
function bill_status_map(?array $projectIds = null): array
{
    $sql = 'SELECT project_id, bill_ref, stage, invoice_date, ho_receiving_date, payment_date FROM bills WHERE stage IS NOT NULL';
    $params = [];
    if ($projectIds !== null) {
        if (!$projectIds) return [];
        $sql .= ' AND project_id IN (' . implode(',', array_fill(0, count($projectIds), '?')) . ')';
        $params = array_values($projectIds);
    }
    $by = [];
    foreach (rows($sql, $params) as $r) $by[(int)$r['project_id']][] = $r;
    $out = [];
    foreach ($by as $pid => $bills) $out[$pid] = project_bill_status($bills);
    return $out;
}

/** "Saving" / "Approval" label used on variance chips */
function variance_chip(float $from, float $to): string
{
    $d = $to - $from;
    $p = $from != 0.0 ? $d / $from : null;
    $label = $d < 0 ? 'Saving' : ($d > 0 ? 'Approval' : 'Same');
    $cls = $d < 0 ? 'moss' : ($d > 0 ? 'brick' : 'ink');
    return '<div class="vn" style="color:var(--' . $cls . ')">' . ($d < 0 ? '− ' : ($d > 0 ? '+ ' : '')) . h(ltrim(big(abs($d)), '− ')) . '</div>'
        . '<div style="margin-top:6px"><span class="stamp stamp-' . $cls . '">' . $label . ($p !== null ? ' · ' . number_format($p * 100, 1) . '%' : '') . '</span></div>';
}
