<?php
/**
 * New Projects — "Update last payment status": read an Excel Statement of Account (services or material) and turn it into
 * the project's paid bills. The file is only read (never kept). Same columns as the ERP's own Statement of Account.
 */
declare(strict_types=1);

/** "(125,000)" -> -125000 ; "Rs. 1,234" -> 1234 ; "" -> null */
function lp_num($v): ?float
{
    if ($v === null || is_array($v)) return null;
    if (is_int($v) || is_float($v)) return (float)$v;
    $s = trim((string)$v); if ($s === '' || $s === '-' || $s === '—') return null;
    $s = trim(preg_replace('/\b(rs|pkr)\b\.?/i', '', $s));
    $neg = (bool)preg_match('/^\(.*\)$/', $s) || str_starts_with($s, '-');
    $s = preg_replace('/[^0-9.]/', '', $s);
    if ($s === '' || !is_numeric($s)) return null;
    return $neg ? -(float)$s : (float)$s;
}
/** A percentage typed or formatted in Excel: 0.16, 16, "16%", "0.5%" -> fraction. */
function lp_pct($v): ?float
{
    if ($v === null || is_array($v)) return null;
    $hasSign = is_string($v) && str_contains($v, '%');
    $n = lp_num($v); if ($n === null) return null;
    return ($hasSign || $n > 1) ? $n / 100 : $n;
}
/** Excel date number, or text like 30/09/2025, 30-09-25, 30-Sep-25, 2025-09-30 (day first, as used at TCF). */
function lp_date($v): ?string
{
    if ($v === null || $v === '' || is_array($v)) return null;
    if (is_numeric($v)) return ((float)$v > 20000 && (float)$v < 80000) ? XlsxReader::serialToDate((float)$v) : null;
    $s = trim((string)$v);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})$/', $s, $m)) { $y = (int)$m[3]; if ($y < 100) $y += 2000; return checkdate((int)$m[2], (int)$m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null; }
    if (preg_match('/^(\d{1,2})[\s\-\/]([A-Za-z]{3,9})[\s\-\/,]+(\d{2,4})$/', $s, $m)) { $y = (int)$m[3]; if ($y < 100) $y += 2000; $t = strtotime($m[1] . ' ' . $m[2] . ' ' . $y); return $t ? date('Y-m-d', $t) : null; }
    return null;
}
function lp_txt($v): string { return is_array($v) ? '' : trim((string)$v); }
/** The advance-paid line of a statement: "Mob. Advance", "Mat. Advance", "M.A", "MA". */
function lp_is_adv_ref(string $ref): bool { $l = strtolower(trim($ref)); return str_contains($l, 'adv') || str_contains($l, 'mob') || (bool)preg_match('/^m\.?\s?a\.?$/', $l); }
function lp_low($v): string { return strtolower(preg_replace('/\s+/', ' ', lp_txt($v))); }

/** Column letters in sheet order (A … Z, AA …). */
function lp_col_sort(array $cells): array { uksort($cells, fn($a, $b) => [strlen((string)$a), (string)$a] <=> [strlen((string)$b), (string)$b]); return $cells; }
/** "Tax 4.5%" -> 0.045 (the rate written in a header), null when none. */
function lp_hdr_pct(string $t): ?float { return preg_match('/(\d+(?:\.\d+)?)\s*%/', $t, $m) ? (float)$m[1] / 100 : null; }

/** Which column is which, from the header texts. Reads the ERP template and the team's own sheets
 *  (services: "SRB 8%", "Retention Money 5%", "Mobilization Advance 10% & Deduction 20%", "SRB 20%", "Tax 8%";
 *   material LOA: "GRN Amount", "De-Escalation", "Invoice Amount Material / Transportation", "GST 18%", "GST 100%", "Tax 4.5%", "Tax 5.5%").
 *  A tax column after "Amount Payable" is a deduction: services -> tax withheld (SRB / PRA …) or withholding tax; material -> GST withheld or a tax ('tx…', sorted out by lp_read). */
function lp_map_cols(array $hdr, string $kind): array
{
    $m = []; $n = 0;
    foreach (lp_col_sort($hdr) as $c => $t) {
        $t = lp_low($t); if ($t === '') continue;
        $set = function (string $k) use (&$m, $c) { if (!isset($m[$k])) $m[$k] = $c; };
        $afterPay = isset($m['pay']);
        if (str_starts_with($t, 'date')) { $set('date'); continue; }
        if (preg_match('/^(r\.?\s?b\.?|bill|m\.?r\.?b)/', $t)) { $set('ref'); continue; }
        if (str_contains($t, 'de-escalation') || str_contains($t, 'deescalation') || str_contains($t, 'de escalation')) { $set((str_contains($t, 'after') || str_starts_with($t, 'net')) ? 'grnnet' : 'desc'); continue; }
        if (str_contains($t, 'grn')) { $set('grn'); continue; }
        if (str_contains($t, 'invoice')) {
            if (str_contains($t, 'with')) { $set('invv'); continue; }
            if ($kind === 'mat' && str_contains($t, 'material')) { $set('mat'); continue; }
            if ($kind === 'mat' && str_contains($t, 'transport')) { $set('tr'); continue; }
            $set('inv'); continue;
        }
        if (str_contains($t, 'net amount')) { $set('net'); continue; }
        if (str_contains($t, 'payable')) { $set('pay'); continue; }
        if (str_contains($t, 'escalation') || str_starts_with($t, 'adj')) { $set('esc'); continue; }
        if (str_contains($t, 'advance')) { $set('adv'); continue; }
        if ($kind === 'svc') {
            if (preg_match('/\b(ofm|steel)\b/', $t)) { $set('ofm'); continue; }   // OFM steel bought by TCF, cut from the contractor
            if (str_contains($t, 'withholding')) { $set('wht'); continue; }
            if (str_contains($t, 'withheld')) { $set('stw'); continue; }
            if (str_contains($t, 'retention')) { $set('ret'); continue; }
            if (str_contains($t, 'net value')) { $set('gross'); continue; }
            if (str_contains($t, 'work done') || str_contains($t, 'workdone')) { $set('wd'); continue; }
            if (preg_match('/\b(pra|srb|kpra|bra|ict|sales tax|gst)\b/', $t)) { $set($afterPay ? 'stw' : 'tax'); continue; }
            if (preg_match('/\b(income tax|tax)\b/', $t)) { $set($afterPay ? 'wht' : 'tax'); continue; }
        } else {
            if (str_contains($t, 'gst withheld') || ($afterPay && preg_match('/^gst\b/', $t))) { $set('gwh'); continue; }
            if (str_contains($t, 'tax on material')) { $set('tmat'); continue; }
            if (str_contains($t, 'tax on transport')) { $set('ttr'); continue; }
            if (str_contains($t, 'transport')) { $set('tr'); continue; }
            if ($t === 'gst' || str_starts_with($t, 'gst ')) { $set('gst'); continue; }
            if (str_starts_with($t, 'material')) { $set('mat'); continue; }
            if ($afterPay && preg_match('/\btax\b/', $t)) { $m['tx' . (++$n)] = $c; $m['_pct_tx' . $n] = lp_hdr_pct($t); continue; }
        }
    }
    return $m;
}

/** Material LOA sheets write the taxes as "Tax 4.5%" / "Tax 5.5%": find which one is on transportation and which on material + GST,
 *  from the rate in the header and the figures (4.5% of transportation, 5.5% of material + GST). */
function lp_mat_taxes(array $lines, array $map): array
{
    $tx = array_values(array_filter(array_keys($map), fn($k) => preg_match('/^tx\d+$/', (string)$k)));
    if (!$tx) return [$lines, $map];
    $sum = fn(string $k) => array_sum(array_map(fn($L) => abs((float)($L['f'][$k] ?? 0)), $lines));
    $sTr = $sum('tr'); $sMat = $sum('mat') + $sum('gst'); $as = [];
    foreach ($tx as $k) {
        $v = $sum($k); $p = $map['_pct_' . $k] ?? null;
        $eTr = $p !== null && $sTr > 0 ? abs($v - $sTr * $p) : ($sTr > 0 && $v > 0 ? abs($v / $sTr - 0.045) * $sTr : INF);
        $eMat = $p !== null && $sMat > 0 ? abs($v - $sMat * $p) : ($sMat > 0 && $v > 0 ? abs($v / $sMat - 0.055) * $sMat : INF);
        if ($v < 0.5 && $p !== null) { $eTr = abs($p - 0.045); $eMat = abs($p - 0.055); }   // no figures yet: by the usual rates
        $as[$k] = $eTr < $eMat ? 'ttr' : 'tmat';
    }
    if (count($tx) === 2 && $as[$tx[0]] === $as[$tx[1]]) $as[$tx[1]] = $as[$tx[0]] === 'ttr' ? 'tmat' : 'ttr';   // two tax columns: one of each
    foreach ($as as $k => $to) { if (!isset($map[$to])) $map[$to] = $map[$k];
        foreach ($lines as &$L) { if (array_key_exists($k, $L['f'])) { if (!isset($L['f'][$to]) || $L['f'][$to] === null) $L['f'][$to] = $L['f'][$k]; unset($L['f'][$k]); } } unset($L); }
    foreach ($tx as $k) unset($map[$k], $map['_pct_' . $k]);
    return [$lines, $map];
}

