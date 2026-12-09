<?php
/** Report data for one section and date range — shared by Reports (screen / Excel) and the A4 management report. */
declare(strict_types=1);

function report_data(string $sec, string $from, string $to, string $fy): array
{
    $fyId = (int)val("SELECT id FROM lookups WHERE list_name='financial_year' AND value=?", [$fy]);

    $stageAt = function (array $b, string $to): ?string {
        if ($b['payment_date'] && $b['payment_date'] <= $to) return 'Paid';
        foreach ([['submission_date', 'In Process with Finance'], ['handover_date', 'With Accounts'], ['ho_receiving_date', 'In Queue at HO'], ['invoice_date', 'Invoice Received']] as [$f, $s])
            if (!empty($b[$f]) && $b[$f] <= $to) return $s;
        return null;
    };
    $recvDate = fn($b) => $b['invoice_date'] ?? null ?: ($b['ho_receiving_date'] ?? null);
    $in = fn($d) => $d && $d >= $from && $d <= $to;

    /* ---------------- collect bills of the section ---------------- */
    if ($sec === 'new_projects' || $sec === 'solar') {
        $types = $sec === 'solar' ? "('solar','solar_final')" : "('running','final','material','ofm','consultancy','retention')";
        $B = rows("SELECT b.*, (SELECT x.erp_no FROM bills x WHERE x.id = b.id) AS erp_no, r.value AS region, pg.value AS programme FROM v_bills_enriched b JOIN projects p ON p.id=b.project_id LEFT JOIN lookups r ON r.id=p.region_id LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE b.bill_type IN $types");
        foreach ($B as &$b) { $b['name'] = $b['project_name']; $b['type'] = $b['bill_type_label']; $b['party'] = party_for((string)$b['bill_type'], proj_parties('np', (int)$b['project_id']), $b['supplier_name'])[1] ?: $b['contractor_name']; $b['value'] = (float)$b['total_amount']; $b['paidv'] = (float)$b['paid_value']; $b['head'] = $b['programme']; } unset($b);
        if ($sec === 'solar') foreach (rows("SELECT b.*, sp.name, sp.region, COALESCE(NULLIF(TRIM(b.supplier_name),''), sp.contractor_name) AS contractor_name, IF(sp.school_ref_id IS NULL, sp.solar_build_year, '') AS solar_build_year FROM solar_project_bills b JOIN solar_projects sp ON sp.id=b.solar_project_id") as $b)
            $B[] = $b + ['type' => $b['bill_type'] === 'solar' ? 'Solar Only – Bill 01' : 'Solar Only – Final', 'party' => $b['contractor_name'], 'value' => (float)$b['workdone_amount'],
                         'paidv' => (float)$b['workdone_amount'], 'head' => 'Solar Only', 'project_id' => 0, 'programme' => 'Solar Only', 'build_year_id' => 0, 'sofy' => $b['solar_build_year']];
    } elseif ($sec === 'maintenance') {
        $B = rows('SELECT b.*, p.campus, p.region, p.contractor_name, p.budget_category FROM maint_bills b JOIN maint_projects p ON p.id=b.maint_project_id');
        $tl = ['running' => 'Running Bill', 'escalation' => 'Escalation Bill', 'final' => 'Final Bill', 'material' => 'Material Bill', 'ofm' => 'OFM Bill', 'consultancy' => 'Consultancy Bill', 'solar_maint' => 'Solar Maintenance Bill'];
        foreach ($B as &$b) { $b['name'] = !empty($b['bill_campus']) ? $b['bill_campus'] . ' (' . $b['budget_category'] . ')' : $b['campus']; $b['type'] = $tl[$b['bill_type']]; $b['party'] = party_for((string)$b['bill_type'], proj_parties('rm', (int)$b['maint_project_id']), $b['supplier_name'])[1] ?: $b['contractor_name']; $b['value'] = (float)$b['total_amount']; $b['paidv'] = (float)$b['total_amount']; $b['head'] = $b['budget_category']; $b['net_payable'] = $b['total_amount']; } unset($b);
    } else {
        $B = rows('SELECT c.*, s.department, s.designation FROM opex_claims c LEFT JOIN opex_staff s ON s.name=c.staff_name');
        foreach ($B as &$b) { $b['name'] = $b['staff_name'] ?? '(no name)'; $b['type'] = $b['is_lump'] ? 'Jul–Sep opening' : date('M-y', strtotime($b['period_month'])); $b['party'] = $b['department']; $b['value'] = (float)$b['amount'];
            $b['paidv'] = (float)$b['amount']; $b['head'] = $b['head_name']; $b['invoice_date'] = null; $b['bill_ref'] = $b['type']; $b['region'] = $b['department'];
            if ($b['is_lump']) $b['payment_date'] = $b['payment_date'] ?: $b['period_month'];
            $b['net_payable'] = (float)$b['amount'] - (float)$b['adv_adjusted']; } unset($b);
    }
    $received = array_values(array_filter($B, fn($b) => $in($recvDate($b)) || ($sec === 'opex' && !$b['is_lump'] && !$recvDate($b) && $in($b['submission_date']))));
    $paid = array_values(array_filter($B, fn($b) => $in($b['payment_date'])));
    $pending = [];
    foreach ($B as $b) { $s = $stageAt($b, $to); if ($s && $s !== 'Paid') { $start = $recvDate($b) ?: $b['submission_date']; $b['stage_end'] = $s; $b['age'] = $start ? workdays($start, $to) : null; $pending[] = $b; } }
    usort($pending, fn($a, $b) => ($b['age'] ?? 0) <=> ($a['age'] ?? 0));
    usort($paid, fn($a, $b) => strcmp((string)$a['payment_date'], (string)$b['payment_date']));

    /* ---------------- budget vs consumed up to the end date ---------------- */
    $heads = rows('SELECT * FROM budget_heads WHERE financial_year = ? AND grp = ? ORDER BY sort_order', [$fy, $sec]);
    $bud = [];
    if ($sec === 'new_projects') {
        $cons = [];
        foreach (rows('SELECT pg.value prog, SUM(' . NP_OPENING_SQL . ') op FROM projects p LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE p.build_year_id=? GROUP BY pg.value', [$fyId]) as $r) $cons[$r['prog']] = (float)$r['op'];
        foreach ($B as $b) if ($b['payment_date'] && $b['payment_date'] <= $to && (int)$b['build_year_id'] === $fyId) $cons[$b['programme']] = ($cons[$b['programme']] ?? 0) + $b['paidv'];
        $by = []; foreach ($heads as $r) $by[$r['tracked_as'] ?: $r['name']][] = $r;
        foreach ($by as $t => $l) { $bb = array_sum(array_column($l, 'amount')); $c = $cons[$t] ?? 0; $bud[] = ['h' => implode(' + ', array_column($l, 'name')), 'b' => $bb, 'c' => $c, 'bal' => $bb - $c, 'u' => $bb ? $c / $bb : null]; }
    } elseif ($sec === 'solar') {
        $c = 0.0; $sby = []; foreach (rows('SELECT id, solar_build_year_id FROM projects') as $r) $sby[$r['id']] = (int)$r['solar_build_year_id'];
        foreach ($B as $b) if ($b['payment_date'] && $b['payment_date'] <= $to && (isset($b['sofy']) ? $b['sofy'] === $fy : ($sby[$b['project_id']] ?? 0) === $fyId)) $c += $b['paidv'];
        $bb = array_sum(array_column($heads, 'amount')); if ($heads) $bud[] = ['h' => implode(' + ', array_column($heads, 'name')), 'b' => $bb, 'c' => $c, 'bal' => $bb - $c, 'u' => $bb ? $c / $bb : null];
    } elseif ($sec === 'maintenance') {
        $P = rows('SELECT * FROM maint_projects WHERE financial_year = ? AND merged_into IS NULL', [$fy]);
        $byP = []; foreach ($B as $b) $byP[$b['maint_project_id']][] = $b;
        $cc = []; $nn = []; $allL = maint_lines_all();
        foreach ($P as $p) { $isF = !empty($p['is_fund']); if ($isF && $p['loa_date'] && $p['loa_date'] > $to) continue;
            $bl = $byP[$p['id']] ?? []; $closed = false; foreach ($bl as $b) if ($b['bill_type'] === 'final' && $b['payment_date'] && $b['payment_date'] <= $to) $closed = true;
            $aw = (float)$p['award_total'];   // L.E: actual when closed, else the PR amount (0 when none); a head-only project follows its bills
            $amt = $closed ? array_sum(array_column($bl, 'value')) : ($isF ? $aw : ((!$p['pr_date'] || $p['pr_date'] <= $to) ? (float)($p['pr_amount'] ?? 0) : 0));
            if ($amt <= 0) continue;
            $L = $allL[(int)$p['id']] ?? [];   // an award with several campuses: each campus hits its own category
            if (count($L) < 2) { $k = (string)$p['budget_category']; $cc[$k] = ($cc[$k] ?? 0) + $amt; $nn[$k] = ($nn[$k] ?? 0) + 1; }
            else foreach (maint_shares($L) as $l) { $k = (string)($l['budget_category'] ?: $p['budget_category']); $cc[$k] = ($cc[$k] ?? 0) + $amt * $l['w']; $nn[$k] = ($nn[$k] ?? 0) + 1; } }
        foreach ($heads as $hd) { $c = $cc[$hd['name']] ?? 0.0; $n = $nn[$hd['name']] ?? 0;
            $bud[] = ['h' => $hd['name'], 'b' => $hd['amount'], 'c' => $c, 'bal' => (float)$hd['amount'] - $c, 'u' => (float)$hd['amount'] ? $c / $hd['amount'] : null, 'n' => $n]; }
    } else {
        foreach ($heads as $hd) { $c = (float)($hd['opening_paid'] ?? 0) * (opex_opening_date($fy) <= $to ? 1 : 0); foreach ($B as $b) if ($b['head_name'] === $hd['name'] && $b['financial_year'] === $fy && $b['payment_date'] && $b['payment_date'] <= $to) $c += (float)$b['amount'];
            $bud[] = ['h' => $hd['name'], 'b' => $hd['amount'], 'c' => $c, 'bal' => (float)$hd['amount'] - $c, 'u' => (float)$hd['amount'] ? $c / $hd['amount'] : null]; }
    }

    /* ---------------- advances ---------------- */
    $adv = [];
    if ($sec === 'new_projects' || $sec === 'solar') {
        $at = $sec === 'solar' ? 'solar' : 'mobilization';
        foreach (rows('SELECT a.*, p.name FROM advances a JOIN projects p ON p.id=a.project_id WHERE a.advance_type=?', [$at]) as $a) {
            $recP = 0.0; $recTo = (float)$a['opening_recovered'];
            foreach ($B as $b) if ((int)$b['project_id'] === (int)$a['project_id'] && (float)$b['adv_deduction'] > 0 && $b['payment_date'] && $b['payment_date'] <= $to) { $recTo += (float)$b['adv_deduction']; if ($b['payment_date'] >= $from) $recP += (float)$b['adv_deduction']; }
            $given = $in($a['issue_date']) ? (float)$a['amount'] : 0.0; $out = ($a['issue_date'] && $a['issue_date'] <= $to) ? (float)$a['amount'] - $recTo : 0.0;
            if ($given || $recP || $out > 0.5) $adv[] = ['n' => $a['name'], 'd' => $a['issue_date'], 'amt' => $a['amount'], 'g' => $given, 'r' => $recP, 'o' => $out];
        }
        if ($sec === 'solar') foreach (rows('SELECT * FROM solar_projects WHERE adv_amount > 0') as $a) {
            $recTo = (float)$a['adv_opening_recovered']; $recP = 0.0;
            foreach ($B as $b) if (isset($b['solar_project_id']) && (int)$b['solar_project_id'] === (int)$a['id'] && (float)$b['adv_deduction'] > 0 && $b['payment_date'] && $b['payment_date'] <= $to) { $recTo += (float)$b['adv_deduction']; if ($b['payment_date'] >= $from) $recP += (float)$b['adv_deduction']; }
            $given = $in($a['adv_paid_date']) ? (float)$a['adv_amount'] : 0.0; $out = ($a['adv_paid_date'] && $a['adv_paid_date'] <= $to) ? (float)$a['adv_amount'] - $recTo : 0.0;
            if ($given || $recP || $out > 0.5) $adv[] = ['n' => $a['name'] . ' (Solar Only)', 'd' => $a['adv_paid_date'], 'amt' => $a['adv_amount'], 'g' => $given, 'r' => $recP, 'o' => $out];
        }
    } elseif ($sec === 'opex') {
        foreach (rows('SELECT * FROM opex_advances') as $a) {
            $given = $in($a['paid_date']) ? (float)$a['amount'] : 0.0; $ref = (float)$a['adjusted_amount'];
            $adjTo = 0.0; foreach ($B as $b) if ($b['staff_name'] === $a['staff_name'] && $b['head_name'] === $a['head_name'] && $b['payment_date'] && $b['payment_date'] <= $to) $adjTo += (float)$b['adv_adjusted'];
            if ($given || $ref || ($a['paid_date'] && $a['paid_date'] <= $to && (float)$a['balance'] > 0)) $adv[] = ['n' => $a['staff_name'] . ' — ' . $a['head_name'], 'd' => $a['paid_date'], 'amt' => $a['amount'], 'g' => $given, 'r' => $ref, 'o' => (float)$a['balance']];
        }
    }

    /* ---------------- breakdowns of paid in period ---------------- */
    $grp = function (array $list, string $k) { $o = []; foreach ($list as $b) { $g = $b[$k] ?: '(not set)'; $o[$g]['g'] = $g; $o[$g]['n'] = ($o[$g]['n'] ?? 0) + 1; $o[$g]['v'] = ($o[$g]['v'] ?? 0) + $b['paidv']; }
        usort($o, fn($a, $b) => $b['v'] <=> $a['v']); return array_values($o); };
    $byType = $grp($paid, 'type'); $byHead = $grp($paid, 'head'); $byRegion = $grp($paid, 'region'); $byParty = $grp($paid, 'party');
    $headLbl = $sec === 'opex' ? 'Budget head' : ($sec === 'maintenance' ? 'Budget category' : 'Programme');
    $regLbl = $sec === 'opex' ? 'Department' : 'Region';
    $partyLbl = $sec === 'opex' ? 'Department' : 'Contractor / Supplier';
    $byPerson = $sec === 'opex' ? $grp($paid, 'name') : [];
    return get_defined_vars();
}

