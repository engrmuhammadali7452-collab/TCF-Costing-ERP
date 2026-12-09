<?php
/**
 * v2.65.0 — SRB / PRA sales tax calculation on contractor bills (New Projects Running / Escalation / Final, R&M Running / Final).
 *  - Straight: Basic typed -> Tax = Basic x rate, Gross = Basic + Tax
 *  - Reverse:  Gross typed (tax included) -> Tax = Gross x rate / (1 + rate), Basic = Gross - Tax
 * The bill always keeps Basic in workdone_amount and the tax in tax_amount, so retention, advance, withholding tax and reports work as before.
 * A bill keeps the treatment it was saved with (authority, registration, method, rate, withheld share): later changes in Settings or
 * in the contractor list apply to new bills only. Admin approves the treatment; the PDFs of a bill wait for that approval.
 */

const ST_AUTH = ['SRB' => 'SRB - Sindh Revenue Board', 'PRA' => 'PRA - Punjab Revenue Authority', 'NA' => 'Not applicable'];
const ST_REG = ['R' => 'Registered', 'U' => 'Unregistered'];
const ST_METHOD = ['S' => 'Straight (tax added to the basic amount)', 'R' => 'Reverse (amount includes the tax)'];
const ST_CONTRACTOR_STATUS = ['SRB_R' => 'Registered with SRB', 'SRB_U' => 'Unregistered with SRB', 'PRA_R' => 'Registered with PRA', 'PRA_U' => 'Unregistered with PRA', 'NA' => 'Not applicable'];

/** Tax rate of an authority (fraction), from Settings. */
function st_rate(string $auth): float
{
    if ($auth === 'SRB') return (float)setting('st_rate_srb', '8') / 100;
    if ($auth === 'PRA') return (float)setting('st_rate_pra', '16') / 100;
    return 0.0;
}
/** Share of the sales tax TCF withholds (fraction of the tax), from Settings. PRA registered active-taxpayer companies: the company share. */
function st_wh_share(string $auth, string $reg, bool $activeCompany = false): float
{
    if ($auth === 'SRB') return (float)setting($reg === 'U' ? 'st_wh_srb_unreg' : 'st_wh_srb_reg', $reg === 'U' ? '100' : '20') / 100;
    if ($auth === 'PRA') { if ($reg !== 'U' && $activeCompany) return (float)setting('st_wh_pra_company', '0') / 100;
        return (float)setting($reg === 'U' ? 'st_wh_pra_unreg' : 'st_wh_pra_reg', '100') / 100; }
    return 0.0;
}
/** Suggested method: registered contractor -> Straight; unregistered -> Reverse (the amount is taken as tax-inclusive). */
function st_suggest(string $reg): string { return $reg === 'U' ? 'R' : 'S'; }

/** The calculation itself (2 decimals). $amount = Basic (Straight) or Gross (Reverse). */
function st_calc(string $auth, string $method, float $amount, ?float $rate = null): array
{
    $r = $rate ?? st_rate($auth);
    if ($auth === 'NA' || $r <= 0) return ['basic' => round($amount, 2), 'tax' => 0.0, 'gross' => round($amount, 2), 'rate' => 0.0, 'formula' => 'No sales tax: gross = basic = ' . number_format($amount, 2)];
    $p = rtrim(rtrim(number_format($r * 100, 4, '.', ''), '0'), '.');
    if ($method === 'R') {
        $tax = round($amount * $r / (1 + $r), 2); $basic = round($amount - $tax, 2);
        return ['basic' => $basic, 'tax' => $tax, 'gross' => round($amount, 2), 'rate' => $r,
            'formula' => 'Tax = Gross ' . number_format($amount, 2) . ' x ' . $p . '/' . rtrim(rtrim(number_format(100 + $r * 100, 4, '.', ''), '0'), '.') . ' = ' . number_format($tax, 2) . '; Basic = Gross - Tax = ' . number_format($basic, 2)];
    }
    $tax = round($amount * $r, 2);
    return ['basic' => round($amount, 2), 'tax' => $tax, 'gross' => round($amount + $tax, 2), 'rate' => $r,
        'formula' => 'Tax = Basic ' . number_format($amount, 2) . ' x ' . $p . '% = ' . number_format($tax, 2) . '; Gross = Basic + Tax = ' . number_format($amount + $tax, 2)];
}

