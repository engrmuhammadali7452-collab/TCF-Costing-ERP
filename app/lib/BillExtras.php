<?php
/**
 * v2.64.0 — New Projects bills:
 *  - several P.O's on one bill (bill_po)
 *  - material lines on a material bill (bill_mat_items): description, unit, quantity, rate, amount — shown instead of the stages (stipulation)
 *  - contract additions (np_contract_adds): Additional Work / Escalation / CRF -> revised contract amount on the IPC and the Statement of Account
 * The bills' own amounts are never changed here.
 */

const NP_ADD_TYPES = ['Additional Work', 'Escalation', 'CRF'];
const MAT_UNITS = ['Bags', 'M.Tons', 'Kg', 'Tons', 'Cft', 'Sft', 'Nos', 'Rft', 'Ltr', 'Lump sum'];
const MAT_ITEM_HINTS = ['Cement (OPC)', 'Cement (SRC)', 'Steel (Grade 60)', 'Steel (Grade 40)', 'Transportation'];

/* ------------------------------------------------------------------ P.O's of a bill */
function bill_pos(int $billId): array
{
    return $billId > 0 ? rows('SELECT * FROM bill_po WHERE bill_id = ? ORDER BY sort_no, id', [$billId]) : [];
}
/** P.O's of many bills at once: [bill_id => [rows]] */
function bill_pos_map(array $billIds): array
{
    $billIds = array_values(array_filter(array_map('intval', $billIds))); if (!$billIds) return [];
    $o = []; foreach (rows('SELECT * FROM bill_po WHERE bill_id IN (' . implode(',', $billIds) . ') ORDER BY sort_no, id') as $r) $o[(int)$r['bill_id']][] = $r;
    return $o;
}
/** "PO-123, PO-456" */
function bill_pos_text(array $pos): string { return implode(', ', array_map(fn($p) => (string)$p['po_no'], $pos)); }
/** "22-02753, 22-02760" — the W.H # of the P.O lines (each once). */
function bill_wh_text(array $pos): string { return implode(', ', array_values(array_unique(array_filter(array_map(fn($p) => trim((string)($p['wh_no'] ?? '')), $pos))))); }

/** Saves the P.O lines typed on the bill page ($in = $_POST['po']): rows [no, date, amount, del]. Returns the number of changes. */
function bill_pos_save(int $billId, array $in): int
{
    $old = bill_pos($billId); $byId = []; foreach ($old as $r) $byId[(int)$r['id']] = $r; $n = 0; $sort = 0; $seen = [];
    foreach ($in as $k => $r) {
        if (!is_array($r)) continue;
        $no = mb_substr(trim((string)($r['no'] ?? '')), 0, 60); $oid = (int)($r['id'] ?? 0);
        $del = !empty($r['del']) || $no === '';
        if ($oid && isset($byId[$oid])) {
            $seen[$oid] = true; $o = $byId[$oid];
            if ($del) { q('DELETE FROM bill_po WHERE id = ?', [$oid]); audit('bill', $billId, 'update', 'po_line', $o['po_no'] . ' ' . (string)$o['amount'], null); $n++; continue; }
        } elseif ($del) continue;
        $dt = trim((string)($r['date'] ?? '')); $ts = $dt !== '' ? strtotime($dt) : false; $dt = $ts ? date('Y-m-d', $ts) : null;
        $am = trim((string)($r['amount'] ?? '')); $am = $am === '' ? null : round(doc_num($am), 2);
        $wh = mb_substr(trim((string)($r['wh'] ?? '')), 0, 40); $wh = $wh === '' ? null : $wh;
        $sort++;
        if ($oid && isset($byId[$oid])) {
            $o = $byId[$oid];
            $same = (string)$o['po_no'] === $no && (string)($o['wh_no'] ?? '') === (string)($wh ?? '') && (string)($o['po_date'] ?? '') === (string)($dt ?? '') && (($o['amount'] === null && $am === null) || ($o['amount'] !== null && $am !== null && abs((float)$o['amount'] - $am) < 0.005));
            if ($same && (int)$o['sort_no'] === $sort) continue;
            q('UPDATE bill_po SET po_no = ?, wh_no = ?, po_date = ?, amount = ?, sort_no = ? WHERE id = ?', [$no, $wh, $dt, $am, $sort, $oid]);
            if (!$same) { audit('bill', $billId, 'update', 'po_line', $o['po_no'] . ' W.H ' . (string)($o['wh_no'] ?? '') . ' ' . (string)$o['amount'], $no . ' W.H ' . (string)$wh . ' ' . (string)$am); $n++; }
        } else {
            q('INSERT INTO bill_po (bill_id, sort_no, po_no, wh_no, po_date, amount, created_by) VALUES (?,?,?,?,?,?,?)', [$billId, $sort, $no, $wh, $dt, $am, uid()]);
            audit('bill', $billId, 'update', 'po_line', null, $no . ' W.H ' . (string)$wh . ' ' . (string)$am); $n++;
        }
    }
    return $n;
}

