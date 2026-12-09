<?php
/**
 * School Building R&M - Letter of Award (LOA).
 * Everything is filled from the R&M project (LOA / PR, contractor, campuses, amounts, history); every part can be reworded on screen.
 * Only what the user changed is stored (bill_docs: rm_loa / project id), so the rest keeps following the project.
 * The standard wording (terms, mode of payment, signatories) can be saved once for all new LOAs (bill_docs: rm_loa_tpl / 0).
 */
function loa_can_edit(): bool { return is_admin() || role() === 'section_d'; }
function loa_date($d): string { $t = $d ? strtotime((string)$d) : false; return $t ? date('d/m/Y', $t) : ''; }
/** Sales-tax authority of a region (only a starting value - it can be typed). */
function loa_tax_name(?string $region): string
{
    $r = strtolower((string)$region);
    if (strpos($r, 'sindh') !== false || $r === 'south' || strpos($r, 'karachi') !== false) return 'SRB';
    if (strpos($r, 'south west') !== false || strpos($r, 'baloch') !== false) return 'BRA';
    if (strpos($r, 'north west') !== false || strpos($r, 'kp') !== false) return 'KPRA';
    return 'PRA';
}
const LOA_TERMS_A = "We understand that you have inspected the Site and its surroundings, and are familiar as to the scope of work, the hydrological and climatic conditions, the form and nature of the site, the quantities and material necessary for the completion of the works, the means of access to the site and other circumstances.\nWork shall be executed as per agreed scope of work, specification (attached) and mutually agreed Rates.\nContractor shall mobilize on site within three days after receiving of this Letter of Award other wise TCF reserves the rights to cancel this Letter.";
const LOA_TERMS_B = "Completion of work shall be by the date {DATE}\nStrict compliance is required to meet the completion date otherwise a minimum penalty of amount Rs. 100,000/- shall be deducted from each project, the letter of award shall be cancelled and the remaining works shall be completed through any other contractor at his risk & cost.\nIt shall be your responsibility to arrange electricity, water, temporary facilities and storage for construction purpose etc. at your own cost. Consumption charges are also to be borne by you.\nThe contract shall not be sub contracted to any other party/contractor.\nThe contractor shall make site clearance within three days of completion of work\nIf the progress of work is delayed due to reasons beyond the control of contractor, the contractor will notify TCF giving complete justification and the Engineering department may recommend the extension in completion time for approval.\nIt is the responsibility of the contractor to ensure health and safety measures on site before starting any measure activity to avoid any mishap on site.\nIf contractor withdraws the project at any stage during the execution, TCF is not liable to pay anything for incomplete work.\nTCF reserves the right to increase or decrease the scope of work of any item at any time as per mutually agreed rates.\nTCF will not allow the contractor staff/labor inside the school premises neither after working hours nor for night stay.\nThis LOA is based upon measurements from drawings; however, payment shall be made as per actual work done on site.";
const LOA_PAY = "For works of value up to Rs 1 million only one invoice (full and final) would be acceptable for payment processing.\nFor works between Rs 1 and 2 million only two invoices would be acceptable for payment processing\nFor works between Rs 2 to 3 million only three invoices would be acceptable for payment processing\nSimilar limit on the number of invoices would be applicable for works more than 3 million.\nFinal bill should not be less than 30% of the total awarded amount of the project.";
const LOA_SIGNS = "Manager Procurement\nDM – R & M\nSMCB\nSPM\nSME/HOC\nVP Engineering";
/** The boxes of the LOA form: key => [label, kind]. kind: text | date | area (several lines). */
const LOA_FIELDS = [
    'title' => ['Title of the letter', 'text'], 'title2' => ['Second line of the title', 'text'], 'subtitle' => ['Heading under the title', 'text'], 'sme_name' => ['SME Name', 'text'], 'apm_name' => ['APM Name', 'text'], 'region_title' => ['Region (heading)', 'text'], 'mqi_note' => ['MQI note beside the region', 'text'],
    'loa_ref' => ['LOA Ref', 'text'], 'loa_date' => ['LOA Date', 'date'], 'pr_ref' => ['PR Ref', 'text'], 'pr_date' => ['PR Date', 'date'], 'budget' => ['Budget (year)', 'text'], 'budget_category' => ['Budget Category', 'text'], 'mqi_category' => ['MQI Category', 'select'],
    'contractor' => ['Contractor Name', 'text'], 'contractor_status' => ['Contractor Status', 'text'], 'contractor_email' => ['Contractor E-Mail', 'text'], 'completion_date' => ['Completion date (printed in the terms)', 'date'],
    'hist_year' => ['Previous history — Year of Construction', 'text'], 'hist_last' => ['Previous history — Last Maintained', 'text'], 'hist_contractor' => ['Previous history — Last Contractor', 'text'], 'hist_cost' => ['Previous history — Cost Expense (PKR)', 'text'], 'hist_remarks' => ['Previous history — Remarks', 'area'],
    'intro' => ['Opening sentence', 'area'], 'terms_a' => ['Terms before the Award Summary — one term per line (numbered 1, 2, 3 ...)', 'area'], 'amount_note' => ['Sentence under the Award Summary', 'area'],
    'terms_b' => ['Terms after the Award Summary — one per line; the numbers continue. {DATE} = the completion date', 'area'], 'pay_intro' => ['Mode of payments — opening sentence', 'area'], 'pay' => ['Mode of payments — one point per line (a, b, c ...)', 'area'],
    'closing' => ['Closing sentence', 'area'], 'signs' => ['Signatories — one per line. Four in a row; COO and CEO are added by the LOA amount', 'area'], 'accept' => ['Acceptance line', 'text'], 'sign_line' => ['Line under the contractor signature', 'text'],
];
const LOA_TPL_KEYS = ['title', 'title2', 'subtitle', 'intro', 'terms_a', 'amount_note', 'terms_b', 'pay_intro', 'pay', 'closing', 'signs', 'accept', 'sign_line', 'sme_name', 'apm_name'];

