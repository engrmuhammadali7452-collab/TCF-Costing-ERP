<?php
/** v2 shared helpers: FY list, date ranges, simple tables, Excel (.xlsx) download. */
declare(strict_types=1);

function fy_list(): array { return array_column(rows("SELECT value FROM lookups WHERE list_name='financial_year' ORDER BY sort_order"), 'value'); }
function cur_fy(): string { $f = get('fy'); if (is_array($f)) $f = reset($f); return (string)($f ?: setting('current_fy', '2026-27')); }
/** Adds "col IN (...)" for a multi-select filter. */
function in_sql(string $col, array $vals, string &$w, array &$pp): void
{
    if (!$vals) return;
    $w .= " AND $col IN (" . rtrim(str_repeat('?,', count($vals)), ',') . ')'; array_push($pp, ...$vals);
}
function fy_range(string $fy): array { $y = (int)substr($fy, 0, 4); return [sprintf('%04d-07-01', $y), sprintf('%04d-06-30', $y + 1)]; }

/** From / To from the query string. Presets: this_month, last_month, fy. */
function date_range(): array
{
    $preset = (string)get('preset', '');
    $today = date('Y-m-d');
    if ($preset === 'this_month') return [date('Y-m-01'), date('Y-m-t'), 'This month'];
    if ($preset === 'last_month') { $f = date('Y-m-01', strtotime('first day of last month')); return [$f, date('Y-m-t', strtotime($f)), 'Last month']; }
    if ($preset === 'fy') { [$f, $t] = fy_range(cur_fy()); return [$f, $t, 'FY ' . cur_fy()]; }
    if (preg_match('/^q([1-4])$/', $preset, $qm)) {
        $y0 = (int)substr(cur_fy(), 0, 4); $q = (int)$qm[1]; $m = [1 => 7, 2 => 10, 3 => 1, 4 => 4][$q]; $yy = $q <= 2 ? $y0 : $y0 + 1;
        $f = sprintf('%04d-%02d-01', $yy, $m); $t = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $yy, $m + 2)));
        return [$f, $t, 'Q' . $q . ' FY ' . cur_fy() . ' (' . date('M', strtotime($f)) . '–' . date('M Y', strtotime($t)) . ')'];
    }
    $from = (string)get('from', date('Y-m-01')); $to = (string)get('to', date('Y-m-t'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = $today;
    if ($to < $from) [$from, $to] = [$to, $from];
    return [$from, $to, dmy($from) . ' – ' . dmy($to)];
}

function sel(string $name, array $opts, $cur, string $label, bool $all = true): string
{
    $h = '<div><label>' . h($label) . '</label><select name="' . h($name) . '">' . ($all ? '<option value="">All</option>' : '');
    foreach ($opts as $k => $v) { $k = is_int($k) ? $v : $k; $h .= '<option value="' . h($k) . '"' . ((string)$cur === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>'; }
    return $h . '</select></div>';
}

/** Simple ledger table. $cols: [label, key, type(text|num|money|date|pct), footer(sum|''|text)] */
function ledger(array $cols, array $data, string $empty = 'Nothing to show.', bool $total = true, int $limit = 0): string
{
    $h = '<div class="panel scrollx"><table class="ledger"><thead><tr>';
    foreach ($cols as $c) $h .= '<th' . (in_array($c[2] ?? 'text', ['num', 'money', 'pct'], true) ? ' class="num"' : '') . '>' . h($c[0]) . '</th>';
    $h .= '</tr></thead><tbody>';
    $sum = [];
    $shown = $limit ? array_slice($data, 0, $limit) : $data;
    foreach ($shown as $r) {
        $h .= '<tr>';
        foreach ($cols as $i => $c) {
            $v = ($c[1] instanceof Closure) ? $c[1]($r) : ($r[$c[1]] ?? null);
            $t = $c[2] ?? 'text';
            if (in_array($t, ['num', 'money'], true) && is_numeric($v)) $sum[$i] = ($sum[$i] ?? 0) + (float)$v;
            $out = $t === 'money' ? rs($v) : ($t === 'num' ? ($v === null || $v === '' ? '—' : number_format((float)$v)) : ($t === 'date' ? dmy($v) : ($t === 'pct' ? pct($v) : ($t === 'html' ? (string)$v : h($v)))));
            $h .= '<td' . (in_array($t, ['num', 'money', 'pct'], true) ? ' class="num"' : '') . '>' . $out . '</td>';
        }
        $h .= '</tr>';
    }
    if (!$data) $h .= '<tr><td colspan="' . count($cols) . '" class="muted">' . h($empty) . '</td></tr>';
    elseif ($total) {
        $h .= '<tr class="total">';
        foreach ($cols as $i => $c) {
            $t = $c[2] ?? 'text';
            $h .= $i === 0 ? '<td>Total (' . count($data) . ')</td>' : '<td' . (isset($sum[$i]) ? ' class="num"' : '') . '>' . (isset($sum[$i]) && ($c[3] ?? 'sum') === 'sum' ? ($t === 'money' ? rs($sum[$i]) : number_format($sum[$i])) : '') . '</td>';
        }
        $h .= '</tr>';
    }
    if ($limit && count($data) > $limit) $h .= '<tr><td colspan="' . count($cols) . '" class="muted">Showing ' . $limit . ' of ' . count($data) . ' — download Excel for all.</td></tr>';
    return $h . '</tbody></table></div>';
}

function kpis(array $cards, string $cls = ''): string
{
    $h = '<div class="kpis ' . $cls . '">';
    foreach ($cards as $c) {
        [$label, $value] = $c; $tone = $c[2] ?? ''; $subs = $c[3] ?? [];
        $h .= '<div class="kpi ' . $tone . '"><div class="label">' . h($label) . '</div><div class="big">' . $value . '</div>';
        foreach ($subs as [$sl, $sv]) $h .= '<div class="sub"><span>' . h($sl) . '</span><b>' . $sv . '</b></div>';
        $h .= '</div>';
    }
    return $h . '</div>';
}

function chart(array $cfg, int $height = 230): string
{
    return '<div class="panel pad" style="height:' . $height . 'px"><canvas data-chart=\'' . h(json_encode($cfg)) . '\'></canvas></div>';
}
function bar_chart(array $labels, array $sets, bool $stacked = false): array
{
    $colors = ['#088C45', '#1D6D52', '#F6921E', '#6FB98F', '#A63D2E', '#8B92A0', '#2E6F6B', '#C77D3A'];
    $ds = []; $i = 0;
    foreach ($sets as $name => $vals) $ds[] = ['label' => $name, 'data' => array_values($vals), 'backgroundColor' => $colors[$i++ % 8]];
    return ['type' => 'bar', 'data' => ['labels' => array_values($labels), 'datasets' => $ds],
            'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']],
                          'scales' => ['x' => ['stacked' => $stacked], 'y' => ['stacked' => $stacked, 'beginAtZero' => true]]]];
}

