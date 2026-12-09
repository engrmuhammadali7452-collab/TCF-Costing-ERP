<?php
/**
 * Billing timelines (v2.65.9) — shared by the Billing Dashboard, the Finance overdue email and cron.php.
 *  - Working days skip the weekend days in Settings and the dates on the Holidays list.
 *  - Normal payment: due N working days after the Finance submission date (submission day = day 0). N = sla_normal_days (7).
 *  - URGENT payment: due U working days after the urgent mark (or after submission, if marked earlier), never later than the normal date. U = sla_urgent_days (3).
 * Reads bills only. The only rows it ever writes are in its own tables: urgent_marks and finance_alerts / finance_alert_bills.
 */
declare(strict_types=1);

const SLA_ENTITIES = ['bill', 'solar_bill', 'maint_bill', 'opex_claim'];
const SLA_MARK_ROLES = ['admin', 'section_b', 'section_c', 'section_e'];   // Irfan, Abbas, Ammad (+ Admin)

/** true once migration 065 has been run (before that the dashboard still works, without holidays / urgent / alerts). */
function sla_ready(): bool
{
    static $ok = null;
    if ($ok === null) $ok = (int)val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('holidays','urgent_marks','finance_alerts','finance_alert_bills')") === 4;
    return $ok;
}
function sla_n(): int { return max(1, (int)setting('sla_normal_days', '7')); }
function sla_u(): int { return max(1, (int)setting('sla_urgent_days', '3')); }
function sla_can_mark(): bool { return sla_ready() && in_array(role(), SLA_MARK_ROLES, true); }

