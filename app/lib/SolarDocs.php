<?php
/**
 * v2.71.0 — Sheets of a Solar PO bill (made by Irfan, Section B, as for New Construction):
 *   Certificate of Payment in the Solar template (campus rows: Campus Name, Area, Unit I.D, School I.D; advance recovery; tax) + schedule of items
 *   Statement of Account in the New Construction layout (A–H, the PO box, every bill of the PO)
 *   Certificate of Payment for the advance of a Solar PO.
 * Tax: "inclusive" (the bill includes govt. tax — nothing deducted, as on the template) or "exclusive" (withholding tax % deducted from the amount payable).
 * Figures come from the bills; only the date, subject, tax choice and up to two other deductions are typed (kept in bill_docs: sp_bill / sp_adv).
 */
require_once APP_DIR . '/lib/DocPdf.php';

/** The PO of a Solar PO bill: [link, PO doc with d] or null. */
function sp_po_of_bill(int $billId): ?array
{
    $L = po_link_of_sp($billId); if (!$L) return null;
    $D = erp_doc((int)$L['doc_id']); if (!$D) return null; $D['d'] = json_decode((string)$D['data'], true) ?: [];
    return [$L, $D];
}
/** The PO of a Solar Only project made for a PO (advance). */
function sp_po_of_project(int $spId): ?array
{
    $D = row("SELECT * FROM erp_docs WHERE doc_type = 'po_solar' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.sp_id')) AS UNSIGNED) = ?", [$spId]); if (!$D) return null;
    $D['d'] = json_decode((string)$D['data'], true) ?: []; return $D;
}
/** Campus of a Unit ID from the campus list: [campus, school id, region] */
function sp_campus(string $uid): array
{
    static $c = []; $u = (string)(preg_match('/\d+/', $uid, $m) ? $m[0] : '');
    if ($u === '') return ['', '', ''];
    if (!isset($c[$u])) { $r = row('SELECT campus, school_id, region FROM maint_campuses WHERE unit_id = ? LIMIT 1', [$u]); $c[$u] = [(string)($r['campus'] ?? ''), (string)($r['school_id'] ?? ''), (string)($r['region'] ?? '')]; }
    return $c[$u];
}
/** One row per campus of the bill (lines of the same Unit ID added together) and the item schedule. */
function sp_bill_campus_rows(array $D, int $billId): array
{
    $BL = po_bill_lines_of($D); $rows = []; $items = [];
    foreach (rows("SELECT * FROM po_bill_lines WHERE doc_id = ? AND bill_src = 'sp' AND bill_id = ? ORDER BY id", [$D['id'], $billId]) as $a) {
        $ln = $BL[$a['line_key']] ?? ['sno' => '', 'desc' => 'PO line ' . $a['line_key'], 'unit' => '', 'unit_id' => '', 'campus' => ''];
        $uid = trim((string)($ln['unit_id'] ?? '')); [$cn, $sid] = sp_campus($uid);
        $desc = (string)$ln['desc']; if ($cn === '') $cn = trim(preg_replace(['/\(Unit ID[^)]*\)/i', '/^.*?\bin\s+/i', '/;.*$/'], ['', '', ''], $desc)) ?: $desc;
        $area = trim((string)($ln['campus'] ?? '')); if (preg_match('/[·\x{FFFD}]\s*(.+)$/u', $area, $m)) $area = trim($m[1]);
        $key = $a['line_key'] === 'T' ? 'T' : ($uid !== '' ? $uid : 'L' . $a['line_key']);
        if ($a['line_key'] === 'T') { $cn = 'Transportation charges'; $area = ''; $uid = ''; $sid = ''; }
        if (!isset($rows[$key])) $rows[$key] = [$cn, $area, $uid, $sid, 0.0];
        $rows[$key][4] += (float)$a['amount'];
        $items[] = [(string)$ln['sno'], $uid, mb_strimwidth($desc, 0, 95, '...'), (string)$ln['unit'], (float)$a['qty'], (float)$a['rate'], (float)$a['amount']];
    }
    return [array_values($rows), $items];
}
/** Specs of the two sheets of a Solar PO bill. */
function sp_bill_specs(int $billId): ?array
{
    $PO = sp_po_of_bill($billId); $F = sp_bill_figs($billId); if (!$PO || !$F) return null;
    [$L, $D] = $PO; $B = $F['B']; $doc = $F['doc']; $d = $D['d'];
    [$camp, $items] = sp_bill_campus_rows($D, $billId);
    $pct = erp_num($d['advance_pct'] ?? 0); $vendor = trim((string)($B['supplier_name'] ?: $D['party']));
    $purpose = trim((string)($d['purpose'] ?? '')) ?: 'Solar supply';
    $advLab = $F['recp'] >= 0.9999 ? 'Advance recovery (balance of the advance)' : 'Advance recovery @ ' . erp_qty_txt($F['recp'] * 100) . '%';
    $ded = []; if ($F['adv'] > 0) $ded[] = [$advLab, $F['adv']];
    foreach ($F['oth'] as $o) $ded[] = $o;
    if ($F['exc'] && $F['wht'] > 0) $ded[] = ['Withholding tax @ ' . erp_qty_txt($F['whtP']) . '% on Rs ' . number_format($F['base']), $F['wht']];
    $roman = ['i', 'ii', 'iii', 'iv', 'v']; foreach ($ded as $i => &$x) $x[0] = $roman[$i] . ') ' . $x[0]; unset($x);
    $ipc = ['file' => 'Solar_Payment_Certificate_' . $B['erp_no'],
        'title' => (string)($doc['title'] ?? '') ?: 'CERTIFICATE OF PAYMENT FOR SOLAR WORKS AGAINST PO ' . $D['doc_no'] . "\n" . $purpose,
        'right' => ['PO Date : ' . date('d/m/Y', strtotime((string)$D['doc_date'])), 'Engineering Ref Code: ' . $B['erp_no']],
        'date' => date('d/m/Y', strtotime((string)($doc['cert_date'] ?? '') ?: date('Y-m-d'))),
        'subject' => (string)($doc['subject'] ?? '') ?: 'SOLAR WORKS - PO ' . $D['doc_no'] . "\n" . $purpose,
        'bill' => $B['bill_ref'] . '  (Invoice ' . $B['invoice_ref'] . ($B['invoice_date'] ? ' dated ' . date('d/m/Y', strtotime((string)$B['invoice_date'])) : '') . ')',
        'vendor' => 'M/S ' . $vendor,
        'intro' => 'Kindly make payment in the name of M/S ' . $vendor . '; approved requisition, PO and invoice attached with the payment certificate. Payment detail as under.',
        'awarded' => (float)$D['amount'], 'rows' => $camp, 'wd' => $F['wd'], 'ded' => $ded, 'tded' => round($F['adv'] + $F['othT'] + $F['wht'], 2), 'pay' => $F['net'],
        'taxnote' => $F['exc'] ? '(Withholding tax deducted as above)' : '(Inclusive of govt. tax)',
        'schedule' => ['w' => [10, 16, 96, 16, 12, 22, 24], 'num' => [4, 5, 6], 'head' => ['S#', 'Unit I.D', 'Item', 'Unit', 'Qty', 'Rate', 'Amount'], 'rows' => $items, 'total' => ['', '', 'Total', '', '', '', $F['wd']]],
        'schedTitle' => 'Schedule of items in this bill - ' . $B['bill_ref'] . ' (' . $B['erp_no'] . ')'];
    // statement: every bill of the PO up to this one
    $tr = []; $tot = array_fill(0, 7, 0.0); $prevBase = 0.0;
    foreach (rows("SELECT l.bill_id FROM po_links l JOIN solar_project_bills b ON b.id = l.bill_id WHERE l.doc_id = ? AND l.bill_src = 'sp' AND b.id <= ? ORDER BY b.id", [$D['id'], $billId]) as $r) {
        $G = sp_bill_figs((int)$r['bill_id']); if (!$G) continue; $b = $G['B'];
        $tr[] = [$b['invoice_date'] ? date('d-M-y', strtotime((string)$b['invoice_date'])) : '', (string)$b['bill_ref'], (string)$b['invoice_ref'], $G['wd'], -$G['adv'], -$G['othT'], $G['base'], -$G['wht'], $G['net'], $b['payment_date'] ? date('d-M-y', strtotime((string)$b['payment_date'])) : '-'];
        foreach ([3, 4, 5, 6, 7, 8] as $j => $c) $tot[$j] += $tr[count($tr) - 1][$c];
        if ((int)$r['bill_id'] !== $billId) $prevBase += $G['base'];
    }
    $A = $tot[0]; $advT = -$tot[1]; $othT = -$tot[2];
    $sum = [['A', 'Gross value of supply / work done till date', $A, ''], ['B', 'Deductions', null, ''], ['', 'i) Advance recovery', -$advT, ''], ['', 'ii) Other deductions', -$othT, ''],
            ['C', 'Total amount payable (A+B)', round($A - $advT - $othT, 2), 'T'], ['D', 'Less: Amount payable up to last bill', -$prevBase, ''], ['E', 'Amount Payable (C-D)', $F['base'], 'T'],
            ['F', $F['exc'] ? 'Less: Withholding tax on amount payable - on Rs ' . number_format($F['base']) . ' @ ' . erp_qty_txt($F['whtP']) . '%' : 'Less: Withholding tax (bill inclusive of govt. tax)', -$F['wht'], ''],
            ['H', 'NET AMOUNT PAYABLE (E-F)', $F['net'], 'G']];
    $SPj = row('SELECT adv_amount FROM solar_projects WHERE id = ?', [$B['solar_project_id']]);
    $side = [['Engineering Ref Code:', (string)$B['erp_no']], ['PO Amount:', (float)$D['amount']], ['Supplied Till Date:', $A], ['Remaining Amount:', round((float)$D['amount'] - $A, 2)], ['P.O #', (string)$D['doc_no']]];
    if ($pct > 0 || (float)($SPj['adv_amount'] ?? 0) > 0) { $side[] = ['Advance given:', (float)($SPj['adv_amount'] ?? 0)]; $side[] = ['Advance recovered:', $advT]; }
    $side[] = ['Supplied', ((float)$D['amount'] > 0 ? number_format($A / (float)$D['amount'] * 100, 1) : '0.0') . '%'];
    $st = ['file' => 'Solar_Statement_of_Account_' . $B['erp_no'], 'head2' => 'Solar PO ' . $D['doc_no'] . '  -  ' . $vendor . '  -  ' . ($d['solar_head'] ?? ''), 'vendor' => 'M/S ' . $vendor,
        'summary' => $sum, 'side' => $side,
        'thead' => ['Date', 'Bill #', 'Invoice #', 'Value of supply', 'Advance recovery', 'Other deductions', 'Amount payable', 'Withholding tax', 'Net amount', 'Paid on'],
        'trows' => $tr, 'ttotal' => ['Total', '', '', $tot[0], $tot[1], $tot[2], $tot[3], $tot[4], $tot[5], ''],
        'tables' => [['title' => 'Items in this bill - ' . $B['bill_ref'], 'w' => [12, 18, 132, 16, 14, 26, 28], 'num' => [4, 5, 6], 'head' => ['S#', 'Unit I.D', 'Item', 'Unit', 'Qty', 'Rate', 'Amount'], 'rows' => $items, 'total' => ['', '', 'Total', '', '', '', $F['wd']]]]];
    return ['ipc' => $ipc, 'statement' => $st, 'F' => $F, 'D' => $D, 'L' => $L];
}
/** Certificate of the advance of a Solar PO. */
function sp_adv_spec(int $spId): ?array
{
    $D = sp_po_of_project($spId); $P = row('SELECT * FROM solar_projects WHERE id = ?', [$spId]); if (!$D || !$P || (float)$P['adv_amount'] <= 0) return null;
    $doc = doc_get('sp_adv', $spId); $amt = (float)$P['adv_amount']; $exc = ($doc['tax_mode'] ?? 'inc') === 'exc'; $wp = $exc ? (float)($doc['wht_pct'] ?? 0) : 0.0; $wht = round($amt * $wp / 100, 2);
    $vendor = trim((string)$D['party']); $purpose = trim((string)($D['d']['purpose'] ?? '')) ?: 'Solar supply'; $pct = erp_num($D['d']['advance_pct'] ?? 0);
    $ded = $wht > 0 ? [['i) Withholding tax @ ' . erp_qty_txt($wp) . '% on Rs ' . number_format($amt), $wht]] : [];
    return ['ipc' => ['file' => 'Solar_Advance_Certificate_PO_' . $D['doc_no'], 'title' => 'CERTIFICATE OF PAYMENT - ADVANCE AGAINST PO ' . $D['doc_no'] . "\n" . $purpose,
        'right' => ['PO Date : ' . date('d/m/Y', strtotime((string)$D['doc_date'])), 'Advance invoice: ' . ($P['adv_invoice_date'] ? date('d/m/Y', strtotime((string)$P['adv_invoice_date'])) : '-')],
        'date' => date('d/m/Y', strtotime((string)($doc['cert_date'] ?? '') ?: date('Y-m-d'))), 'subject' => (string)($doc['subject'] ?? '') ?: 'ADVANCE - SOLAR WORKS - PO ' . $D['doc_no'] . "\n" . $purpose,
        'bill' => 'Advance ' . ($pct > 0 ? erp_qty_txt($pct) . '% of the PO' : 'against the PO') . ' (recovered from the bills of the PO)', 'vendor' => 'M/S ' . $vendor,
        'intro' => 'Kindly make advance payment in the name of M/S ' . $vendor . ' as per the PO; approved requisition, PO and advance invoice attached. Payment detail as under.',
        'awarded' => (float)$D['amount'], 'rows' => [], 'advline' => ['Advance' . ($pct > 0 ? ' @ ' . erp_qty_txt($pct) . '% of the PO' : ''), $amt], 'wd' => $amt, 'ded' => $ded, 'tded' => $wht, 'pay' => round($amt - $wht, 2),
        'taxnote' => $exc ? '(Withholding tax deducted as above)' : '(Inclusive of govt. tax)', 'schedule' => null], 'P' => $P, 'D' => $D, 'doc' => $doc, 'net' => round($amt - $wht, 2)];
}