/** Authority from the region name (Settings: st_regions_srb / _pra / _na, comma separated). '' = not known: choose on the bill. */
function st_auth_of_region(?string $region): string
{
    $rg = strtolower(trim((string)$region)); if ($rg === '') return '';
    foreach (['SRB' => 'st_regions_srb', 'PRA' => 'st_regions_pra', 'NA' => 'st_regions_na'] as $a => $k)
        foreach (explode(',', (string)setting($k, '')) as $x) if (strtolower(trim($x)) === $rg) return $a;
    return '';
}
/** The contractor's row in the Contractor List (tolerant name match). */
function st_contractor(?string $name): ?array
{
    $n = strtolower(trim(preg_replace('/\s+/', ' ', (string)$name))); if ($n === '') return null;
    $n = preg_replace('/^m\/s\.?\s*/', '', $n);
    return row('SELECT * FROM contractors WHERE LOWER(TRIM(name)) = ? LIMIT 1', [$n]) ?: null;
}

/** Table and context of a bill: $kind 'np' (bills) or 'rm' (maint_bills). */
function st_table(string $kind): string { return $kind === 'rm' ? 'maint_bills' : 'bills'; }
function st_entity(string $kind): string { return $kind === 'rm' ? 'maint_bill' : 'bill'; }
/** Bill types that carry SRB / PRA. */
function st_applies(string $kind, string $type): bool { return $kind === 'rm' ? in_array($type, ['running', 'final'], true) : in_array($type, ['running', 'escalation', 'final'], true); }
/** Does this bill use the calculation (a treatment is saved on it)? */
function st_on(?array $B): bool { return $B && !empty($B['st_auth']); }

/** Region and contractor of the project of a bill. */
function st_project_ctx(string $kind, int $pid): array
{
    if ($kind === 'rm') { $P = row('SELECT region, contractor_name FROM v_maint_projects WHERE id = ?', [$pid]) ?: []; return ['region' => (string)($P['region'] ?? ''), 'contractor' => (string)($P['contractor_name'] ?? '')]; }
    $P = row('SELECT p.contractor_name, l.value AS region FROM projects p LEFT JOIN lookups l ON l.id = p.region_id WHERE p.id = ?', [$pid]) ?: [];
    return ['region' => (string)($P['region'] ?? ''), 'contractor' => (string)($P['contractor_name'] ?? '')];
}
/** Default treatment for a bill not yet using the calculation: authority (last bill of the project, else region), registration (Contractor List), method (suggested). */
function st_defaults(string $kind, int $pid, ?array $B): array
{
    $X = st_project_ctx($kind, $pid); $pc = $kind === 'rm' ? 'maint_project_id' : 'project_id';
    $last = row('SELECT st_auth, st_reg FROM ' . st_table($kind) . " WHERE $pc = ? AND st_auth IS NOT NULL AND id <> ? ORDER BY id DESC LIMIT 1", [$pid, (int)($B['id'] ?? 0)]) ?: [];
    $auth = (string)($last['st_auth'] ?? '') ?: st_auth_of_region($X['region']);
    $C = st_contractor($X['contractor']); $cs = (string)($C['tax_status'] ?? ''); $reg = '';
    if ($cs !== '' && $cs !== 'NA') { [$ca, $cr] = explode('_', $cs); if ($auth === '' || $auth === $ca) { $auth = $auth ?: $ca; $reg = $cr; } }
    elseif ($cs === 'NA' && $auth === '') $auth = 'NA';
    if ($reg === '' && !empty($last['st_reg']) && ($last['st_auth'] ?? '') === $auth) $reg = (string)$last['st_reg'];
    return ['auth' => $auth, 'reg' => $reg, 'method' => $reg !== '' ? st_suggest($reg) : 'S', 'region' => $X['region'], 'contractor' => $X['contractor'], 'c' => $C,
        'c_status' => $cs, 'company' => !empty($C['active_company'])];
}