/* ---------------- Solar - Existing Schools / E-Compounds ----------------
   Rules (same as the Excel Solar Coverage Dashboard): Flagship + FAS schools; morning shift only (an afternoon school counts only when its
   compound has no morning school); every OMS line = 1 school; "existing" = established before the cut-off year (2023) - schools established
   from the cut-off year onwards are covered by New Projects solar. */
function solar_ex_cutoff(): int { return (int)setting('solar_existing_cutoff_year', 2023); }
function solar_ex_can_edit(): bool { return in_array(role(), ['admin', 'section_f'], true); }
function solar_ex_scope(): array
{
    $c = solar_ex_cutoff();
    return solar_fed_mark(rows("SELECT s.* FROM solar_schools s
                  WHERE s.sub_program IN ('Flagship','FAS') AND (s.est_year IS NULL OR s.est_year < ?)
                    AND (s.shift = 'Morning' OR NOT EXISTS (SELECT 1 FROM solar_schools m WHERE m.e_compound = s.e_compound AND m.shift = 'Morning' AND m.sub_program IN ('Flagship','FAS')))
                  ORDER BY s.region, s.e_compound, s.school", [$c]));
}
/** A school fed by the solar of another school / of a New Projects solar counts as covered (solarized) — its cost stays with the installation.
 *  Adds 'solar_own' (its own installation) and 'fed_from' (text) to each row. */
function solar_fed_mark(array $S): array
{
    $sch = []; $prj = [];
    foreach ($S as $r) { if (!empty($r['fed_by_id'])) $sch[(int)$r['fed_by_id']] = true; if (!empty($r['fed_by_project_id'])) $prj[(int)$r['fed_by_project_id']] = true; }
    $SN = $sch ? array_column(rows('SELECT id, school, unit_id FROM solar_schools WHERE id IN (' . implode(',', array_keys($sch)) . ')'), null, 'id') : [];
    $PN = $prj ? array_column(rows('SELECT id, name, unit_id FROM projects WHERE id IN (' . implode(',', array_keys($prj)) . ')'), null, 'id') : [];
    foreach ($S as &$r) {
        $r['solar_own'] = (int)($r['solarized'] ?? 0); $r['fed_from'] = '';
        if (!empty($r['fed_by_id']) && isset($SN[(int)$r['fed_by_id']])) $r['fed_from'] = 'Unit ' . $SN[(int)$r['fed_by_id']]['unit_id'] . ' · ' . $SN[(int)$r['fed_by_id']]['school'];
        elseif (!empty($r['fed_by_project_id']) && isset($PN[(int)$r['fed_by_project_id']])) $r['fed_from'] = 'New project ' . ($PN[(int)$r['fed_by_project_id']]['unit_id'] ? 'Unit ' . $PN[(int)$r['fed_by_project_id']]['unit_id'] . ' · ' : '') . $PN[(int)$r['fed_by_project_id']]['name'];
        if ($r['fed_from'] !== '') $r['solarized'] = 1;   // covered by that solar
    } unset($r);
    return $S;
}
/** The stamp of a school's solar status: own installation / fed by another / not solarized. */
function solar_stamp(array $r): string
{
    if (!empty($r['solar_own'] ?? $r['solarized'])) return '<span class="stamp stamp-moss">Solarized</span>';
    if (!empty($r['fed_from'])) return '<span class="stamp stamp-teal" title="' . h('Fed from ' . $r['fed_from']) . '">Fed by solar of ' . h(mb_strimwidth((string)$r['fed_from'], 0, 40, '…')) . '</span>';
    return '<span class="stamp stamp-brick">Not solarized</span>';
}
/** Set which schools a solar installation feeds: $col = fed_by_id (an existing school) or fed_by_project_id (a New Projects solar). $ids = solar_schools ids. */
function solar_feeds_save(string $col, int $src, array $ids): int
{
    if (!in_array($col, ['fed_by_id', 'fed_by_project_id'], true)) return 0;
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($x) => $x > 0 && !($col === 'fed_by_id' && $x === $src))));
    $n = 0;
    foreach (rows("SELECT id, school, unit_id FROM solar_schools WHERE $col = ?", [$src]) as $r) if (!in_array((int)$r['id'], $ids, true)) { q("UPDATE solar_schools SET $col = NULL WHERE id = ?", [$r['id']]); audit('solar_school', (int)$r['id'], 'update', $col, $src, null); $n++; }
    foreach ($ids as $x) { $o = row("SELECT id, solarized, $col v FROM solar_schools WHERE id = ?", [$x]); if (!$o || (int)$o['v'] === $src || (int)$o['solarized'] === 1) continue;   // a school with its own solar is not 'fed'
        q("UPDATE solar_schools SET $col = ?, " . ($col === 'fed_by_id' ? 'fed_by_project_id' : 'fed_by_id') . " = NULL WHERE id = ?", [$src, $x]); audit('solar_school', $x, 'update', $col, $o['v'], $src); $n++; }
    return $n;
}
/** Groups schools by E-Compound: status = full (all solarized) / partial / none. */
function solar_ex_compounds(array $S): array
{
    $E = [];
    foreach ($S as $s) {
        $k = (string)$s['e_compound'];
        if (!isset($E[$k])) $E[$k] = ['ec' => $k, 'region' => $s['region'], 'area' => $s['area'], 'town' => $s['town'], 'n' => 0, 'k' => 0];
        $E[$k]['n']++; $E[$k]['k'] += (int)$s['solarized'];
    }
    foreach ($E as &$e) { $e['not'] = $e['n'] - $e['k']; $e['p'] = $e['n'] ? $e['k'] / $e['n'] : null; $e['st'] = $e['k'] === $e['n'] ? 'full' : ($e['k'] > 0 ? 'partial' : 'none'); } unset($e);
    return $E;
}
const SOLAR_EX_STATUS = ['full' => 'E-Compound solarized', 'partial' => 'Partially solarized', 'none' => 'Non-solarized'];

/* ---------------- Who is paid on which bill ----------------
   Contractor -> Running / Final (building works) · Material Supplier -> Material bills · OFM Supplier -> OFM bills
   Consultant -> Consultancy bills · Solar Contractor -> Solar bills. A name typed on the bill itself wins. */
/** The same LOA No. cannot be repeated. Returns the other project that already has $no ('' = free).
 *  New Projects: any other project's Services or Material Supply LOA (the two LOAs of one project may carry the same number). R&M: any other R&M project. */