/** Month-wise paid (FY months) and pending aging buckets — used by the A4 report. */
function report_extras(array $D, string $fy): array
{
    $y = (int)substr($fy, 0, 4); $months = [];
    for ($i = 0; $i < 12; $i++) { $k = date('Y-m', mktime(0, 0, 0, 7 + $i, 1, $y)); $months[$k] = 0.0; }
    foreach ($D['B'] as $b) { $pd = $b['payment_date'] ?? null; if ($pd && $pd <= $D['to'] && isset($months[substr($pd, 0, 7)])) $months[substr($pd, 0, 7)] += (float)$b['paidv']; }
    $buckets = ['0–15 days' => [0, 0.0], '16–30 days' => [0, 0.0], '31–60 days' => [0, 0.0], 'Over 60 days' => [0, 0.0], 'No date' => [0, 0.0]];
    $stages = [];
    foreach ($D['pending'] as $b) {
        $a = $b['age']; $k = $a === null ? 'No date' : ($a <= 15 ? '0–15 days' : ($a <= 30 ? '16–30 days' : ($a <= 60 ? '31–60 days' : 'Over 60 days')));
        $buckets[$k][0]++; $buckets[$k][1] += (float)$b['value'];
        $s = $b['stage_end']; $stages[$s][0] = ($stages[$s][0] ?? 0) + 1; $stages[$s][1] = ($stages[$s][1] ?? 0) + (float)$b['value'];
    }
    return ['months' => $months, 'buckets' => $buckets, 'stages' => $stages];
}

