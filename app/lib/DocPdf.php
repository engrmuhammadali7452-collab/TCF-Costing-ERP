<?php
/** PDF output of the sheets (FPDF, bundled in app/lib/fpdf - no installation needed). */
require_once APP_DIR . '/lib/fpdf/fpdf.php';
function pdf_t($s): string { $s = str_replace(['—', '–', '→', '·', '’', '‘', '“', '”'], ['-', '-', '->', '-', "'", "'", '"', '"'], (string)$s); $c = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s); return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c; }
function pdf_money($v): string { if ($v === null || $v === '') return ''; $v = (float)$v; return $v < 0 ? '(' . number_format(abs($v)) . ')' : number_format($v); }
class TcfPdf extends FPDF
{
    public $footText = 'Head Office: Plot # 20, Sector 14, Near Brooks Chowrangi, Korangi Industrial Area, Karachi, Pakistan.  E-Mail: info@tcf.org.pk  Website: www.tcf.org.pk';
    function Header() { $logo = __DIR__ . '/../../assets/tcf-logo-print.png'; if (is_file($logo)) $this->Image($logo, ($this->GetPageWidth() - 46) / 2, 8, 46); $this->SetY(28); }
    function Footer() { $this->SetY(-12); $this->SetFont('Helvetica', '', 6.5); $this->SetTextColor(90); $this->Cell(0, 4, pdf_t($this->footText), 0, 0, 'C'); $this->SetTextColor(0); }
    function kv(float $x, float $w1, float $w2, string $k, string $v, bool $bold = true, float $h = 4.6) { $this->SetX($x); $this->SetFont('Helvetica', '', 8); $this->Cell($w1, $h, pdf_t($k), 0, 0, 'R'); $this->SetFont('Helvetica', $bold ? 'B' : '', 8); $this->Cell($w2, $h, pdf_t($v), 0, 1, 'R'); }
}
function pdf_send(FPDF $pdf, string $name): void
{
    $name = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $name) . '.pdf';
    while (ob_get_level()) ob_end_clean();
    $pdf->Output('D', $name); exit;
}
/** Certificate of Payment (all kinds) - one A4 page, portrait. */
function pdf_ipc(array $S): void
{
    // Draw at normal size; if it spills to a 2nd page, redraw tighter (smaller fonts/spacing) until it fits one A4 page.
    $levels = [
        ['f' => 9,   'lh' => 5.6, 'gap' => 1.6, 'bf' => 8.5, 'blh' => 4.4, 'sp' => 4, 'sig' => 24, 'sigTop' => 20, 'small' => 8.5],
        ['f' => 8.5, 'lh' => 5.0, 'gap' => 1.2, 'bf' => 8,   'blh' => 4.0, 'sp' => 3, 'sig' => 21, 'sigTop' => 17, 'small' => 8],
        ['f' => 8,   'lh' => 4.5, 'gap' => 0.9, 'bf' => 7.5, 'blh' => 3.6, 'sp' => 2.5, 'sig' => 18, 'sigTop' => 14, 'small' => 7.5],
        ['f' => 7.5, 'lh' => 4.1, 'gap' => 0.6, 'bf' => 7,   'blh' => 3.3, 'sp' => 2, 'sig' => 16, 'sigTop' => 12, 'small' => 7],
        ['f' => 7,   'lh' => 3.7, 'gap' => 0.4, 'bf' => 6.3, 'blh' => 2.9, 'sp' => 1.5, 'sig' => 14, 'sigTop' => 10, 'small' => 6.5],
    ];
    foreach ($levels as $i => $L) { $p = pdf_ipc_draw($S, $L); if ($p->PageNo() === 1 || $i === count($levels) - 1) break; }
    pdf_send($p, $S['file']);
}
function pdf_ipc_draw(array $S, array $L): TcfPdf
{
    $f = $L['f']; $lh = $L['lh']; $sm = $L['small'];
    $p = new TcfPdf('P', 'mm', 'A4'); $p->SetMargins(16, 10, 16); $p->SetAutoPageBreak(true, 16); $p->SetTitle(pdf_t($S['title'])); $p->AddPage();
    $p->SetFont('Helvetica', 'B', 11); $p->Cell(0, 6, pdf_t($S['title']), 0, 1, 'C'); $p->Ln(1);
    $y0 = $p->GetY(); $p->SetFont('Helvetica', '', $sm);
    foreach (['CFO', 'The Citizens Foundation', 'Plot #20, Sector 14', 'Korangi Industrial Zone', 'Karachi'] as $l) $p->Cell(80, $sm / 2, $l, 0, 1);
    $yL = $p->GetY(); $p->SetY($y0);
    foreach ($S['head'] as [$k, $v]) $p->kv(96, 52, 46, $k, $v, true, $sm / 2 + 0.2);
    $p->SetY(max($yL, $p->GetY()) + $L['sp']); $y1 = $p->GetY();
    $row = function (string $k, string $v, bool $b = false) use ($p, $sm) { $p->SetFont('Helvetica', '', $sm); $p->Cell(22, $sm / 2 + 0.6, pdf_t($k), 0, 0); $p->SetFont('Helvetica', $b ? 'B' : '', $sm); $p->MultiCell(98, $sm / 2 + 0.6, pdf_t($v), 0, 'L'); };
    $row('Project:', $S['project'][0], true); if (trim($S['project'][1]) !== '') $row('', $S['project'][1]); $row('Subject:', $S['subject']); $row('Contractor:', $S['contractor'], true);
    $yL = $p->GetY(); $p->SetY($y1);
    foreach ($S['side'] as [$k, $v]) $p->kv(124, 40, 30, $k, pdf_money($v), true, $sm / 2 + 0.2);
    if ($S['pct'] !== null) $p->kv(124, 40, 30, '% of Work done', number_format($S['pct'] * 100, 1) . '%', true, $sm / 2 + 0.2);
    // Bill / stages: full page width, under the boxes above
    $p->SetY(max($yL, $p->GetY()) + 1.5);
    $p->SetFont('Helvetica', '', $sm); $p->Cell(22, $L['blh'] + 0.4, 'Bill:', 0, 0); $p->SetFont('Helvetica', 'B', $L['bf']);
    $p->MultiCell(0, $L['blh'], pdf_t($S['bill']), 0, 'L');
    if (!empty($S['mtable'])) { $p->Ln(1); pdf_small_table($p, $S['mtable'], 16, $L['small'] - 0.5, $L['blh'] + 0.3, false); }   // material bills: what was supplied (v2.64.0)
    $p->Ln($L['sp']); $p->SetFont('Helvetica', '', $sm);
    $p->MultiCell(0, $sm / 2 + 0.4, pdf_t($S['intro'] ?? IPC_INTRO)); $p->Ln($L['sp'] / 2);
    foreach ($S['lines'] as [$a, $t, $v, $fl]) {
        if ($fl === 'BRK') { pdf_ipc_breakup($p, $S, $L); continue; }
        $b = in_array($fl, ['T', 'G', 'H'], true); if (in_array($fl, ['H', 'G'], true) || ($a !== '' && strlen($a) <= 2 && $a !== 'I' && $a !== 'II' && $a !== 'i' && $a !== 'ii')) $p->Ln($L['gap']);
        $p->SetFont('Helvetica', $b ? 'B' : '', $f); $y = $p->GetY(); $p->Cell(12, $lh, pdf_t($a), 0, 0);
        $x = $p->GetX(); $p->MultiCell(116, $lh, pdf_t($t), 0, 'L'); $yEnd = $p->GetY(); $p->SetXY($x + 116, $y);
        $p->SetFont('Helvetica', '', $f); $p->Cell(10, $lh, $v === null ? '' : 'Rs.', 0, 0, 'R'); $p->SetFont('Helvetica', $b ? 'B' : '', $f); $p->Cell(40, $lh, pdf_money($v), 0, 0, 'R');
        if (in_array($fl, ['T', 'G'], true) && $v !== null) { $p->Line($x + 130, $y + $lh, $x + 166, $y + $lh); if ($fl === 'G') $p->Line($x + 130, $y + $lh + 0.7, $x + 166, $y + $lh + 0.7); }
        $p->SetY(max($yEnd, $y + $lh));
    }
    $p->Ln($L['sp']); $p->SetFont('Helvetica', 'B', $f); $p->Cell(22, $lh, 'RUPEES:', 0, 0); $p->MultiCell(0, $lh, pdf_t(amount_words((float)$S['payable'])), 0, 'L');
    $p->SetFont('Helvetica', '', $sm - 0.5); $p->Cell(0, $sm / 2, '(Inclusive of govt. tax)', 0, 1); $p->Ln(0.5);
    $p->SetFont('Helvetica', 'I', $f); $p->MultiCell(0, $lh - 0.4, pdf_t(ipc_pay_note($S))); $p->Ln(1);
    if (!empty($S['formula'])) { $p->SetFont('Helvetica', '', $sm - 1); $p->SetTextColor(70); $p->MultiCell(0, $sm / 2 - 0.3, pdf_t($S['formula'])); $p->SetTextColor(0); $p->Ln(0.5); }
    $p->SetFont('Helvetica', '', $f); $p->Cell(0, $lh - 0.4, 'Sincerely,', 0, 1);
    $sig = function (array $labs, float $y) use ($p) { foreach ($labs as $i => $l) { $x = 16 + $i * 62; $p->Line($x, $y, $x + 50, $y); $p->SetXY($x, $y + 1); $p->SetFont('Helvetica', 'B', 8); $p->Cell(50, 4, pdf_t($l), 0, 0, 'C'); } };
    $last = 280 - 5 - $L['sig'];                       // lowest top line that keeps both signature rows on this page
    $y = max($p->GetY() + $L['sigTop'], min(232, $last));
    if ($y > $last) { $p->AddPage(); $y = 60; }        // only when even the tightest layout cannot fit
    $sig(array_slice($S['signs'], 0, 3), $y); $sig(array_slice($S['signs'], 3, 3), $y + $L['sig']);
    return $p;
}
/** R&M IPC: breakup table (Civil / External / Electrical / Plumbing - amount, tax, with tax) in the middle of the certificate. */
function pdf_ipc_breakup(TcfPdf $p, array $S, array $L): void
{
    if (empty($S['breakup'])) return; $B = $S['breakup']; $f = $L['f']; $lh = $L['lh']; $x0 = 16;
    $p->Ln($L['gap'] + 0.6); $p->SetFont('Helvetica', 'B', $f - 0.5); $y = $p->GetY();
    $p->SetXY($x0 + 12, $y); $p->Cell(70, $lh, pdf_t($B['head'][0] . ':'), 0, 0); $p->Cell(26, $lh, pdf_t($B['head'][1]), 0, 0, 'R'); $p->Cell(24, $lh, pdf_t($B['head'][2]), 0, 0, 'R'); $p->Cell(8, $lh, '', 0, 0); $p->Cell(38, $lh, pdf_t($B['head'][3]), 0, 1, 'R');
    foreach (array_merge($B['rows'], [$B['total']]) as $j => $r) { $tot = $j === count($B['rows']); $y = $p->GetY();
        if ($tot) $p->Line($x0 + 82, $y, $x0 + 178, $y);
        $p->SetFont('Helvetica', $tot ? 'B' : '', $f); $p->SetX($x0); $p->Cell(12, $lh, pdf_t($r[0]), 0, 0); $p->Cell(70, $lh, pdf_t($r[1]), 0, 0); $p->Cell(26, $lh, pdf_money($r[2]), 0, 0, 'R'); $p->Cell(24, $lh, pdf_money($r[3]), 0, 0, 'R');
        $p->SetFont('Helvetica', '', $f); $p->Cell(8, $lh, 'Rs.', 0, 0, 'R'); $p->SetFont('Helvetica', $tot ? 'B' : '', $f); $p->Cell(38, $lh, pdf_money($r[4]), 0, 1, 'R'); }
}
/** Statement of Account - A4 landscape. */
function pdf_statement(array $S): void
{
    $p = new TcfPdf('L', 'mm', 'A4'); $p->SetMargins(12, 10, 12); $p->SetAutoPageBreak(true, 14); $p->SetTitle('Statement of Account'); $p->AddPage();
    $p->SetFont('Helvetica', 'B', 11); $p->Cell(0, 5.5, 'The Citizens Foundation', 0, 1, 'C'); $p->SetFont('Helvetica', '', 9.5); $p->Cell(0, 5, pdf_t($S['project'] . '   -   Unit I.D ' . $S['unit']), 0, 1, 'C');
    $p->SetFont('Helvetica', 'B', 11); $p->Cell(0, 6, pdf_t($S['title']), 0, 1, 'C'); $p->SetFont('Helvetica', 'I', 7.5); $p->Cell(0, 4, 'Amount in PKR.', 0, 1, 'R'); $y0 = $p->GetY() + 1;
    foreach ($S['summary'] as [$a, $t, $v, $f]) { $b = in_array($f, ['T', 'G', 'H'], true); $p->SetFont('Helvetica', $b ? 'B' : '', 9); $y = $p->GetY();
        $p->Cell(9, 5.4, pdf_t($a), 0, 0); $p->Cell(118, 5.4, pdf_t($t), 0, 0); $p->Cell(36, 5.4, pdf_money($v), 0, 1, 'R');
        if (in_array($f, ['T', 'G'], true)) { $p->Line(142, $y + 5.4, 175, $y + 5.4); if ($f === 'G') $p->Line(142, $y + 6.1, 175, $y + 6.1); } }
    $yL = $p->GetY(); $p->SetY($y0);
    foreach ($S['side'] as [$k, $v]) $p->kv(196, 44, 44, $k, is_string($v) ? $v : pdf_money($v), true, 5.4);
    if ($S['pct'] !== null) $p->kv(196, 44, 44, 'Work done', number_format($S['pct'] * 100, 1) . '%', true, 5.4);
    $p->SetY(max($yL, $p->GetY()) + 5);
    if ($S['trows']) {
        $p->SetFont('Helvetica', 'B', 9); $p->Cell(0, 5.5, pdf_t($S['contractor'] . '   -   ' . $S['work']), 0, 1);
        $w = $S['tw'] ?? [17, 19, 27, 23, 19, 23, 20, 22, 21, 23, 19, 19, 21]; $p->SetFont('Helvetica', 'B', 6.8); $p->SetFillColor(232, 241, 236);
        $x0 = $p->GetX(); $y = $p->GetY();
        foreach ($S['thead'] as $i => $t) { $p->SetXY($x0 + array_sum(array_slice($w, 0, $i)), $y); $p->MultiCell($w[$i], 3.6, pdf_t($t), 0, 'C', true); }
        $p->Rect($x0, $y, array_sum($w), 11); $p->SetY($y + 11); $p->SetFont('Helvetica', '', 7.4);
        $line = function (array $r, bool $b = false) use ($p, $w) { $p->SetFont('Helvetica', $b ? 'B' : '', 7.4); foreach ($r as $i => $v) $p->Cell($w[$i], 5.4, $i > 2 ? pdf_money($v) : pdf_t($v), 'B', 0, $i > 2 ? 'R' : 'L'); $p->Ln(); };
        foreach ($S['trows'] as $r) $line($r); $line($S['ttotal'], true);
    }
    foreach ((array)($S['tables'] ?? []) as $t) { if (!$t) continue; $p->Ln(4); $need = (count($t['rows']) + 3) * 5; if ($p->GetY() + $need > $p->GetPageHeight() - 16 && $need < 150) $p->AddPage(); pdf_small_table($p, $t, 12, 7.4, 5, true); }   // P.O's, contract additions, material supplied (v2.64.0)
    $p->Ln(16); $y = $p->GetY(); if ($y > 185) { $p->AddPage(); $y = 50; }
    $p->Line(12, $y, 62, $y); $p->SetXY(12, $y + 1); $p->SetFont('Helvetica', 'B', 8.5); $p->Cell(50, 4.5, 'Prepared By', 0, 0, 'C');
    pdf_send($p, $S['file']);
}
/** A small table (title, head, rows, total) — P.O's, contract additions, material supplied. Column widths in $t['w'] (mm). */
function pdf_small_table(TcfPdf $p, array $t, float $x0, float $fs, float $lh, bool $title): void
{
    $w = $t['w']; $num = array_flip($t['num'] ?? []);
    $avail = $p->GetPageWidth() - 2 * $x0; $sw = array_sum($w); if ($sw > $avail) $w = array_map(fn($x) => $x * $avail / $sw, $w);   // fits the page
    if ($title) { $p->SetFont('Helvetica', 'B', $fs + 1); $p->SetX($x0); $p->Cell(0, $lh, pdf_t($t['title']), 0, 1); }
    $p->SetFont('Helvetica', 'B', $fs); $p->SetFillColor(232, 241, 236); $p->SetX($x0);
    foreach ($t['head'] as $i => $h) $p->Cell($w[$i], $lh, pdf_t($h), 1, 0, isset($num[$i]) ? 'R' : 'L', true);
    $p->Ln();
    foreach (array_merge($t['rows'], !empty($t['total']) ? [$t['total']] : []) as $j => $r) { $tot = $j === count($t['rows']);
        $p->SetFont('Helvetica', $tot ? 'B' : '', $fs); $p->SetX($x0);
        foreach ($r as $i => $v) { $tx = isset($num[$i]) ? pdf_money($v) : pdf_t((string)$v); $cw = $w[$i] ?? 20;
            while ($tx !== '' && $p->GetStringWidth($tx) > $cw - 1.5 && strlen($tx) > 3) $tx = substr($tx, 0, -4) . '...';   // one line per row
            $p->Cell($cw, $lh, $tx, 1, 0, isset($num[$i]) ? 'R' : 'L'); }
        $p->Ln(); }
}