/** The "STEEL PROCUREMENT" table under the services statement (OFM steel bought by TCF): BOQ requirement and one line per purchase.
 *  P.O # / W.H # pairs written beside the table are given to the purchases in order. */
function lp_read_steel(array $rows): ?array
{
    $hr = null; $map = [];
    foreach ($rows as $r => $cells) {
        $mm = []; $cs = lp_col_sort($cells); $ks = array_keys($cs);
        $nextIsValue = function ($c) use ($cs, $ks) { $i = array_search($c, $ks, true); $nx = $i !== false && isset($ks[$i + 1]) ? lp_txt($cs[$ks[$i + 1]]) : ''; return $nx !== '' && preg_match('/\d/', $nx); };   // "P.O # (Steel)" 22-03687 = a label with its value, not a column
        foreach ($cs as $c => $t) { $t = lp_low($t);
            if ($t === '') continue;
            if (str_contains($t, 'p.r date') || str_contains($t, 'pr date')) $mm['date'] ??= $c;
            elseif (str_contains($t, 'requisition')) $mm['pr'] ??= $c;
            elseif (str_contains($t, 'vendor') || str_contains($t, 'supplier')) $mm['vendor'] ??= $c;
            elseif (str_starts_with($t, 'qty') || str_contains($t, 'm.tons') || str_contains($t, 'quantity')) $mm['qty'] ??= $c;
            elseif ($t === 'amount' || str_starts_with($t, 'amount')) $mm['amt'] ??= $c;
            elseif (preg_match('/^p\.?\s?o\.?\s*#/', $t) && !$nextIsValue($c)) $mm['po'] ??= $c;   // P.O # / W.H # as columns of the table (ERP template)
            elseif (preg_match('/^w\.?\s?h\.?\s*#/', $t) && !$nextIsValue($c)) $mm['wh'] ??= $c;
        }
        if (isset($mm['pr'], $mm['amt']) && (isset($mm['qty']) || isset($mm['vendor']))) { $hr = $r; $map = $mm; break; }
    }
    if ($hr === null) return null;
    $boq = null; $lines = []; $po = []; $wh = [];
    foreach ($rows as $r => $cells) {
        if ($r < $hr) continue;
        $cells = lp_col_sort($cells); $keys = array_keys($cells);
        if (!isset($map['po'])) foreach ($keys as $i => $c) { $t = lp_low($cells[$c]); $nx = isset($keys[$i + 1]) ? lp_txt($cells[$keys[$i + 1]]) : '';
            if ($nx !== '' && preg_match('/^p\.?\s?o\.?\s*#/', $t)) $po[] = $nx;
            elseif ($nx !== '' && preg_match('/^w\.?\s?h\.?\s*#/', $t)) $wh[] = $nx; }
        if ($r === $hr) continue;
        $first = lp_low($cells[array_key_first($cells)] ?? '');
        $all = lp_low(implode(' ', array_map('lp_txt', $cells)));
        if (str_contains($all, 'total procurement') || str_contains($all, 'balance requirement') || str_starts_with($first, 'total')) break;
        $g = fn(string $k) => isset($map[$k]) ? ($cells[$map[$k]] ?? null) : null;
        if (str_contains(lp_low($g('pr')), 'boq') || str_contains($all, 'boq requirement')) { $boq = lp_num($g('qty')); continue; }
        $amt = lp_num($g('amt')); $pr = lp_txt($g('pr')); $q = lp_num($g('qty'));
        if ($pr === '' && !$amt && !$q) continue;
        $lines[] = ['row' => $r, 'date' => lp_date($g('date')), 'pr' => $pr, 'vendor' => lp_txt($g('vendor')), 'qty' => $q, 'amt' => $amt !== null ? abs($amt) : null, 'po' => lp_txt($g('po')), 'wh' => lp_txt($g('wh'))];
    }
    if (!isset($map['po'])) foreach ($lines as $i => &$L) { $L['po'] = $po[$i] ?? ''; $L['wh'] = $wh[$i] ?? ''; } unset($L);
    if (!$lines && $boq === null) return null;
    $err = []; foreach ($lines as $L) if (!$L['amt']) $err[] = 'Steel line ' . $L['row'] . ' (' . ($L['pr'] ?: 'no requisition no.') . '): the Amount is empty.';
    return ['boq' => $boq, 'lines' => $lines, 'errors' => $err];
}

/**
 * Read the statement. $kind = 'svc' (Running / Escalation / Final) or 'mat' (material bills).
 * Returns ['sheet','head' => [label => value], 'lines' => [...], 'errors' => [...], 'warn' => [...]].
 */
function lp_read(string $path, string $kind): array
{
    $X = new XlsxReader($path);
    $names = $X->sheetNames();
    $pref = $kind === 'svc' ? ['statement of account', 'services', 'statement'] : ['material statement', 'material'];
    usort($names, function ($a, $b) use ($pref) { $ra = 99; $rb = 99; foreach ($pref as $i => $p) { if ($ra === 99 && str_contains(strtolower($a), $p)) $ra = $i; if ($rb === 99 && str_contains(strtolower($b), $p)) $rb = $i; } return $ra <=> $rb; });
    foreach ($names as $sn) {
        $rows = [];
        $X->eachRow($sn, function (int $r, array $cells) use (&$rows) { $o = []; foreach ($cells as $c => $x) $o[$c] = $x['v']; if ($o) $rows[$r] = $o; return count($rows) < 400; });
        // the table header: a row with an R.B. / bill column and the amount columns
        $hr = null; $map = [];
        foreach ($rows as $r => $cells) {
            $mp = lp_map_cols($cells, $kind);
            $ok = isset($mp['ref']) && ($kind === 'svc' ? isset($mp['wd']) : isset($mp['mat']));
            if ($kind === 'svc' && isset($mp['mat']) && !isset($mp['wd'])) $ok = false;
            if ($ok) { $hr = $r; $map = $mp; break; }
        }
        if ($hr === null) continue;
        if ($kind === 'mat' && !isset($map['tr']) && !isset($map['gst'])) continue;   // a services sheet with a "material" word: not this one
        // header labels above the table: "Label:" followed by its value to the right
        $head = [];
        foreach ($rows as $r => $cells) {
            if ($r >= $hr) break;
            ksort($cells); $keys = array_keys($cells);
            foreach ($keys as $i => $c) {
                $t = lp_txt($cells[$c]); if ($t === '' || !preg_match('/[a-z]/i', $t)) continue;
                $nx = null; for ($j = $i + 1; $j < count($keys); $j++) { $vv = $cells[$keys[$j]]; if ($vv !== null && lp_txt($vv) !== '') { $nx = $vv; break; } }
                $head[rtrim(lp_low($t), ': ')] = $nx;
                if (preg_match('/unit\s*i\.?d\.?\s*([0-9][0-9\/& ]*)/i', $t, $mm)) $head['_unit_in_title'] = trim($mm[1]);
            }
        }
        $lines = []; $errors = []; $warn = [];
        foreach ($rows as $r => $cells) {
            if ($r <= $hr) continue;
            $first = lp_low($cells[array_key_first($cells)] ?? '');
            if (str_starts_with($first, 'total')) break;
            $g = fn(string $k) => isset($map[$k]) ? ($cells[$map[$k]] ?? null) : null;
            $ref = lp_txt($g('ref'));
            $vals = []; foreach (array_keys($map) as $k) if (!in_array($k, ['date', 'ref', 'inv'], true) && $k[0] !== '_') $vals[$k] = lp_num($g($k));
            $any = array_filter($vals, fn($v) => $v !== null && abs($v) > 0.004);
            if (!$any) continue;   // an empty line (worked-out cells show 0 or nothing; template lines RB 05 … not filled yet)
            if (lp_is_adv_ref($ref) && !array_filter(array_intersect_key($vals, array_flip(['adv', 'pay', 'wd', 'mat'])), fn($v) => $v !== null && abs($v) > 0.004)) continue;   // "M.A" line not filled yet
            $lines[] = ['row' => $r, 'ref_txt' => $ref, 'date' => lp_date($g('date')), 'inv' => lp_txt($g('inv')), 'f' => $vals];
        }
        if ($kind === 'mat') [$lines, $map] = lp_mat_taxes($lines, $map);
        if ($kind === 'svc' && isset($map['tax']) && !isset($head['tax name']) && preg_match('/\b(pra|srb|kpra|bra|ict)\b/i', lp_txt($rows[$hr][$map['tax']] ?? ''), $tn)) $head['tax name'] = strtoupper($tn[1]);   // "SRB 8%" -> SRB
        [$lines, $errors, $warn] = lp_classify($lines, $kind);
        $steel = $kind === 'svc' ? lp_read_steel(array_filter($rows, fn($r) => $r > $hr, ARRAY_FILTER_USE_KEY)) : null;   // OFM steel bought by TCF, under the statement
        if ($steel) $errors = array_merge($errors, $steel['errors']);
        return ['sheet' => $sn, 'head' => $head, 'map' => $map, 'header_row' => $hr, 'lines' => $lines, 'errors' => $errors, 'warn' => $warn, 'steel' => $steel];
    }
    return ['sheet' => null, 'head' => [], 'map' => [], 'lines' => [], 'errors' => [$kind === 'svc'
        ? 'No Statement of Account table was found. The sheet needs the header row with "R.B. #" and "Value of work done" (same as the ERP statement).'
        : 'No Material Statement table was found. The sheet needs the header row with "R.B. #", "Material" and "Transportation" (same as the ERP material statement).'], 'warn' => []];
}