/* ------------------------------------------------------------------ material lines of a material bill */
function bill_mat_items(int $billId): array
{
    return $billId > 0 ? rows('SELECT * FROM bill_mat_items WHERE bill_id = ? ORDER BY sort_no, id', [$billId]) : [];
}
function bill_mat_items_map(array $billIds): array
{
    $billIds = array_values(array_filter(array_map('intval', $billIds))); if (!$billIds) return [];
    $o = []; foreach (rows('SELECT * FROM bill_mat_items WHERE bill_id IN (' . implode(',', $billIds) . ') ORDER BY sort_no, id') as $r) $o[(int)$r['bill_id']][] = $r;
    return $o;
}
/** Amount of a material line: typed amount, else quantity x rate. */
function mat_item_amount(array $r): ?float
{
    if ($r['amount'] !== null && $r['amount'] !== '') return (float)$r['amount'];
    if ($r['qty'] !== null && $r['rate'] !== null && $r['qty'] !== '' && $r['rate'] !== '') return round((float)$r['qty'] * (float)$r['rate'], 2);
    return null;
}
function mat_qty_text($q): string { if ($q === null || $q === '') return ''; return rtrim(rtrim(number_format((float)$q, 3, '.', ','), '0'), '.'); }
/** Saves the material lines typed on the bill page ($in = $_POST['mi']): rows [desc, unit, qty, rate, amount, del]. */
function bill_mat_items_save(int $billId, array $in): int
{
    $old = bill_mat_items($billId); $byId = []; foreach ($old as $r) $byId[(int)$r['id']] = $r; $n = 0; $sort = 0;
    $num = function ($v, int $dp): ?float { $v = trim((string)$v); if ($v === '') return null; return round(doc_num($v), $dp); };
    foreach ($in as $r) {
        if (!is_array($r)) continue;
        $ds = mb_substr(trim((string)($r['desc'] ?? '')), 0, 250); $oid = (int)($r['id'] ?? 0);
        $del = !empty($r['del']) || $ds === '';
        if ($oid && isset($byId[$oid]) && $del) { $o = $byId[$oid]; q('DELETE FROM bill_mat_items WHERE id = ?', [$oid]); audit('bill', $billId, 'update', 'material_line', $o['description'] . ' ' . mat_qty_text($o['qty']) . ' ' . $o['unit'], null); $n++; continue; }
        if ($del) continue;
        $un = mb_substr(trim((string)($r['unit'] ?? '')), 0, 30) ?: null; $qt = $num($r['qty'] ?? '', 3); $rt = $num($r['rate'] ?? '', 2); $am = $num($r['amount'] ?? '', 2);
        if ($am !== null && $qt !== null && $rt !== null && abs($am - round($qt * $rt, 2)) < 0.5) $am = null;   // amount = quantity x rate: kept automatic
        $sort++; $txt = $ds . ' ' . mat_qty_text($qt) . ' ' . (string)$un . ' @ ' . (string)$rt . ' = ' . (string)$am;
        if ($oid && isset($byId[$oid])) {
            $o = $byId[$oid]; $f = fn($a, $b) => ($a === null && $b === null) || ($a !== null && $b !== null && abs((float)$a - (float)$b) < 0.0005);
            $same = (string)$o['description'] === $ds && (string)($o['unit'] ?? '') === (string)($un ?? '') && $f($o['qty'], $qt) && $f($o['rate'], $rt) && $f($o['amount'], $am);
            if ($same && (int)$o['sort_no'] === $sort) continue;
            q('UPDATE bill_mat_items SET description = ?, unit = ?, qty = ?, rate = ?, amount = ?, sort_no = ? WHERE id = ?', [$ds, $un, $qt, $rt, $am, $sort, $oid]);
            if (!$same) { audit('bill', $billId, 'update', 'material_line', $o['description'] . ' ' . mat_qty_text($o['qty']) . ' ' . $o['unit'], $txt); $n++; }
        } else {
            q('INSERT INTO bill_mat_items (bill_id, sort_no, description, unit, qty, rate, amount, created_by) VALUES (?,?,?,?,?,?,?,?)', [$billId, $sort, $ds, $un, $qt, $rt, $am, uid()]);
            audit('bill', $billId, 'update', 'material_line', null, $txt); $n++;
        }
    }
    return $n;
}
/** Material lines as a table for the IPC / Statement: head, rows, total. $withBill = first column is the bill ref. */
function mat_items_table(array $items, string $title, bool $withBill = false, array $refs = []): ?array
{
    if (!$items) return null; $rows = []; $tot = 0.0; $i = 0;
    foreach ($items as $r) { $a = mat_item_amount($r); $tot += (float)$a; $i++;
        $rows[] = array_merge($withBill ? [(string)($refs[(int)$r['bill_id']] ?? '')] : [(string)$i], [(string)$r['description'], mat_qty_text($r['qty']), (string)($r['unit'] ?? ''), $r['rate'] !== null ? (float)$r['rate'] : null, $a]); }
    return ['title' => $title, 'head' => [$withBill ? 'R.B. #' : 'S.No', 'Material', 'Quantity', 'Unit', 'Rate', 'Amount'], 'rows' => $rows,
        'total' => ['', 'Total', '', '', null, $tot], 'num' => [4, 5], 'w' => [20, 90, 26, 22, 30, 36]];
}
/** P.O's as a table for the Statement: bill ref, P.O #, date, amount. */
function po_table(array $pos, array $refs): ?array
{
    if (!$pos) return null; $rows = []; $tot = 0.0; $anyAmt = false;
    foreach ($pos as $p) { $tot += (float)$p['amount']; if ($p['amount'] !== null) $anyAmt = true;
        $rows[] = [(string)($refs[(int)$p['bill_id']] ?? ''), (string)$p['po_no'], (string)($p['wh_no'] ?? ''), $p['po_date'] ? ds_date($p['po_date']) : '', $p['amount'] !== null ? (float)$p['amount'] : null]; }
    return ['title' => "P.O's of the bills", 'head' => ['R.B. #', 'P.O #', 'W.H #', 'P.O Date', 'P.O Amount'], 'rows' => $rows, 'total' => ['Total', count($pos) . ' P.O(s)', '', '', $anyAmt ? $tot : null], 'num' => [4], 'w' => [26, 60, 40, 30, 40]];
}