/* ---------------------------------------------------------------- PDF */
/** Certificate of Payment in the Solar template (portrait). */
function pdf_solar_ipc(array $S): void
{
    $p = new TcfPdf('P', 'mm', 'A4'); $p->SetMargins(16, 10, 16); $p->SetAutoPageBreak(true, 18); $p->SetTitle(pdf_t(strtok($S['title'], "\n")));
    $p->footText = 'Head Office: Plot# 20, Sector 14, Near Brooks Chowrangi, Korangi Industrial Area, Karachi. Pakistan. UAN: (92-21) 111-823-823   E-Mail: info@tcf.org.pk  Website: www.tcf.org.pk';
    $p->AddPage();
    $p->SetFont('Helvetica', 'B', 9.5); $p->MultiCell(0, 4.6, pdf_t($S['title']), 0, 'C'); $p->Ln(3);
    $y = $p->GetY(); $p->SetFont('Helvetica', '', 8.5); foreach ($S['right'] as $r) $p->Cell(0, 4.2, pdf_t($r), 0, 1, 'R');
    $p->SetY($y + 4.2); $p->SetFont('Helvetica', 'BI', 9); $p->Cell(80, 4.2, 'Date: ' . $S['date'], 0, 1); $p->SetY(max($p->GetY(), $y + 4.2 * count($S['right'])) + 4);
    $row = function (string $k, string $v, bool $it = true) use ($p) { $p->SetFont('Helvetica', '', 8.5); $p->Cell(24, 4.8, $k, 0, 0); $p->SetFont('Helvetica', 'B' . ($it ? 'I' : ''), 9); $p->MultiCell(0, 4.8, pdf_t($v), 0, 'L'); $p->Ln(1.2); };
    $row('Subject:', $S['subject']); $row('Bill:', $S['bill']); $row('Vendor:', $S['vendor'], false); $p->Ln(1);
    $p->SetFont('Helvetica', '', 9); $p->MultiCell(0, 4.6, pdf_t($S['intro'])); $p->Ln(3);
    $amt = function (string $a, string $t, ?float $v, bool $under = false) use ($p) { $y = $p->GetY(); $p->SetFont('Helvetica', 'B', 10); $p->Cell(14, 6, $a, 0, 0); $p->Cell(118, 6, pdf_t($t), 0, 0);
        $p->SetFont('Helvetica', 'B', 9.5); $p->Cell(12, 6, $v === null ? '' : 'Rs.', 0, 0); $p->Cell(34, 6, $v === null ? '' : pdf_money($v), 0, 1, 'R'); if ($under) $p->Line(148, $y + 6, 194, $y + 6); };
    $amt('A.', 'Awarded Amount (PO amount):', $S['awarded']); $p->Ln(0.5); $amt('', 'Total Amount', $S['awarded'], true); $p->Ln(2.5);
    if (!empty($S['advline'])) { $amt('B.', $S['advline'][0] . ':', $S['advline'][1], true); }
    else {
        $amt('B.', 'Value of work done:', null); $p->Ln(0.5);
        $p->SetFont('Helvetica', 'B', 8.5); $p->SetX(30); $p->Cell(52, 5, 'Campus Name', 0, 0); $p->Cell(30, 5, 'Area', 0, 0, 'C'); $p->Cell(18, 5, 'Unit I.D', 0, 0, 'C'); $p->Cell(18, 5, 'School I.D', 0, 1, 'C');
        $ro = ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x', 'xi', 'xii', 'xiii', 'xiv', 'xv', 'xvi', 'xvii', 'xviii', 'xix', 'xx'];
        foreach ($S['rows'] as $i => $r) {
            if ($p->GetY() > 262) $p->AddPage();
            $y = $p->GetY(); $p->SetFont('Helvetica', '', 8.5); $p->SetX(16); $p->Cell(14, 4.2, $ro[$i] ?? (string)($i + 1), 0, 0);
            $p->MultiCell(52, 4.2, pdf_t($r[0]), 0, 'L'); $y2 = $p->GetY(); $p->SetXY(82, $y); $p->Cell(30, 4.2, pdf_t($r[1]), 0, 0, 'C'); $p->Cell(18, 4.2, pdf_t($r[2]), 0, 0, 'C'); $p->Cell(18, 4.2, pdf_t($r[3] !== '' ? $r[3] : '-'), 0, 0, 'C');
            $p->SetFont('Helvetica', 'B', 9.5); $p->Cell(12, 4.2, 'Rs.', 0, 0); $p->Cell(34, 4.2, pdf_money($r[4]), 0, 1, 'R'); $p->SetY(max($y2, $y + 4.2) + 1.2);
        }
        $p->Ln(0.5); $amt('', 'Total Value of Work Done (B)', $S['wd'], true);
    }
    $p->Ln(2.5); $amt('C', 'Deduction:', null);
    foreach ($S['ded'] as $x) { $p->SetFont('Helvetica', '', 9); $p->SetX(30); $p->Cell(118, 5, pdf_t($x[0]), 0, 0); $p->SetFont('Helvetica', 'B', 9.5); $p->Cell(12, 5, 'Rs.', 0, 0); $p->Cell(34, 5, pdf_money($x[1]), 0, 1, 'R'); }
    $p->Ln(0.5); $amt('', 'Total Deduction: ( C )', $S['tded'], true); $p->Ln(2.5);
    $amt('D', 'Amount Payable (B-C)', $S['pay'], true); $p->Line(148, $p->GetY() + 0.7, 194, $p->GetY() + 0.7); $p->Ln(4);
    $p->SetFont('Helvetica', 'B', 9); $p->Cell(22, 5, 'RUPEES:', 0, 0); $p->MultiCell(0, 5, pdf_t(amount_words((float)$S['pay'])), 0, 'L');
    $p->SetFont('Helvetica', 'I', 8); $p->Cell(0, 4, pdf_t($S['taxnote']), 0, 1); $p->Cell(0, 4, 'Sincerely,', 0, 1);
    $sig = function (array $labs, float $y) use ($p) { foreach ($labs as $i => $l) { $x = 16 + $i * 62; $p->Line($x, $y, $x + 50, $y); $p->SetXY($x, $y + 1); $p->SetFont('Helvetica', 'B', 8); $p->Cell(50, 4, pdf_t($l[0]), 0, 2, 'C'); $p->SetFont('Helvetica', '', 8); $p->Cell(50, 4, pdf_t($l[1]), 0, 0, 'C'); } };
    $y = $p->GetY() + 20; if ($y + 38 > 279) { $p->AddPage(); $y = 60; } $y = max($y, min(222, 279 - 38));
    $sig([['Manager Accounts (Engg)', ''], ['Manager Solar (Engg)', ''], ['Sr. Manager C & B (Engg)', '']], $y); $sig([['SPM (Engg)', ''], ['D.M P&P', ''], ['HOD/VP', 'Ubaid Hassan']], $y + 26);
    if (!empty($S['schedule']) && !empty($S['schedule']['rows'])) { $p->AddPage(); $p->SetFont('Helvetica', 'B', 10); $p->Cell(0, 6, pdf_t($S['schedTitle']), 0, 1, 'C'); $p->Ln(2); pdf_small_table($p, $S['schedule'], 16, 7.6, 5, false); }
    pdf_send($p, $S['file']);
}
/** Statement of Account of a Solar PO bill (landscape, New Construction layout). */
function pdf_solar_statement(array $S): void
{
    $p = new TcfPdf('L', 'mm', 'A4'); $p->SetMargins(12, 10, 12); $p->SetAutoPageBreak(true, 14); $p->SetTitle('Statement of Account'); $p->AddPage();
    $p->SetFont('Helvetica', 'B', 11); $p->Cell(0, 5.5, 'The Citizens Foundation', 0, 1, 'C'); $p->SetFont('Helvetica', '', 9.5); $p->Cell(0, 5, pdf_t($S['head2']), 0, 1, 'C');
    $p->SetFont('Helvetica', 'B', 11); $p->Cell(0, 6, 'Statement of Account', 0, 1, 'C'); $p->SetFont('Helvetica', 'I', 7.5); $p->Cell(0, 4, 'Amount in PKR.', 0, 1, 'R'); $y0 = $p->GetY() + 1;
    foreach ($S['summary'] as [$a, $t, $v, $f]) { $b = in_array($f, ['T', 'G', 'H'], true) || ($a !== '' && in_array($a, ['B'], true)); $p->SetFont('Helvetica', $b ? 'B' : '', 9); $y = $p->GetY();
        $p->Cell(9, 5.4, pdf_t($a), 0, 0); $p->Cell(118, 5.4, pdf_t($t), 0, 0); $p->Cell(36, 5.4, $v === null ? '' : pdf_money($v), 0, 1, 'R');
        if (in_array($f, ['T', 'G'], true)) { $p->Line(142, $y + 5.4, 175, $y + 5.4); if ($f === 'G') $p->Line(142, $y + 6.1, 175, $y + 6.1); } }
    $yL = $p->GetY(); $p->SetY($y0);
    foreach ($S['side'] as [$k, $v]) $p->kv(196, 44, 44, $k, is_string($v) ? $v : pdf_money($v), true, 5.4);
    $p->SetY(max($yL, $p->GetY()) + 5);
    $p->SetFont('Helvetica', 'B', 9); $p->Cell(0, 5.5, pdf_t($S['vendor'] . '   -   bills against the PO'), 0, 1);
    $w = [20, 20, 28, 28, 26, 24, 28, 24, 28, 22]; $p->SetFont('Helvetica', 'B', 6.8); $p->SetFillColor(232, 241, 236); $x0 = $p->GetX(); $y = $p->GetY();
    foreach ($S['thead'] as $i => $t) { $p->SetXY($x0 + array_sum(array_slice($w, 0, $i)), $y); $p->MultiCell($w[$i], 3.6, pdf_t($t), 0, 'C', true); }
    $p->Rect($x0, $y, array_sum($w), 8); $p->SetY($y + 8);
    $line = function (array $r, bool $b = false) use ($p, $w) { $p->SetFont('Helvetica', $b ? 'B' : '', 7.4); foreach ($r as $i => $v) { $num = $i > 2 && $i < 9; $p->Cell($w[$i], 5.4, $num ? pdf_money($v) : pdf_t((string)$v), 'B', 0, $num ? 'R' : 'L'); } $p->Ln(); };
    foreach ($S['trows'] as $r) $line($r); $line($S['ttotal'], true);
    foreach ($S['tables'] as $t) { if (!$t || !$t['rows']) continue; $p->Ln(4); $need = (count($t['rows']) + 3) * 5; if ($p->GetY() + $need > $p->GetPageHeight() - 16 && $need < 150) $p->AddPage(); pdf_small_table($p, $t, 12, 7.4, 5, true); }
    $p->Ln(14); $y = $p->GetY(); if ($y > 185) { $p->AddPage(); $y = 50; }
    $p->Line(12, $y, 62, $y); $p->SetXY(12, $y + 1); $p->SetFont('Helvetica', 'B', 8.5); $p->Cell(50, 4.5, 'Prepared By', 0, 0, 'C');
    pdf_send($p, $S['file']);
}