/** The treatment shown for a bill: saved one, else the defaults. */
function st_view(string $kind, int $pid, ?array $B): array
{
    $D = st_defaults($kind, $pid, $B);
    if (st_on($B)) {
        $amt = $B['st_method'] === 'R' && $B['st_gross'] !== null ? (float)$B['st_gross'] : (float)$B['workdone_amount'];
        $c = st_calc((string)$B['st_auth'], (string)$B['st_method'], $amt, $B['st_rate'] !== null ? (float)$B['st_rate'] : null);
        return ['on' => true, 'auth' => (string)$B['st_auth'], 'reg' => (string)$B['st_reg'], 'method' => (string)$B['st_method'], 'suggested' => (string)($B['st_suggested'] ?: st_suggest((string)$B['st_reg'])),
            'rate' => (float)$B['st_rate'], 'wh' => (float)$B['st_wh_pct'], 'amount' => $amt, 'calc' => $c, 'ok_at' => $B['st_ok_at'], 'ok_by' => $B['st_ok_by'], 'D' => $D];
    }
    return ['on' => false, 'auth' => $D['auth'], 'reg' => $D['reg'], 'method' => $D['method'], 'suggested' => $D['reg'] !== '' ? st_suggest($D['reg']) : '', 'rate' => $D['auth'] ? st_rate($D['auth']) : 0.0,
        'wh' => $D['auth'] && $D['reg'] ? st_wh_share($D['auth'], $D['reg'], $D['company']) : 0.0, 'amount' => (float)($B['workdone_amount'] ?? 0), 'calc' => null, 'ok_at' => null, 'ok_by' => null, 'D' => $D];
}
/** New bills use the calculation by default; an older bill (amount already typed, no treatment saved) keeps its old way unless switched. */
function st_default_on(?array $B): bool { return !$B || !isset($B['id']) || ((float)($B['workdone_amount'] ?? 0) == 0.0 && empty($B['payment_date'])); }
function st_pct_txt(float $f): string { return rtrim(rtrim(number_format($f * 100, 4, '.', ''), '0'), '.') . '%'; }

/**
 * Saves the treatment posted from the bill page ($_POST['st']): on (1/0), auth, reg, method, amount.
 * $stagesTicked: New Projects stages ticked on this save (their total becomes the Basic amount, so the method must be Straight).
 * Returns a message ('' = nothing changed). Never touches a paid bill unless Admin.
 */