/** ['Y-m-d' => name] */
function sla_holidays(): array
{
    static $h = null;
    if ($h === null) { $h = []; if (sla_ready()) foreach (rows('SELECT hdate, name FROM holidays ORDER BY hdate') as $r) $h[(string)$r['hdate']] = (string)$r['name']; }
    return $h;
}
/** weekend day numbers, PHP 'N' format (1 = Mon … 7 = Sun) */
function sla_weekend(): array
{
    static $w = null;
    if ($w === null) { $map = ['Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6, 'Sun' => 7]; $w = [];
        foreach (explode(',', (string)setting('weekend_days', 'Sat,Sun')) as $d) { $d = ucfirst(strtolower(trim($d))); if (isset($map[$d])) $w[$map[$d]] = true; } }
    return $w;
}
function sla_is_wd(string $d): bool { return empty(sla_weekend()[(int)date('N', strtotime($d))]) && !isset(sla_holidays()[$d]); }
/** working days after day $a, up to and including day $b ($a = day 0) */
function sla_wd_after(string $a, string $b): int
{
    if ($b <= $a) return 0;
    $n = 0; $d = new DateTimeImmutable($a); $end = new DateTimeImmutable($b);
    while ($d < $end) { $d = $d->modify('+1 day'); if (sla_is_wd($d->format('Y-m-d'))) $n++; }
    return $n;
}
function sla_add_wd(string $a, int $k): string
{
    $d = new DateTimeImmutable($a); $i = 0;
    while ($i < $k) { $d = $d->modify('+1 day'); if (sla_is_wd($d->format('Y-m-d'))) $i++; }
    return $d->format('Y-m-d');
}

/** Every bill / claim of the four sections, one flat row each. $f0 = start of this FY: paid bills older than that are only counted in $agg. */
function sla_bills(string $f0, bool $mgmt, ?array &$agg = null): array
{
    $TL = ['running' => 'Running Bill', 'escalation' => 'Escalation Bill', 'final' => 'Final Bill', 'material' => 'Material Bill', 'ofm' => 'OFM Bill', 'consultancy' => 'Consultancy Bill',
           'retention' => 'Retention Bill', 'solar' => 'Solar Bill', 'solar_final' => 'Solar Final Bill', 'solar_maint' => 'Solar Maintenance Bill'];
    $SC = ['Invoice Received' => 'S', 'Claim entered' => 'S', 'In Queue at HO' => 'H', 'At HO' => 'H', 'With Accounts' => 'A', 'In Process with Finance' => 'F', 'In Finance' => 'F', 'Paid' => 'P'];
    $agg = []; foreach (['np', 'solar', 'rm', 'opex'] as $k) $agg[$k] = ['n' => 0, 'a' => 0.0, 'st' => ['S' => 0, 'H' => 0, 'A' => 0, 'F' => 0, 'P' => 0]];
    /* urgent marks: active one per bill + history */
    $U = []; $UH = [];
    if (sla_ready()) foreach (rows('SELECT m.*, a.full_name byname, c.full_name clrname FROM urgent_marks m LEFT JOIN users a ON a.id = m.marked_by LEFT JOIN users c ON c.id = m.cleared_by ORDER BY m.id') as $m) {
        $key = $m['entity'] . ':' . $m['bill_id'];
        if ($m['cleared_at'] === null) $U[$key] = ['d' => (string)$m['mark_date'], 'r' => (string)$m['reason'], 'by' => (string)$m['byname'], 'at' => substr((string)$m['marked_at'], 0, 16)];
        $UH[$key][] = ['d' => (string)$m['mark_date'], 'r' => (string)$m['reason'], 'by' => (string)$m['byname'], 'at' => substr((string)$m['marked_at'], 0, 16),
                       'cat' => $m['cleared_at'] ? substr((string)$m['cleared_at'], 0, 16) : null, 'cby' => (string)$m['clrname'], 'cr' => (string)$m['clear_reason']];
    }
    $out = [];
    $d10 = fn($v) => $v ? substr((string)$v, 0, 10) : null;
    $add = function (string $sec, string $ent, array $r, string $nature, string $unit, string $name, string $party, string $ref, string $link) use (&$out, &$agg, $SC, $f0, $mgmt, $d10, $U, $UH) {
        $st = $SC[(string)$r['stage']] ?? null; if ($st === null) return;
        $v = round((float)$r['v'], 2);
        $agg[$sec]['n']++; $agg[$sec]['a'] += $v; $agg[$sec]['st'][$st]++;
        $d = [$d10($r['inv']), $d10($r['ho_receiving_date']), $d10($r['handover_date']), $d10($r['submission_date']), $d10($r['payment_date'])];
        $key = $ent . ':' . $r['id'];
        if ($st === 'P' && max(array_map(fn($x) => (string)$x, $d)) < $f0 && !isset($U[$key])) return;   // paid before this FY: totals only
        // v2.69.0: 'sc' = Scan ID (from Finance), shown in the overdue email
        $row = ['s' => $sec, 'k' => $ent, 'id' => (int)$r['id'], 'e' => (string)($r['erp_no'] ?: $r['bill_ref']), 'sc' => trim((string)($r['scan_id'] ?? '')), 'u' => $unit, 'n' => mb_strimwidth($name, 0, 90, '…'),
                'c' => $mgmt ? '' : mb_strimwidth($party, 0, 70, '…'), 't' => $nature, 'a' => $v, 'r' => $ref, 'd' => $d, 'st' => $st, 'rc' => (int)$r['return_count'],
                'lr' => $d10($r['last_returned_date']), 'l' => $mgmt ? '' : $link];
        if (isset($U[$key])) $row['m'] = $U[$key];
        if (isset($UH[$key])) $row['mh'] = $UH[$key];
        $out[] = $row;
    };
    $base = 'b.id, b.erp_no, b.bill_ref, b.bill_type, b.invoice_ref, b.invoice_date inv, b.ho_receiving_date, b.handover_date, b.submission_date, b.payment_date, b.stage, b.return_count, b.last_returned_date, b.scan_id';
    /* New Construction and Solar (new schools) — amounts as on the Combined Bill Tracker */
    foreach (rows("SELECT $base, b.po_no, CASE WHEN b.bill_type IN ('solar','solar_final') THEN b.workdone_amount ELSE IFNULL(b.total_amount, b.workdone_amount) END v, p.unit_id, p.name,
                          COALESCE(NULLIF(b.supplier_name, ''), CASE WHEN b.bill_type IN ('solar','solar_final') THEN p.solar_contractor_name WHEN b.bill_type = 'consultancy' THEN p.consultant_name
                                   WHEN b.bill_type = 'material' THEN p.supplier_name WHEN b.bill_type = 'ofm' THEN p.ofm_supplier_name ELSE p.contractor_name END) party
                   FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.stage IS NOT NULL") as $r)
        $add(in_array($r['bill_type'], ['solar', 'solar_final'], true) ? 'solar' : 'np', 'bill', $r, $TL[$r['bill_type']] ?? ucfirst((string)$r['bill_type']), (string)$r['unit_id'], (string)$r['name'], (string)$r['party'], (string)$r['invoice_ref'] . ($r['bill_type'] === 'ofm' && trim((string)$r['po_no']) !== '' ? ' · PO ' . trim((string)$r['po_no']) : ''), url('bill', ['id' => $r['id']]));   // v2.69.0: OFM bills show their PO No. after the invoice no.
    /* Solar — existing schools and Solar PO bills */
    $PD = []; if (function_exists('po_det_ready') && po_det_ready()) foreach (rows("SELECT bill_id FROM po_links WHERE bill_src = 'sp' AND det_state IN ('pending','returned')") as $x) $PD[(int)$x['bill_id']] = 1;   // v2.73.0: items not ticked yet
    foreach (rows("SELECT $base, b.workdone_amount v, s.unit_id, s.name, COALESCE(NULLIF(b.supplier_name, ''), s.contractor_name) party
                   FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id WHERE b.stage IS NOT NULL") as $r)
        $add('solar', 'solar_bill', $r, ($TL[$r['bill_type']] ?? 'Solar Bill') . (strncmp((string)$r['name'], 'PO ', 3) === 0 ? ' (Solar PO' . (isset($PD[(int)$r['id']]) ? ' — items not ticked' : '') . ')' : ' (existing school)'), (string)$r['unit_id'], (string)$r['name'], (string)$r['party'], (string)$r['invoice_ref'], url('sp_bill', ['id' => $r['id']]));
    /* v2.73.0: Solar bills received at HO by Abbas before their PO is in the ERP — shown as received (In Queue at HO) until tagged */
    if (function_exists('po_det_ready') && po_det_ready()) foreach (rows("SELECT w.id, NULL erp_no, CONCAT('Waiting for PO #', w.id) bill_ref, 'solar' bill_type, w.invoice_ref, w.invoice_date inv, w.ho_receiving_date, NULL handover_date, NULL submission_date, NULL payment_date,
                          'In Queue at HO' stage, 0 return_count, NULL last_returned_date, NULL scan_id, w.amount v, w.supplier party FROM po_bill_wait w WHERE w.bill_id IS NULL") as $r)
        $add('solar', 'po_wait', $r, 'Solar Bill (no PO in the ERP yet)', '', 'Received at HO — waiting for its Solar PO', (string)$r['party'], (string)$r['invoice_ref'], url('po_receive'));
    /* School Building R&M (merged entries are not counted, same as the bill lists) */
    foreach (rows("SELECT $base, IFNULL(b.total_amount, b.workdone_amount) - " . ofm_col('b.') . " v, COALESCE(NULLIF(b.bill_unit_id, ''), mp.unit_ids) unit, IFNULL(NULLIF(b.bill_campus, ''), mp.campus) campus,
                          COALESCE(NULLIF(b.supplier_name, ''), NULLIF(mp.contractor_name, ''), mp.consultant_name) party
                   FROM maint_bills b JOIN maint_projects mp ON mp.id = b.maint_project_id WHERE b.stage IS NOT NULL AND mp.merged_into IS NULL") as $r)
        $add('rm', 'maint_bill', $r, $TL[$r['bill_type']] ?? ucfirst((string)$r['bill_type']), (string)$r['unit'], (string)$r['campus'], (string)$r['party'], (string)$r['invoice_ref'], url('maint_bill', ['id' => $r['id']]));
    /* Departmental OPEX claims (not the Jul–Sep opening lump entries) */
    foreach (rows("SELECT b.id, b.erp_no, b.scan_id, CONCAT('Claim ', b.id) bill_ref, b.claim_date inv, b.ho_receiving_date, b.handover_date, b.submission_date, b.payment_date, b.stage, b.return_count, b.last_returned_date,
                          b.amount v, b.head_name, b.staff_name, DATE_FORMAT(b.period_month, '%b-%y') pm
                   FROM opex_claims b WHERE b.stage IS NOT NULL AND b.is_lump = 0") as $r)
        $add('opex', 'opex_claim', $r, (string)$r['head_name'], '', $mgmt ? 'Staff claim' : ((string)$r['staff_name'] ?: '— (no name)'), '', 'Claim ' . (string)$r['pm'], url('opex_claim', ['id' => $r['id']]));
    return $out;
}

/** Timeline of one bill row from sla_bills(), as of $today. Same rules as assets/bill_dash.js. */
function sla_eval(array $b, string $today): array
{
    [, , , $sub, $pay] = $b['d']; $N = sla_n(); $Uw = sla_u();
    $r = ['fin' => null, 'band' => null, 'over' => 0, 'due' => null, 'urgent' => isset($b['m']), 'age' => null, 'limit' => null];
    if ($sub === null) return $r;
    $at = $pay ?? $today;
    $r['fin'] = sla_wd_after($sub, $at);
    $nDue = sla_add_wd($sub, $N);
    if ($r['urgent']) {
        $start = max((string)$b['m']['d'], $sub);
        $uDue = sla_add_wd($start, $Uw);
        if ($uDue >= $nDue) { $r['due'] = $nDue; $r['limit'] = $N; $r['age'] = $r['fin']; }   // the normal date comes first: keep the normal clock
        else { $r['due'] = $uDue; $r['limit'] = $Uw; $r['age'] = sla_wd_after($start, $at); }
        if ($b['st'] === 'F') { $L = $r['limit']; $a = $r['age']; $r['band'] = $a > $L ? 3 : ($a === $L ? 2 : ($a === $L - 1 ? 1 : 0)); $r['over'] = max(0, $a - $L); }
    } else {
        $r['due'] = $nDue; $f = $r['fin'];
        if ($b['st'] === 'F') { $r['band'] = $f > $N ? 3 : ($f === $N ? 2 : ($f >= $N - 3 ? 1 : 0)); $r['over'] = max(0, $f - $N); }
    }
    return $r;
}

/** Every bill now in Finance (submitted, not paid), with its timeline: ['all' => [...], 'normal' => overdue normal, 'urgent' => overdue urgent]. Each row = bill + 'x' => sla_eval. */
function sla_overdue(string $today): array
{
    [$f0] = fy_range((string)setting('current_fy', '2026-27'));
    $out = ['all' => [], 'normal' => [], 'urgent' => []];
    foreach (sla_bills($f0, false) as $b) {
        if ($b['st'] !== 'F') continue;
        $r = $b + ['x' => sla_eval($b, $today)];
        $out['all'][] = $r;
        if ($r['x']['band'] === 3) $out[$r['x']['urgent'] ? 'urgent' : 'normal'][] = $r;
    }
    usort($out['all'], fn($a, $b) => $b['x']['fin'] <=> $a['x']['fin'] ?: $b['a'] <=> $a['a']);
    foreach (['normal', 'urgent'] as $k) usort($out[$k], fn($a, $b) => $b['x']['over'] <=> $a['x']['over'] ?: $b['a'] <=> $a['a']);
    return $out;
}

function sla_emails(string $list): array
{
    $o = [];
    foreach (preg_split('/[,;\s]+/', $list) ?: [] as $e) { $e = strtolower(trim($e)); if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $o[$e] = $e; }
    return array_values($o);
}

/** The email: aging of every bill in Finance — summary by section, then overdue (urgent, normal), then the rest. */
function sla_alert_html(array $OD, string $today): array
{
    $N = sla_n(); $Uw = sla_u(); $SECN = ['np' => 'New Construction', 'solar' => 'Solar', 'rm' => 'School Building R&M', 'opex' => 'Departmental OPEX'];
    $ALL = $OD['all']; $nN = count($OD['normal']); $nU = count($OD['urgent']); $nOver = $nN + $nU;
    $subject = 'Bills in Finance — aging as of ' . dmy($today) . ' — ' . count($ALL) . ' bills, ' . $nOver . ' overdue' . ($nU ? ' (' . $nU . ' urgent)' : '');
    $app = rtrim(trim((string)setting('app_url', '')), '/');
    $rs = fn($v) => number_format((float)$v);
    $sum = function (array $L) { $t = 0.0; foreach ($L as $b) $t += $b['a']; return $t; };
    $th = 'style="text-align:left;padding:6px 8px;background:#EEF3F0;border:1px solid #D5DDD8;font-size:12px;vertical-align:bottom"';
    $thr = 'style="text-align:right;padding:6px 8px;background:#EEF3F0;border:1px solid #D5DDD8;font-size:12px;vertical-align:bottom"';
    $td = 'style="padding:5px 8px;border:1px solid #E6ECE8;font-size:12px"';
    $tdr = 'style="padding:5px 8px;border:1px solid #E6ECE8;font-size:12px;text-align:right"';
    /* 1. aging summary: working days in Finance */
    $BK = [['0–' . ($N - 4) . ' WD', fn($f) => $f <= $N - 4], [($N - 3) . '–' . ($N - 1) . ' WD', fn($f) => $f >= $N - 3 && $f < $N], [$N . ' WD (due today)', fn($f) => $f === $N], [($N + 1) . '+ WD (late)', fn($f) => $f > $N]];
    $sumT = '<h3 style="margin:16px 0 6px;font-size:15px;color:#1D6D52">1. Aging summary — working days since submission to Finance</h3><table style="border-collapse:collapse"><tr><th ' . $th . '>Section</th>';
    foreach ($BK as [$l]) $sumT .= '<th ' . $thr . '>' . h($l) . '</th>';
    $sumT .= '<th ' . $thr . '>Total in Finance</th><th ' . $thr . '>Overdue (incl. urgent)</th><th ' . $thr . '>Urgent</th><th ' . $thr . '>Oldest</th></tr>';
    foreach (array_merge(array_keys($SECN), ['all']) as $k) {
        $L = $k === 'all' ? $ALL : array_values(array_filter($ALL, fn($b) => $b['s'] === $k));
        if ($k !== 'all' && !$L) continue;
        $tot = $k === 'all' ? ' style="font-weight:bold;background:#F7F9F8"' : '';
        $cell = function (array $X, bool $red = false) use ($tdr, $rs, $sum) { return '<td ' . $tdr . '>' . ($X ? '<b' . ($red ? ' style="color:#B0281A"' : '') . '>' . count($X) . '</b><br><span style="color:#5E6A64;font-size:11px">' . $rs($sum($X)) . '</span>' : '<span style="color:#8B92A0">0</span>') . '</td>'; };
        $sumT .= '<tr' . $tot . '><td ' . $td . '>' . h($k === 'all' ? 'All sections' : $SECN[$k]) . '</td>';
        foreach ($BK as $i => [, $fn]) $sumT .= $cell(array_filter($L, fn($b) => $fn((int)$b['x']['fin'])), $i === 3);
        $sumT .= $cell($L) . $cell(array_filter($L, fn($b) => $b['x']['band'] === 3), true) . $cell(array_filter($L, fn($b) => $b['x']['urgent']));
        $mx = 0; foreach ($L as $b) $mx = max($mx, (int)$b['x']['fin']);
        $sumT .= '<td ' . $tdr . '>' . $mx . ' WD</td></tr>';
    }
    $sumT .= '</table>';
    /* bill lists */
    $tbl = function (array $L, string $title, string $col, string $mode) use ($SECN, $th, $thr, $td, $tdr, $rs, $sum) {
        $h = '<h3 style="margin:18px 0 6px;font-size:15px;color:' . $col . '">' . h($title) . ' — ' . count($L) . ' bill' . (count($L) === 1 ? '' : 's') . ' · Rs ' . $rs($sum($L)) . '</h3>';
        if (!$L) return $h . '<p style="color:#5E6A64;font-size:13px;margin:0">None.</p>';
        $h .= '<table style="border-collapse:collapse;width:100%"><tr><th ' . $th . '>#</th><th ' . $th . '>Bill Scan ID</th><th ' . $th . '>Section</th><th ' . $th . '>Unit ID</th><th ' . $th . '>School / project / person</th><th ' . $th . '>Contractor / supplier</th><th ' . $th . '>Bill</th>'
            . '<th ' . $thr . '>Amount (Rs)</th><th ' . $th . '>Invoice No.</th><th ' . $th . '>Submitted to Finance</th>' . ($mode === 'urgent' ? '<th ' . $th . '>Marked urgent</th>' : '') . '<th ' . $thr . '>Aging (WD)</th><th ' . $th . '>Due date</th><th ' . $th . '>' . ($mode === 'rest' ? 'Status' : 'Overdue by') . '</th></tr>';
        foreach ($L as $i => $b) { $x = $b['x'];
            $stt = $mode === 'rest' ? ($x['band'] === 2 ? '<b style="color:#C26A0A">Due today</b>' : ($x['band'] === 1 ? 'Approaching' : 'Within timeline')) . ($x['urgent'] ? ' <b style="color:#B0281A">· URGENT</b>' : '') : '<b style="color:#B0281A">' . $x['over'] . ' WD</b>';
            $h .= '<tr><td ' . $td . '>' . ($i + 1) . '</td><td ' . $td . '>' . (($b['sc'] ?? '') !== '' ? '<b>' . h($b['sc']) . '</b>' : '<span style="color:#B0281A">no Scan ID</span> · ' . h($b['e'])) . '</td><td ' . $td . '>' . h($SECN[$b['s']]) . '</td><td ' . $td . '>' . h($b['u']) . '</td><td ' . $td . '>' . h($b['n']) . '</td><td ' . $td . '>' . h($b['c']) . '</td><td ' . $td . '>' . h($b['t']) . '</td>'
                . '<td ' . $tdr . '>' . $rs($b['a']) . '</td><td ' . $td . '>' . h($b['r']) . '</td><td ' . $td . '>' . h(dmy($b['d'][3])) . '</td>'
                . ($mode === 'urgent' ? '<td ' . $td . '>' . h(dmy($b['m']['d']) . ($b['m']['r'] !== '' ? ' — ' . $b['m']['r'] : '')) . '</td>' : '')
                . '<td ' . $tdr . '><b>' . (int)$x['fin'] . '</b></td><td ' . $td . '>' . h(dmy($x['due'])) . '</td><td ' . $td . '>' . $stt . '</td></tr>'; }
        return $h . '</table>';
    };
    $rest = array_values(array_filter($ALL, fn($b) => $b['x']['band'] !== 3));
    $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#26302B">'
        . '<div style="border-bottom:3px solid #088C45;padding-bottom:6px;margin-bottom:12px;color:#1D6D52;font-weight:bold">The Citizens Foundation — Engineering Department · Billing</div>'
        . '<p>Dear colleagues,</p><p>Below is the aging of all bills <b>submitted to Finance and not yet paid</b>, as of <b>' . h(date('l, d M Y', strtotime($today))) . '</b>: '
        . '<b>' . count($ALL) . ' bills, Rs ' . $rs($sum($ALL)) . '</b>, of which <b style="color:#B0281A">' . $nOver . ' are overdue</b>' . ($nU ? ' (' . $nU . ' urgent)' : '') . '. Please follow up with Finance on the overdue bills.</p>'
        . '<p style="font-size:12.5px;color:#4F5B55;margin:0">Timeline: normal bills ' . $N . ' working days after submission; urgent bills ' . $Uw . ' working days after the urgent mark (never later than the normal date).</p>'
        . $sumT
        . '<h3 style="margin:22px 0 0;font-size:15px;color:#B0281A">2. Overdue — action needed</h3>'
        . $tbl($OD['urgent'], 'Urgent Payments Pending in Finance – Exceeding ' . $Uw . ' Working Days', '#B0281A', 'urgent')
        . $tbl($OD['normal'], 'Finance Pending Bills – Exceeding ' . $N . ' Working Days', '#B0281A', 'normal')
        . '<h3 style="margin:22px 0 0;font-size:15px;color:#1D6D52">3. Other bills in Finance — not yet overdue</h3>'
        . $tbl($rest, 'Pending in Finance within timeline', '#1D6D52', 'rest')
        . '<p style="font-size:12px;color:#5E6A64;margin-top:16px">Aging = working days after the day the bill was submitted to Finance (that day = day 0). Working days skip Saturday, Sunday and the public holidays on the ERP holiday list. '
        . ($app !== '' ? 'Details: <a href="' . h($app . '/index.php?p=bill_dash') . '">Billing Dashboard</a>.' : 'Details: ERP → Billing Dashboard.') . '</p>'
        . '<p style="font-size:11px;color:#8B92A0">Automatic message from TCF Cost &amp; Accounts Control — sent once a day on working days while bills are pending in Finance.</p></div>';
    return [$subject, $html];
}

/** Build and send the email. $kind = 'daily' (cron), 'manual' (Admin "send now") or 'test' (to one address). Returns [status, message]. */
function sla_send_alert(string $kind, ?string $testTo = null): array
{
    if (!sla_ready()) return ['failed', 'Run the database update first (Settings → Database updates).'];
    $today = date('Y-m-d');
    $OD = sla_overdue($today);
    $nN = count($OD['normal']); $nU = count($OD['urgent']);
    $to = $kind === 'test' ? sla_emails((string)$testTo) : sla_emails((string)setting('alert_to', ''));
    $cc = $kind === 'test' ? [] : array_values(array_diff(sla_emails((string)setting('alert_cc', '')), $to));
    $log = function (string $status, ?string $err, string $subject = '', string $html = '') use ($kind, $today, $to, $cc, $nN, $nU, $OD) {
        q('INSERT INTO finance_alerts (alert_date, kind, to_list, cc_list, n_normal, n_urgent, status, error, subject, body, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$today, $kind, mb_substr(implode(', ', $to), 0, 500), mb_substr(implode(', ', $cc), 0, 500), $nN, $nU, $status, $err === null ? null : mb_substr($err, 0, 500), $subject, $html, PHP_SAPI === 'cli' ? null : uid()]);
        $id = (int)db()->lastInsertId();
        foreach ($OD['all'] as $b) q('INSERT INTO finance_alert_bills (alert_id, entity, bill_id, kind, age_wd, over_wd, amount) VALUES (?,?,?,?,?,?,?)', [$id, $b['k'], $b['id'], $b['x']['urgent'] ? 'urgent' : 'normal', $b['x']['fin'], $b['x']['over'], $b['a']]);
    };
    if (!$OD['all'] && $kind !== 'test') { $log('nothing', null); return ['nothing', 'No bill is pending in Finance today — no email needed.']; }
    if (!$to) { $log('no_to', 'No valid "To" address'); return ['failed', $kind === 'test' ? 'Type a valid email address.' : 'No valid "To" address in the alert settings.']; }
    [$subject, $html] = sla_alert_html($OD, $today);
    if ($kind === 'test') $subject = '[TEST] ' . $subject;
    $err = null;
    $ok = smtp_send($to[0], $cc, $subject, $html, $err, array_slice($to, 1));
    $log($ok ? 'sent' : 'failed', $ok ? null : (string)$err, $subject, $html);
    return $ok ? ['sent', 'Email sent to ' . implode(', ', $to) . ($cc ? ' (CC ' . implode(', ', $cc) . ')' : '') . ' — ' . count($OD['all']) . " bills in Finance, $nU urgent and $nN normal overdue."] : ['failed', 'Email failed: ' . $err];
}

/** Called by cron.php (every 30 minutes): sends the daily email once, on a working day, after the set time. Returns a log line or null. */
function sla_cron_alert(): ?string
{
    if (!sla_ready() || (string)setting('alert_enabled', '1') !== '1') return null;
    $today = date('Y-m-d');
    if (!sla_is_wd($today)) return null;
    $t = (string)setting('alert_time', '09:30'); if (!preg_match('/^\d{1,2}:\d{2}$/', $t)) $t = '09:30';
    if (date('H:i') < str_pad($t, 5, '0', STR_PAD_LEFT)) return null;
    if (val("SELECT 1 FROM finance_alerts WHERE alert_date = ? AND kind = 'daily' AND status IN ('sent','nothing','no_to') LIMIT 1", [$today])) return null;
    if ((int)val("SELECT COUNT(*) FROM finance_alerts WHERE alert_date = ? AND kind = 'daily' AND status = 'failed'", [$today]) >= 3) return null;   // stop after 3 failed tries a day
    [$st, $msg] = sla_send_alert('daily');
    return 'finance alert: ' . $st . ' — ' . $msg;
}