function loa_taken(string $sec, string $no, int $selfId): string
{
    $n = strtolower(str_replace(' ', '', trim($no)));
    if ($n === '') return '';
    if ($sec === 'rm') {
        $r = row("SELECT campus, pr_no, financial_year FROM maint_projects WHERE id <> ? AND merged_into IS NULL AND LOWER(REPLACE(TRIM(loa_no), ' ', '')) = ? LIMIT 1", [$selfId, $n]);
        return $r ? trim(($r['campus'] ?: 'an R&M project') . ($r['pr_no'] ? ' (PR ' . $r['pr_no'] . ')' : '') . ($r['financial_year'] ? ', FY ' . $r['financial_year'] : '')) : '';
    }
    $r = row("SELECT name, unit_id FROM projects WHERE id <> ? AND (LOWER(REPLACE(TRIM(loa_no_services), ' ', '')) = ? OR LOWER(REPLACE(TRIM(loa_no_material), ' ', '')) = ?) LIMIT 1", [$selfId, $n, $n]);
    return $r ? trim($r['name'] . ($r['unit_id'] ? ' (Unit ' . $r['unit_id'] . ')' : '')) : '';
}
/** LOA numbers of a New Project for lists and reports: "LOA-3a" or "LOA-3a (Services) · LOA-3b (Material)". */
function np_loa_text(?array $r): string
{
    $s = trim((string)($r['loa_no_services'] ?? '')); $m = trim((string)($r['loa_no_material'] ?? ''));
    if ($s !== '' && $m !== '' && $s !== $m) return $s . ' (Services) · ' . $m . ' (Material)';
    return $s !== '' ? $s : $m;
}
function proj_parties(string $sec, int $id): array
{
    static $c = [];
    $k = $sec . ':' . $id;
    if (!isset($c[$k])) $c[$k] = ($sec === 'rm'
        ? row('SELECT contractor_name, supplier_name, ofm_supplier_name, consultant_name FROM maint_projects WHERE id = ?', [$id])
        : row('SELECT contractor_name, supplier_name, ofm_supplier_name, consultant_name, solar_contractor_name FROM projects WHERE id = ?', [$id])) ?: [];
    return $c[$k];
}
/** Returns [label, name] for a bill type. */
function party_for(string $type, array $proj, ?string $billName = null): array
{
    $billName = trim((string)$billName);
    switch ($type) {
        case 'material':    return ['Material Supplier', ($proj['supplier_name'] ?? '') ?: ($proj['contractor_name'] ?? '')];
        case 'ofm':         return ['OFM Supplier', $billName ?: ($proj['ofm_supplier_name'] ?? '')];
        case 'consultancy': return ['Consultant', $billName ?: ($proj['consultant_name'] ?? '')];
        case 'solar': case 'solar_final': return ['Solar Contractor', $billName ?: ($proj['solar_contractor_name'] ?? '')];
        default:            return ['Contractor', $proj['contractor_name'] ?? ''];   // running, final, retention, solar maintenance
    }
}
const PARTY_HINT = 'Running &amp; Final bills → Contractor · Material bills → Material Supplier · OFM and Consultancy bills → the name typed on the bill · Solar bills → Solar Contractor';

/* ---------------- Returned by Finance: the old Submission date + Scan ID go into a history, the bill is ready for a new submission ---------------- */
const RETURN_TABLES = ['bill' => 'bills', 'maint_bill' => 'maint_bills', 'solar_bill' => 'solar_project_bills', 'opex_claim' => 'opex_claims'];
function bill_return_handle(string $entity, ?array $B, string $permEntity, string $page): void
{
    if (!is_post() || post('action') !== 'return_finance' || !$B || empty($B['id'])) return;
    $id = (int)$B['id']; $table = RETURN_TABLES[$entity];
    if (!can_edit($permEntity, 'submission_date')) { flash('Only the person who enters the Submission date can mark a bill as returned.', 'err'); redirect($page, ['id' => $id]); }
    if (empty($B['submission_date']) || !empty($B['payment_date'])) { flash('A bill can be marked Returned only after it is submitted in Finance and before it is paid.', 'warn'); redirect($page, ['id' => $id]); }
    [$ok, $d] = parse_input(post('returned_date'), 'date');
    if (!$ok || !$d) $d = date('Y-m-d');
    if ($d < $B['submission_date']) { flash('Return date cannot be before the Submission date (' . dmy($B['submission_date']) . ').', 'err'); redirect($page, ['id' => $id]); }
    $round = (int)($B['return_count'] ?? 0) + 1;
    q('INSERT INTO bill_returns (entity, bill_id, round_no, submission_date, scan_id, returned_date, reason, created_by) VALUES (?,?,?,?,?,?,?,?)',
      [$entity, $id, $round, $B['submission_date'], $B['scan_id'] ?? null, $d, mb_substr(trim((string)post('reason')), 0, 300) ?: null, uid()]);
    q("UPDATE $table SET submission_date = NULL, scan_id = NULL, return_count = ?, last_returned_date = ?, updated_by = ? WHERE id = ?", [$round, $d, uid(), $id]);
    audit($entity, $id, 'update', 'returned_by_finance', 'submitted ' . $B['submission_date'] . ' / scan ' . ($B['scan_id'] ?? '-'), 'returned ' . $d);
    flash('Marked as Returned by Finance. Now type the new Submission date and the new Scan ID when it is sent again.');
    redirect($page, ['id' => $id]);
}
function bill_return_box(string $entity, ?array $B, string $permEntity): string
{
    if (!$B || empty($B['id'])) return '';
    $H = rows('SELECT r.*, u.full_name FROM bill_returns r LEFT JOIN users u ON u.id = r.created_by WHERE r.entity = ? AND r.bill_id = ? ORDER BY r.round_no', [$entity, (int)$B['id']]);
    $can = can_edit($permEntity, 'submission_date') && !empty($B['submission_date']) && empty($B['payment_date']);
    if (!$H && !$can) return '';
    $h = '<fieldset style="margin-top:14px"><legend>Returned by Finance</legend>';
    if ($H && empty($B['submission_date']) && empty($B['payment_date'])) $h .= '<div class="flash warn" style="margin:0 0 10px">Returned by Finance on ' . dmy($B['last_returned_date'] ?? null) . ' — waiting for the new Submission date and Scan ID.</div>';
    if ($H) { $h .= '<div class="panel scrollx" style="max-width:760px"><table class="ledger"><thead><tr><th>Round</th><th>Submitted on</th><th>Scan ID</th><th>Returned on</th><th>Reason</th><th>Marked by</th></tr></thead><tbody>';
        foreach ($H as $r) $h .= '<tr><td>' . (int)$r['round_no'] . '</td><td>' . dmy($r['submission_date']) . '</td><td class="mono">' . h($r['scan_id']) . '</td><td>' . dmy($r['returned_date']) . '</td><td>' . h($r['reason']) . '</td><td>' . h($r['full_name']) . '</td></tr>';
        if (!empty($B['submission_date'])) $h .= '<tr><td>' . (count($H) + 1) . ' (now)</td><td>' . dmy($B['submission_date']) . '</td><td class="mono">' . h($B['scan_id'] ?? '') . '</td><td>—</td><td></td><td></td></tr>';
        $h .= '</tbody></table></div>'; }
    if ($can) $h .= '<form method="post" style="margin-top:10px">' . csrf_field() . '<input type="hidden" name="action" value="return_finance"><div class="form-grid g4">'
        . '<div class="fld"><label>Returned on</label><input type="date" name="returned_date" value="' . date('Y-m-d') . '"></div>'
        . '<div class="fld" style="grid-column:span 2"><label>Reason (optional)</label><input type="text" name="reason" maxlength="300"></div>'
        . '<div class="fld"><label>&nbsp;</label><button class="btn sm danger" data-confirm="Mark this bill as Returned by Finance? The Submission date and Scan ID will be moved to the history and cleared.">Returned by Finance</button></div></div>'
        . '<p class="muted" style="font-size:11.5px;margin:8px 0 0">Use this when Finance sends the bill back. The current Submission date and Scan ID are kept in the history above, then the two boxes become blank for the new submission.</p></form>';
    return $h . '</fieldset>';
}