/** What each line is (advance paid / opening / RB nn / ESC nn / FINAL / MRB nn) and the problems of the lines. Used after reading and after corrections.
 *  One line for several bills paid together ("RB 03 & 04", "RB 03-05") = one bill numbered with the last one, its ref shows them all.
 *  The same bill on several lines (paid in parts) = added together into one bill. Returns [lines, errors, warnings]. */
function lp_classify(array $lines, string $kind): array
{
    $errors = []; $warn = []; $out = [];
    foreach ($lines as $L) {
        $vals = $L['f']; $ref = (string)$L['ref_txt']; $r = $L['row'] ?? '—';
        $low = strtolower($ref); $base = $kind === 'svc' ? 'running' : 'material';
        $mainAmt = $kind === 'svc' ? ($vals['wd'] ?? null) : ($vals['mat'] ?? null);
        unset($L['type'], $L['seq'], $L['adv_paid'], $L['covers'], $L['label']);
        if (lp_is_adv_ref($ref) && !$mainAmt) { $L['type'] = 'adv'; $L['adv_paid'] = abs((float)($vals['adv'] ?? 0)) ?: abs((float)($vals['pay'] ?? 0)); if (!$L['adv_paid']) $errors[] = "Line $r ($ref): the advance paid amount is empty."; }
        elseif (str_contains($low, 'open')) { $L['type'] = 'open'; }
        elseif ($kind === 'svc' && str_contains($low, 'final')) { $L['type'] = 'final'; $L['seq'] = 1; }
        else {
            $L['type'] = ($kind === 'svc' && str_contains($low, 'esc')) ? 'escalation' : $base;
            preg_match_all('/\b(\d{1,3})\b/', $ref, $mm); $nums = array_map('intval', $mm[1]);
            if (count($nums) >= 2) {   // several bills on one line
                if (preg_match('/\b(\d{1,3})\s*(?:-|–|to)\s*(?:[a-z.\s#]*)?(\d{1,3})\b/i', $ref, $rg) && (int)$rg[2] > (int)$rg[1] && (int)$rg[2] - (int)$rg[1] <= 20 && count($nums) === 2) $cov = range((int)$rg[1], (int)$rg[2]);
                else { $cov = array_values(array_unique($nums)); sort($cov); }
                $L['seq'] = max($cov); $L['covers'] = $cov;
                $pre = $L['type'] === 'escalation' ? 'ESC' : ($kind === 'svc' ? 'RB' : 'MRB');
                $L['label'] = $pre . ' ' . (count($cov) > 2 && $cov === range($cov[0], end($cov)) ? sprintf('%02d-%02d', $cov[0], end($cov)) : implode(' & ', array_map(fn($n) => sprintf('%02d', $n), $cov)));
            } else $L['seq'] = $nums[0] ?? 0;
        }
        if (in_array($L['type'], [$base, 'escalation'], true) && ($L['seq'] < 1 || $L['seq'] > 150)) $errors[] = "Line $r: bill number not clear in \"$ref\" (write RB 01, RB 02 … / MRB 01 …; several bills on one line: RB 03 & 04).";
        if ($L['type'] !== 'adv' && !$mainAmt) $errors[] = "Line $r ($ref): " . ($kind === 'svc' ? 'Value of work done' : 'Material') . ' is empty.';
        $out[] = $L;
    }
    // the same bill on several lines (paid in parts): one bill, figures added together
    $grp = []; foreach ($out as $i => $L) if (isset($L['seq'])) $grp[$L['type'] . ':' . $L['seq']][] = $i;
    $drop = [];
    foreach ($grp as $ids) {
        if (count($ids) < 2) continue;
        $m = $out[$ids[0]];
        foreach (array_slice($ids, 1) as $j) { $o = $out[$j]; $drop[$j] = true;
            foreach ($o['f'] as $k => $v) if ($v !== null) $m['f'][$k] = (float)($m['f'][$k] ?? 0) + (float)$v;
            if ($o['date'] && (!$m['date'] || $o['date'] < $m['date'])) $m['date'] = $o['date'];
            if ($o['inv'] !== '' && $o['inv'] !== $m['inv']) $m['inv'] = trim($m['inv'] . ' + ' . $o['inv'], ' +');
            $m['covers'] = array_values(array_unique(array_merge($m['covers'] ?? [$m['seq']], $o['covers'] ?? [$o['seq']]))); sort($m['covers']);
            if (isset($o['label']) && !isset($m['label'])) $m['label'] = $o['label'];
        }
        $m['parts'] = count($ids); $out[$ids[0]] = $m;
        $warn[] = (($m['label'] ?? '') ?: bill_ref($m['type'], (int)$m['seq'])) . ' is on ' . count($ids) . ' lines (paid in parts) — saved as one bill with the amounts added together.';
    }
    $out = array_values(array_diff_key($out, $drop));
    foreach ($out as $L) if (!empty($L['covers']) && count($L['covers']) > 1 && empty($L['parts'])) $warn[] = $L['label'] . ' — several bills paid together on one line: saved as one bill (' . $L['label'] . '), the next bill continues after ' . sprintf('%02d', $L['seq']) . '.';
    if (!$out) $errors[] = 'No bill lines.';
    return [$out, $errors, $warn];
}

/** Find a header value by several possible labels. */
function lp_head(array $head, array $keys)
{
    foreach ($keys as $want) if (array_key_exists($want, $head)) return $head[$want];   // exact label first ("tax %" is not "withholding tax %")
    foreach ($head as $k => $v) foreach ($keys as $want) if (str_contains($k, $want)) return $v;
    return null;
}


/**
 * Work out each line the ERP way and plan what will change. Bills of the file are matched with the ERP bills:
 *  1) same invoice number (at any position) = same bill; 2) same number and same amount when an invoice # is missing = same bill;
 *  3) ERP bills in hand that match nothing move after the file's last bill, in their order; 4) an ERP bill already PAID must be on the statement.
 * $clearOpen: the opening typed before (Paid till 30 Sep) is removed. Returns the plan for the Check screen and for Apply.
 */