/* ===================== project-wise parts (awarded vs paid) ===================== */
/** Paid value per project and bill type (stage = Paid, up to an optional date). */
function paid_by_type(?string $asof = null): array
{
    $o = [];
    foreach (rows('SELECT project_id, bill_type, SUM(paid_value) v FROM v_bill_paid WHERE stage = "Paid"' . ($asof ? ' AND payment_date <= ?' : '') . ' GROUP BY project_id, bill_type', $asof ? [$asof] : []) as $r)
        $o[(int)$r['project_id']][$r['bill_type']] = (float)$r['v'];
    return $o;
}
/** Awarded vs paid in parts for one project (row of v_project_financials). Each award has its own bills: Building + tax = running, escalation and final bills;
 *  Material supply awarded = material bills; Expected cost of OFM steel = OFM bills. */
function project_parts(array $f, array $paid): array
{
    $g = fn($k) => (float)($paid[$k] ?? 0);
    $parts = [
        'services'    => ['label' => 'Services (building works incl. tax): running, escalation, final bills', 'award' => (float)$f['award_building'] + (float)$f['award_tax'],
                          'paid' => $g('running') + $g('escalation') + $g('final') + (float)$f['paid_till_jun_2026'] + (float)$f['paid_jul_aug_2026'] + (float)($f['opening_services_paid'] ?? 0)],
        'material'    => ['label' => 'Material supply: material bills', 'award' => (float)($f['award_material'] ?? 0), 'paid' => $g('material') + (float)($f['opening_material_total'] ?? 0)],
        'ofm'         => ['label' => 'OFM steel (expected cost): OFM bills', 'award' => (float)$f['ofm_expected_cost'], 'paid' => $g('ofm') + (float)($f['opening_ofm_total'] ?? 0)],
        'consultancy' => ['label' => 'Consultancy (design, BBS, survey, soil, architectural, other)', 'award' => (float)$f['award_consultancy_eff'], 'paid' => $g('consultancy') + (float)$f['opening_consultancy_paid'] + (float)($f['opening_consultancy_total'] ?? 0)],
    ];
    foreach ($parts as &$p) $p['pct'] = $p['award'] > 0 ? $p['paid'] / $p['award'] : null; unset($p);
    // flag uses bill payments only: the old "Paid Till June / Aug 2026" lump sums are not split into services and material
    $svBills = $parts['services']['award'] > 0 ? ($g('running') + $g('escalation') + $g('final')) / $parts['services']['award'] : null;
    $mAward = $parts['material']['award'] + $parts['ofm']['award']; $mPaid = $parts['material']['paid'] + $parts['ofm']['paid'];   // material and OFM together, for the flag
    $mt = $mAward > 0 ? $mPaid / $mAward : null;
    $flag = $mAward > 0 && $svBills !== null && $svBills > 0.30 && $svBills > (float)$mt;
    $parts['services']['pct_bills'] = $svBills;
    return ['parts' => $parts, 'flag' => $flag, 'mat' => ['award' => $mAward, 'paid' => $mPaid, 'pct' => $mt], 'retention_released' => $g('retention'), 'solar_paid' => $g('solar') + $g('solar_final'),
            'award_total' => array_sum(array_column($parts, 'award')), 'paid_total' => array_sum(array_column($parts, 'paid')) + $g('retention')];
}