/* ---------------- R&M counting rule: a Regional head counts 1 per region, Special Projects count 1; every other project counts 1 ---------------- */
function rm_is_special(?string $category): bool { return stripos((string)$category, 'special') !== false; }
/** Groups R&M projects into counting units. Amounts are never touched — only the Nos. Returns [key => ['awarded' => bool, 'status' => Closed / In Progress / Awarded / '']]. */
function rm_units(array $P): array
{
    $U = [];
    foreach ($P as $r) {
        $cat = (string)($r['budget_category'] ?? '');
        // a normal project counts once per Unit ID (a campus line of an award counts its own Unit IDs)
        $n = (rm_is_special($cat) || ($r['budget_group'] ?? '') === 'Regional' || !empty($r['is_fund'])) ? 1 : (int)($r['_n'] ?? max(1, count(split_ids($r['unit_ids'] ?? ''))));
        for ($i = 1; $i <= $n; $i++) {
            $k = rm_is_special($cat) ? 'S|' . $cat : (($r['budget_group'] ?? '') === 'Regional' ? 'R|' . $cat . '|' . ($r['region'] ?: '(Not set)') : 'P|' . $r['id'] . '|' . ($r['_line'] ?? 0) . '|' . $i);
            $U[$k]['awarded'] = ($U[$k]['awarded'] ?? false) || (float)$r['award_total'] > 0;
            $U[$k]['st'][] = (string)$r['status'];
        }
    }
    foreach ($U as &$u) {
        $live = array_values(array_filter($u['st'], fn($s) => in_array($s, ['Awarded', 'In Progress', 'Closed'], true)));
        $u['status'] = !$live ? '' : (count(array_unique($live)) === 1 && $live[0] === 'Closed' ? 'Closed' : (array_intersect($live, ['In Progress', 'Closed']) ? 'In Progress' : 'Awarded'));
    } unset($u);
    return $U;
}
/** Budgeted Nos of an R&M head under the same rule: Regional = number of regions, Special = 1, otherwise the Nos typed on the head. */
function rm_head_nos(array $head, int $onlyRegions = 0): ?int
{
    static $nReg = null;
    if (rm_is_special($head['name'])) return 1;
    if (stripos((string)$head['subgroup'], 'regional') !== false) {
        if ($onlyRegions) return $onlyRegions;
        if ($nReg === null) { $nReg = (int)val("SELECT COUNT(DISTINCT region) FROM maint_campuses WHERE region IS NOT NULL AND region <> ''");
            if (!$nReg) $nReg = (int)val("SELECT COUNT(DISTINCT region) FROM maint_projects WHERE region IS NOT NULL AND region <> ''"); }
        return $nReg ?: null;
    }
    return $head['nos'] !== null ? (int)$head['nos'] : null;
}

/* ---------------- Material bills statement (one Excel sheet per project, memo layout, with formulas) ---------------- */
function mat_statement_sheet(array $P): ?array
{
    $bills = rows("SELECT * FROM bills WHERE project_id = ? AND bill_type = 'material' ORDER BY seq_no", [$P['id']]);
    if (!$bills) return null;
    $head = ['Date', 'R.B. #', 'Engineering Ref Code', 'Invoice #', 'GRN Amount', 'De-Escalation', 'Net Amount after De-Escalation', 'Invoice Amount Material', 'Invoice Amount Transportation', 'GST %', 'GST', 'Invoice with GST',
        'Advance Recovery %', 'Mobilization Advance', 'Adj. of Escalation / Savings', 'Amount Payable', 'GST withheld %', 'GST withheld', 'Tax % (transportation)', 'Tax on transportation', 'Tax % (material)', 'Tax on material + GST', 'Net Amount',
        'Submission in Finance', 'Payment Date', 'Stage'];
    $types = ['date', 'text', 'text', 'text', 'money', 'money', 'money', 'money', 'money', 'pct', 'money', 'money', 'pct', 'money', 'money', 'money', 'pct', 'money', 'pct', 'money', 'pct', 'money', 'money', 'date', 'date', 'text'];
    $rowsX = []; $x = 3;   // row 1 title, row 3 headings, bills from row 4
    foreach ($bills as $b) {
        $x++;
        $adv = (float)($b['adv_deduction'] ?? 0); $esc = (float)($b['mat_esc_adj'] ?? 0);
        if (mat_has_details($b)) {
            $rowsX[] = [$b['invoice_date'], $b['bill_ref'], $b['erp_no'], $b['invoice_ref'], $b['mat_grn_amount'], $b['mat_deesc_amount'], $b['mat_grn_amount'] === null ? null : "=E$x-F$x",
                (float)$b['mat_material_amount'], (float)$b['mat_transport_amount'], (float)$b['mat_gst_pct'], "=ROUND(H$x*J$x,2)", "=H$x+I$x+K$x",
                $b['recovery_pct'], $adv ? -$adv : 0, $esc ? -$esc : 0, "=L$x+N$x+O$x", (float)$b['mat_gst_wh_pct'], "=-ROUND(K$x*Q$x,2)",
                (float)$b['mat_trans_tax_pct'], "=-ROUND(I$x*S$x,2)", (float)$b['mat_tax_pct'], "=-ROUND((H$x+K$x)*U$x,2)", "=P$x+R$x+T$x+V$x",
                $b['submission_date'], $b['payment_date'], $b['stage']];
        } else {   // old bill: only the typed amount
            $rowsX[] = [$b['invoice_date'], $b['bill_ref'], $b['erp_no'], $b['invoice_ref'], null, null, null, null, null, null, null, $b['workdone_amount'],
                $b['recovery_pct'], $adv ? -$adv : 0, 0, "=L$x+N$x+O$x", null, null, null, null, null, null, null, $b['submission_date'], $b['payment_date'], $b['stage']];
        }
    }
    $tot = ['', 'Total', '', ''];
    foreach (range(5, 23) as $c) $tot[] = in_array($c, [10, 13, 17, 19, 21], true) ? '' : '=SUM(' . XlsxReader::colLetter($c) . '4:' . XlsxReader::colLetter($c) . $x . ')';
    $rowsX[] = $tot;
    $A = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'material'", [$P['id']]);
    $line = fn(string $label, $v) => ['', $label, '', '', null, null, null, $v];
    $rowsX[] = [];
    $rowsX[] = $line('Material advance given', $A ? (float)$A['amount'] : 0);
    $rowsX[] = $line('Advance recovered till date', $A ? (float)$A['recovered_amount'] : 0);
    $rowsX[] = $line('Advance balance to recover', $A ? (float)$A['pending_amount'] : 0);
    $rowsX[] = $line('Invoice with GST till date', "=L" . ($x + 1));
    $rowsX[] = $line('Net amount till date', "=W" . ($x + 1));
    $title = 'Material Bills — Statement of Account · ' . $P['name'] . ($P['unit_id'] ? ' · Unit I.D ' . $P['unit_id'] : '') . ($P['supplier_name'] ? ' · ' . $P['supplier_name'] : '') . ' · as of ' . dmy(date('Y-m-d'));
    return ['title' => $title, 'head' => $head, 'types' => $types, 'rows' => $rowsX];
}