function lp_plan(int $pid, string $kind, array $R, ?bool $clearOpen = null): array
{
    $svc = $kind === 'svc';
    $P = row('SELECT * FROM projects WHERE id = ?', [$pid]);
    $pd = doc_get('np_project', $pid);
    $ret = retention_rate();
    $types = $svc ? ['running', 'escalation', 'final'] : ['material'];
    $erp = rows('SELECT * FROM v_bills_enriched WHERE project_id = ? AND bill_type IN (' . implode(',', array_fill(0, count($types), '?')) . ') ORDER BY bill_type, seq_no', array_merge([$pid], $types));
    $advType = $svc ? 'mobilization' : 'material';
    $adv = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$pid, $advType]) ?: [];
    $H = $R['head'];
    $stName = lp_txt(lp_head($H, ['tax name'])) ?: null;
    $hTax = lp_pct(lp_head($H, ['tax %'])); $hWht = lp_pct(lp_head($H, ['withholding tax %'])); $hStw = lp_pct(lp_head($H, ['tax withheld %']));
    $paidUpTo = lp_date(lp_head($H, ['paid up to'])) ?: date('Y-m-d');
    $serial = lp_num(lp_head($H, ['serial no']));
    $unit = lp_txt(lp_head($H, ['unit i.d', 'unit id'])) ?: (string)($H['_unit_in_title'] ?? '');
    $warn = []; $errors = $R['errors'];
    $normU = fn($s) => preg_replace('/[^0-9]/', '', (string)$s);
    if ($serial !== null && (int)$serial !== (int)$P['serial_no']) $errors[] = 'This file is for Serial No. ' . (int)$serial . ', but you are on project Serial No. ' . $P['serial_no'] . ' (' . $P['name'] . ').';
    elseif ($serial === null && $normU($unit) !== '' && $normU($unit) !== $normU($P['unit_id'])) $errors[] = 'This file is for Unit I.D ' . $unit . ', but this project is Unit I.D ' . $P['unit_id'] . '.';
    elseif ($serial === null && $normU($unit) === '') $errors[] = 'The file does not say which project it is: type the Project Serial No. (or the Unit I.D) in the statement heading.';
    $hasOpen = $svc ? ((float)($P['paid_aug_services'] ?? 0) > 0 || (float)($adv['opening_recovered'] ?? 0) > 0)
                    : ((float)($P['open_mat_material'] ?? 0) > 0 || (float)($P['paid_aug_material'] ?? 0) > 0 || (float)($adv['opening_recovered'] ?? 0) > 0);

    // ---- each line worked out the ERP way
    $lines = []; $advPaid = null; $advDate = null; $open = null; $sumWht = []; $sumStw = [];
    foreach ($R['lines'] as $L) {
        $f = $L['f'];
        if ($L['type'] === 'adv') { $advPaid = ($advPaid ?? 0) + (float)$L['adv_paid']; $advDate = $advDate ?? $L['date']; continue; }   // an advance paid in parts: added together
        if ($svc) {
            $wd = abs((float)($f['wd'] ?? 0));
            $tax = isset($f['tax']) && $f['tax'] !== null ? abs((float)$f['tax']) : round($wd * (float)($hTax ?? 0), 2);
            $advD = abs((float)($f['adv'] ?? 0)); $esc = -(float)($f['esc'] ?? 0);   // deductions show as minus figures on the statement
            $ofmD = abs((float)($f['ofm'] ?? 0));   // OFM steel bought by TCF, cut from the contractor (after tax, like the advance)
            $retC = round($wd * $ret, 2); $payC = round($wd + $tax - $retC - $advD - $ofmD - $esc, 2);
            $x = ['wd' => $wd, 'tax' => $tax, 'tax_pct' => $wd > 0 ? round($tax / $wd, 9) : null, 'ret' => $retC, 'adv' => $advD, 'rec_pct' => $wd > 0 && $advD > 0 ? round($advD / $wd, 9) : null, 'ofm' => $ofmD, 'ofm_col' => array_key_exists('ofm', $f), 'esc' => $esc, 'pay' => $payC];
            $diff = [];
            if (isset($f['ret']) && $f['ret'] !== null && abs(abs($f['ret']) - $retC) > 1) $diff[] = 'Retention in file ' . rs(abs($f['ret'])) . ', ERP ' . rs($retC) . ' (' . doc_pct_label($ret) . ' of work done)';
            if (isset($f['pay']) && $f['pay'] !== null && abs($f['pay'] - $payC) > 1) $diff[] = 'Amount Payable in file ' . rs($f['pay']) . ', ERP ' . rs($payC);
            if (isset($f['wht']) && $f['wht'] !== null && $payC > 0) { $x['wht_pct'] = round(abs($f['wht']) / $payC, 6); $sumWht[] = $x['wht_pct']; }
            if (isset($f['stw']) && $f['stw'] !== null && $tax > 0) { $x['stw_pct'] = round(abs($f['stw']) / $tax, 6); $sumStw[] = $x['stw_pct']; }
            if ($L['type'] === 'open') {
                if (abs($esc) > 0.5) $errors[] = 'The "Opening" line has an adjustment of ' . rs(-$esc) . ' — an opening cannot carry an adjustment; list those bills one by one.';
                $open = ['type' => 'open', 'seq' => 0, 'ref' => 'Opening', 'date' => $L['date'], 'inv' => $L['inv'], 'x' => $x, 'diff' => $diff, 'row' => $L['row'], 'erp' => null];
                continue;
            }
        } else {
            if ($L['type'] === 'open') { $errors[] = 'An "Opening" line on a material statement cannot be read — list the material bills one by one.'; continue; }
            $m = abs((float)($f['mat'] ?? 0)) ?: abs((float)($f['grnnet'] ?? 0)); $tr = abs((float)($f['tr'] ?? 0)); $gst = abs((float)($f['gst'] ?? 0));   // material invoice blank: the GRN after de-escalation
            $inv = round($m + $tr + $gst, 2); $advD = abs((float)($f['adv'] ?? 0)); $esc = -(float)($f['esc'] ?? 0);
            $gwh = abs((float)($f['gwh'] ?? 0)); $tm = abs((float)($f['tmat'] ?? 0)); $tt = abs((float)($f['ttr'] ?? 0));
            $payC = round($inv - $advD - $esc, 2);
            $x = ['mat' => $m, 'tr' => $tr, 'gst' => $gst, 'inv' => $inv, 'wd' => $inv, 'adv' => $advD, 'esc' => $esc, 'pay' => $payC, 'gwh' => $gwh, 'tmat' => $tm, 'ttr' => $tt,
                  'gst_pct' => $m > 0 ? round($gst / $m, 9) : null, 'rec_pct' => $inv > 0 && $advD > 0 ? round($advD / $inv, 9) : null, 'gwh_pct' => $gst > 0 ? round($gwh / $gst, 9) : null,
                  'tmat_pct' => ($m + $gst) > 0 ? round($tm / ($m + $gst), 9) : null, 'ttr_pct' => $tr > 0 ? round($tt / $tr, 9) : null, 'net' => round($payC - $gwh - $tm - $tt, 2),
                  'grn' => isset($f['grn']) && $f['grn'] !== null && abs($f['grn']) > 0.004 ? abs($f['grn']) : null, 'desc' => isset($f['desc']) && $f['desc'] !== null && abs($f['desc']) > 0.004 ? abs($f['desc']) : null];
            if (isset($f['net']) && $f['net'] !== null && abs($f['net'] - $x['net']) > 1 && ($gwh || $tm || $tt)) $diff[] = 'Net Amount in file ' . rs($f['net']) . ', ERP ' . rs($x['net']);
            $diff = [];
            if (isset($f['invv']) && $f['invv'] !== null && abs($f['invv'] - $inv) > 1) $diff[] = 'Invoice with GST in file ' . rs($f['invv']) . ', ERP ' . rs($inv);
            if (isset($f['pay']) && $f['pay'] !== null && abs($f['pay'] - $payC) > 1) $diff[] = 'Amount Payable in file ' . rs($f['pay']) . ', ERP ' . rs($payC);
        }
        $lines[] = ['type' => $L['type'], 'seq' => (int)$L['seq'], 'ref' => $L['label'] ?? bill_ref($L['type'], (int)$L['seq']), 'covers' => $L['covers'] ?? null, 'date' => $L['date'], 'inv' => $L['inv'], 'x' => $x, 'diff' => $diff, 'row' => $L['row'], 'erp' => null];
    }
    if ($open && $hasOpen) $clearOpen = true;   // an Opening line replaces the opening typed before
    $clearOpen = $clearOpen ?? ($hasOpen && !$open);

    // ---- match the file's bills with the ERP bills
    $norm = fn($s) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$s));
    $amtOf = fn(array $b) => (float)$b['workdone_amount'];
    $moves = []; $renum = []; $paired = [];
    foreach ($types as $t) {
        $E = array_values(array_filter($erp, fn($b) => $b['bill_type'] === $t));
        $Fi = array_keys(array_filter($lines, fn($l) => $l['type'] === $t));
        // 1) same invoice number
        foreach ($E as $b) { $ni = $norm($b['invoice_ref']); if ($ni === '') continue;
            foreach ($Fi as $i) if ($lines[$i]['erp'] === null && $norm($lines[$i]['inv']) === $ni) { $lines[$i]['erp'] = (int)$b['id']; $paired[(int)$b['id']] = $i; break; } }
        // 2) same number, an invoice # missing on one side, same amount (the Final bill: there is only one)
        foreach ($E as $b) { if (isset($paired[(int)$b['id']])) continue;
            foreach ($Fi as $i) { $l = $lines[$i]; if ($l['erp'] !== null) continue;
                if (!empty($l['covers']) && count($l['covers']) > 1 && in_array((int)$b['seq_no'], $l['covers'], true) && empty($b['payment_date']) && !($norm($b['invoice_ref']) !== '' && $norm($l['inv']) !== '')) {   // an ERP bill in hand inside "RB 03 & 04": that bill
                    $lines[$i]['erp'] = (int)$b['id']; $paired[(int)$b['id']] = $i; break; }
                if ($l['seq'] !== (int)$b['seq_no']) continue;
                $bothInv = $norm($b['invoice_ref']) !== '' && $norm($l['inv']) !== '';
                if ($bothInv) continue;   // two different invoice numbers: two different bills
                $same = $t === 'final' || ($amtOf($b) > 0 && abs($amtOf($b) - (float)$l['x']['wd']) <= 1);
                if ($same) { $lines[$i]['erp'] = (int)$b['id']; $paired[(int)$b['id']] = $i; } } }
        // 3) the rest: paid ones must be on the statement; in-hand ones move after the file's last bill, keeping their order
        $maxF = 0; foreach ($Fi as $i) $maxF = max($maxF, $lines[$i]['seq']);
        $next = $maxF + 1;
        foreach ($E as $b) {
            if (isset($paired[(int)$b['id']])) { $i = $paired[(int)$b['id']]; if ((int)$b['seq_no'] !== $lines[$i]['seq']) $moves[] = ['id' => (int)$b['id'], 'seq' => $lines[$i]['seq'], 'ref' => $lines[$i]['ref'], 'old_ref' => $b['bill_ref']]; continue; }
            $inCov = null; foreach ($Fi as $i) if (!empty($lines[$i]['covers']) && count($lines[$i]['covers']) > 1 && in_array((int)$b['seq_no'], $lines[$i]['covers'], true)) $inCov = $lines[$i]['ref'];
            if (!empty($b['payment_date']) && $inCov) { $errors[] = $b['bill_ref'] . ' is Paid in the ERP as a bill of its own, but the statement has it inside "' . $inCov . '" — list it on its own line (or check the numbers).'; continue; }
            if (!empty($b['payment_date'])) { $errors[] = $b['bill_ref'] . ' is already Paid in the ERP (invoice ' . ($b['invoice_ref'] ?: '—') . ', ' . rs($b['workdone_amount']) . ', paid ' . dmy($b['payment_date']) . ') but it is not on the statement with the same invoice # or amount — every paid bill must be on the statement. Check the numbers / invoice #.'; continue; }
            if ($t === 'final') { if ($Fi) $errors[] = 'The ERP already has a FINAL bill in hand (invoice ' . ($b['invoice_ref'] ?: '—') . ') that does not match the FINAL on the statement.'; continue; }
            if (!$Fi) continue;   // the file has no bills of this type: nothing to move
            $newSeq = $next++;
            if ($newSeq !== (int)$b['seq_no']) $renum[] = ['id' => (int)$b['id'], 'seq' => $newSeq, 'new_ref' => bill_ref($t, $newSeq), 'old_ref' => $b['bill_ref'], 'inv' => $b['invoice_ref'], 'stage' => $b['stage']];
        }
        if ($next > 150) $errors[] = 'Too many bills to number (more than 150).';
    }
    // ---- paid ERP bills changed by the file: Admin only (same rule as the bill page)
    $byId = []; foreach ($erp as $b) $byId[(int)$b['id']] = $b;
    foreach ($lines as $i => $l) {
        if (!$l['erp']) continue; $b = $byId[$l['erp']];
        $lines[$i]['erp_ref'] = $b['bill_ref']; $lines[$i]['erp_stage'] = $b['stage']; $lines[$i]['erp_paid'] = $b['payment_date'];
        $chg = abs($amtOf($b) - (float)$l['x']['wd']) > 1 ? ($amtOf($b) > 0 ? 'work done ' . rs($b['workdone_amount']) . ' → ' . rs($l['x']['wd']) : 'no work done yet → ' . rs($l['x']['wd'])) : '';
        if ($svc && abs((float)$b['tax_amount'] - (float)$l['x']['tax']) > 1) $chg = trim($chg . ' · tax ' . rs($b['tax_amount']) . ' → ' . rs($l['x']['tax']), ' ·');
        if ($chg !== '') $lines[$i]['note'] = 'ERP had ' . $chg;
        if (!empty($b['payment_date']) && $chg !== '' && !is_admin()) $errors[] = $b['bill_ref'] . ' is Paid and locked in the ERP — only Admin can change its amounts (' . $chg . ').';
        $st = (float)val('SELECT IFNULL(SUM(amount),0) FROM project_stages WHERE bill_id = ?', [$l['erp']]);
        if ($svc && $st > 0 && abs($st - (float)$l['x']['wd']) > 1) { $lines[$i]['stages_off'] = true; $lines[$i]['note'] = trim(($lines[$i]['note'] ?? '') . ' · payment stages ticked on it (' . rs($st) . ') will be un-ticked', ' ·'); }
    }
    // ---- the advance the ERP way (the Final bill recovers whatever is left)
    $advAmt = $advPaid ?? (float)($adv['amount'] ?? 0);
    if ($advPaid !== null && (float)($adv['amount'] ?? 0) > 0 && abs($advPaid - (float)$adv['amount']) > 1) $warn[] = ($svc ? 'Mobilization' : 'Material') . ' advance paid: the file says ' . rs($advPaid) . ', the ERP has ' . rs($adv['amount']) . ' — Apply changes the ERP to the file\'s amount.';
    $opRec = $open ? (float)$open['x']['adv'] : ($clearOpen ? 0.0 : (float)($adv['opening_recovered'] ?? 0));
    if ($open && $open['x']['adv'] > 0 && $advAmt <= 0) $errors[] = 'The "Opening" line recovers ' . rs($open['x']['adv']) . ' of the advance, but no advance paid is known — add the "Mob. Advance" line.';
    $recOther = 0.0; foreach ($lines as $l) if ($l['type'] !== 'final') $recOther += (float)$l['x']['adv'];
    foreach ($renum as $r) $recOther += (float)($byId[$r['id']]['adv_deduction'] ?? 0);
    foreach ($lines as $i => $l) if ($l['type'] === 'final') {
        $x = $l['x']; $cap = $svc ? max(0.0, $x['wd'] * (1 - $ret) + $x['tax'] - (float)($x['ofm'] ?? 0)) : $x['wd'];
        $erpFin = round(max(0.0, min($cap, $advAmt - $opRec - $recOther)), 2);
        $lines[$i]['final_adv'] = $erpFin;
        if (abs($erpFin - $x['adv']) > 1) $lines[$i]['diff'][] = 'Advance on the Final bill: file ' . rs($x['adv']) . ', ERP recovers the rest ' . rs($erpFin) . ' (advance ' . rs($advAmt) . ' − recovered before ' . rs($opRec + $recOther) . ')';
    }
    $advDed = $recOther + $opRec + array_sum(array_map(fn($l) => $l['type'] === 'final' ? (float)$l['x']['adv'] : 0.0, $lines));
    if ($advDed > $advAmt + 1) $warn[] = ($svc ? 'Mobilization' : 'Material') . ' advance deducted is ' . rs($advDed) . ', but the advance paid is ' . rs($advAmt)
        . ' — add the first line "' . ($svc ? 'Mob. Advance' : 'Mat. Advance') . '" with the amount paid, or type the advance on the project.';
    if (array_filter($lines, fn($l) => $l['type'] === 'final')) $warn[] = 'The Final bill is on the statement — tick "Project Closed" on the project when the retention and all bills are settled.';
    foreach ($lines as $l) if ($l['date'] === null) $warn[] = $l['ref'] . ': the Date (invoice date) was empty or not readable — the ERP keeps the date it already has.';
    $mode = function (array $a) { if (!$a) return null; $c = []; foreach ($a as $v) { $k = (string)round($v, 4); $c[$k] = ($c[$k] ?? 0) + 1; } arsort($c); return (float)array_key_first($c); };
    $whtPct = $mode($sumWht) ?? $hWht; $stwPct = $mode($sumStw) ?? $hStw;
    $taxPct = $svc ? ($mode(array_values(array_filter(array_map(fn($l) => $l['x']['tax_pct'], array_filter($lines, fn($l) => $l['type'] !== 'escalation'))))) ?? $hTax) : null;
    // ---- OFM steel bought by TCF (the Steel Procurement table under the statement): matched with the project's OFM bills by requisition no. or P.O #
    $steel = null;
    if ($svc && !empty($R['steel'])) {
        $E = rows("SELECT * FROM bills WHERE project_id = ? AND bill_type = 'ofm' ORDER BY seq_no", [$pid]);
        $nx = $E ? max(array_map('intval', array_column($E, 'seq_no'))) + 1 : 1; $used = []; $sl = [];
        foreach ($R['steel']['lines'] as $L) {
            $hit = null;
            foreach ($E as $b) if (!isset($used[(int)$b['id']]) && (($L['pr'] !== '' && $norm($b['pr_no']) === $norm($L['pr'])) || ($L['po'] !== '' && $norm($b['po_no']) === $norm($L['po'])))) { $hit = $b; break; }
            if ($hit) $used[(int)$hit['id']] = true;
            $seq = $hit ? (int)$hit['seq_no'] : $nx++;
            $note = $hit && $L['amt'] !== null && abs((float)$hit['workdone_amount'] - (float)$L['amt']) > 1 ? 'ERP had ' . rs($hit['workdone_amount']) . ' → ' . rs($L['amt']) : '';
            if ($hit && !empty($hit['payment_date']) && $note !== '' && !is_admin()) $errors[] = $hit['bill_ref'] . ' (OFM steel) is Paid and locked in the ERP — only Admin can change its amount (' . $note . ').';
            $sl[] = ['L' => $L, 'erp' => $hit ? (int)$hit['id'] : null, 'erp_ref' => $hit['bill_ref'] ?? null, 'erp_paid' => $hit['payment_date'] ?? null, 'seq' => $seq, 'ref' => bill_ref('ofm', $seq), 'note' => $note];
        }
        $steel = ['boq' => $R['steel']['boq'], 'lines' => $sl, 'boq_erp' => $P['ofm_steel_boq_mt']];
        $qt = array_sum(array_map(fn($x) => (float)($x['L']['qty'] ?? 0), $sl));
        if ($steel['boq'] !== null && $qt > (float)$steel['boq'] + 0.0005) $warn[] = 'OFM steel bought (' . rtrim(rtrim(number_format($qt, 3), '0'), '.') . ' M.Tons) is more than the BOQ requirement (' . rtrim(rtrim(number_format((float)$steel['boq'], 3), '0'), '.') . ' M.Tons).';
    }
    $ofmCut = array_sum(array_map(fn($l) => (float)($l['x']['ofm'] ?? 0), $lines));
    if ($svc && $ofmCut > 0 && empty($P['ofm_from_services'])) $warn[] = 'The statement cuts OFM steel (' . rs($ofmCut) . ') from the contractor — Apply also ticks "OFM steel deducted from the services contract" on the project.';
    return ['pid' => $pid, 'kind' => $kind, 'P' => $P, 'lines' => $lines, 'moves' => $moves, 'renum' => $renum, 'adv' => $adv, 'adv_paid' => $advPaid, 'adv_date' => $advDate, 'adv_amt' => $advAmt, 'open' => $open,
            'has_open' => $hasOpen, 'clear_open' => $clearOpen, 'paid_up_to' => $paidUpTo, 'st_name' => $stName, 'tax_pct' => $taxPct, 'wht_pct' => $whtPct, 'stw_pct' => $stwPct, 'pd' => $pd,
            'errors' => array_values(array_unique($errors)), 'warn' => array_values(array_unique(array_merge($R['warn'], $warn))), 'sheet' => $R['sheet'], 'erp' => $erp,
            'steel' => $steel, 'ofm_cut' => $ofmCut];
}