/** One LOA covers every R&M project that carries the same LOA No. (same year). Returns those projects, the first one (lowest id) leading. */
function loa_group(array $P): array
{
    $no = strtolower(trim((string)($P['loa_no'] ?? '')));
    if ($no === '') return [$P];
    $G = rows("SELECT * FROM v_maint_projects WHERE is_fund = 0 AND LOWER(TRIM(loa_no)) = ? AND financial_year <=> ? ORDER BY id", [$no, $P['financial_year'] ?? null]);
    return $G ?: [$P];
}
/** Contractor's email from the Contractor list: the exact name first, then the same name written a little differently (dots, spaces, capitals, "Pvt Ltd"). */
function loa_con_email(string $name): string
{
    $name = trim($name); if ($name === '') return '';
    $e = (string)(contractor_email($name) ?? ''); if ($e !== '') return $e;
    $key = fn(string $s) => preg_replace('/(pvt|private|ltd|limited|smc)+$/', '', preg_replace('/[^a-z0-9]+/', '', strtolower(str_replace('&', 'and', $s))));
    $k = $key($name); if ($k === '') return '';
    try { foreach (rows("SELECT name, email FROM contractors WHERE TRIM(IFNULL(email, '')) <> '' ORDER BY is_active DESC, id") as $c) if ($key((string)$c['name']) === $k) return trim((string)$c['email']); } catch (Throwable $e2) {}
    return '';
}
const LOA_MQI = ['Good', 'Poor', 'Excellent', 'Average'];
/** School category (Primary / Secondary / ...) of the Unit IDs, from the OMS list, else from the Campus List. */
function loa_school_cat(array $units): string
{
    $map = ['PR' => 'Primary', 'SC' => 'Secondary', 'HS' => 'Higher Secondary', 'EL' => 'EL']; $out = [];
    foreach ($units as $u) { $t = '';
        try { $t = trim((string)val("SELECT school_type FROM solar_schools WHERE unit_id = ? AND TRIM(IFNULL(school_type, '')) <> '' ORDER BY (unit_status = 'Active') DESC, id LIMIT 1", [$u])); } catch (Throwable $e) {}
        if ($t === '') { try { $j = json_decode((string)val('SELECT data_json FROM maint_campuses WHERE unit_id = ? LIMIT 1', [$u]), true); foreach (explode('|', (string)($j['School Types'] ?? '')) as $x) { $x = trim($x); if ($x !== '') { $t = $map[strtoupper($x)] ?? $x; break; } } } catch (Throwable $e) {} }
        if ($t !== '') $out[$map[strtoupper($t)] ?? $t] = 1; }
    return implode(' & ', array_keys($out));
}
/** MQI category (Good / Poor / Excellent / Average) of the Unit IDs: "MQI Overall" of the Campus List. */
function loa_mqi(array $units): string
{
    $out = [];
    foreach ($units as $u) { try { $j = json_decode((string)val('SELECT data_json FROM maint_campuses WHERE unit_id = ? LIMIT 1', [$u]), true); $m = ucfirst(strtolower(trim((string)($j['MQI Overall'] ?? '')))); if (in_array($m, LOA_MQI, true)) $out[$m] = 1; } catch (Throwable $e) {} }
    return implode(' / ', array_keys($out));
}
/** Who signs, by the amount of the LOA: up to 800,000 the VP is the last; 800,001 to 5,000,000 the COO too; above 5,000,000 the CEO too. */
const LOA_COO_FROM = 800000; const LOA_CEO_FROM = 5000000;
function loa_signs(string $base, float $amount): string
{
    $l = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $base)), fn($x) => $x !== '' && !preg_match('/^(COO|CEO|Chief (Operating|Executive) Officer)\b/i', $x)));
    if ($amount > LOA_COO_FROM) $l[] = 'COO';
    if ($amount > LOA_CEO_FROM) $l[] = 'CEO';
    return implode("\n", $l);
}
/** Automatic values of an LOA (from the project(s) of the LOA No. and the saved standard wording). */
function loa_auto(array $P): array
{
    $G = loa_group($P); $P = $G[0];
    $uniq = fn(string $k) => array_values(array_unique(array_filter(array_map(fn($g) => trim((string)($g[$k] ?? '')), $G), fn($x) => $x !== '')));
    $tpl = doc_get('rm_loa_tpl', 0);
    $region = implode(' / ', $uniq('region'));
    $fy = (string)($P['financial_year'] ?? ''); $budget = preg_match('/^(\d{4})-(\d{2})$/', $fy, $m) ? $m[1] . '-' . substr($m[1], 0, 2) . $m[2] : $fy;
    $rowsX = maint_split($G); $cats = array_values(array_unique(array_filter(array_column($rowsX, 'budget_category'))));
    $loa = trim((string)($P['loa_no'] ?? '')); if ($loa !== '' && ctype_digit($loa)) $loa = str_pad($loa, 3, '0', STR_PAD_LEFT);
    $tax = loa_tax_name($region);
    // previous work on the same Unit IDs / School IDs
    // Previous History: the latest finished Regular maintenance of each campus, from the Maintenance Status sheet (before this year's work)
    $hist = ['last' => [], 'con' => [], 'cost' => [], 'year' => []]; $many = count($rowsX) > 1;
    foreach ($rowsX as $r) { $u = split_ids($r['unit_ids'] ?? ''); $j = maint_last_job($u, $fy); $pl = maint_hist_place($u);
        $tag = $many ? ' (' . trim((string)($r['campus'] ?? '')) . ')' : '';
        $hist['last'][] = ($j ? (string)$j['fiscal_year'] : 'No Work in last 3 Years') . $tag;
        $hist['con'][] = ($j && trim((string)$j['contractor']) !== '' ? (string)$j['contractor'] : 'Nil') . $tag;
        $c = $j ? ((float)$j['amount_paid'] > 0 ? (float)$j['amount_paid'] : (float)$j['estimated_cost']) : 0; $hist['cost'][] = ($c > 0 ? number_format($c) : 'Nil') . $tag;
        $yr = trim((string)($r['school_est_year'] ?? '')) ?: trim((string)($pl['built_year'] ?? '')); if ($yr !== '') $hist['year'][] = $yr . $tag; }
    $hj = function (array $a) { $a = array_values(array_unique($a)); return implode(' / ', $a); };
    $allSame = fn(array $a, string $v) => count(array_unique(array_map(fn($x) => preg_replace('/ \(.*\)$/', '', $x), $a))) === 1 && strpos($a[0] ?? '', $v) === 0;
    $a = [
        'title' => 'LETTER OF AWARD', 'title2' => '(Engineering Department TCF)', 'subtitle' => 'Construction & Rehabilitation of TCF Flagship Schools', 'sme_name' => '', 'apm_name' => '', 'region_title' => $region === '' ? '' : (stripos($region, 'region') !== false ? $region : $region . ' Region'),
        'mqi_note' => $budget !== '' ? '(Included in MQI ' . $budget . ')' : '', 'loa_ref' => $loa, 'loa_date' => (string)($P['loa_date'] ?? ''), 'pr_ref' => implode(' / ', $uniq('pr_no')), 'pr_date' => (string)($P['pr_date'] ?? ''),
        'budget' => $budget, 'budget_category' => implode(' / ', $cats) ?: (string)($P['budget_category'] ?? ''), 'mqi_category' => loa_mqi(array_merge(...(array_map(fn($r) => split_ids($r['unit_ids'] ?? ''), $rowsX) ?: [[]]))),   // Good / Poor / Excellent / Average: MQI Overall of the Campus List; chosen from a list on the LOA page
        'contractor' => (string)($P['contractor_name'] ?? ''), 'contractor_status' => 'Registered in ' . $tax, 'contractor_email' => loa_con_email((string)($P['contractor_name'] ?? '')),
        'completion_date' => !empty($P['loa_date']) ? date('Y-m-d', strtotime($P['loa_date'] . ' +3 months')) : '',
        'hist_year' => $hj($hist['year']),
        'hist_last' => $allSame($hist['last'], 'No Work') ? 'No Work in last 3 Years' : $hj($hist['last']),
        'hist_contractor' => $allSame($hist['con'], 'Nil') ? 'Nil' : $hj($hist['con']), 'hist_cost' => $allSame($hist['cost'], 'Nil') ? 'Nil' : $hj($hist['cost']), 'hist_remarks' => '',
        'intro' => 'We are pleased to inform you that you are being awarded the below mentioned work subject to the following terms and conditions.',
        'terms_a' => LOA_TERMS_A, 'amount_note' => 'The above-mentioned amount includes contractor profit and all taxes.', 'terms_b' => LOA_TERMS_B,
        'pay_intro' => 'All Payments shall be made as per the following schedule, and shall be subjected to tax deduction as per government rules:', 'pay' => LOA_PAY,
        'closing' => 'You are requested to start the physical work on site within three days of receipt of this letter. Please sign and return a copy of this letter as token of your acceptance',
        'signs' => LOA_SIGNS, 'accept' => 'I accept all the above terms and conditions.', 'sign_line' => 'Contractor’s Signature with stamp',
    ];
    foreach (LOA_TPL_KEYS as $k) if (isset($tpl[$k]) && trim((string)$tpl[$k]) !== '') $a[$k] = (string)$tpl[$k];
    $a['signs'] = loa_signs((string)$a['signs'], (float)array_sum(array_column($rowsX, 'award_total')));   // the COO / CEO are added by the amount of the LOA
    // Award Summary: one row per campus of the award
    $a['rows'] = []; $a['group'] = array_map(fn($g) => ['id' => (int)$g['id'], 'campus' => (string)$g['campus'], 'pr_no' => (string)$g['pr_no'], 'contractor' => (string)$g['contractor_name'], 'award' => (float)$g['award_total']], $G);
    foreach ($rowsX as $r) {
        $u = split_ids($r['unit_ids'] ?? ''); $s = split_ids($r['school_ids'] ?? ''); $o = null;
        try { if ($u) $o = row('SELECT area, town, district, school_id FROM solar_schools WHERE unit_id = ? LIMIT 1', [$u[0]]); if (!$o && $s) $o = row('SELECT area, town, district, school_id FROM solar_schools WHERE school_id = ? LIMIT 1', [$s[0]]); } catch (Throwable $e) {}
        $pl = maint_hist_place(array_slice($u, 0, 1)); if ($pl && trim((string)$pl['area']) !== '') $o = ['area' => $pl['area'], 'town' => $pl['local_name'], 'district' => ''] + (array)$o;   // the Maintenance Status sheet knows the area and the local name
        $reg = trim((string)($r['region'] ?? ''));
        $a['rows'][] = ['region' => $reg === '' ? '' : (stripos($reg, 'region') !== false ? $reg : $reg . ' Region'), 'area' => (string)($o['area'] ?? ''), 'location' => trim(implode(', ', array_filter([(string)($o['town'] ?? ''), (string)($o['district'] ?? '')]))),
            'campus' => (string)($r['campus'] ?? ''), 'category' => loa_school_cat($u), 'school' => implode("\n", $s), 'unit' => implode("\n", $u), 'amount' => (float)$r['award_total']];
    }
    return $a;
}
/** The LOA as it prints: automatic values with the user's own changes on top. */
function loa_spec(array $P): array
{
    $a = loa_auto($P); $P = loa_group($P)[0]; $d = doc_get('rm_loa', (int)$P['id']); $v = [];   // the letter belongs to the first project of the LOA No.
    foreach (LOA_FIELDS as $k => $_) $v[$k] = array_key_exists($k, $d) ? (string)$d[$k] : (string)$a[$k];
    $rowsT = [];
    foreach ($a['rows'] as $i => $r) { foreach (['region', 'area', 'location', 'campus', 'category', 'school', 'unit'] as $c) if (isset($d['rows'][$i][$c])) $r[$c] = (string)$d['rows'][$i][$c]; $rowsT[] = $r; }
    $lines = fn($t) => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)$t)), fn($x) => $x !== ''));
    $cd = loa_date($v['completion_date']);
    $head = [['LOA Ref:', $v['loa_ref']], ['LOA Date:', loa_date($v['loa_date'])], ['PR Ref:', $v['pr_ref']], ['PR Date:', loa_date($v['pr_date'])], ['Budget:', $v['budget']], ['Budget Category:', $v['budget_category']], ['MQI Category:', $v['mqi_category']]];
    $left = []; if (trim($v['sme_name']) !== '') $left[] = 'SME Name: ' . $v['sme_name']; if (trim($v['apm_name']) !== '') $left[] = 'APM Name: ' . $v['apm_name'];
    $total = array_sum(array_column($rowsT, 'amount'));
    return ['v' => $v, 'auto' => $a, 'own' => $d, 'title' => trim($v['title']), 'title2' => trim($v['title2']), 'subtitle' => trim($v['subtitle']), 'sme' => trim($v['sme_name']), 'apm' => trim($v['apm_name']), 'left' => $left, 'head' => $head, 'region' => trim($v['region_title']), 'mqi_note' => trim($v['mqi_note']),
        'contractor' => [['Contractor Name:', $v['contractor']], ['Contractor Status:', $v['contractor_status']], ['Contractor E-Mail:', $v['contractor_email']]],
        'intro' => trim($v['intro']), 'terms_a' => $lines($v['terms_a']), 'rows' => $rowsT, 'total' => $total, 'amount_note' => trim($v['amount_note']),
        'terms_b' => array_map(fn($t) => str_replace('{DATE}', $cd !== '' ? $cd : '__________', $t), $lines($v['terms_b'])), 'pay_intro' => trim($v['pay_intro']), 'pay' => $lines($v['pay']),
        'closing' => trim($v['closing']), 'signs' => $lines($v['signs']), 'accept' => trim($v['accept']), 'sign_line' => trim($v['sign_line']),
        'history' => [['Year of Construction:', $v['hist_year']], ['Last Maintained:', $v['hist_last']], ['Last Contractor:', $v['hist_contractor']], ['Cost Expense (PKR):', $v['hist_cost']], ['Remarks:', $v['hist_remarks']]],
        'file' => 'LOA_' . preg_replace('/[^A-Za-z0-9]+/', '_', substr(trim($v['loa_ref'] . '_' . $v['contractor'] . '_' . implode('_', array_map(fn($r) => str_replace("\n", '_', (string)$r['unit']), $rowsT))), 0, 90)), 'group' => $a['group']];
}