/** Download: one project, or every project that has material bills (one sheet per project). Admin and Section B (Irfan) only. */
function mat_statement_download(?int $pid): void
{
    $PP = $pid ? rows('SELECT * FROM projects WHERE id = ?', [$pid])
               : rows("SELECT p.* FROM projects p WHERE EXISTS (SELECT 1 FROM bills b WHERE b.project_id = p.id AND b.bill_type = 'material') ORDER BY p.name");
    $sheets = []; $n = 0;
    foreach ($PP as $P) {
        $sh = mat_statement_sheet($P);
        if (!$sh) continue;
        $n++;
        $sheets[($pid ? '' : $n . ' ') . ($P['unit_id'] ? $P['unit_id'] . ' ' : '') . $P['name']] = $sh;
    }
    if (!$sheets) { flash('No material bills to download.', 'warn'); redirect($pid ? 'project' : 'advances', $pid ? ['id' => $pid, 'tab' => 'bills'] : ['type' => 'material']); }
    xlsx_send($pid ? 'Material_Bills_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string)$PP[0]['name']) . '.xlsx' : 'Material_Bills_All_Projects_' . date('Y-m-d') . '.xlsx', $sheets, true);   // Admin + Section B (Irfan)
}

/* ---------------- minimal .xlsx writer (no libraries) ---------------- */
function xlsx_send(string $filename, array $sheets, bool $allowSectionB = false): void
{
    if (!is_admin() && !($allowSectionB && (np_b() || role() === 'management'))) { flash('Downloading data is available to Admin only.', 'warn'); redirect((string)get('p', 'dashboard')); }
    // $sheets: [name => ['title' => string, 'head' => [..], 'rows' => [[..],..], 'types' => [..]]]
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = function (int $n) { $s = ''; while ($n > 0) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = intdiv($n - 1, 26); } return $s; };
    $tmp = tempnam(sys_get_temp_dir(), 'xl');
    $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
    $names = []; $i = 0;
    foreach ($sheets as $name => $sh) {
        $i++;
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="' . (isset($sh['title']) ? 3 : 1) . '" topLeftCell="A' . (isset($sh['title']) ? 4 : 2) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        foreach ($sh['head'] as $c => $hd) $xml .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . max(10, min(45, strlen((string)$hd) + 4)) . '" customWidth="1"/>';
        $xml .= '</cols><sheetData>';
        $r = 0;
        if (isset($sh['title'])) { $r++; $xml .= '<row r="1"><c r="A1" t="inlineStr" s="6"><is><t>' . $esc('The Citizens Foundation — ' . $sh['title']) . '</t></is></c></row>'; $r++; }
        $r++; $xml .= '<row r="' . $r . '">';
        foreach ($sh['head'] as $c => $hd) $xml .= '<c r="' . $col($c + 1) . $r . '" t="inlineStr" s="5"><is><t>' . $esc($hd) . '</t></is></c>';
        $xml .= '</row>';
        foreach ($sh['rows'] as $row) {
            $r++; $xml .= '<row r="' . $r . '">';
            foreach (array_values($row) as $c => $v) {
                if ($v === null || $v === '') continue;
                $t = $sh['types'][$c] ?? 'text'; $ref = $col($c + 1) . $r;
                if (is_string($v) && strlen($v) > 1 && $v[0] === '=') { $xml .= '<c r="' . $ref . '" s="' . ($t === 'money' ? 2 : ($t === 'pct' ? 4 : 0)) . '"><f>' . $esc(substr($v, 1)) . '</f></c>'; continue; }
                if (($t === 'money' || $t === 'num' || $t === 'pct') && is_numeric($v)) $xml .= '<c r="' . $ref . '" s="' . ($t === 'money' ? 2 : ($t === 'pct' ? 4 : 0)) . '"><v>' . (float)$v . '</v></c>';
                elseif ($t === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$v)) {
                    $serial = (strtotime(substr((string)$v, 0, 10) . ' UTC') / 86400) + 25569;
                    $xml .= '<c r="' . $ref . '" s="3"><v>' . $serial . '</v></c>';
                } else $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        $z->addFromString("xl/worksheets/sheet$i.xml", $xml);
        $names[$i] = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $name), 0, 31);
    }
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    foreach ($names as $k => $n) {
        $wb .= '<sheet name="' . $esc($n) . '" sheetId="' . $k . '" r:id="rId' . $k . '"/>';
        $rels .= '<Relationship Id="rId' . $k . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $k . '.xml"/>';
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $k . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $n = count($names) + 1;
    $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $z->addFromString('xl/workbook.xml', $wb . '</sheets><calcPr fullCalcOnLoad="1"/></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', $rels);
    $z->addFromString('[Content_Types].xml', $ct . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0"/><numFmt numFmtId="165" formatCode="dd-mmm-yy"/></numFmts><fonts count="4"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="13"/><color rgb="FF088C45"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1D6D52"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="7"><xf/><xf fontId="1" applyFont="1"/><xf numFmtId="164" applyNumberFormat="1"/><xf numFmtId="165" applyNumberFormat="1"/><xf numFmtId="10" applyNumberFormat="1"/><xf fontId="2" fillId="2" applyFont="1" applyFill="1"/><xf fontId="3" applyFont="1"/></cellXfs></styleSheet>');
    $z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '', $filename) . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp); @unlink($tmp); exit;
}