/* ------------------------------------------------------------------ contract additions (Additional Work / Escalation / CRF) */
/** Bill types whose sheets carry each part of the contract. */
function np_add_types_of(string $part): array { return $part === 'material' ? ['material'] : ['running', 'escalation', 'final', 'retention']; }
function np_adds_all(int $pid, string $part): array
{
    return rows('SELECT a.*, b.bill_ref AS from_ref, b.payment_date AS from_paid FROM np_contract_adds a LEFT JOIN bills b ON b.id = a.from_bill_id WHERE a.project_id = ? AND a.part = ? ORDER BY a.add_date IS NULL, a.add_date, a.id', [$pid, $part]);
}
/** The additions shown on the sheet of bill $B: added on this bill or an earlier one; a bill not yet paid shows all of them (its certificate is still to be issued). */
function np_adds_for(int $pid, string $part, ?array $B): array
{
    $bid = (int)($B['id'] ?? 0); $paid = !empty($B['payment_date']);
    return array_values(array_filter(np_adds_all($pid, $part), fn($a) => !$paid || (int)$a['from_bill_id'] <= $bid));
}
/** May this user change / remove an addition? Admin always; others only while no paid bill of that part already shows it. */
function np_add_can_change(array $a): bool
{
    if (is_admin()) return true;
    if (!np_b()) return false;
    $types = np_add_types_of((string)$a['part']);
    return !val('SELECT 1 FROM bills WHERE project_id = ? AND bill_type IN (' . implode(',', array_map(fn($t) => "'$t'", $types)) . ') AND payment_date IS NOT NULL AND id >= ? LIMIT 1', [$a['project_id'], (int)$a['from_bill_id']]);
}
/** Wording of an addition on the certificate: "CRF # 12 — Boundary wall extension" */
function np_add_label(array $a): string
{
    $t = (string)$a['add_type']; if (trim((string)($a['ref_no'] ?? '')) !== '') $t .= ' # ' . trim((string)$a['ref_no']);
    if (trim((string)($a['description'] ?? '')) !== '') $t .= ' - ' . trim((string)$a['description']);
    if (!empty($a['add_date'])) $t .= ' (' . ds_date($a['add_date']) . ')';
    return $t;
}
/** v2.65.5: a CRF is typed with the sales tax already in it (no tax is added on it); Additional Work / Escalation are typed without tax. */
function np_add_is_crf(array $a): bool { return (string)($a['add_type'] ?? '') === 'CRF'; }
/** Sales tax added on one addition: 0 for a CRF (tax inclusive), else amount x project rate. */
function np_add_tax(array $a, float $stPct): float { return np_add_is_crf($a) ? 0.0 : round((float)$a['amount'] * $stPct, 2); }
/**
 * Revised contract. Services: $orig = Building awarded (without tax), $origTax = its sales tax, $stPct = sales tax %;
 * Additional Work / Escalation are typed without tax, their tax is worked out at the project's sales tax %;
 * a CRF is typed tax inclusive and is added after the contract with tax (v2.65.5). Material: no tax (pass 0).
 */