/** Totals of the project before / after (services or material) for the Check screen. */
function lp_impact(array $PL): array
{
    $P = $PL['P']; $ret = retention_rate(); $svc = $PL['kind'] === 'svc'; $erp = $PL['erp']; $clear = $PL['clear_open'];
    $adv = $PL['adv']; $advAmt = (float)($adv['amount'] ?? 0); $openRec = (float)($adv['opening_recovered'] ?? 0);
    $openOf = function () use ($P, $svc, $ret): array {   // the opening typed before: [work done or invoice, tax, retention]
        if ($svc) { $o = (float)($P['paid_aug_services'] ?? 0); return [$o, round($o * (float)($P['open_tax_pct'] ?? 0), 2), round($o * $ret, 2)]; }
        $c = mat_calc(np_open_mat_bill($P)); $inv = (float)($P['open_mat_material'] ?? 0) > 0 ? (float)$c['invoice'] : (float)($P['paid_aug_material'] ?? 0); return [$inv, 0.0, 0.0];
    };
    [$ow, $ot, $or] = $openOf();
    $before = ['n' => 0, 'paid_n' => 0, 'wd' => $ow, 'tax' => $ot, 'ret' => $or, 'adv' => $openRec];
    foreach ($erp as $b) { $before['n']++; if (!empty($b['payment_date'])) $before['paid_n']++;
        $before['wd'] += (float)$b['workdone_amount']; $before['tax'] += (float)$b['tax_amount']; $before['ret'] += (float)$b['retention_amount']; $before['adv'] += (float)$b['adv_deduction']; }
    $paidE = array_filter($erp, fn($b) => !empty($b['payment_date']));
    usort($paidE, fn($a, $b) => [$a['bill_type'] === 'final', $a['bill_type'] === 'escalation', (int)$a['seq_no']] <=> [$b['bill_type'] === 'final', $b['bill_type'] === 'escalation', (int)$b['seq_no']]);
    $before['last'] = $paidE ? end($paidE)['bill_ref'] : '—';
    $after = ['n' => 0, 'paid_n' => 0, 'wd' => 0.0, 'tax' => 0.0, 'ret' => 0.0, 'adv' => 0.0];
    if ($PL['open']) { $x = $PL['open']['x']; $after['wd'] += $x['wd']; $after['tax'] += $x['tax']; $after['ret'] += $x['ret']; $after['adv'] += $x['adv']; }
    elseif (!$clear) { $after['wd'] += $ow; $after['tax'] += $ot; $after['ret'] += $or; $after['adv'] += $openRec; }
    foreach ($PL['lines'] as $l) { $x = $l['x']; $after['n']++; $after['paid_n']++;
        $after['wd'] += (float)$x['wd']; $after['tax'] += $svc ? (float)$x['tax'] : 0.0; $after['ret'] += $svc ? (float)$x['ret'] : 0.0; $after['adv'] += $l['type'] === 'final' ? (float)($l['final_adv'] ?? $x['adv']) : (float)$x['adv']; }
    $lineIds = array_filter(array_column($PL['lines'], 'erp'));
    foreach ($erp as $b) { if (in_array((int)$b['id'], $lineIds, true)) continue; $after['n']++;
        $after['wd'] += (float)$b['workdone_amount']; $after['tax'] += (float)$b['tax_amount']; $after['ret'] += (float)$b['retention_amount']; $after['adv'] += (float)$b['adv_deduction']; }
    $L = $PL['lines']; usort($L, fn($a, $b) => [$a['type'] === 'final', $a['type'] === 'escalation', $a['seq']] <=> [$b['type'] === 'final', $b['type'] === 'escalation', $b['seq']]);
    $after['last'] = $L ? end($L)['ref'] : $before['last'];
    $advA = $PL['adv_paid'] ?? $advAmt;
    $before['adv_bal'] = $advAmt - $before['adv']; $after['adv_bal'] = $advA - $after['adv'];
    $award = $svc ? (float)$P['award_building'] + (float)$P['award_tax'] : (float)$P['award_material'];
    $before['award_bal'] = $award - $before['wd'] - $before['tax']; $after['award_bal'] = $award - $after['wd'] - $after['tax'];
    $bt = $svc ? 'running' : 'material'; $nx = 0;
    foreach ($PL['lines'] as $l) if ($l['type'] === $bt) $nx = max($nx, $l['seq']);
    $moved = []; foreach ($PL['renum'] as $r) { $nx = max($nx, (int)$r['seq']); $moved[$r['id']] = true; } foreach ($PL['moves'] as $r) $moved[$r['id']] = true;
    foreach ($erp as $b) if ($b['bill_type'] === $bt && !isset($moved[(int)$b['id']]) && !in_array((int)$b['id'], $lineIds, true)) $nx = max($nx, (int)$b['seq_no']);
    $after['next'] = bill_ref($bt, $nx + 1);
    return ['before' => $before, 'after' => $after, 'award' => $award, 'adv_amt_before' => $advAmt, 'adv_amt_after' => $advA];
}