/** Shared A4 page shell (same look as the management report). */
function a4_open(string $title, string $sub, string $back = 'reports'): string
{
    $css = '@page{size:A4 portrait;margin:13mm 12mm 15mm 12mm;@bottom-left{content:"TCF Cost & Accounts Control · ' . str_replace(['"', '<', '>'], '', $title) . '";font:8pt Arial,sans-serif;color:#86918B}@bottom-right{content:"Page " counter(page) " of " counter(pages);font:8pt Arial,sans-serif;color:#86918B}}'
     . '*{box-sizing:border-box}body{margin:0;background:#E9EEEB;font:9.5pt/1.35 "Segoe UI",Arial,sans-serif;color:#26302B}'
     . '.toolbar{position:sticky;top:0;background:#1D6D52;color:#fff;padding:8px 16px;display:flex;gap:10px;align-items:center;z-index:5;flex-wrap:wrap}.toolbar a,.toolbar button{background:#fff;color:#1D6D52;border:0;border-radius:3px;padding:6px 12px;font-weight:600;font-size:12px;cursor:pointer;text-decoration:none}.toolbar span{font-size:12px;opacity:.9}.toolbar form{display:flex;gap:6px;align-items:center}.toolbar select,.toolbar input{padding:5px;border-radius:3px;border:0;font-size:12px}'
     . '.sheet{width:210mm;min-height:297mm;margin:14px auto;background:#fff;padding:13mm 12mm;box-shadow:0 2px 10px rgba(0,0,0,.15)}'
     . '.head{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:3px solid #088C45;padding-bottom:8px;margin-bottom:12px}.head img{height:52px}.head .r{text-align:right}.head .r .k{font-size:8pt;letter-spacing:.08em;color:#F6921E;font-weight:700;text-transform:uppercase}.head .r h1{margin:2px 0 3px;font-size:15pt;color:#1D6D52}.head .r .m{font-size:8.5pt;color:#4F5B55}'
     . 'h2{font-size:11pt;color:#1D6D52;margin:14px 0 6px;padding-bottom:3px;border-bottom:1px solid #D5DDD8;break-after:avoid}'
     . '.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:6px}.kpi{border:1px solid #D5DDD8;border-top:3px solid #088C45;border-radius:3px;padding:7px 9px}.kpi .l{font-size:7.5pt;color:#4F5B55;text-transform:uppercase;letter-spacing:.04em}.kpi .v{font-size:13pt;font-weight:700;margin-top:2px}.kpi .s{font-size:7.5pt;color:#86918B}'
     . 'table.t{width:100%;border-collapse:collapse;font-size:8.5pt;margin-bottom:6px}table.t th{background:#EAF1EC;color:#1D6D52;text-align:left;font-weight:600;padding:4px 6px;border-bottom:1px solid #C9D3CD}table.t td{padding:3px 6px;border-bottom:1px solid #EEF2EF;vertical-align:top}table.t .n{text-align:right;white-space:nowrap}table.t tr.tot td{font-weight:700;border-top:1px solid #9FB0A6;background:#F6F8F7}table.t thead{display:table-header-group}table.t tr{break-inside:avoid}table.small{font-size:7.5pt}'
     . 'tr.flag td{background:#FDECEA}.flagbox{border:1px solid #E6A39B;background:#FDECEA;color:#8E2B20;padding:8px 10px;border-radius:3px;margin:8px 0;font-size:9pt}.okbox{border:1px solid #BFD8CA;background:#EAF4EC;color:#1D6D52;padding:8px 10px;border-radius:3px;margin:8px 0;font-size:9pt}'
     . '.pb{height:7px;background:#EEF2EF;border-radius:4px;overflow:hidden;min-width:60px}.pb span{display:block;height:100%}.muted{color:#86918B}.note{font-size:7.5pt;color:#86918B;margin-top:10px;border-top:1px solid #EEF2EF;padding-top:6px}'
     . '.sig{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:26px;font-size:8.5pt}.sig div{border-top:1px solid #9FB0A6;padding-top:4px;color:#4F5B55}'
     . '.newpage{break-before:page;page-break-before:always}.phead{display:flex;justify-content:space-between;align-items:flex-end;gap:10px;border-bottom:2px solid #088C45;padding-bottom:4px;margin:0 0 8px}.phead b{font-size:13pt;color:#1D6D52}.phead span{font-size:8pt;color:#4F5B55;text-align:right}'
     . '@media print{body{background:#fff}.toolbar{display:none}.sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}}';
    $me = row('SELECT full_name FROM users WHERE id = ?', [uid()]);
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . h($title) . '</title><link rel="icon" type="image/png" href="assets/favicon.png"><style>' . $css . '</style></head><body>'
        . '<div class="toolbar"><button onclick="window.print()">Print / Save as PDF</button><a href="' . h(url($back)) . '">← Back</a>%TOOLS%<span>A4 · choose “Save as PDF”, paper A4, tick “Background graphics”.</span></div>'
        . '<div class="sheet"><div class="head"><img src="assets/tcf-logo.png" alt="The Citizens Foundation"><div class="r"><div class="k">Engineering Department · Management Report</div><h1>' . h($title) . '</h1><div class="m">' . $sub . ' · Prepared ' . date('d-M-Y') . ($me ? ' by ' . h($me['full_name']) : '') . '</div></div></div>';
}
function a4_close(string $note = ''): string
{
    return ($note ? '<div class="note">' . $note . '</div>' : '') . '<div class="sig"><div>Prepared by</div><div>Reviewed by</div><div>Approved by</div></div></div></body></html>';
}
function a4_pbar($p): string { $w = max(0, min(100, (float)$p * 100)); $c = (float)$p > 1 ? '#C0392B' : ((float)$p > 0.9 ? '#F6921E' : '#088C45'); return '<div class="pb"><span style="width:' . round($w, 1) . '%;background:' . $c . '"></span></div>'; }

