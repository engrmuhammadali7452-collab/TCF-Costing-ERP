<?php
/**
 * v2 recalculations — same rules as the master Excel.
 *  - Mobilization / solar advance recovery from bills (Recovery % x Workdone, capped at the balance;
 *    the Final bill recovers whatever is left). The advance itself is never a payment.
 *  - Maintenance campus details from the campus list (Unit ID / School ID, two IDs allowed: "6481 & 6482").
 *  - Opex staff advances: adjusted against the person's claims of the same head, oldest advance first.
 */
declare(strict_types=1);

function retention_rate(): float { return (float)setting('retention_percent', 5) / 100; }

/** Recalculate advance deductions for one project (both advances). */
function recalc_project_advances(int $pid): void
{
    $ret = retention_rate();
    mat_sync_workdone($pid);
    foreach (['mobilization' => ['running', 'final', 'escalation'], 'solar' => ['solar', 'solar_final', '-'], 'material' => ['material', '-', '-']] as $atype => [$rt, $ft, $et]) {
        $adv = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$pid, $atype]);
        $bills = rows('SELECT id, bill_type, seq_no, supplier_name, workdone_amount, tax_amount, recovery_pct, adv_deduction, ofm_deduct FROM bills
                       WHERE project_id = ? AND bill_type IN (?, ?, ?) ORDER BY (bill_type = ?), (bill_type = ?), seq_no', [$pid, $rt, $ft, $et, $ft, $et]);
        $amount = $adv ? (float)$adv['amount'] : 0.0;
        $left = max(0.0, $amount - (float)($adv['opening_recovered'] ?? 0));
        $sum = 0.0;
        $sc1 = null; if ($atype === 'solar') { $sc = solar_cons('np', $pid); if (count($sc) >= 2) $sc1 = $sc[0]['contractor_name']; }   // several solar contractors: the solar advance belongs to the first one
        foreach ($bills as $b) {
            $wd = (float)$b['workdone_amount']; $tax = (float)$b['tax_amount'];
            if ($sc1 !== null && trim((string)$b['supplier_name']) !== '' && !solar_same_name($b['supplier_name'], $sc1)) $wd = 0.0;   // another contractor's bill: no advance recovery
            $cap = $atype === 'mobilization' ? max(0.0, $wd * (1 - $ret) + $tax - (float)($b['ofm_deduct'] ?? 0)) : $wd;      // never make Net Payable negative (OFM steel cut first)
            $d = null;
            if ($b['bill_type'] === $ft) {
                if ($wd > 0) $d = round(min($cap, $left), 2);
            } elseif ((float)$b['recovery_pct'] > 0 && $wd > 0) {
                $d = round(min($wd * (float)$b['recovery_pct'], $left, $cap), 2);
            }
            if ($d !== null) { $left -= $d; $sum += $d; }
            if (($d === null) !== ($b['adv_deduction'] === null) || abs((float)$b['adv_deduction'] - (float)$d) > 0.004)
                q('UPDATE bills SET adv_deduction = ? WHERE id = ?', [$d, $b['id']]);
        }
        if ($adv) {
            $rec = round((float)$adv['opening_recovered'] + $sum, 2);
            if (abs((float)$adv['recovered_amount'] - $rec) > 0.004) q('UPDATE advances SET recovered_amount = ? WHERE id = ?', [$rec, $adv['id']]);
        }
    }
    mat_sync_net($pid);
}

/** Material bills with memo details: Workdone = Invoice with GST (Material + Transportation + GST). Old bills (typed Workdone) are not touched. */
function mat_sync_workdone(int $pid): void
{
    foreach (rows("SELECT * FROM bills WHERE project_id = ? AND bill_type = 'material'", [$pid]) as $b) {
        if (!mat_has_details($b)) continue;
        $c = mat_calc($b);
        if ($b['workdone_amount'] === null || abs((float)$b['workdone_amount'] - $c['invoice']) > 0.004) q('UPDATE bills SET workdone_amount = ? WHERE id = ?', [$c['invoice'], $b['id']]);
    }
}