function np_contract_rev(float $orig, float $origTax, float $stPct, array $adds): array
{
    $crf = array_values(array_filter($adds, 'np_add_is_crf')); $oth = array_values(array_filter($adds, fn($a) => !np_add_is_crf($a)));
    $crfSum = round(array_sum(array_map(fn($a) => (float)$a['amount'], $crf)), 2);
    $othSum = round(array_sum(array_map(fn($a) => (float)$a['amount'], $oth)), 2);
    $sum = $crfSum + $othSum;
    $addTax = round($othSum * $stPct, 2);   // no tax on the CRF lines
    return ['adds' => $adds, 'crf' => $crf, 'oth' => $oth, 'crf_sum' => $crfSum, 'oth_sum' => $othSum, 'st_pct' => $stPct,
        'add_sum' => $sum, 'add_tax' => $addTax, 'add_total' => $sum + $addTax, 'orig' => $orig, 'orig_tax' => $origTax, 'orig_total' => $orig + $origTax,
        'rev' => $orig + $sum, 'rev_tax' => $origTax + $addTax, 'rev_total' => $orig + $origTax + $sum + $addTax, 'has' => (bool)$adds];
}
/** Saves the contract additions typed on a sheet page ($in = $_POST['ca']). New lines are "added on" bill $fromBill. Returns the number of changes. */
function np_adds_save(int $pid, string $part, int $fromBill, array $in): int
{
    $all = []; foreach (np_adds_all($pid, $part) as $a) $all[(int)$a['id']] = $a; $n = 0;
    foreach ($in as $r) {
        if (!is_array($r)) continue;
        $oid = (int)($r['id'] ?? 0); $am = trim((string)($r['amount'] ?? ''));
        $ty = in_array($r['type'] ?? '', NP_ADD_TYPES, true) ? (string)$r['type'] : 'CRF';
        $ds = mb_substr(trim((string)($r['desc'] ?? '')), 0, 250) ?: null; $rf = mb_substr(trim((string)($r['ref'] ?? '')), 0, 60) ?: null;
        $dt = trim((string)($r['date'] ?? '')); $ts = $dt !== '' ? strtotime($dt) : false; $dt = $ts ? date('Y-m-d', $ts) : null;
        $amt = $am === '' ? null : round(doc_num($am), 2);
        $txt = fn(array $x) => $x['add_type'] . ' ' . ($x['ref_no'] ?? '') . ' ' . (string)$x['amount'];
        if ($oid && isset($all[$oid])) {
            $o = $all[$oid]; if (!np_add_can_change($o)) continue;
            if (!empty($r['del']) || $amt === null || abs($amt) < 0.005) { q('DELETE FROM np_contract_adds WHERE id = ?', [$oid]); audit('project', $pid, 'update', 'contract_addition_' . $part, $txt($o), null); $n++; continue; }
            if ((string)$o['add_type'] === $ty && (string)($o['description'] ?? '') === (string)($ds ?? '') && (string)($o['ref_no'] ?? '') === (string)($rf ?? '') && (string)($o['add_date'] ?? '') === (string)($dt ?? '') && abs((float)$o['amount'] - $amt) < 0.005) continue;
            q('UPDATE np_contract_adds SET add_type = ?, description = ?, ref_no = ?, add_date = ?, amount = ?, updated_by = ?, updated_at = NOW() WHERE id = ?', [$ty, $ds, $rf, $dt, $amt, uid(), $oid]);
            audit('project', $pid, 'update', 'contract_addition_' . $part, $txt($o), $ty . ' ' . ($rf ?? '') . ' ' . $amt); $n++;
        } elseif (!$oid && $amt !== null && abs($amt) >= 0.005 && empty($r['del'])) {
            q('INSERT INTO np_contract_adds (project_id, part, add_type, description, ref_no, add_date, amount, from_bill_id, created_by) VALUES (?,?,?,?,?,?,?,?,?)', [$pid, $part, $ty, $ds, $rf, $dt, $amt, $fromBill ?: null, uid()]);
            audit('project', $pid, 'update', 'contract_addition_' . $part, null, $ty . ' ' . ($rf ?? '') . ' ' . $amt); $n++;
        }
    }
    return $n;
}
/** Additions as a table for the Statement of Account. */
function adds_table(array $rev, string $taxName, bool $withTax): ?array
{
    if (empty($rev['adds'])) return null; $rows = [];
    $st = (float)($rev['st_pct'] ?? 0);
    foreach ($rev['adds'] as $a) { $am = (float)$a['amount']; $crf = np_add_is_crf($a); $tx = np_add_tax($a, $st);   // v2.65.5: a CRF is tax inclusive
        $rows[] = $withTax ? [(string)$a['add_type'], (string)($a['ref_no'] ?? ''), $a['add_date'] ? ds_date($a['add_date']) : '', (string)($a['description'] ?? '') . ($crf ? ' (incl. ' . $taxName . ')' : ''), $am, $crf ? null : $tx, $am + $tx]
                           : [(string)$a['add_type'], (string)($a['ref_no'] ?? ''), $a['add_date'] ? ds_date($a['add_date']) : '', (string)($a['description'] ?? ''), $am]; }
    return $withTax
        ? ['title' => 'Contract additions (Additional Work / Escalation / CRF)', 'head' => ['Type', 'Ref #', 'Date', 'Description', 'Amount', $taxName, 'With ' . $taxName], 'rows' => $rows,
           'total' => ['Total', '', '', '', $rev['add_sum'], $rev['add_tax'], $rev['add_total']], 'num' => [4, 5, 6], 'w' => [30, 26, 22, 80, 32, 28, 34]]
        : ['title' => 'Contract additions (Additional Work / Escalation / CRF)', 'head' => ['Type', 'Ref #', 'Date', 'Description', 'Amount'], 'rows' => $rows,
           'total' => ['Total', '', '', '', $rev['add_sum']], 'num' => [4], 'w' => [30, 26, 22, 100, 36]];
}

/* ------------------------------------------------------------------ small tables on the sheets (screen + PDF) */
function doc_tables_html(array $T): string
{
    $h = '';
    foreach ($T as $t) { if (!$t) continue; $num = array_flip($t['num'] ?? []);
        $h .= '<p style="margin:14px 0 6px"><b>' . h($t['title']) . '</b></p><div class="scrollx"><table class="ledger" style="max-width:900px"><thead><tr>';
        foreach ($t['head'] as $i => $x) $h .= '<th' . (isset($num[$i]) ? ' class="num"' : '') . '>' . h($x) . '</th>';
        $h .= '</tr></thead><tbody>';
        foreach (array_merge($t['rows'], !empty($t['total']) ? [$t['total']] : []) as $j => $r) { $tot = $j === count($t['rows']);
            $h .= '<tr' . ($tot ? ' class="total"' : '') . '>'; foreach ($r as $i => $v) $h .= isset($num[$i]) ? '<td class="num">' . doc_money($v) . '</td>' : '<td>' . h((string)$v) . '</td>'; $h .= '</tr>'; }
        $h .= '</tbody></table></div>'; }
    return $h;
}