/* ---------- Solar: one project given to more than one contractor ---------- */
/** Contractors of a solar project ('np' = solar of a New Project, 'sp' = Solar Only). Stored only when there are two or more. */
function solar_cons(string $ent, int $id): array
{
    try { return rows('SELECT * FROM solar_contractors WHERE entity = ? AND ref_id = ? ORDER BY sort_order, id', [$ent, $id]); } catch (Throwable $e) { return []; }
}
/** Number of contractors of a solar project (0 = the usual single contractor). Read once per page. */
function solar_cons_n(string $ent, int $id): int
{
    static $m = null;
    if ($m === null) { $m = []; try { foreach (rows('SELECT entity, ref_id, COUNT(*) n FROM solar_contractors GROUP BY entity, ref_id') as $r) $m[$r['entity'] . '|' . $r['ref_id']] = (int)$r['n']; } catch (Throwable $e) {} }
    return $m[$ent . '|' . $id] ?? 0;
}
function solar_same_name($a, $b): bool
{
    $n = fn($x) => strtolower((string)preg_replace('/\s+/', ' ', trim((string)$x)));
    return $n($a) !== '' && $n($a) === $n($b);
}
/** Contractor lines typed in the table. null = the table was not on the form; ['err' => text] or ['lines' => [...]]. */
function solar_cons_post(): ?array
{
    if (!isset($_POST['sc']) || !is_array($_POST['sc'])) return null;
    $out = []; $i = 0;
    foreach ($_POST['sc'] as $l) {
        if (!is_array($l)) continue; $i++;
        $nm = substr(trim((string)preg_replace('/\s+/', ' ', (string)($l['name'] ?? ''))), 0, 160);
        [$ok, $am] = parse_input($l['amt'] ?? '', 'money');
        if (!$ok) return ['err' => 'Awarded Amount on contractor line ' . $i . ' is not a number.'];
        if ($nm === '' && $am === null) continue;
        $out[] = ['contractor_name' => $nm, 'awarded_amount' => $am];
    }
    if (count($out) >= 2) {
        foreach ($out as $k => $l) {
            if ($l['contractor_name'] === '') return ['err' => 'Type the name of the contractor on line ' . ($k + 1) . '.'];
            foreach ($out as $k2 => $l2) if ($k2 < $k && solar_same_name($l['contractor_name'], $l2['contractor_name'])) return ['err' => 'Contractor "' . $l['contractor_name'] . '" is typed twice — one line per contractor.'];
        }
    }
    return ['lines' => $out];
}
/** Keep the contractor lines (two or more) or remove them (one contractor). Returns [old text, new text] when something changed. */
function solar_cons_store(string $ent, int $id, array $lines): ?array
{
    $new = count($lines) >= 2 ? $lines : []; $old = solar_cons($ent, $id);
    $txt = fn($a) => $a ? implode(' | ', array_map(fn($l) => $l['contractor_name'] . ' = ' . number_format((float)$l['awarded_amount']), $a)) : null;
    if ($txt($old) === $txt($new)) return null;
    q('DELETE FROM solar_contractors WHERE entity = ? AND ref_id = ?', [$ent, $id]);
    foreach ($new as $i => $l) q('INSERT INTO solar_contractors (entity, ref_id, sort_order, contractor_name, awarded_amount) VALUES (?,?,?,?,?)', [$ent, $id, $i + 1, $l['contractor_name'], $l['awarded_amount']]);
    foreach ($new as $l) contractor_remember($l['contractor_name'], 'Contractor');
    return [$txt($old), $txt($new)];
}
/** The "Solar contractors" table of a project form. */
function solar_cons_table(array $lines, $name1, $amt1, bool $canEdit, array $billed = []): string
{
    $shown = count($lines) >= 2 ? $lines : [['contractor_name' => $name1, 'awarded_amount' => $amt1]];
    $ro = $canEdit ? '' : ' readonly';
    $row = function ($i, array $l) use ($ro, $canEdit, $billed) {
        $fc = $canEdit ? 'fld sf' : 'fld';   // pink only for the person who may fill it
        $m = ($l['awarded_amount'] ?? null) === null || $l['awarded_amount'] === '' ? '' : number_format((float)$l['awarded_amount'], 2);
        $b = 0.0; foreach ($billed as $nm => $v) if (solar_same_name($nm, $l['contractor_name'] ?? '')) $b += $v;
        return '<tr><td class="sc-no"></td>'
            . '<td><div class="' . $fc . '"><input type="text" name="sc[' . $i . '][name]" value="' . h((string)($l['contractor_name'] ?? '')) . '" maxlength="160" list="dl_solar_cons" placeholder="pick from the list or type"' . $ro . '></div></td>'
            . '<td><div class="' . $fc . '"><input type="text" inputmode="decimal" class="mono sc-amt" name="sc[' . $i . '][amt]" value="' . $m . '"' . $ro . '></div></td>'
            . '<td class="au num mono">' . ($b > 0 ? rs($b) : '') . '</td>'
            . '<td>' . ($canEdit ? '<a href="#" class="sc-del" title="Remove this contractor" style="color:#b3261e;text-decoration:none">✕</a>' : '') . '</td></tr>';
    };
    $h = '<style>#scT{width:100%;max-width:900px;border-collapse:collapse;font-size:12.5px;margin-bottom:6px}#scT th{background:#f1f5f3;text-align:left;padding:6px 8px;font-size:11px;font-weight:600}#scT td{padding:4px 6px;border-bottom:1px solid #e3e8e5;vertical-align:middle}'
        . '#scT .fld{margin:0}#scT td.au{background:#FFF2CC}#scT .num{text-align:right}#scT tfoot td{font-weight:700;background:#f1f5f3}#scT input.mono{text-align:right}</style>'
        . '<div style="font-weight:600;color:#0F4634;margin-bottom:6px">Solar contractors <span class="muted" style="font-weight:400">— if the project is given to more than one contractor, add a line for each. The Solar Awarded Amount is the total.</span></div>'
        . '<div class="scrollx"><table id="scT"><thead><tr><th>#</th><th>Solar Contractor Name (Solar bills)</th><th class="num">Awarded Amount</th><th class="num">Bills entered (auto)</th><th></th></tr></thead><tbody>';
    foreach ($shown as $i => $l) $h .= $row($i, $l);
    $h .= '</tbody><tfoot><tr><td colspan="2">Solar Awarded Amount (auto = total of the contractors)</td><td class="num mono" id="scSum"></td><td class="num mono">' . ($billed ? rs(array_sum($billed)) : '') . '</td><td></td></tr></tfoot></table></div>';
    $h .= '<datalist id="dl_solar_cons">'; try { foreach (rows('SELECT name FROM contractors WHERE is_active = 1 ORDER BY name') as $c) $h .= '<option value="' . h($c['name']) . '">'; } catch (Throwable $e) {} $h .= '</datalist>';
    if ($canEdit) $h .= '<div style="margin:4px 0 14px"><a href="#" class="btn sm ghost" id="scAdd">+ Add contractor</a></div><template id="scTpl">' . $row('__I__', []) . '</template>'
        . '<script>(function(){var T=document.getElementById("scT"),tb=T.tBodies[0],n=tb.rows.length;'
        . 'function num(v){v=parseFloat(String(v||"").replace(/,/g,""));return isNaN(v)?0:v}'
        . 'function tot(){var s=0;Array.prototype.forEach.call(tb.rows,function(r,i){r.querySelector(".sc-no").textContent=i+1;s+=num(r.querySelector(".sc-amt").value)});document.getElementById("scSum").textContent=s?Math.round(s).toLocaleString("en-US"):""}'
        . 'T.addEventListener("input",tot);'
        . 'T.addEventListener("click",function(e){var a=e.target.closest(".sc-del");if(!a)return;e.preventDefault();var r=a.closest("tr");if(tb.rows.length>1)r.remove();else r.querySelectorAll("input").forEach(function(i){i.value=""});tot()});'
        . 'document.getElementById("scAdd").addEventListener("click",function(e){e.preventDefault();var d=document.createElement("tbody");d.innerHTML=document.getElementById("scTpl").innerHTML.replace(/__I__/g,"n"+(n++));var r=d.rows[0];tb.appendChild(r);tot();r.querySelector("input").focus()});'
        . 'tot()})();</script>';
    else $h .= '<script>(function(){var s=0;document.querySelectorAll("#scT .sc-amt").forEach(function(i){var v=parseFloat(i.value.replace(/,/g,""));if(!isNaN(v))s+=v});document.querySelectorAll("#scT .sc-no").forEach(function(c,i){c.textContent=i+1});document.getElementById("scSum").textContent=s?Math.round(s).toLocaleString("en-US"):""})();</script><div style="height:10px"></div>';
    return $h;
}