function st_apply(string $kind, int $billId, array $in, bool $stagesTicked = false): string
{
    $tb = st_table($kind); $B = row("SELECT * FROM $tb WHERE id = ?", [$billId]); if (!$B) return '';
    if (!empty($B['payment_date']) && !is_admin()) return '';
    if (!can_edit(st_entity($kind), 'workdone_amount')) return '';
    $wasOn = st_on($B);
    if (empty($in['on'])) {   // calculation not used on this bill
        if (!$wasOn) return '';
        if (!is_admin()) return '';   // once used, only Admin can switch it off
        q("UPDATE $tb SET st_auth = NULL, st_reg = NULL, st_method = NULL, st_rate = NULL, st_gross = NULL, st_wh_pct = NULL, st_suggested = NULL, st_ok_by = NULL, st_ok_at = NULL, updated_by = ? WHERE id = ?", [uid(), $billId]);
        audit(st_entity($kind), $billId, 'update', 'sales_tax_treatment', 'on', 'off (old way: Workdone x Tax %)'); return ' Sales tax calculation switched off for this bill.';
    }
    $auth = array_key_exists((string)($in['auth'] ?? ''), ST_AUTH) ? (string)$in['auth'] : '';
    $reg = array_key_exists((string)($in['reg'] ?? ''), ST_REG) ? (string)$in['reg'] : '';
    $meth = array_key_exists((string)($in['method'] ?? ''), ST_METHOD) ? (string)$in['method'] : '';
    if ($auth === '') return ' Sales tax not applied: choose the Tax Authority.';
    if ($auth === 'NA') { $reg = $reg ?: 'R'; $meth = 'S'; }
    if ($reg === '') return ' Sales tax not applied: choose whether the contractor is Registered or Unregistered.';
    $sug = st_suggest($reg); if ($meth === '') $meth = $sug;
    $note = '';
    if ($stagesTicked && $meth === 'R') { $meth = 'S'; $note .= ' Stages are basic amounts (without tax), so the method is Straight.'; }
    $raw = trim((string)($in['amount'] ?? ''));
    $amt = $raw === '' ? null : doc_num($raw);
    if ($amt === null) $amt = $wasOn && $B['st_method'] === 'R' && $B['st_gross'] !== null ? (float)$B['st_gross'] : (float)$B['workdone_amount'];
    $D = st_defaults($kind, (int)$B[$kind === 'rm' ? 'maint_project_id' : 'project_id'], $B);
    $rate = st_rate($auth);
    if ($wasOn && $B['st_auth'] === $auth && $B['st_rate'] !== null) $rate = (float)$B['st_rate'];   // a bill keeps its rate (a later change in Settings is for new bills)
    $wh = st_wh_share($auth, $reg, $D['company']);
    if ($wasOn && $B['st_auth'] === $auth && $B['st_reg'] === $reg && $B['st_wh_pct'] !== null) $wh = (float)$B['st_wh_pct'];
    $c = st_calc($auth, $meth, $stagesTicked ? (float)$B['workdone_amount'] : (float)$amt, $rate);
    $new = ['st_auth' => $auth, 'st_reg' => $reg, 'st_method' => $meth, 'st_rate' => round($c['rate'], 5), 'st_gross' => $meth === 'R' ? $c['gross'] : null, 'st_wh_pct' => round($wh, 5), 'st_suggested' => $sug,
            'workdone_amount' => $c['basic'], 'tax_pct' => round($c['rate'], 9), 'tax_amount' => $c['tax']];
    $chg = [];
    foreach ($new as $f => $v) { $o = $B[$f];
        $same = ($o === null && $v === null) || ($o !== null && $v !== null && (is_numeric($o) && is_numeric($v) ? abs((float)$o - (float)$v) < 0.00001 : (string)$o === (string)$v));
        if (!$same) $chg[$f] = [$o, $v]; }
    if (!$chg) return $note;
    $set = implode(', ', array_map(fn($f) => "$f = ?", array_keys($new)));
    q("UPDATE $tb SET $set, st_ok_by = NULL, st_ok_at = NULL, updated_by = ? WHERE id = ?", array_merge(array_values($new), [uid(), $billId]));   // any change: approval again
    foreach ($chg as $f => [$o, $v]) audit(st_entity($kind), $billId, 'update', $f, $o, $v);
    if ($meth !== $sug && (!$wasOn || ($B['st_method'] ?? '') !== $meth)) audit(st_entity($kind), $billId, 'update', 'sales_tax_method (changed by hand)', 'suggested ' . $sug, $meth);
    if (!empty($B['st_ok_at'])) audit(st_entity($kind), $billId, 'update', 'sales_tax_approval', 'approved ' . $B['st_ok_at'], 'cleared (treatment changed)');
    if ($kind === 'rm') { $x = doc_get('rm_bill', $billId); if (!empty($x['tax_own']) || !empty($x['tax_parts'])) doc_set('rm_bill', $billId, ['tax_own' => null, 'tax_parts' => null]); }   // the IPC follows the calculation
    if ($auth === 'NA') return $note . ' Sales tax: not applicable on this bill (no SRB / PRA). Waiting for Admin approval.';
    return $note . ' Sales tax: ' . $auth . ' ' . st_pct_txt($c['rate']) . ', ' . strtolower(ST_REG[$reg]) . ', ' . ($meth === 'R' ? 'reverse' : 'straight')
        . ($stagesTicked ? ' — basic = total of the stages ticked, tax added at ' . st_pct_txt($c['rate']) : ' — basic ' . rs($c['basic'], 2) . ' + tax ' . rs($c['tax'], 2) . ' = gross ' . rs($c['gross'], 2)) . '. Waiting for Admin approval.';
}
/** Admin approves the treatment of a bill. */
function st_approve(string $kind, int $billId): bool
{
    if (!is_admin()) return false; $tb = st_table($kind);
    $B = row("SELECT id, st_auth, st_ok_at FROM $tb WHERE id = ?", [$billId]); if (!$B || empty($B['st_auth']) || !empty($B['st_ok_at'])) return false;
    q("UPDATE $tb SET st_ok_by = ?, st_ok_at = NOW() WHERE id = ?", [uid(), $billId]); audit(st_entity($kind), $billId, 'update', 'sales_tax_approval', null, 'approved'); return true;
}
/** The PDFs of a bill using the calculation wait for Admin approval (Admin can always download). */
function st_pdf_blocked(?array $B): bool { return st_on($B) && empty($B['st_ok_at']) && !is_admin(); }