/** Budget vs consumed for a financial year — same rules as the Budget page. Returns [group => rows]. */
function fy_budget(string $fy): array
{
    $H = rows('SELECT * FROM budget_heads WHERE financial_year = ? ORDER BY sort_order', [$fy]);
    $fyId = (int)val("SELECT id FROM lookups WHERE list_name='financial_year' AND value=?", [$fy]);
    $np = [];
    foreach (rows("SELECT pg.value prog, SUM(" . NP_OPENING_SQL . ") op FROM projects p LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE p.build_year_id=? GROUP BY pg.value", [$fyId]) as $r) $np[$r['prog']] = (float)$r['op'];
    foreach (rows("SELECT pg.value prog, SUM(v.paid_value) pv FROM v_bill_paid v JOIN projects p ON p.id=v.project_id LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE v.stage='Paid' AND v.bill_type NOT IN ('solar','solar_final') AND p.build_year_id=? GROUP BY pg.value", [$fyId]) as $r) $np[$r['prog']] = ($np[$r['prog']] ?? 0) + (float)$r['pv'];
    $solar = (float)val("SELECT IFNULL(SUM(v.paid_value),0) FROM v_bill_paid v JOIN projects p ON p.id=v.project_id WHERE v.stage='Paid' AND v.bill_type IN ('solar','solar_final') AND p.solar_build_year_id=?", [$fyId])
           + (float)val("SELECT IFNULL(SUM(b.workdone_amount),0) FROM solar_project_bills b JOIN solar_projects sp ON sp.id=b.solar_project_id WHERE b.payment_date IS NOT NULL AND sp.school_ref_id IS NULL AND sp.solar_build_year=?", [$fy])
           + (float)val('SELECT IFNULL(SUM(awarded_amount),0) FROM solar_schools WHERE budget_fy = ?', [$fy]);   // existing schools charged to this year
    $mle = []; foreach (maint_split(rows('SELECT * FROM v_maint_projects WHERE financial_year=?', [$fy])) as $r) $mle[$r['budget_category']] = ($mle[$r['budget_category']] ?? 0) + (float)$r['le_amount'];
    $ox = []; foreach (rows('SELECT head_name, SUM(paid_amount) p FROM opex_claims WHERE financial_year=? GROUP BY head_name', [$fy]) as $r) $ox[$r['head_name']] = (float)$r['p'];
    foreach ($H as $r) if ($r['grp'] === 'opex' && $r['opening_paid'] !== null) $ox[$r['name']] = ($ox[$r['name']] ?? 0) + (float)$r['opening_paid'];   // Paid till Sep 2026 (head-wise)
    $out = ['new_projects' => [], 'solar' => [], 'maintenance' => [], 'opex' => []];
    $mk = fn($h, $b, $c) => ['h' => $h, 'b' => (float)$b, 'c' => (float)$c, 'bal' => (float)$b - (float)$c, 'u' => (float)$b ? (float)$c / (float)$b : null];
    $by = []; foreach ($H as $r) if ($r['grp'] === 'new_projects') $by[$r['tracked_as'] ?: $r['name']][] = $r;
    foreach ($by as $t => $l) $out['new_projects'][] = $mk(implode(' + ', array_column($l, 'name')), array_sum(array_column($l, 'amount')), $np[$t] ?? 0);
    $sl = array_values(array_filter($H, fn($r) => $r['grp'] === 'solar'));
    if ($sl) $out['solar'][] = $mk(implode(' + ', array_column($sl, 'name')), array_sum(array_column($sl, 'amount')), $solar);
    foreach ($H as $r) {
        if ($r['grp'] === 'maintenance') $out['maintenance'][] = $mk($r['name'], $r['amount'], $mle[$r['name']] ?? 0);
        if ($r['grp'] === 'opex') $out['opex'][] = $mk($r['name'], $r['amount'], $ox[$r['name']] ?? 0);
    }
    return $out;
}

/** Date the head-wise opening opex amount ("Paid till Sep") counts as paid: 30 September of the year. */
function opex_opening_date(string $fy): string { return substr($fy, 0, 4) . '-09-30'; }