/* ---------- Solar: bills against an existing school ---------- */
/** The Solar Only project that carries the bills of an existing school (0 = none yet). With $create it is opened from the school's own details. */
function solar_ex_project(int $schoolId, bool $create = false): int
{
    try { $id = (int)val('SELECT id FROM solar_projects WHERE school_ref_id = ? ORDER BY id LIMIT 1', [$schoolId]); } catch (Throwable $e) { return 0; }
    if ($id || !$create) return $id;
    $s = row('SELECT * FROM solar_schools WHERE id = ?', [$schoolId]);
    if (!$s) return 0;
    $name = substr(trim((string)$s['school']) . ' — existing school (Unit ' . $s['unit_id'] . ', ' . $s['e_compound'] . ')', 0, 250);
    q('INSERT INTO solar_projects (unit_id, name, region, contractor_name, solar_build_year, solar_awarded, school_ref_id, created_by) VALUES (?,?,?,?,?,?,?,?)',
      [(string)$s['unit_id'], $name, $s['region'] ?: null, $s['vendor'] ?: null, $s['budget_fy'] ?: null, $s['awarded_amount'], $schoolId, uid()]);
    $id = (int)db()->lastInsertId();
    audit('solar_project', $id, 'create', null, null, $name);
    return $id;
}
/** After an existing school is edited: its bill project follows the vendor, the awarded amount and the budget year (unless it has several contractors). */
function solar_ex_sync(int $schoolId): void
{
    $id = solar_ex_project($schoolId);
    if (!$id || count(solar_cons('sp', $id)) >= 2) return;
    $s = row('SELECT * FROM solar_schools WHERE id = ?', [$schoolId]);
    if ($s) q('UPDATE solar_projects SET contractor_name = ?, solar_awarded = ?, solar_build_year = ?, region = ? WHERE id = ?', [$s['vendor'] ?: null, $s['awarded_amount'], $s['budget_fy'] ?: null, $s['region'] ?: null, $id]);
}


/* ---------- Contractor names: one spelling everywhere ---------- */
const PARTY_COLS = [['projects', 'contractor_name'], ['projects', 'supplier_name'], ['projects', 'ofm_supplier_name'], ['projects', 'consultant_name'], ['projects', 'solar_contractor_name'], ['bills', 'supplier_name'],
    ['maint_projects', 'contractor_name'], ['maint_projects', 'supplier_name'], ['maint_projects', 'ofm_supplier_name'], ['maint_projects', 'consultant_name'], ['maint_bills', 'supplier_name'],
    ['solar_projects', 'contractor_name'], ['solar_project_bills', 'supplier_name'], ['solar_contractors', 'contractor_name'], ['solar_schools', 'vendor']];