/** Lines for the certificates: authority, registration, method, rate, basic, tax, gross, withheld (all information lines). */
function st_cert_lines(?array $B, string $prefix = ''): array
{
    if (!st_on($B)) return [];
    $a = (string)$B['st_auth']; $amt = $B['st_method'] === 'R' && $B['st_gross'] !== null ? (float)$B['st_gross'] : (float)$B['workdone_amount'];
    $c = st_calc($a, (string)$B['st_method'], $amt, (float)$B['st_rate']);
    if ($a === 'NA') return [['', $prefix . 'Sales tax: not applicable (this bill)', null, 'N']];
    $wh = round($c['tax'] * (float)$B['st_wh_pct'], 2);
    return [['', $prefix . 'Sales tax of this bill: ' . $a . ' ' . st_pct_txt($c['rate']) . ' - contractor ' . strtolower(ST_REG[$B['st_reg']]) . ' - ' . ($B['st_method'] === 'R' ? 'Reverse (gross includes tax)' : 'Straight (tax added)') . (empty($B['st_ok_at']) ? ' - NOT YET APPROVED' : ''), null, 'N'],
            ['', $prefix . 'Basic ' . number_format($c['basic'], 2) . ' + ' . $a . ' ' . number_format($c['tax'], 2) . ' = Gross', $c['gross'], 'N'],
            ['', $prefix . $a . ' withheld by TCF (' . st_pct_txt((float)$B['st_wh_pct']) . ' of the ' . $a . ', paid to ' . $a . ' by TCF)', $wh, 'N']];
}