/** On-screen preview. */
function loa_html(array $S): string
{
    $e = fn($x) => nl2br(h((string)$x));
    $h = '<div class="panel" style="padding:22px 26px;max-width:980px;font-size:12.5px;line-height:1.5">';
    $td = 'border:1px solid #333;padding:4px 7px';
    $h .= '<table style="width:100%;border-collapse:collapse;font-size:12px;margin-bottom:12px"><tr><td rowspan="3" style="' . $td . ';width:21%;text-align:center"><img src="assets/tcf-logo-print.png" alt="The Citizens Foundation" style="max-width:120px"></td>'
        . '<td rowspan="3" style="' . $td . ';background:#ececf0;text-align:center;width:50%"><div style="font-weight:700;font-size:15px;letter-spacing:4px">' . h($S['title']) . '</div><div style="font-weight:700;font-size:14px">' . h($S['title2']) . '</div></td>';
    $hr = $S['head']; $cell = fn($i) => '<td style="' . $td . ';width:12%">' . ($i === 0 ? '<b>' : '') . h($hr[$i][0]) . ($i === 0 ? '</b>' : '') . '</td><td style="' . $td . ';text-align:center">' . ($i === 0 ? '<b>' : '') . h($hr[$i][1]) . ($i === 0 ? '</b>' : '') . '</td>';
    $h .= $cell(0) . '</tr><tr>' . $cell(1) . '</tr><tr>' . $cell(2) . '</tr>'
        . '<tr><td style="' . $td . '">SME Name: ' . h($S['sme']) . '</td><td rowspan="3" style="' . $td . ';background:#ececf0;text-align:center;font-weight:700;font-size:13.5px">' . h($S['subtitle']) . '</td>' . $cell(3) . '</tr>'
        . '<tr><td rowspan="2" style="' . $td . '">APM Name: ' . h($S['apm']) . '</td>' . $cell(4) . '</tr><tr>' . $cell(5) . '</tr>'
        . '<tr><td style="' . $td . ';text-align:center">' . h($S['region']) . '</td><td style="' . $td . ';background:#ececf0;text-align:center"><b>' . h($S['mqi_note']) . '</b></td>' . $cell(6) . '</tr></table><div><table style="display:none">';
    $h .= '</table></div><table style="font-size:12.5px">';
    foreach ($S['contractor'] as [$k, $val]) $h .= '<tr><td style="padding-right:12px">' . h($k) . '</td><td><b>' . h($val) . '</b></td></tr>';
    $h .= '</table><p style="margin:12px 0 6px">Dear Contractor,</p><p style="margin:0 0 8px">' . $e($S['intro']) . '</p>';
    $n = 0; $ol = function (array $items) use (&$n) { $o = '<table style="font-size:12.5px;margin:0 0 6px">'; foreach ($items as $t) { $n++; $o .= '<tr><td style="vertical-align:top;width:28px">' . $n . '</td><td style="text-align:justify">' . h($t) . '</td></tr>'; } return $o . '</table>'; };
    $h .= $ol($S['terms_a']) . '<p style="margin:10px 0 4px"><b>Award Summary</b></p><div class="scrollx"><table class="ledger"><thead><tr><th>S.No</th><th>Region</th><th>Area</th><th>Location</th><th>Campus Name</th><th>School Category</th><th>School ID</th><th>Unit ID</th><th class="num">Awarded Amount</th></tr></thead><tbody>';
    foreach ($S['rows'] as $i => $r) $h .= '<tr><td>' . ($i + 1) . '</td><td>' . h($r['region']) . '</td><td>' . h($r['area']) . '</td><td>' . h($r['location']) . '</td><td>' . $e($r['campus']) . '</td><td>' . $e($r['category']) . '</td><td class="mono">' . $e($r['school']) . '</td><td class="mono">' . $e($r['unit']) . '</td><td class="num">' . number_format($r['amount']) . '</td></tr>';
    if (count($S['rows']) > 1) $h .= '<tr class="total"><td colspan="8">Total</td><td class="num">' . number_format($S['total']) . '</td></tr>';
    $h .= '</tbody></table></div><p style="margin:6px 0 8px">' . $e($S['amount_note']) . '</p>' . $ol($S['terms_b']);
    $h .= '<p style="margin:10px 0 4px"><b>MODE OF PAYMENTS:</b></p><p style="margin:0 0 4px">' . $e($S['pay_intro']) . '</p><table style="font-size:12.5px">';
    foreach ($S['pay'] as $i => $t) $h .= '<tr><td style="vertical-align:top;width:28px">' . chr(97 + $i % 26) . '</td><td>' . h($t) . '</td></tr>';
    $h .= '</table><p style="margin:8px 0 26px">' . $e($S['closing']) . '</p><div style="display:grid;grid-template-columns:repeat(4,1fr);gap:34px 16px">';
    foreach ($S['signs'] as $sg) $h .= '<div style="border-top:1px solid #333;padding-top:3px;text-align:center"><b>' . h($sg) . '</b></div>';
    $h .= '</div><div style="display:flex;justify-content:space-between;gap:30px;margin-top:26px"><div>' . h($S['accept']) . '<div style="margin-top:44px;border-top:1px solid #333;padding-top:3px;display:inline-block">' . h($S['sign_line']) . '</div></div><table style="font-size:12.5px"><tr><td colspan="2"><b>' . h($S['history_title'] ?? 'Previous History') . '</b></td></tr>';
    foreach ($S['history'] as [$k, $val]) $h .= '<tr><td style="padding-right:12px;vertical-align:top;white-space:nowrap">' . h($k) . '</td><td style="max-width:380px">' . $e($val) . '</td></tr>';
    return $h . '</table></div></div>';
}