/** Save it in one transaction: bills renumbered / moved, advance paid, opening, bills as Paid, rates, advance recovery. Returns a short summary. */
function lp_apply(array $PL, array $payDates, array $steelPay = []): array
{
    $pid = (int)$PL['pid']; $svc = $PL['kind'] === 'svc'; $n = ['new' => 0, 'upd' => 0, 'ren' => 0];
    db()->beginTransaction();
    try {
        // 1. numbers: ERP bills matched to another number, and ERP bills in hand after the last paid bill (two steps so numbers never clash)
        $shift = array_merge($PL['moves'], $PL['renum']);
        foreach ($shift as $r) q('UPDATE bills SET seq_no = seq_no + 100 WHERE id = ?', [$r['id']]);
        foreach ($shift as $r) { $ref = $r['new_ref'] ?? $r['ref']; q('UPDATE bills SET seq_no = ?, bill_ref = ?, updated_by = ? WHERE id = ?', [$r['seq'], $ref, uid(), $r['id']]); audit('bill', $r['id'], 'update', 'bill_ref', $r['old_ref'], $ref); $n['ren']++; }
        // 2. the advance paid (first line(s) of the statement)
        $advType = $svc ? 'mobilization' : 'material';
        if ($PL['adv_paid'] !== null && $PL['adv_paid'] > 0) {
            $a = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$pid, $advType]);
            if (!$a) { q('INSERT INTO advances (project_id, advance_type, amount, issue_date, opening_recovered, recovered_amount, updated_by) VALUES (?,?,?,?,0,0,?)', [$pid, $advType, $PL['adv_paid'], $PL['adv_date'], uid()]); audit('advance', (int)db()->lastInsertId(), 'create', 'amount', null, $PL['adv_paid']); }
            else {
                if (abs((float)$a['amount'] - $PL['adv_paid']) > 0.5) { q('UPDATE advances SET amount = ? WHERE id = ?', [$PL['adv_paid'], $a['id']]); audit('advance', (int)$a['id'], 'update', 'amount', $a['amount'], $PL['adv_paid']); }
                if (!$a['issue_date'] && $PL['adv_date']) q('UPDATE advances SET issue_date = ? WHERE id = ?', [$PL['adv_date'], $a['id']]);
            }
        }
        // 3. the opening: an "Opening" line replaces it; otherwise removed when the statement lists those bills one by one
        $P = $PL['P'];
        $setP = function (string $f, $v) use ($pid, $P) { $o = $P[$f]; $same = ($o === null && $v === null) || ($o !== null && $v !== null && abs((float)$o - (float)$v) < 0.00005); if (!$same) { q("UPDATE projects SET $f = ? WHERE id = ?", [$v, $pid]); audit('project', $pid, 'update', $f, $o, $v); } };
        $setOpenRec = function (float $v) use ($pid, $advType) { $a = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$pid, $advType]); if ($a && abs((float)$a['opening_recovered'] - $v) > 0.004) { q('UPDATE advances SET opening_recovered = ? WHERE id = ?', [$v, $a['id']]); audit('advance', (int)$a['id'], 'update', 'opening_recovered', $a['opening_recovered'], $v); } };
        if ($svc && $PL['open']) { $o = $PL['open']['x']; $setP('paid_aug_services', $o['wd']); $setP('open_tax_pct', $o['tax_pct'] === null ? null : round((float)$o['tax_pct'], 4)); $setOpenRec((float)$o['adv']); }
        elseif ($PL['clear_open'] && $PL['has_open']) {
            if ($svc) { $setP('paid_aug_services', null); $setP('open_tax_pct', null); }
            else foreach (['paid_aug_material', 'open_mat_grn', 'open_mat_deesc', 'open_mat_esc', 'open_mat_material', 'open_mat_transport', 'open_mat_gst_pct', 'open_mat_esc_adj', 'open_mat_gst_wh_pct', 'open_mat_tax_pct', 'open_mat_trans_tax_pct'] as $f) $setP($f, null);
            $setOpenRec(0.0);
        }
        // 4. the bills, saved as Paid
        foreach ($PL['lines'] as $i => $l) {
            $x = $l['x']; $pay = $payDates[$i] ?? null;
            $v = ['invoice_ref' => $l['inv'] !== '' ? mb_substr($l['inv'], 0, 60) : null, 'invoice_date' => $l['date'], 'payment_date' => $pay];
            if ($svc) $v += ['workdone_amount' => $x['wd'], 'tax_pct' => $x['tax_pct'], 'tax_amount' => round($x['wd'] * (float)$x['tax_pct'], 2), 'recovery_pct' => $l['type'] === 'final' ? null : $x['rec_pct'], 'ofm_deduct' => (float)($x['ofm'] ?? 0) > 0.004 ? $x['ofm'] : null];
            if ($svc && empty($x['ofm_col'])) unset($v['ofm_deduct']);   // the file has no OFM steel column: what the ERP has stays
            else $v += ['mat_material_amount' => $x['mat'], 'mat_transport_amount' => $x['tr'] ?: null, 'mat_gst_pct' => $x['gst_pct'], 'recovery_pct' => $x['rec_pct'], 'mat_esc_adj' => abs($x['esc']) > 0.004 ? $x['esc'] : null,
                         'mat_gst_wh_pct' => $x['gwh_pct'], 'mat_tax_pct' => $x['tmat_pct'], 'mat_trans_tax_pct' => $x['ttr_pct'], 'workdone_amount' => $x['inv'], 'mat_grn_amount' => $x['grn'] ?? null, 'mat_deesc_amount' => $x['desc'] ?? null];
            if ($l['erp']) {
                $B = row('SELECT * FROM bills WHERE id = ?', [$l['erp']]); $ch = 0;
                if ((string)$B['bill_ref'] !== (string)$l['ref']) { q('UPDATE bills SET bill_ref = ? WHERE id = ?', [$l['ref'], $l['erp']]); audit('bill', $l['erp'], 'update', 'bill_ref', $B['bill_ref'], $l['ref']); $ch++; }
                foreach ($v as $f => $val) {
                    if ($val === null && in_array($f, ['invoice_ref', 'invoice_date', 'payment_date', 'mat_grn_amount', 'mat_deesc_amount'], true)) continue;   // a blank in the file never wipes what the ERP has
                    $o = $B[$f]; $same = ($o === null && $val === null) || ($o !== null && $val !== null && (is_numeric($o) && is_numeric($val) ? abs((float)$o - (float)$val) < 0.000001 * max(1, abs((float)$val)) : (string)$o === (string)$val));
                    if ($same) continue;
                    q("UPDATE bills SET $f = ?, updated_by = ? WHERE id = ?", [$val, uid(), $l['erp']]); audit('bill', $l['erp'], 'update', $f, $o, $val); $ch++;
                }
                if (!empty($l['stages_off'])) { q('UPDATE project_stages SET bill_id = NULL WHERE bill_id = ?', [$l['erp']]); audit('bill', $l['erp'], 'update', 'payment stages', 'ticked', 'un-ticked (work done from the statement)'); $ch++; }
                $id = (int)$l['erp']; if ($ch) $n['upd']++;
            } else {
                $cols = array_keys(array_filter($v, fn($x_) => $x_ !== null));
                q('INSERT INTO bills (project_id, bill_type, seq_no, bill_ref' . ($cols ? ',' . implode(',', $cols) : '') . ', created_by) VALUES (?,?,?,?' . str_repeat(',?', count($cols)) . ',?)',
                    array_merge([$pid, $l['type'], $l['seq'], $l['ref']], array_map(fn($c) => $v[$c], $cols), [uid()]));
                $id = (int)db()->lastInsertId(); audit('bill', $id, 'create', 'last payment upload', null, $l['ref']); $n['new']++;
            }
            if ($svc) {   // the statement's adjustment (lines added on the IPC count inside it) and this bill's own rates when they differ from the project's
                $bd = doc_get('np_bill', $id); $xn = doc_extras_net($bd);
                $escAdj = round((float)$x['esc'] + $xn, 2);
                $dset = ['esc_adj' => abs($escAdj) > 0.004 ? $escAdj : null,
                         'wht_pct' => (isset($x['wht_pct']) && $PL['wht_pct'] !== null && abs($x['wht_pct'] - $PL['wht_pct']) > 0.0005) ? round($x['wht_pct'] * 100, 4) : null,
                         'stw_pct' => (isset($x['stw_pct']) && $PL['stw_pct'] !== null && abs($x['stw_pct'] - $PL['stw_pct']) > 0.0005) ? round($x['stw_pct'] * 100, 4) : null];
                doc_set('np_bill', $id, $dset);
            }
        }
        // 4b. OFM steel bought by TCF (Steel Procurement table): one OFM bill per purchase; BOQ requirement on the project
        if ($svc && !empty($PL['steel'])) {
            if ($PL['steel']['boq'] !== null) $setP('ofm_steel_boq_mt', round((float)$PL['steel']['boq'], 3));
            foreach ($PL['steel']['lines'] as $i => $sl) {
                $L = $sl['L'];
                $v = ['supplier_name' => $L['vendor'] !== '' ? mb_substr($L['vendor'], 0, 160) : null, 'pr_no' => $L['pr'] !== '' ? mb_substr($L['pr'], 0, 60) : null, 'pr_date' => $L['date'],
                      'qty_mt' => $L['qty'] !== null ? round(abs((float)$L['qty']), 3) : null, 'po_no' => $L['po'] !== '' ? mb_substr($L['po'], 0, 40) : null, 'wh_no' => $L['wh'] !== '' ? mb_substr($L['wh'], 0, 40) : null,
                      'workdone_amount' => $L['amt'], 'payment_date' => $steelPay[$i] ?? null];
                if (!empty($v['supplier_name'])) contractor_remember($v['supplier_name'], 'Supplier');
                if ($sl['erp']) {
                    $B = row('SELECT * FROM bills WHERE id = ?', [$sl['erp']]); $ch = 0;
                    foreach ($v as $f => $val) { if ($val === null) continue;   // a blank never wipes what the ERP has
                        $o = $B[$f]; if ($o !== null && (is_numeric($o) && is_numeric($val) ? abs((float)$o - (float)$val) < 0.0005 : (string)$o === (string)$val)) continue;
                        q("UPDATE bills SET $f = ?, updated_by = ? WHERE id = ?", [$val, uid(), $sl['erp']]); audit('bill', $sl['erp'], 'update', $f, $o, $val); $ch++; }
                    if ($ch) $n['upd']++;
                } else {
                    $cols = array_keys(array_filter($v, fn($x_) => $x_ !== null));
                    q('INSERT INTO bills (project_id, bill_type, seq_no, bill_ref' . ($cols ? ',' . implode(',', $cols) : '') . ', created_by) VALUES (?,?,?,?' . str_repeat(',?', count($cols)) . ',?)',
                        array_merge([$pid, 'ofm', $sl['seq'], $sl['ref']], array_map(fn($c) => $v[$c], $cols), [uid()]));
                    audit('bill', (int)db()->lastInsertId(), 'create', 'last payment upload (OFM steel)', null, $sl['ref']); $n['new']++;
                }
            }
        }
        if ($svc && (float)($PL['ofm_cut'] ?? 0) > 0) $setP('ofm_from_services', 1);
        // 5. the project's rates for its Statement of Account / IPC: tax name, tax %, withholding tax %, tax withheld %
        if ($svc) {
            $ds = [];
            if ($PL['st_name'] && strtoupper($PL['st_name']) !== strtoupper((string)($PL['pd']['st_name'] ?? 'PRA'))) $ds['st_name'] = strtoupper($PL['st_name']);
            if ($PL['wht_pct'] !== null && abs($PL['wht_pct'] * 100 - doc_num($PL['pd']['wht_pct'] ?? 8)) > 0.01) $ds['wht_pct'] = round($PL['wht_pct'] * 100, 4);
            if ($PL['stw_pct'] !== null && abs($PL['stw_pct'] * 100 - doc_num($PL['pd']['stw_pct'] ?? 20)) > 0.01) $ds['stw_pct'] = round($PL['stw_pct'] * 100, 4);
            if ($PL['tax_pct'] !== null && $PL['tax_pct'] > 0 && abs($PL['tax_pct'] - (float)np_doc_project($pid)['st_pct']) > 0.0001) $ds['st_pct'] = round($PL['tax_pct'] * 100, 4);
            if ($ds) { doc_set('np_project', $pid, $ds); foreach ($ds as $k => $vv) audit('project', $pid, 'update', 'statement ' . $k, $PL['pd'][$k] ?? null, $vv); }
        }
        audit('project', $pid, 'update', 'last payment upload (' . ($svc ? 'services' : 'material') . ')', null, $n['new'] . ' new, ' . $n['upd'] . ' updated, ' . $n['ren'] . ' renumbered');
        recalc_project_advances($pid);   // advance recovery, material lines — inside the same transaction
        erp_fill_missing();
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
    return $n;
}