/** The Sales Tax Calculation Sheet of a bill (one A4 page). */
function st_sheet_spec(string $kind, int $billId): ?array
{
    $tb = st_table($kind); $B = row("SELECT * FROM $tb WHERE id = ?", [$billId]); if (!st_on($B)) return null;
    if ($kind === 'rm') { $P = row('SELECT * FROM v_maint_projects WHERE id = ?', [$B['maint_project_id']]) ?: []; $proj = trim((string)($B['bill_campus'] ?? '')) ?: (string)($P['campus'] ?? ''); $cat = 'Repair & Maintenance (R&M)'; $con = (string)($P['contractor_name'] ?? ''); $unit = (string)(trim((string)($B['bill_unit_id'] ?? '')) ?: ($P['unit_ids'] ?? '')); }
    else { $P = row('SELECT * FROM projects WHERE id = ?', [$B['project_id']]) ?: []; $proj = (string)($P['name'] ?? ''); $cat = 'New Construction'; $con = (string)($P['contractor_name'] ?? ''); $unit = (string)($P['unit_id'] ?? ''); }
    $a = (string)$B['st_auth']; $amt = $B['st_method'] === 'R' && $B['st_gross'] !== null ? (float)$B['st_gross'] : (float)$B['workdone_amount'];
    $c = st_calc($a, (string)$B['st_method'], $amt, (float)$B['st_rate']); $wh = round($c['tax'] * (float)$B['st_wh_pct'], 2);
    $C = st_contractor($con);
    $ok = !empty($B['st_ok_at']) ? 'Approved by ' . (string)val('SELECT full_name FROM users WHERE id = ?', [(int)$B['st_ok_by']]) . ' on ' . date('d-M-y H:i', strtotime((string)$B['st_ok_at'])) : 'NOT YET APPROVED';
    $rows = [['Project category', $cat], ['Project / campus', $proj], ['Unit I.D', $unit], ['Bill', (string)$B['bill_ref'] . ($B['invoice_ref'] ? '  (Invoice ' . $B['invoice_ref'] . ')' : '')], ['Engineering Ref Code', (string)($B['erp_no'] ?? '')],
        ['Contractor', $con], ['Contractor status in the Contractor List', $C && !empty($C['tax_status']) ? ST_CONTRACTOR_STATUS[$C['tax_status']] ?? $C['tax_status'] : 'not set'],
        ['Tax authority', ST_AUTH[$a] ?? $a], ['Contractor registration (this bill)', ST_REG[$B['st_reg']] ?? ''], ['Tax rate', $a === 'NA' ? '-' : st_pct_txt($c['rate'])],
        ['Calculation method', ($B['st_method'] === 'R' ? 'Reverse - the amount includes the tax' : 'Straight - the tax is added to the basic amount') . ($B['st_method'] !== $B['st_suggested'] ? ' (changed by hand; suggested: ' . ($B['st_suggested'] === 'R' ? 'Reverse' : 'Straight') . ')' : ' (as suggested)')],
        ['Amount typed', number_format($amt, 2) . ($B['st_method'] === 'R' ? ' (gross, tax included)' : ' (basic, without tax)')]];
    $calc = [['Basic amount (without tax)', $c['basic']], ['Sales tax (' . $a . ' ' . st_pct_txt($c['rate']) . ')', $c['tax']], ['Gross amount (with tax)', $c['gross']],
        [$a . ' withheld by TCF (' . st_pct_txt((float)$B['st_wh_pct']) . ' of the tax)', $wh], [$a . ' paid to the contractor (tax less withheld)', round($c['tax'] - $wh, 2)], ['Gross amount less ' . $a . ' withheld', round($c['gross'] - $wh, 2)]];
    return ['title' => 'SALES TAX CALCULATION SHEET', 'rows' => $rows, 'calc' => $calc, 'formula' => $c['formula'], 'approval' => $ok,
        'note' => 'Sales tax is kept separate from income tax withholding and other deductions (retention, advance), which are on the Payment Certificate / Statement of Account. Amounts in PKR, 2 decimals.',
        'file' => 'Sales_Tax_Sheet_' . preg_replace('/[^A-Za-z0-9]+/', '_', $unit . '_' . $B['bill_ref'])];
}
function st_sheet_pdf(array $S): void
{
    require_once APP_DIR . '/lib/DocPdf.php';
    $p = new TcfPdf('P', 'mm', 'A4'); $p->SetMargins(18, 10, 18); $p->SetAutoPageBreak(true, 16); $p->AddPage();
    $p->SetFont('Helvetica', 'B', 12); $p->Cell(0, 7, pdf_t($S['title']), 0, 1, 'C'); $p->Ln(3);
    foreach ($S['rows'] as [$k, $v]) { $p->SetFont('Helvetica', '', 9); $p->Cell(62, 6, pdf_t($k), 'B', 0); $p->SetFont('Helvetica', 'B', 9); $p->MultiCell(0, 6, pdf_t($v), 'B', 'L'); }
    $p->Ln(5); $p->SetFont('Helvetica', 'B', 10); $p->Cell(0, 6, 'Calculation', 0, 1);
    foreach ($S['calc'] as $i => [$k, $v]) { $b = in_array($i, [2, 5], true); $p->SetFont('Helvetica', $b ? 'B' : '', 9.5); $p->Cell(120, 6.5, pdf_t($k), 'B', 0); $p->Cell(12, 6.5, 'Rs.', 'B', 0, 'R'); $p->Cell(0, 6.5, number_format((float)$v, 2), 'B', 1, 'R'); }
    $p->Ln(3); $p->SetFont('Helvetica', 'I', 8.5); $p->MultiCell(0, 4.6, pdf_t('Working: ' . $S['formula']));
    $p->Ln(2); $p->MultiCell(0, 4.6, pdf_t($S['note']));
    $p->Ln(4); $p->SetFont('Helvetica', 'B', 9.5); $p->Cell(0, 6, pdf_t('Tax treatment: ' . $S['approval']), 0, 1);
    $y = max($p->GetY() + 22, 240); foreach (['Prepared By', 'Checked By', 'Approved By'] as $i => $l) { $x = 18 + $i * 62; $p->Line($x, $y, $x + 50, $y); $p->SetXY($x, $y + 1); $p->SetFont('Helvetica', 'B', 8.5); $p->Cell(50, 4.5, $l, 0, 0, 'C'); }
    pdf_send($p, $S['file']);
}