/** Store the calculated lines of every material bill of the project (after the advance deduction is known). */
function mat_sync_net(int $pid): void
{
    $map = ['mat_gst_amount' => 'gst', 'mat_payable' => 'payable', 'mat_gst_wh_amount' => 'gst_wh', 'mat_tax_amount' => 'tax_mat', 'mat_trans_tax_amount' => 'tax_trans', 'mat_net_amount' => 'net'];
    foreach (rows("SELECT * FROM bills WHERE project_id = ? AND bill_type = 'material'", [$pid]) as $b) {
        $has = mat_has_details($b);
        $c = $has ? mat_calc($b) : null;
        $set = []; $par = [];
        foreach ($map as $col => $k) {
            $new = $has ? $c[$k] : null;
            if (($new === null) !== ($b[$col] === null) || abs((float)$b[$col] - (float)$new) > 0.004) { $set[] = "$col = ?"; $par[] = $new; }
        }
        if ($set) q('UPDATE bills SET ' . implode(', ', $set) . ' WHERE id = ?', array_merge($par, [$b['id']]));
    }
}

function recalc_all_advances(): void
{
    foreach (rows("SELECT DISTINCT project_id FROM bills WHERE bill_type IN ('running','escalation','final','solar','solar_final','material')
                   UNION SELECT project_id FROM advances") as $r) recalc_project_advances((int)$r['project_id']);
}

/* ---------------- Maintenance ---------------- */
function split_ids($s): array
{
    // any separator works: 6481 & 6482, 6481, 6482, 6481/6482, 6481 6482
    preg_match_all('/\d+/', (string)$s, $m);
    $out = [];
    foreach ($m[0] as $p) { $p = (int)$p; if ($p > 0 && !in_array($p, $out, true)) $out[] = $p; }
    return $out;
}

/** Details of EVERY Unit ID and School ID typed on an R&M project - one line per ID.
 *  Looked up in the Campus List first; an ID that is not there is looked up in the OMS school list. */
function maint_id_details($units, $schools): array
{
    $lines = [];
    $oms = function (string $col, int $id): ?array {
        try { return row("SELECT * FROM solar_schools WHERE $col = ? ORDER BY (unit_status = 'Active') DESC, id LIMIT 1", [$id]); } catch (Throwable $e) { return null; }
    };
    foreach ([['Unit', 'unit_id', split_ids($units)], ['School', 'school_id', split_ids($schools)]] as [$kind, $col, $ids]) {
        foreach ($ids as $id) {
            $L = ['kind' => $kind, 'id' => $id, 'found' => false, 'src' => '', 'campus' => null, 'region' => null, 'last' => null, 'est' => null, 'compound' => null, 'unit_id' => null, 'school_id' => null];
            $c = row("SELECT * FROM maint_campuses WHERE $col = ? LIMIT 1", [$id]);
            $o = $c ? null : $oms($col, $id);
            if (!$c && $o) {   // not in the Campus List: try the same school / e-compound of the OMS line
                if (!empty($o['school_id'])) $c2 = row('SELECT * FROM maint_campuses WHERE school_id = ? LIMIT 1', [$o['school_id']]);
                if (empty($c2) && !empty($o['unit_id'])) $c2 = row('SELECT * FROM maint_campuses WHERE unit_id = ? LIMIT 1', [$o['unit_id']]);
                $name = !empty($c2['campus']) ? $c2['campus'] : trim((string)preg_replace('/\s+(Pre[- ]?Primary|Primary|Secondary|Higher Secondary|Elementary|Middle|College)?\s*(Morning|Afternoon|Evening)\s*$/i', '', (string)$o['school']));
                $L = ['found' => true, 'src' => 'OMS', 'campus' => $name ?: $o['school'], 'region' => $o['region'], 'last' => $c2['last_maintained_year'] ?? null,
                      'est' => ($c2['school_est_year'] ?? null) ?: ($o['est_year'] ?: null), 'compound' => $o['e_compound'], 'unit_id' => $o['unit_id'], 'school_id' => $o['school_id']] + $L;
            } elseif ($c) {
                $L = ['found' => true, 'src' => 'Campus List', 'campus' => $c['campus'], 'region' => $c['region'], 'last' => $c['last_maintained_year'], 'est' => $c['school_est_year'],
                      'compound' => $c['e_compound'] ?? null, 'unit_id' => $c['unit_id'], 'school_id' => $c['school_id']] + $L;
            }
            $lines[] = $L;
        }
    }
    return $lines;
}

/** Distinct, non-empty values of one column of the ID lines, joined. */
function maint_join(array $lines, string $k, string $sep = ' & ', int $max = 0): ?string
{
    $v = [];
    $seen = [];
    foreach ($lines as $L) {
        $x = trim((string)($L[$k] ?? ''));
        if (!$L['found'] || $x === '' || in_array($x, $v, true)) continue;
        if ($k === 'campus') {   // the same campus spelled a little differently (capitals, dashes, an extra word) is shown once
            $t = ' ' . implode(' ', preg_split('/[^a-z0-9]+/', strtolower($x), -1, PREG_SPLIT_NO_EMPTY)) . ' ';
            $dup = false;
            foreach ($seen as $o) if (strpos($o, $t) !== false || strpos($t, $o) !== false) { $dup = true; break; }
            if ($dup) continue;
            $seen[] = $t;
        }
        $v[] = $x;
    }
    if (!$v) return null;
    $t = implode($sep, $v);
    return $max > 0 && strlen($t) > $max ? rtrim(substr($t, 0, $max - 3)) . '...' : $t;
}

/** Fill region / campus / years of a maintenance project from ALL its Unit IDs and School IDs (or the manual columns). */
function maint_resolve(array $p): array
{
    $lines = maint_id_details($p['unit_ids'] ?? '', $p['school_ids'] ?? '');
    $found = array_values(array_filter($lines, fn($L) => $L['found']));
    if ($found) {
        // Region stays ONE region (the first ID's) because the dashboards and the budget group by it
        // an ID that is only in the OMS list does not replace a campus / region typed by hand
        $inList = (bool)array_filter($found, fn($L) => $L['src'] === 'Campus List');
        return ['region' => (!$inList && !empty($p['manual_region'])) ? $p['manual_region'] : $found[0]['region'],
                'campus' => (!$inList && !empty($p['manual_campus'])) ? $p['manual_campus'] : maint_join($found, 'campus', '  &  ', 400),
                'last_maintained_year' => maint_join($found, 'last', ' & ', 120), 'school_est_year' => maint_join($found, 'est', ' & ', 120)];
    }
    $hasId = trim((string)($p['unit_ids'] ?? '')) !== '' || trim((string)($p['school_ids'] ?? '')) !== '';
    return ['region' => $p['manual_region'] ?: null, 'campus' => $p['manual_campus'] ?: ($hasId ? 'ID not found' : null),
            'last_maintained_year' => null, 'school_est_year' => null];
}

/** Other R&M projects that carry any of the same Unit IDs / School IDs. */
function maint_same_ids($units, $schools, int $selfId = 0): array
{
    $u = split_ids($units); $s = split_ids($schools); $out = [];
    if (!$u && !$s) return $out;
    foreach (rows('SELECT id, campus, financial_year, contractor_name, loa_no, status, le_amount, unit_ids, school_ids FROM v_maint_projects WHERE is_fund = 0 AND id <> ? ORDER BY financial_year DESC, id DESC', [$selfId]) as $r) {
        $hit = array_merge(array_map(fn($x) => 'Unit ' . $x, array_intersect($u, split_ids($r['unit_ids']))), array_map(fn($x) => 'School ' . $x, array_intersect($s, split_ids($r['school_ids']))));
        if ($hit) $out[] = ['id' => (int)$r['id'], 'campus' => $r['campus'], 'fy' => $r['financial_year'], 'contractor' => $r['contractor_name'], 'loa' => $r['loa_no'], 'status' => $r['status'], 'le' => (float)$r['le_amount'], 'ids' => implode(', ', $hit)];
        if (count($out) >= 12) break;
    }
    return $out;
}

/** Number of projects a line / project counts as: one per Unit ID (at least 1). */
function maint_units_n($unitIds): int { return max(1, count(split_ids($unitIds))); }

/** Campus List: every Unit ID of each campus (column "Unit ID", e.g. "3308 | 3697 | 5862"), and the campus of each Unit ID / School ID. Read once per page. */
function maint_campus_units(): array
{
    static $c = null; if ($c !== null) return $c;
    $c = ['camp' => [], 'unit' => [], 'school' => []];
    foreach (rows('SELECT unit_id, school_id, campus, data_json FROM maint_campuses') as $r) {
        $nm = mb_strtolower(trim((string)$r['campus'])); if ($nm === '') continue;
        $j = json_decode((string)$r['data_json'], true) ?: []; $us = [];
        foreach ([$j['Unit ID'] ?? '', $r['unit_id'] ?? ''] as $v) foreach (preg_split('/\D+/', (string)$v) as $u) if ($u !== '') $us[$u] = true;
        $c['camp'][$nm] = ($c['camp'][$nm] ?? []) + $us;
        foreach (array_keys($us) as $u) $c['unit'][(string)$u] = $nm;
        foreach (preg_split('/\D+/', (string)($j['School ID'] ?? '') . ' ' . (string)$r['school_id']) as $sid) if ($sid !== '') $c['school'][$sid] = $nm;
    }
    return $c;
}
/** Campuses of an R&M award row (one key per campus). */
function maint_campus_keys(array $r): array
{
    if (!empty($r['is_fund'])) return ['#' . (int)$r['id']];
    $C = maint_campus_units(); $k = [];
    foreach (split_ids($r['unit_ids'] ?? '') as $u) if (isset($C['unit'][(string)$u])) $k[$C['unit'][(string)$u]] = true;
    foreach (split_ids($r['school_ids'] ?? '') as $sid) if (isset($C['school'][(string)$sid])) $k[$C['school'][(string)$sid]] = true;
    foreach (preg_split('/\s{2,}&\s{2,}/', trim((string)($r['campus'] ?? ''))) as $nm) { $nm = mb_strtolower(trim($nm)); if ($nm !== '' && $nm !== 'id not found') $k[$nm] = true; }
    return $k ? array_keys($k) : ['#' . (int)$r['id'] . '-' . (int)($r['_line'] ?? 0)];
}
/** Number of Unit IDs of an R&M award row: all units of its campus(es) in the Campus List, plus any other Unit ID typed. At least 1. */
function maint_unit_count(array $r): int
{
    if (!empty($r['is_fund'])) return 1;
    $C = maint_campus_units(); $us = [];
    foreach (split_ids($r['unit_ids'] ?? '') as $u) $us[(string)$u] = true;
    foreach (maint_campus_keys($r) as $nm) foreach (array_keys($C['camp'][$nm] ?? []) as $u) $us[(string)$u] = true;
    return max(1, count($us));
}
/** Campus lines of one R&M award (one PR / LOA with several campuses, each in its own budget category). */
function maint_lines(int $pid): array
{
    try { return rows('SELECT * FROM maint_project_lines WHERE maint_project_id = ? ORDER BY sort_order, id', [$pid]); } catch (Throwable $e) { return []; }
}
/** All campus lines, by project id (read once per page). */
function maint_lines_all(): array
{
    static $c = null;
    if ($c === null) { $c = []; try { foreach (rows('SELECT * FROM maint_project_lines ORDER BY maint_project_id, sort_order, id') as $l) $c[(int)$l['maint_project_id']][] = $l; } catch (Throwable $e) {} }
    return $c;
}
/** Share of each campus line: by its awarded amount (with tax); before the award, equal shares. */
function maint_shares(array $lines): array
{
    $n = count($lines); $tot = 0.0;
    foreach ($lines as $l) $tot += (float)$l['award_wo_tax'] + (float)$l['award_tax'];
    foreach ($lines as &$l) { $t = (float)$l['award_wo_tax'] + (float)$l['award_tax']; $l['total'] = $t; $l['w'] = $tot > 0 ? $t / $tot : ($n ? 1 / $n : 0); $l['n'] = maint_units_n($l['unit_ids']); } unset($l);
    return $lines;
}
/** Turn R&M projects into "budget rows": a project with campus lines gives one row per campus - with that campus's
 *  category, region and its share of Awarded / L.E / Closed actual / Paid / PR amount. Other projects pass as they are.
 *  _n = number of projects the row counts as (one per Unit ID). */
function maint_split(array $P): array
{
    $all = maint_lines_all(); $out = [];
    foreach ($P as $r) {
        $L = $all[(int)$r['id']] ?? [];
        if (count($L) < 2) { $r['_line'] = 0; $r['_w'] = 1.0; $r['_n'] = !empty($r['is_fund']) ? 1 : maint_units_n($r['unit_ids'] ?? ''); $r['_camp'] = maint_campus_keys($r); $r['_nu'] = maint_unit_count($r); $out[] = $r; continue; }
        $cnt = count($L);
        foreach (maint_shares($L) as $l) {
            $x = $r; $w = $l['w'];
            $x['budget_category'] = $l['budget_category'] ?: $r['budget_category'];
            $x['budget_group'] = $l['budget_group'] ?: ($l['budget_category'] ? maint_budget_group($l['budget_category']) : ($r['budget_group'] ?? null));
            $x['region'] = $l['region'] ?: ($r['region'] ?? null); $x['campus'] = $l['campus'] ?: ($r['campus'] ?? null);
            $x['unit_ids'] = $l['unit_ids']; $x['school_ids'] = $l['school_ids'];
            $x['award_wo_tax'] = $l['award_wo_tax']; $x['award_tax'] = $l['award_tax']; $x['award_total'] = $l['total'];
            foreach (['le_amount', 'closed_actual', 'paid_to_date', 'bills_total'] as $k) if (isset($r[$k])) $x[$k] = (float)$r[$k] * $w;
            if (isset($r['pr_amount'])) $x['pr_amount'] = (float)$r['pr_amount'] / $cnt;
            $x['_line'] = (int)$l['id']; $x['_w'] = $w; $x['_n'] = $l['n']; $x['_camp'] = maint_campus_keys($x); $x['_nu'] = maint_unit_count($x);
            $out[] = $x;
        }
    }
    return $out;
}
/** Fill campus / region / budget group of every campus line from its IDs. */
function maint_lines_sync(int $pid): void
{
    foreach (maint_lines($pid) as $l) {
        $has = trim((string)$l['unit_ids']) !== '' || trim((string)$l['school_ids']) !== '';
        $r = $has ? maint_resolve(['unit_ids' => $l['unit_ids'], 'school_ids' => $l['school_ids'], 'manual_region' => null, 'manual_campus' => null]) : ['campus' => null, 'region' => null];
        $bg = $l['budget_category'] ? maint_budget_group($l['budget_category']) : null;
        if ((string)$l['campus'] !== (string)$r['campus'] || (string)$l['region'] !== (string)$r['region'] || (string)$l['budget_group'] !== (string)$bg)
            q('UPDATE maint_project_lines SET campus = ?, region = ?, budget_group = ? WHERE id = ?', [$r['campus'], $r['region'], $bg, $l['id']]);
    }
}

function maint_budget_group(?string $cat): ?string
{
    if (!$cat) return null;
    $g = val("SELECT subgroup FROM budget_heads WHERE grp = 'maintenance' AND name = ? ORDER BY financial_year DESC LIMIT 1", [$cat]);
    if (!$g) return null;
    return stripos($g, 'regional') !== false ? 'Regional' : 'Engineering';
}

function recalc_maint_project(int $id): void
{
    $p = row('SELECT * FROM maint_projects WHERE id = ?', [$id]);
    if (!$p) return;
    maint_lines_sync($id);
    $r = maint_resolve($p);
    $r['budget_group'] = maint_budget_group($p['budget_category']);
    $set = []; $par = [];
    foreach ($r as $k => $v) if ((string)$p[$k] !== (string)$v) { $set[] = "$k = ?"; $par[] = $v; }
    if ($set) q('UPDATE maint_projects SET ' . implode(', ', $set) . ' WHERE id = ?', array_merge($par, [$id]));
}

/** Head-only (fund) R&M project: awarded amount = total of the bills entered, so Awarded, L.E and budget consumed follow the billing. */
function maint_fund_sync(int $id): void
{
    if (!(int)val('SELECT is_fund FROM maint_projects WHERE id = ?', [$id])) return;
    $t = (float)val('SELECT IFNULL(SUM(IFNULL(total_amount, workdone_amount) - ' . ofm_col() . '),0) FROM maint_bills WHERE maint_project_id = ?', [$id]);   // v2.66.0: net of OFM recovered
    q('UPDATE maint_projects SET award_wo_tax = ?, award_tax = NULL WHERE id = ?', [$t > 0 ? $t : null, $id]);
}

function recalc_maint_all(): void { foreach (rows('SELECT id FROM maint_projects') as $r) recalc_maint_project((int)$r['id']); }

/** Maintenance project status: Closed (Final bill With Accounts / In Finance with its amount, or paid) / In Progress (any bill) / Awarded / Not Awarded — same rule as v_maint_projects */
function maint_status(array $p, array $bills): string
{
    foreach ($bills as $b) if ($b['bill_type'] === 'final' && ($b['payment_date'] || (in_array($b['stage'] ?? '', ['With Accounts', 'In Process with Finance'], true) && (float)($b['total_amount'] ?? 0) > 0))) return 'Closed';
    foreach ($bills as $b) if ($b['stage']) return 'In Progress';
    return (float)$p['award_total'] > 0 ? 'Awarded' : 'Not Awarded';
}

/* ---------------- Opex advances ---------------- */
function recalc_opex_pair(string $staff, string $head): void
{
    if (function_exists('oadv_ready') && oadv_ready()) {   // v2.67: settlement claims and code-linked advances are worked out by recalc_opex_adv(), not here
        $advs = rows("SELECT * FROM opex_advances a WHERE staff_name = ? AND head_name = ? AND a.adv_code IS NULL AND a.cancelled = 0
                      AND NOT EXISTS (SELECT 1 FROM opex_claims c WHERE c.advance_id = a.id) ORDER BY (paid_date IS NULL), paid_date, id", [$staff, $head]);
        $claims = rows("SELECT id, period_month, amount, recovery_pct, adv_adjusted FROM opex_claims WHERE staff_name = ? AND head_name = ? AND is_lump = 0 AND claim_type = 'reimb' ORDER BY period_month, claim_date, id", [$staff, $head]);
    } else {
    $advs = rows('SELECT * FROM opex_advances WHERE staff_name = ? AND head_name = ? ORDER BY (paid_date IS NULL), paid_date, id', [$staff, $head]);
    $claims = rows('SELECT id, period_month, amount, recovery_pct, adv_adjusted FROM opex_claims WHERE staff_name = ? AND head_name = ? AND is_lump = 0 ORDER BY period_month, claim_date, id', [$staff, $head]);
    }
    $used = 0.0; $total = 0.0;
    foreach ($claims as $c) {
        $adj = null;
        if ($c['amount'] !== null) {
            $eom = date('Y-m-t', strtotime($c['period_month']));
            $avail = 0.0;
            foreach ($advs as $a) {
                if ($a['paid_date'] && $a['paid_date'] <= $eom) $avail += (float)$a['amount'];
            }
            $adj = round(min((float)$c['amount'] * (float)$c['recovery_pct'], max(0.0, $avail - $used)), 2);   // blank % = 0
            $used += $adj; $total += $adj;
        }
        if (($adj === null) !== ($c['adv_adjusted'] === null) || abs((float)$c['adv_adjusted'] - (float)$adj) > 0.004)
            q('UPDATE opex_claims SET adv_adjusted = ? WHERE id = ?', [$adj, $c['id']]);
    }
    // oldest advance first
    $left = $total;
    foreach ($advs as $a) {
        $adj = null;
        if ($a['paid_date']) { $net = (float)$a['amount']; $adj = round(max(0.0, min($net, $left)), 2); $left -= $adj; }
        if (($adj === null) !== ($a['adjusted_amount'] === null) || abs((float)$a['adjusted_amount'] - (float)$adj) > 0.004)
            q('UPDATE opex_advances SET adjusted_amount = ? WHERE id = ?', [$adj, $a['id']]);
    }
}

function recalc_opex_all(): void
{
    foreach (rows('SELECT staff_name, head_name FROM opex_claims WHERE staff_name IS NOT NULL UNION SELECT staff_name, head_name FROM opex_advances') as $r)
        recalc_opex_pair((string)$r['staff_name'], (string)$r['head_name']);
    if (function_exists('oadv_ready') && oadv_ready())
        foreach (rows("SELECT DISTINCT a.id FROM opex_advances a LEFT JOIN opex_claims c ON c.advance_id = a.id WHERE a.adv_code IS NOT NULL OR c.id IS NOT NULL") as $r) recalc_opex_adv((int)$r['id']);
}

/* ---------------- Solar Only projects (not new projects) ---------------- */
function recalc_solar_project(int $id): void
{
    $p = row('SELECT * FROM solar_projects WHERE id = ?', [$id]);
    if (!$p) return;
    $left = max(0.0, (float)$p['adv_amount'] - (float)$p['adv_opening_recovered']); $sum = 0.0;
    $multi = count(solar_cons('sp', $id)) >= 2;   // several contractors: the advance belongs to the first one (bills with seq 1)
    foreach (rows('SELECT * FROM solar_project_bills WHERE solar_project_id = ? ORDER BY (bill_type = "solar_final"), seq_no', [$id]) as $b) {
        $wd = ($multi && (int)$b['seq_no'] > 1) ? 0.0 : (float)$b['workdone_amount']; $d = null;
        if ($b['bill_type'] === 'solar_final') { if ($wd > 0) $d = round(min($wd, $left), 2); }
        elseif ((float)$b['recovery_pct'] > 0 && $wd > 0) $d = round(min($wd * (float)$b['recovery_pct'], $left, $wd), 2);
        if ($d !== null) { $left -= $d; $sum += $d; }
        if (($d === null) !== ($b['adv_deduction'] === null) || abs((float)$b['adv_deduction'] - (float)$d) > 0.004)
            q('UPDATE solar_project_bills SET adv_deduction = ? WHERE id = ?', [$d, $b['id']]);
    }
    $rec = round((float)$p['adv_opening_recovered'] + $sum, 2);
    if (abs((float)$p['adv_recovered'] - $rec) > 0.004) q('UPDATE solar_projects SET adv_recovered = ? WHERE id = ?', [$rec, $id]);
}
function recalc_solar_all(): void { foreach (rows('SELECT id FROM solar_projects') as $r) recalc_solar_project((int)$r['id']); }
function solar_project_status(array $p, array $bills): string
{
    $fin = 0; foreach ($bills as $b) if ($b['bill_type'] === 'solar_final' && $b['payment_date']) $fin++;
    if ($fin >= max(1, solar_cons_n('sp', (int)($p['id'] ?? 0)))) return 'Closed';   // every contractor's Solar Final is paid
    foreach ($bills as $b) if ($b['stage']) return 'In Progress';
    return (float)$p['solar_awarded'] > 0 ? 'Awarded' : 'Requisition';
}


/* ---------- R&M maintenance history (the Maintenance Status sheet) ---------- */
/** The latest finished Regular maintenance job on any of these Unit IDs, before financial year $beforeFy (null = none on record). */
function maint_last_job(array $units, string $beforeFy = ''): ?array
{
    $units = array_values(array_filter(array_map('intval', $units))); if (!$units) return null;
    $ph = rtrim(str_repeat('?,', count($units)), ',');
    try {
        return row("SELECT * FROM maint_history WHERE unit_id IN ($ph) AND job_category = 'Regular' AND status LIKE 'Closed%'" . ($beforeFy !== '' ? ' AND fiscal_year < ?' : '')
            . ' ORDER BY fiscal_year DESC, completion_date DESC, awarding_date DESC, id DESC LIMIT 1', $beforeFy !== '' ? array_merge($units, [$beforeFy]) : $units);
    } catch (Throwable $e) { return null; }
}
/** Area / local name / built year of a Unit ID as written on the Maintenance Status sheet (latest line). */
function maint_hist_place(array $units): ?array
{
    $units = array_values(array_filter(array_map('intval', $units))); if (!$units) return null;
    $ph = rtrim(str_repeat('?,', count($units)), ',');
    try { return row("SELECT area, local_name, built_year, campus, region FROM maint_history WHERE unit_id IN ($ph) ORDER BY (local_name IS NULL), fiscal_year DESC, id DESC LIMIT 1", $units); } catch (Throwable $e) { return null; }
}