/** PDF - A4 portrait, in the layout of the printed TCF Letter of Award: the boxed heading on every page, boxed Award Summary,
 *  signature spaces and the Previous History box in their fixed places, "Page 1 of 2" at the foot. */
function pdf_loa(array $S): void
{
    require_once APP_DIR . '/lib/DocPdf.php';
    $p = new class('P', 'mm', 'A4') extends FPDF {
        public $S = []; public $L = 14.0; public $W = 182.0;
        function lines(float $w, string $txt): int {   // lines a MultiCell of width $w needs - counted the way FPDF breaks them (a long word without spaces is cut at the edge)
            $max = $w - 2 * $this->cMargin - 0.01; $n = 0;
            foreach (explode("\n", pdf_t($txt)) as $s) { $nb = strlen($s); $sep = -1; $i = 0; $j = 0; $l = 0.0;
                while ($i < $nb) { $c = $s[$i]; if ($c === ' ') $sep = $i; $l += $this->GetStringWidth($c);
                    if ($l > $max) { if ($sep === -1) { if ($i === $j) $i++; } else $i = $sep + 1; $sep = -1; $j = $i; $l = 0.0; $n++; }
                    else $i++; }
                $n++; }
            return max(1, $n);
        }
        /** Text centred (both ways) in a box, with the box drawn. */
        function box(float $x, float $y, float $w, float $h, string $txt, string $align = 'C', bool $border = true, float $lh = 3.7) {
            if ($border) $this->Rect($x, $y, $w, $h);
            $n = $this->lines($w, $txt); $this->SetXY($x, $y + max(0, ($h - $n * $lh) / 2)); $this->MultiCell($w, $lh, pdf_t($txt), 0, $align);
        }
        function Header() {
            $S = $this->S; $x = $this->L; $y = 17.0; $wl = 38.5; $wm = 92.0; $wk = 22.5; $wv = 29.0; $H = 41.0;
            $this->SetLineWidth(0.25); $this->SetDrawColor(0); $this->SetTextColor(0);
            // middle column: light grey
            $this->SetFillColor(236, 236, 240); $this->Rect($x + $wl, $y, $wm, $H, 'F');
            // left column: logo, SME, APM, region
            $logo = __DIR__ . '/../../assets/tcf-logo-print.png';
            if (is_file($logo)) $this->Image($logo, $x + 4.2, $y + 2.2, 30);
            $this->Rect($x, $y, $wl, 20.8);
            $this->SetFont('Helvetica', '', 6.6);
            $this->box($x, $y + 20.8, $wl, 5.6, 'SME Name: ' . ($S['sme'] ?? ''), 'L'); $this->box($x, $y + 26.4, $wl, 8.1, 'APM Name: ' . ($S['apm'] ?? ''), 'L');
            $this->box($x, $y + 34.5, $wl, 6.5, (string)($S['region'] ?? ''), 'C');
            // middle column: title, heading, MQI note
            $xm = $x + $wl; $this->Rect($xm, $y, $wm, 15.2); $this->Rect($xm, $y + 15.2, $wm, 19.3); $this->Rect($xm, $y + 34.5, $wm, 6.5);
            $this->SetFont('Helvetica', 'B', 12.5); $t = pdf_t((string)($S['title'] ?? '')); $sp = implode(' ', str_split(str_replace(' ', "\x01", $t))); $sp = str_replace("\x01", '  ', $sp);   // letter-spaced, as printed
            $this->SetXY($xm, $y + 2.6); $this->Cell($wm, 5.2, $this->GetStringWidth($sp) < $wm - 4 ? $sp : $t, 0, 2, 'C');
            $this->SetFont('Helvetica', 'B', 11.5); $this->SetX($xm); $this->Cell($wm, 5.6, pdf_t((string)($S['title2'] ?? '')), 0, 0, 'C');
            $this->SetFont('Helvetica', 'B', 10.5); $this->box($xm + 8, $y + 15.2, $wm - 16, 19.3, (string)($S['subtitle'] ?? ''), 'C', false, 5);
            $this->SetFont('Helvetica', 'B', 7.6); $this->box($xm, $y + 34.5, $wm, 6.5, (string)($S['mqi_note'] ?? ''), 'C', false);
            // right column: seven boxes
            $xk = $xm + $wm; $hs = [5.6, 5.3, 4.9, 5.2, 5.6, 7.9, 6.5]; $yy = $y;
            foreach (($S['head'] ?? []) as $i => [$k, $v]) { $h = $hs[$i] ?? 5.6;
                $this->SetFont('Helvetica', $i === 0 ? 'B' : '', 7.4); $lab = $k === 'Budget Category:' ? "Budget\nCategory:" : $k; $this->box($xk, $yy, $wk, $h, $lab, 'L', true, 3.4);
                $fs = 7.6; $this->SetFont('Helvetica', $i === 0 ? 'B' : '', $fs); while ($fs > 5.2 && $this->lines($wv, (string)$v) * ($fs * 0.45) > $h - 0.6) { $fs -= 0.4; $this->SetFont('Helvetica', $i === 0 ? 'B' : '', $fs); }   // a long value is printed smaller so it stays in its box
                $this->box($xk + $wk, $yy, $wv, $h, (string)$v, 'C', true, $fs * 0.45); $yy += $h; }
            $this->SetY($y + $H + 5.2);
        }
        function Footer() { $this->SetY(-17); $this->SetFont('Helvetica', '', 6.6); $this->Cell(0, 4, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'C'); }
    };
    $p->S = $S; $p->AliasNbPages(); $p->SetMargins(14, 17, 14); $p->SetAutoPageBreak(true, 21); $p->SetTitle(pdf_t('Letter of Award ' . ($S['v']['loa_ref'] ?? '')));
    $p->AddPage(); $L = 14.0; $W = 182.0; $F = 7.4; $LH = 3.55; $IND = 7.6;
    $need = function (float $h) use ($p) { if ($p->GetY() + $h > $p->GetPageHeight() - 21) $p->AddPage(); };
    // ---- contractor
    foreach ($S['contractor'] as [$k, $v]) { $p->SetFont('Helvetica', '', $F + 0.2); $p->Cell(28, 4.7, pdf_t($k), 0, 0); $p->SetFont('Helvetica', 'B', $F + 0.2); $p->Cell(0, 4.7, pdf_t($v), 0, 1); }
    $p->Ln(1.2); $p->SetFont('Helvetica', '', $F + 0.2); $p->Cell(0, 4.7, 'Dear Contractor,', 0, 1); $p->Ln(4); $p->MultiCell($W, $LH, pdf_t($S['intro']), 0, 'L'); $p->Ln(3.4);
    // ---- numbered terms: the number sits at the middle of its paragraph
    $n = 0;
    $list = function (array $items, ?callable $lab = null, float $gap = 1.9, ?string $boldTail = null) use ($p, &$n, $need, $W, $L, $F, $LH, $IND) {
        foreach ($items as $i => $t) { $n++; $p->SetFont('Helvetica', '', $F + 0.2); $h = $p->lines($W - $IND, $t) * $LH; $need($h + $gap);
            $y = $p->GetY(); $p->SetXY($L, $y + ($h - $LH) / 2); $p->Cell($IND, $LH, $lab ? $lab($i) : (string)$n, 0, 0, 'C');
            $p->SetXY($L + $IND, $y); $p->MultiCell($W - $IND, $LH, pdf_t($t), 0, 'L'); $p->SetY($y + $h + $gap); } };
    $list($S['terms_a']);
    // ---- Award Summary (boxed, each Unit ID in its own box)
    $cw = [8.6, 20.0, 17.0, 27.4, 28.0, 19.0, 19.0, 16.5, 26.5]; $hd = ['S.No', 'Region', 'Area', 'Location', 'Campus Name', "School\nCategory", 'School ID', 'Unit ID', 'Awarded Amount'];
    // column widths follow what is written: a column with longer wording gets more room, the others give way; the table always fills the page width
    $wOf = function (string $t) use ($p) { $m = 0.0; foreach (explode("\n", pdf_t($t)) as $ln) $m = max($m, $p->GetStringWidth($ln)); return $m + 3.2; };
    $min = [8.5, 16.0, 14.0, 20.0, 24.0, 16.0, 14.0, 14.0, 22.0]; $nat = $min; $p->SetFont('Helvetica', 'B', $F + 0.2);
    foreach ($hd as $i => $t) $nat[$i] = max($nat[$i], $wOf($t));
    $p->SetFont('Helvetica', '', $F);
    foreach ($S['rows'] as $ri => $r) foreach ([0 => (string)($ri + 1), 1 => $r['region'], 2 => $r['area'], 3 => $r['location'], 4 => $r['campus'], 5 => $r['category'], 6 => str_replace("\n", ' & ', (string)$r['school']), 7 => (string)$r['unit'], 8 => number_format($r['amount'])] as $i => $t) $nat[$i] = max($nat[$i], $wOf((string)$t));
    if (count($S['rows']) > 1) $nat[8] = max($nat[8], $wOf(number_format($S['total'])) + 1);
    $nat[6] = min($nat[6], 30.0); $flex = [1, 2, 3, 4, 5]; $fix = [0, 6, 7, 8]; $fixW = 0.0; foreach ($fix as $i) $fixW += $nat[$i]; $flexW = 0.0; foreach ($flex as $i) $flexW += $nat[$i];
    if ($fixW + $flexW <= $W) { $k = $W / ($fixW + $flexW); foreach ($nat as $i => $x) $cw[$i] = $x * $k; }
    else { $room = $W - $fixW; $minF = 0.0; foreach ($flex as $i) $minF += $min[$i]; foreach ($fix as $i) $cw[$i] = $nat[$i];
        foreach ($flex as $i) $cw[$i] = $min[$i] + ($room - $minF) * ($nat[$i] - $min[$i]) / max(0.01, $flexW - $minF); }   // long wording wraps inside its box
    $rowsH = []; $p->SetFont('Helvetica', '', $F);
    foreach ($S['rows'] as $r) { $units = array_values(array_filter(array_map('trim', explode("\n", (string)$r['unit'])), fn($x) => $x !== '')) ?: [''];
        $h = max(count($units) * 5.2, 5.2); foreach ([1 => $r['region'], 2 => $r['area'], 3 => $r['location'], 4 => $r['campus'], 5 => $r['category'], 6 => str_replace("\n", ' & ', (string)$r['school'])] as $ci => $tx) $h = max($h, $p->lines($cw[$ci], (string)$tx) * 3.5 + 2);
        $rowsH[] = [$units, $h]; }
    $need(5 + 7.6 + ($rowsH[0][1] ?? 6) + 8); $p->Ln(0.6); $y = $p->GetY();
    $p->SetFillColor(236, 236, 240); $p->Rect($L, $y, $W, 4.8, 'DF'); $p->SetFont('Helvetica', 'B', $F + 0.4); $p->SetXY($L, $y); $p->Cell($W, 4.8, 'Award Summary', 0, 0, 'C'); $y += 4.8;
    $p->SetFont('Helvetica', 'B', $F + 0.2); $x = $L; foreach ($hd as $i => $t) { $p->box($x, $y, $cw[$i], 7.6, $t, 'C', true, 3.3); $x += $cw[$i]; } $y += 7.6;
    foreach ($S['rows'] as $ri => $r) { [$units, $h] = $rowsH[$ri];
        if ($y + $h > $p->GetPageHeight() - 21) { $p->AddPage(); $y = $p->GetY(); }
        $p->SetFont('Helvetica', '', $F); $cells = [(string)($ri + 1), $r['region'], $r['area'], $r['location'], $r['campus'], $r['category'], str_replace("\n", ' & ', (string)$r['school'])]; $x = $L;
        foreach ($cells as $i => $t) { $p->box($x, $y, $cw[$i], $h, (string)$t, 'C', true, 3.5); $x += $cw[$i]; }
        $uh = $h / count($units); foreach ($units as $ui => $u) $p->box($x, $y + $ui * $uh, $cw[7], $uh, $u); $x += $cw[7];
        $p->box($x, $y, $cw[8], $h, number_format($r['amount'])); $y += $h; }
    if (count($S['rows']) > 1) { $p->SetFont('Helvetica', 'B', $F + 0.2); $p->box($L, $y, $W - $cw[8], 5.4, 'Total', 'R'); $p->box($L + $W - $cw[8], $y, $cw[8], 5.4, number_format($S['total'])); $y += 5.4; }
    $p->SetXY($L, $y + 0.6); $p->SetFont('Helvetica', '', $F + 0.2); $p->Cell($W, 4.2, pdf_t($S['amount_note']), 0, 1, 'C'); $p->Ln(2.4);
    // ---- terms after the summary: the completion date is printed in bold
    $cd = loa_date($S['v']['completion_date'] ?? '');
    foreach ($S['terms_b'] as $i => $t) {
        if ($cd !== '' && substr(rtrim($t), -strlen($cd)) === $cd) { $n++; $head = rtrim(substr(rtrim($t), 0, -strlen($cd))); $need(6); $y = $p->GetY();
            $p->SetFont('Helvetica', '', $F + 0.2); $p->SetXY($L, $y); $p->Cell($IND, $LH, (string)$n, 0, 0, 'C'); $p->Cell($p->GetStringWidth(pdf_t($head)) + 9, $LH, pdf_t($head), 0, 0);
            $p->SetFont('Helvetica', 'B', $F + 0.4); $p->Cell(30, $LH, $cd, 0, 0); $p->SetY($y + $LH + 2.0); }
        else $list([$t], null, 2.0);
    }
    // ---- mode of payments
    $need(22); $p->Ln(5.5); $p->SetFont('Helvetica', 'B', $F + 0.2); $p->Cell(0, 4.4, 'MODE OF PAYMENTS:', 0, 1); $p->Ln(2.6);
    $p->SetFont('Helvetica', '', $F + 0.2); $p->MultiCell($W, $LH, pdf_t($S['pay_intro']), 0, 'L'); $p->Ln(3.2);
    $list($S['pay'], fn($i) => chr(97 + $i % 26), 2.6);
    // ---- closing sentence, signature spaces, acceptance and Previous History: one block, never split
    $signs = array_values($S['signs']); $rowsS = array_chunk($signs, 4); $p->SetFont('Helvetica', '', $F + 0.2);
    $p->SetFont('Helvetica', '', $F); $remH = 0.0; foreach ($S['history'] as [$hk0, $hv0]) $remH += max(0, $p->lines($W - 73 - 28.0, (string)$hv0) * 3.5 + 1.6 - ($hk0 === 'Remarks:' ? 11.5 : 5.1));   // long remarks / history lines make the box taller
    $p->SetFont('Helvetica', '', $F + 0.2); $blockH = $p->lines($W, $S['closing']) * $LH + count($rowsS) * 28 + 44 + $remH;
    if ($p->GetY() + $blockH > $p->GetPageHeight() - 21) $p->AddPage();
    $p->MultiCell($W, $LH, pdf_t($S['closing']), 0, 'L');
    $y = $p->GetY() + 21.5;   // room to sign above the first row of lines
    foreach ($rowsS as $rw) { $cnt = count($rw);
        // four in a row: equal spaces; two in a row: one at the left and one at the right (as on the printed LOA)
        $slots = $cnt >= 4 ? [[0, 28], [38.5, 34], [84, 32], [136, 46]] : ($cnt === 3 ? [[0, 46], [68, 46], [136, 46]] : ($cnt === 2 ? [[0, 47], [110, 72]] : [[0, 47]]));
        foreach ($rw as $i => $l) { [$sx, $sw] = $slots[$i]; $p->Line($L + $sx, $y, $L + $sx + $sw, $y); $p->SetFont('Helvetica', 'B', $F - 0.2);
            $p->SetXY($L + $sx, $y + 0.9); $p->MultiCell($sw, 3.3, pdf_t($l), 0, 'C'); }
        $y += 28.5; }
    $y -= 28.5; $y += 23.5;
    $p->SetFont('Helvetica', '', $F + 0.2); $p->SetXY($L + 10, $y + 1.6); $p->Cell(70, 4, pdf_t($S['accept']), 0, 0);
    // Previous History box
    $hx = $L + 73; $hw = $W - 73; $hk = 28.0; $p->SetFont('Helvetica', 'B', $F); $p->box($hx, $y, $hw, 5.0, (string)($S['history_title'] ?? 'Previous History'));   // v2.68.0: the New Construction LOA prints "Project Details" here
    $yy = $y + 5.0; foreach ($S['history'] as [$k, $v]) { $p->SetFont('Helvetica', '', $F); $rh = max($k === 'Remarks:' ? 11.5 : 5.1, $p->lines($hw - $hk, (string)$v) * 3.5 + 1.6); $p->box($hx, $yy, $hk, $rh, $k, 'L'); $p->box($hx + $hk, $yy, $hw - $hk, $rh, (string)$v, $k === 'Remarks:' && $p->lines($hw - $hk, (string)$v) > 1 ? 'L' : 'C', true, 3.5); $yy += $rh; }
    $p->Line($L, $y + 25.4, $L + 63, $y + 25.4); $p->SetFont('Helvetica', '', $F + 0.2); $p->SetXY($L, $y + 29); $p->Cell(63, 4, pdf_t($S['sign_line']), 0, 0, 'C');
    pdf_send($p, $S['file']);
}