/** The Sales tax box on the bill page (New Projects and R&M). $canEdit: Section B (NP) / Section E (R&M) and Admin. */
function st_box_html(string $kind, int $pid, ?array $B, bool $canEdit, bool $hasStages = false): string
{
    $V = st_view($kind, $pid, $B); $D = $V['D']; $on = $V['on'] || st_default_on($B); $ro = $canEdit ? '' : ' disabled';
    $amtShown = $V['on'] ? $V['amount'] : (float)($B['workdone_amount'] ?? 0);
    $h = '<fieldset id="stBox" style="margin-top:14px"><legend>Sales tax (SRB / PRA) — ' . ($kind === 'rm' ? 'R&amp;M' : 'New Construction') . ' contractor bill</legend>';
    if (!$V['on'] && !st_default_on($B)) $h .= '<p class="muted" style="font-size:12px;margin:0 0 8px">This bill was entered the old way (Workdone × Tax %). Tick the box to use the SRB / PRA calculation for it.</p>';
    $h .= '<input type="hidden" name="st[shown]" value="1"><label style="font-size:13px;display:block;margin-bottom:8px"><input type="checkbox" name="st[on]" value="1" id="stOn"' . ($on ? ' checked' : '') . ($V['on'] && !is_admin() ? ' onclick="return false"' : '') . $ro . '> Use the SRB / PRA sales tax calculation for this bill</label>';
    $opt = function (array $o, string $cur, string $blank = '') { $s = $blank !== '' ? '<option value="">' . h($blank) . '</option>' : ''; foreach ($o as $k => $l) $s .= '<option value="' . h($k) . '"' . ($k === $cur ? ' selected' : '') . '>' . h($l) . '</option>'; return $s; };
    $h .= '<div class="form-grid g4" id="stFields">';
    $h .= '<div class="fld"><label>Tax authority</label><select name="st[auth]" id="stAuth"' . $ro . '>' . $opt(ST_AUTH, $V['auth'], '— choose —') . '</select><div class="muted" style="font-size:11px">Region: ' . h($D['region'] ?: '—') . '</div></div>';
    $h .= '<div class="fld"><label>Contractor registration</label><select name="st[reg]" id="stReg"' . $ro . '>' . $opt(ST_REG, $V['reg'], '— choose —') . '</select><div class="muted" style="font-size:11px">Contractor List: ' . h($D['c_status'] ? (ST_CONTRACTOR_STATUS[$D['c_status']] ?? $D['c_status']) : 'not set') . ($D['company'] ? ' · active-taxpayer company' : '') . '</div></div>';
    $h .= '<div class="fld"><label>Calculation method</label><select name="st[method]" id="stMeth"' . $ro . '>' . $opt(ST_METHOD, $V['method']) . '</select><div class="muted" style="font-size:11px" id="stSug"></div></div>';
    $h .= '<div class="fld"><label id="stAmtL">Amount (Rs)</label><input type="text" class="mono" inputmode="decimal" name="st[amount]" id="stAmt" value="' . ($amtShown ? h(number_format($amtShown, 2)) : '') . '"' . ($canEdit && !$hasStages ? '' : ' readonly') . '>' . ($hasStages ? '<div class="muted" style="font-size:11px">= total of the stages ticked below (basic)</div>' : '') . '</div>';
    $h .= '</div><div class="form-grid g4" style="margin-top:6px"><div class="fld"><label>Tax rate</label><div class="calc mono" id="stRate"></div></div><div class="fld"><label>Basic / net amount (without tax)</label><div class="calc mono" id="stB"></div></div>'
        . '<div class="fld"><label>Sales tax amount</label><div class="calc mono" id="stT"></div></div><div class="fld"><label>Gross amount (with tax)</label><div class="calc mono" id="stG"></div></div>'
        . '<div class="fld"><label>Withheld by TCF (share of the tax)</label><div class="calc mono" id="stW"></div></div></div>';
    $h .= '<p class="muted" style="font-size:11.5px;margin:6px 0 0" id="stF"></p>';
    if ($V['on']) $h .= '<p style="font-size:12.5px;margin:8px 0 0">' . (!empty($V['ok_at']) ? '<span class="stamp stamp-moss">Tax treatment approved</span> <span class="muted">' . h((string)val('SELECT full_name FROM users WHERE id = ?', [(int)$V['ok_by']])) . ' · ' . h(date('d-M-y H:i', strtotime((string)$V['ok_at']))) . '</span>'
        : '<span class="stamp stamp-amber">Waiting for Admin approval</span> <span class="muted">— the IPC, Statement and Sales Tax Sheet PDFs can be downloaded once Admin approves.</span>') . '</p>';
    $h .= '<p class="muted" style="font-size:11.5px;margin:6px 0 0">Straight: type the basic amount, the tax is added. Reverse: type the gross amount (tax included), the tax is taken out. The ERP keeps the basic amount as the Workdone and the tax as the Tax Amount. A changed method is recorded in the Audit Log. Withholding tax and other deductions stay separate.</p>';
    $rates = ['SRB' => st_rate('SRB'), 'PRA' => st_rate('PRA'), 'NA' => 0];
    $whs = ['SRB_R' => st_wh_share('SRB', 'R'), 'SRB_U' => st_wh_share('SRB', 'U'), 'PRA_R' => st_wh_share('PRA', 'R', $D['company']), 'PRA_U' => st_wh_share('PRA', 'U'), 'NA_R' => 0, 'NA_U' => 0];
    if ($V['on']) { $rates[$V['auth']] = $V['rate']; $whs[$V['auth'] . '_' . $V['reg']] = $V['wh']; }   // the bill keeps its own rate / share
    $h .= '<script>(function(){var R=' . json_encode($rates) . ',W=' . json_encode($whs) . ',$=function(i){return document.getElementById(i)};
function n(s){var v=parseFloat(String(s).replace(/[^0-9.\-]/g,""));return isNaN(v)?0:v}function f(x){return x.toLocaleString("en-US",{minimumFractionDigits:2,maximumFractionDigits:2})}function r2(x){return Math.round(x*100)/100}
var userM=' . ($V['on'] ? 'true' : 'false') . ';$("stMeth").addEventListener("change",function(){userM=true;go()});["stAuth","stReg","stAmt","stOn"].forEach(function(i){$(i).addEventListener("input",function(){if(i==="stReg")userM=false;go()});$(i).addEventListener("change",go)});
function go(){var on=$("stOn").checked;$("stFields").style.opacity=on?1:.45;var a=$("stAuth").value,g=$("stReg").value,s=g==="U"?"R":"S";if(!userM&&g)$("stMeth").value=s;if(a==="NA")$("stMeth").value="S";var m=$("stMeth").value;
$("stSug").textContent=g?("Suggested: "+(s==="S"?"Straight":"Reverse")+(m!==s?" — changed by hand (goes to the Audit Log)":"")):"";
$("stAmtL").textContent=m==="R"?"Gross amount (Rs, tax included)":"Basic amount (Rs, without tax)";var r=R[a]||0,x=n($("stAmt").value),B,T,G;
if(!a){$("stRate").textContent="choose the authority";$("stB").textContent=$("stT").textContent=$("stG").textContent=$("stW").textContent="";$("stF").textContent="";return}
if(m==="R"){G=x;T=r2(x*r/(1+r));B=r2(G-T);$("stF").textContent=r?"Tax = Gross "+f(G)+" x "+(r*100)+"/"+(100+r*100)+" = "+f(T)+"; Basic = "+f(B):""}else{B=x;T=r2(x*r);G=r2(B+T);$("stF").textContent=r?"Tax = Basic "+f(B)+" x "+(r*100)+"% = "+f(T)+"; Gross = "+f(G):""}
var w=W[a+"_"+(g||"R")]||0;$("stRate").textContent=a==="NA"?"no sales tax":(r*100)+"%";$("stB").textContent=f(B);$("stT").textContent=f(T);$("stG").textContent=f(G);$("stW").textContent=(w*100).toFixed(2).replace(/\.?0+$/,"")+"% = "+f(r2(T*w))}go()})();</script>';
    return $h . '</fieldset>';
}