/** Spellings that are always corrected: wrong => right. */
const PARTY_FIX = ['MS & Brothers Contractors Pvt Ltd' => 'M.S & Brothers Contractors Pvt Ltd', 'Indus Clean' => 'Indus Clean Energy', 'Funded by SLB and Installed by Hasnain Techno' => 'Hasnain Techno'];
/** "M/S Alvi Consulting" -> "Alvi Consulting" (only the M/S written with a slash; "M.S & Brothers" is a name and stays). */
function party_clean($name): string
{
    $n = trim((string)preg_replace('/\s+/', ' ', (string)$name));
    return trim((string)preg_replace('#^M\s*/\s*S\b\.?\s*#i', '', $n));
}
/** Write $to in place of $from everywhere the name is used (projects, bills, solar, R&M) and in the Contractor List. Returns how many places changed. */
function party_rename(string $from, string $to): int
{
    $from = trim($from); $to = trim($to); $n = 0;
    if ($from === '' || $to === '' || $from === $to) return 0;
    foreach (PARTY_COLS as [$tb, $col]) { try { $n += q("UPDATE $tb SET $col = ? WHERE TRIM($col) = ? AND BINARY TRIM($col) <> BINARY ?", [$to, $from, $to])->rowCount(); } catch (Throwable $e) {} }
    try {
        $src = rows('SELECT * FROM contractors WHERE TRIM(name) = ? AND BINARY TRIM(name) <> BINARY ?', [$from, $to]);
        foreach ($src as $s) {
            $dst = row('SELECT * FROM contractors WHERE BINARY TRIM(name) = BINARY ? AND id <> ?', [$to, $s['id']]);
            if ($dst) {   // both spellings are in the list: keep one line, with the email / phone of either
                if (trim((string)$dst['email']) === '' && trim((string)$s['email']) !== '') q('UPDATE contractors SET email = ? WHERE id = ?', [$s['email'], $dst['id']]);
                if (trim((string)$dst['phone']) === '' && trim((string)$s['phone']) !== '') q('UPDATE contractors SET phone = ? WHERE id = ?', [$s['phone'], $dst['id']]);
                q('DELETE FROM contractors WHERE id = ?', [$s['id']]);
            } else q('UPDATE contractors SET name = ? WHERE id = ?', [$to, $s['id']]);
            $n++;
        }
    } catch (Throwable $e) {}
    if ($n) audit('contractor', 0, 'update', 'name_everywhere', $from, $to . ' (' . $n . ' place(s))');
    return $n;
}
/** Remove "M/S" from every name and apply the agreed spellings. Safe to run again and again. Returns how many places changed. */
function party_cleanup(): int
{
    $n = 0; $seen = [];
    foreach (array_merge(PARTY_COLS, [['contractors', 'name']]) as [$tb, $col]) {
        try { $vals = array_column(rows("SELECT DISTINCT $col v FROM $tb WHERE $col LIKE 'M/S%' OR $col LIKE 'M /S%' OR $col LIKE 'M/ S%' OR $col LIKE ' M/S%'"), 'v'); } catch (Throwable $e) { continue; }
        foreach ($vals as $v) { $c = party_clean($v); if ($c !== '' && $c !== trim((string)$v) && !isset($seen[$v])) { $seen[$v] = 1; $n += party_rename((string)$v, $c); } }
    }
    foreach (PARTY_FIX as $from => $to) $n += party_rename($from, $to);
    return $n;
}

/** New Projects — OFM steel bought by TCF (Steel Procurement): BOQ requirement, bought, balance; and, when the steel is cut from the
 *  contractor's bills (OFM deducted from services), what is cut so far and what is still to cut. $list = the project's OFM bills. */
function ofm_steel_panel(array $P, array $list): string
{
    $pid = (int)$P['id']; $boq = (float)($P['ofm_steel_boq_mt'] ?? 0);
    $qty = array_sum(array_map(fn($b) => (float)($b['qty_mt'] ?? 0), $list)); $amt = array_sum(array_map(fn($b) => (float)$b['workdone_amount'], $list));
    $paid = array_sum(array_map(fn($b) => !empty($b['payment_date']) ? (float)$b['workdone_amount'] : 0.0, $list));
    $h = '<div class="section-title" style="font-size:12px">OFM steel — procurement <span class="muted" style="font-weight:400;font-size:11px">steel bought by TCF for this project; every rupee is charged to this project' . (!empty($P['bpr_no']) ? ' (BPR ' . h($P['bpr_no']) . ')' : '') . '</span></div>';
    $h .= '<div class="panel scrollx"><table class="ledger"><thead><tr><th>P.R Date</th><th>Requisition No</th><th>Vendor</th><th class="num">QTY (M.Tons)</th><th class="num">Amount</th><th>P.O #</th><th>W.H #</th><th>Paid</th></tr></thead><tbody>';
    if ($boq > 0) $h .= '<tr><td></td><td><b>BOQ Requirement</b></td><td></td><td class="num mono"><b>' . h(rtrim(rtrim(number_format($boq, 3), '0'), '.')) . '</b></td><td colspan="4"></td></tr>';
    foreach ($list as $b) $h .= '<tr><td>' . dmy($b['pr_date'] ?? null) . '</td><td class="mono"><a href="' . h(url('bill', ['id' => $b['id']])) . '">' . h(($b['pr_no'] ?? '') ?: $b['bill_ref']) . '</a></td><td>' . h($b['supplier_name']) . '</td>'
        . '<td class="num mono">' . ((float)($b['qty_mt'] ?? 0) ? h(rtrim(rtrim(number_format((float)$b['qty_mt'], 3), '0'), '.')) : '—') . '</td><td class="num">' . rs($b['workdone_amount']) . '</td><td class="mono">' . h($b['po_no'] ?? '') . '</td><td class="mono">' . h($b['wh_no'] ?? '') . '</td><td>' . ($b['payment_date'] ? dmy($b['payment_date']) : '<span class="muted">not yet</span>') . '</td></tr>';
    $h .= '<tr class="total"><td colspan="3">Total procurement</td><td class="num mono">' . h(rtrim(rtrim(number_format($qty, 3), '0'), '.')) . '</td><td class="num">' . rs($amt) . '</td><td colspan="3">paid ' . rs($paid) . '</td></tr>';
    if ($boq > 0) $h .= '<tr><td colspan="3"><b>Balance requirement</b></td><td class="num mono"' . ($boq - $qty < -0.0005 ? ' style="color:#b3261e;font-weight:700"' : '') . '><b>' . h(rtrim(rtrim(number_format($boq - $qty, 3), '0'), '.')) . '</b></td><td colspan="4" class="muted" style="font-size:11.5px">' . ($boq - $qty < -0.0005 ? 'more steel bought than the BOQ requirement' : '') . '</td></tr>';
    $h .= '</tbody></table></div>';
    if (!empty($P['ofm_from_services'])) {
        $cut = (float)val("SELECT IFNULL(SUM(ofm_deduct),0) FROM bills WHERE project_id = ? AND bill_type IN ('running','escalation','final')", [$pid]);
        $h .= kpis([['OFM steel bought', big($amt)], ['Cut from the contractor so far', big($cut), 't2'], ['Still to cut', big($amt - $cut), abs($amt - $cut) < 1 ? 't4' : 't5']], '')
            . '<p class="muted" style="font-size:11.5px;margin:4px 0 0">OFM deducted from the services contract: the steel bought by TCF is cut from the contractor\'s running / final bills (after tax, like the advance — type it on each bill as "Less: OFM steel"). '
            . 'The project cost counts the steel once, as OFM cost; the services cost is the work done + tax less the steel cut.</p>';
    }
    return $h;
}