/** The figures a person can correct on each line (form name => [label, key in the line's figures, sign: -1 = a deduction typed as a positive amount]). */
function lp_fields(string $kind): array
{
    return $kind === 'svc'
        ? ['wd' => ['Work done (without tax)', 'wd', 1], 'tax' => ['Tax (blank = tax %)', 'tax', 1], 'adv' => ['Advance deducted', 'adv', -1], 'ofm' => ['OFM steel deducted', 'ofm', -1], 'esc' => ['Adj. deducted', 'esc', -1]]
        : ['mat' => ['Material', 'mat', 1], 'tr' => ['Transportation', 'tr', 1], 'gst' => ['GST', 'gst', 1], 'adv' => ['Material advance deducted', 'adv', -1], 'esc' => ['Adj. deducted', 'esc', -1],
           'gwh' => ['GST withheld', 'gwh', -1], 'tmat' => ['Tax on material + GST', 'tmat', -1], 'ttr' => ['Tax on transport', 'ttr', -1]];
}

/** Apply the corrections typed on the Correct screen to the statement read from the file. Returns the new statement (same shape as lp_read). */
function lp_correct(array $R, array $in, string $kind): array
{
    $F = lp_fields($kind); $old = $R['lines']; $new = [];
    foreach ((array)($in['ln'] ?? []) as $i => $x) {
        if (!is_array($x) || !empty($x['del'])) continue;
        $ref = trim((string)($x['ref'] ?? ''));
        $vals = []; $any = false;
        foreach ($F as $k => [$lab, $key, $sign]) { $raw = trim((string)($x[$k] ?? '')); $n = $raw === '' ? null : lp_num($raw); if ($n !== null) { $n = $n * $sign; $any = $any || abs($n) > 0.004; } $vals[$key] = $n; }   // a deduction is typed as a plus figure (a minus figure = added)
        if ($ref === '' && !$any) continue;   // an empty added line
        $o = is_numeric($i) && isset($old[(int)$i]) ? $old[(int)$i] : null;
        if ($o) {   // keep the file's own checks (retention, payable, withheld) only when the main figures are unchanged
            $same = true; foreach ($F as $k => [$lab, $key, $sign]) { $a = $o['f'][$key] ?? null; $b = $vals[$key]; if (($a === null) !== ($b === null) || ($a !== null && abs((float)$a - (float)$b) > 0.004)) $same = false; }
            foreach ($o['f'] as $k => $v) if (!array_key_exists($k, $vals) && $same) $vals[$k] = $v;
        }
        $d = trim((string)($x['date'] ?? ''));
        $new[] = ['row' => $o['row'] ?? 'added', 'ref_txt' => $ref, 'date' => $d === '' ? null : lp_date($d), 'inv' => trim((string)($x['inv'] ?? '')), 'f' => $vals, 'corrected' => !$o || !$same];
    }
    // the advance paid: one line typed in the box replaces the advance lines of the file
    $advIn = trim((string)($in['adv_paid'] ?? ''));
    $new = array_values(array_filter($new, fn($L) => !(lp_is_adv_ref($L['ref_txt']) && empty($L['f'][$kind === 'svc' ? 'wd' : 'mat']))));
    if ($advIn !== '' && ($n = lp_num($advIn)) !== null && abs($n) > 0) {
        $ad = trim((string)($in['adv_date'] ?? '')); array_unshift($new, ['row' => 'advance', 'ref_txt' => $kind === 'svc' ? 'Mob. Advance' : 'Mat. Advance', 'date' => $ad === '' ? null : lp_date($ad), 'inv' => 'paid', 'f' => ['adv' => abs($n)]]);
    }
    [$lines, $errors, $warn] = lp_classify($new, $kind);
    $R['lines'] = $lines; $R['errors'] = $errors; $R['warn'] = $warn;
    foreach (['tax %' => 'tax_pct', 'withholding tax %' => 'wht_pct', 'tax withheld %' => 'stw_pct'] as $hk => $f) { $v = trim((string)($in[$f] ?? '')); if ($v !== '') $R['head'][$hk] = rtrim($v, '%') . '%'; else unset($R['head'][$hk]); }
    $pu = trim((string)($in['paid_up_to'] ?? '')); if ($pu !== '') $R['head']['paid up to'] = $pu;
    $tn = trim((string)($in['tax_name'] ?? '')); if ($tn !== '') $R['head']['tax name'] = $tn;
    return $R;
}
