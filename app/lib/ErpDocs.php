<?php
/**
 * v2.68.0 — Purchase Orders and Letters of Award made in the ERP.
 *  - OFM Purchase Order (New Construction): made inside the project by Naveed (Section D) + Admin, in the PO-73 layout; the material Excel is read in the browser.
 *  - Solar Purchase Order: made from the approved PR (PDF) — the PDF is read in the browser and never sent to the server; only the values are saved.
 *  - PO Register: Abbas (Section C) links the supplier's bill to its PO. The bill itself is not changed.
 *  - LOA for New Construction (Abbas) and Solar (Amanullah, Section F). The R&M LOA is not changed.
 *  - Templates (Admin): PO and LOA wording. A saved document keeps its own text, so a later template change never alters it.
 * Every document keeps its old versions (erp_doc_revisions) when it is changed after saving.
 */
declare(strict_types=1);

const ERP_DOC_TYPES = [
    'po_ofm'    => ['label' => 'OFM Purchase Order',          'short' => 'OFM PO',    'kind' => 'po',  'tpl' => 'tpl_po_ofm'],
    'po_solar'  => ['label' => 'Solar Purchase Order',        'short' => 'Solar PO',  'kind' => 'po',  'tpl' => 'tpl_po_solar'],
    'loa_nc'    => ['label' => 'Letter of Award — New Construction', 'short' => 'NC LOA', 'kind' => 'loa', 'tpl' => 'tpl_loa_nc'],
    'loa_solar' => ['label' => 'Letter of Award — Solar',     'short' => 'Solar LOA', 'kind' => 'loa', 'tpl' => 'tpl_loa_solar'],
];
const PO_MATERIALS = ['Steel', 'Cement', 'Bricks', 'Paint', 'Solar Battery', 'Solar Inverter', 'Solar Panel', 'Solar Equipment', 'Other'];

/** true once database update 068 has been run. Before that the new pages say so and nothing else changes. */
function erp_docs_ready(): bool
{
    static $ok = null;
    if ($ok === null) { try { $ok = (int)val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('erp_docs','erp_doc_revisions','po_links','data_check_marks')") === 4; } catch (Throwable $e) { $ok = false; } }
    return $ok;
}
function erp_docs_not_ready(string $title): void
{
    render_page($title, '<div class="flash warn">Run the database update first: Settings → Database updates → Run updates.</div>');
}
/** Who makes / changes each kind of document. */
function erp_doc_can_make(string $type): bool
{
    $r = role();
    if ($r === 'admin') return true;
    if ($type === 'po_ofm') return $r === 'section_d';                           // Naveed
    if ($type === 'po_solar') return $r === 'section_f';                         // v2.70.1: Solar POs — Amanullah
    if ($type === 'loa_nc') return $r === 'section_c';                           // Abbas
    if ($type === 'loa_solar') return $r === 'section_f';                        // Amanullah
    return false;
}
function po_can_link(?array $D = null): bool { return in_array(role(), ['admin', 'section_c'], true); }   // Abbas links / tags bills to POs (v2.71.0: Solar POs too)
function erp_doc_can_view(): bool { return user() !== null && role() !== 'management'; }

/* ---------------------------------------------------------------- numbers & words */
function erp_num($v): float { $n = preg_replace('/[^0-9.\-]/', '', (string)$v); return ($n === '' || $n === '-' || $n === '.') ? 0.0 : (float)$n; }
function erp_qty_txt($v): string { $v = (float)$v; return rtrim(rtrim(number_format($v, 4, '.', ','), '0'), '.'); }
/** 2873305.05 -> "Two Million Eight Hundred Seventy-Three Thousand Three Hundred Five Rupees and Five Paisa Only" */
function rupee_words(float $amount): string
{
    $amount = round(abs($amount), 2); $rs = (int)floor($amount); $ps = (int)round(($amount - $rs) * 100);
    if ($ps === 100) { $rs++; $ps = 0; }
    $w = ($rs === 0 ? 'Zero' : num_words($rs)) . ' Rupees' . ($ps > 0 ? ' and ' . num_words($ps) . ' Paisa' : '');
    return $w . ' Only';
}
function num_words(int $n): string
{
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $three = function (int $x) use ($ones, $tens): string {
        $o = [];
        if ($x >= 100) { $o[] = $ones[intdiv($x, 100)] . ' Hundred'; $x %= 100; }
        if ($x >= 20) { $o[] = $tens[intdiv($x, 10)] . ($x % 10 ? '-' . $ones[$x % 10] : ''); }
        elseif ($x > 0) $o[] = $ones[$x];
        return implode(' ', $o);
    };
    if ($n === 0) return 'Zero';
    $parts = []; $scales = [1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand'];
    foreach ($scales as $v => $name) if ($n >= $v) { $parts[] = $three(intdiv($n, $v)) . ' ' . $name; $n %= $v; }
    if ($n > 0) $parts[] = $three($n);
    return implode(' ', $parts);
}

/* ---------------------------------------------------------------- numbering */
/** Next PO number: 074-2026-Engineering (serial from Settings po_next_no; your last offline PO was 073). */
function po_next_no(): string
{
    $n = max(1, (int)setting('po_next_no', '74'));
    $used = fn(int $k) => (int)val("SELECT COUNT(*) FROM erp_docs WHERE doc_type LIKE 'po\\_%' AND doc_no LIKE ?", [sprintf('%03d-', $k) . '%']) > 0;
    while ($used($n)) $n++;
    return sprintf('%03d-%s-%s', $n, date('Y'), (string)setting('po_no_suffix', 'Engineering'));
}
function po_no_taken(string $no): void
{
    if (preg_match('/^(\d{1,4})-/', $no, $m)) { $n = (int)$m[1] + 1; if ($n > (int)setting('po_next_no', '74')) q("INSERT INTO settings (setting_key, setting_value) VALUES ('po_next_no', ?) ON DUPLICATE KEY UPDATE setting_value = ?", [(string)$n, (string)$n]); }
}
/** Next LOA number in the ERP No. pattern: year – section – LOA – serial, e.g. 2627-NC-LOA-001, 2627-SOL-LOA-001. */
function loa_next_no(string $type): string
{
    $fy = (string)setting('current_fy', '2026-27'); $yy = preg_match('/^(\d{2})(\d{2})-(\d{2})$/', $fy, $m) ? $m[2] . $m[3] : substr(date('y'), 0, 2) . date('y', strtotime('+1 year'));
    $sec = $type === 'loa_solar' ? 'SOL' : 'NC'; $pre = $yy . '-' . $sec . '-LOA-';
    $max = 0; foreach (rows('SELECT doc_no FROM erp_docs WHERE doc_type = ? AND doc_no LIKE ?', [$type, $pre . '%']) as $r) if (preg_match('/-(\d+)$/', (string)$r['doc_no'], $mm)) $max = max($max, (int)$mm[1]);
    return $pre . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}

/* ---------------------------------------------------------------- templates */
function tpl_defaults(string $key): array
{
    $poSigns = "Naveed Abbas | Manager Procurement\nMuhammad Ali | Sr. Manager Costing\nUbaid Hassan Akhtar | Vice President Engineering Department";
    switch ($key) {
        case 'tpl_po_ofm': return [
            'title' => 'PURCHASE ORDER', 'strn' => '1473264-5', 'salutation' => 'Dear Sir,', 'intro' => 'We are pleased to place order for the purchase of the following items on terms & conditions agreed.',
            'transport_note' => 'Free Delivery at Project Site.',
            'terms' => "Transportation : Charges mentioned above. Must be transported on small trucks where streets are congested, after clearance from the contact persons.\nPayment: Provision of Annexure \"C\" is mandatory for processing of Payment.\nDelivery Period: Within 02 Days after receipt of Purchase Order. Part delivery is allowed.\nSupply: All goods supplied will be subject to our quality approval and our decision with regards to acceptance will be final.\nTaxes : Income Tax is applicable as per prevailing government laws.\nWeight: Weight of mutually agreed Public Weighbridge will be applicable for payment & calculation, However TCF reserves right to crosscheck the weight of consignment at any Public weighbridge.\nContractor representative shall accompany the shipment from origin till destination.\nTCF reserve right to get the material tested from a reputed lab. The material will be rejected straightaway if found inferior or not conforming the mentioned standard. Collection of rejected material from project site is the responsibility of the supplier.",
            'signs' => $poSigns,
            'note' => "Supplier's transporter must take receiving from the following mentioned contractor with its sign & stamp on delivery challan at the time of delivery. Supplier must attach the same along with their original bill.",
            'ver' => 1];
        case 'tpl_po_solar': return [
            'title' => 'PURCHASE ORDER', 'strn' => '1473264-5', 'salutation' => 'Dear Sir,', 'intro' => 'We are pleased to place order for the purchase of the following items on terms & conditions agreed.',
            'transport_note' => 'Delivery at each campus / site as listed.',
            'terms' => "Delivery: At the campus of each line (Unit ID) unless agreed otherwise in writing.\nPayment: As per the approved Purchase Requisition; advance only against the agreed guarantee.\nWarranty: Manufacturer's warranty as per the supplier's offer; warranty cards to be handed over with the delivery.\nSupply: All goods supplied will be subject to our quality approval and our decision with regards to acceptance will be final.\nTaxes : Income Tax is applicable as per prevailing government laws.",
            'signs' => $poSigns,
            'note' => 'Supplier must take receiving from the campus / site representative with sign & stamp on the delivery challan and attach it with the original bill.',
            'ver' => 1];
        case 'tpl_loa_nc': return [
            'title' => 'LETTER OF AWARD', 'title2' => '(Engineering Department TCF)', 'subtitle' => 'Construction of TCF School Building',
            'intro' => 'We are pleased to inform you that you are being awarded the below mentioned work subject to the following terms and conditions.',
            'terms_a' => LOA_TERMS_A, 'amount_note' => 'The above-mentioned amount includes contractor profit and all taxes.', 'terms_b' => LOA_TERMS_B,
            'pay_intro' => 'All Payments shall be made as per the agreed payment stages, and shall be subjected to tax deduction as per government rules:', 'pay' => "Running bills as per the agreed payment stages of the project.\nRetention as per the contract; released after the defect liability period.\nMobilization advance (if any) recovered from the bills as per the agreed %.",
            'closing' => 'You are requested to start the physical work on site within three days of receipt of this letter. Please sign and return a copy of this letter as token of your acceptance',
            'signs' => "Manager Procurement\nSMCB\nSME/HOC\nVP Engineering", 'accept' => 'I accept all the above terms and conditions.', 'sign_line' => 'Contractor’s Signature with stamp', 'ver' => 1];
        case 'tpl_loa_solar': return [
            'title' => 'L E T T E R   O F   A W A R D', 'subtitle' => 'Solar System Installation',
            'intro' => 'We are pleased to inform you that you are being awarded the below mentioned work subject to the following terms and conditions.',
            'terms_a' => "We understand that you have inspected the Site and its surroundings, and are familiar as to the scope of work, the hydrological and climatic conditions, the form and nature of the site, the quantities and material necessary for the completion of the works, the means of access to the site and all other circumstances.\nFollowing work shall be executed as per given quotation's scope of work, specifications, TCF Standard as advised in the Tender Invitation and total cost i.e., {AMOUNT}:",
            'amount_note' => 'The above-mentioned amount includes contractor profit and all taxes.',
            'terms_b' => "Completion date of work is {DATE}.\nIt shall be your responsibility - to arrange electricity, water, temporary facilities and storage for construction purpose etc. at your own cost. Consumption charges are also to be borne by you. However, security will be the TCF responsibility.\nThe contract shall not be sub contracted to any other party/contractor.\nSite clearance shall be made by the contractor within a single day of completion of work.\nIf the progress of work is delayed due to reasons beyond the control of contractor, the contractor will notify TCF giving complete justification and the Engineering department may recommend the extension in completion time for approval.\nTCF serves the right to terminate the project(s) at any time if any issue arise, including but not limited to delays, non-compliance with contractual terms, or any other factors that may adversely affect the project's progress or quality.",
            'pay' => "50% payment could be made after issuance of LOA and receiving insurance guarantee.\nFinal payment shall be made after the successful testing & commissioning of the system.\nPayment will take 12 working days to be processed, and disbursement will be subjected to submitting of invoices and tax deduction as per government rules.",
            'closing' => "You are requested to submit the work schedule (mentioning start and completion date) within three days of receipt of this letter.\nRest of the terms & conditions as stated in your quotation remains valid.\nPlease sign and return the original copy of this letter as token of your acceptance.",
            'signs' => "Mr. M. Amanullah | Manager Projects - Solar\nMr. Mohammad Ali | Manager Costing & Budgeting\nMr. M. Shahid | Head of Construction\nMr. Ubaid Akhtar | HOD/VP (Engg)\nMr. Riaz Kamlani | COO",
            'accept' => 'I accept the above terms and conditions.', 'sign_line' => "Contractor's Signature with stamp", 'ver' => 1];
    }
    return [];
}
function tpl_get(string $key): array
{
    $d = tpl_defaults($key); $own = doc_get($key, 0);
    foreach ($own as $k => $v) if (array_key_exists($k, $d) && is_string($v) && trim($v) !== '') $d[$k] = $v;
    if (isset($own['ver'])) $d['ver'] = (int)$own['ver'];
    return $d;
}
function tpl_save(string $key, array $vals): int
{
    $d = tpl_defaults($key); $cur = tpl_get($key); $out = [];
    foreach ($d as $k => $def) { if ($k === 'ver') continue; $v = trim(str_replace("\r", '', (string)($vals[$k] ?? $cur[$k]))); $out[$k] = $v === trim((string)$def) ? '' : substr($v, 0, 12000); }
    $ver = (int)($cur['ver'] ?? 1) + 1; $out['ver'] = $ver;
    $j = json_encode(array_filter($out, fn($x) => $x !== ''), JSON_UNESCAPED_UNICODE);
    if (val('SELECT id FROM bill_docs WHERE entity = ? AND ref_id = 0', [$key])) q('UPDATE bill_docs SET data = ?, updated_by = ?, updated_at = NOW() WHERE entity = ? AND ref_id = 0', [$j, uid(), $key]);
    else q('INSERT INTO bill_docs (entity, ref_id, data, updated_by, updated_at) VALUES (?,0,?,?,NOW())', [$key, $j, uid()]);
    audit('template', 0, 'update', $key, null, 'version ' . $ver);
    return $ver;
}
function erp_lines(string $t): array { return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $t)), fn($x) => $x !== '')); }
/** "Name | Title" lines -> [[name, title], ...] */
function erp_signs(string $t): array { return array_map(function ($l) { $p = array_map('trim', explode('|', $l, 2)); return [$p[0], $p[1] ?? '']; }, erp_lines($t)); }

/* ---------------------------------------------------------------- documents */
function erp_doc(int $id): ?array { $r = row('SELECT * FROM erp_docs WHERE id = ?', [$id]); if ($r) { $r['d'] = json_decode((string)$r['data'], true) ?: []; } return $r; }
/** Save a new document or a change. A change after saving keeps the old one as a revision. Returns the id. */
function erp_doc_save(?array $cur, string $type, array $f, array $data): int
{
    $j = json_encode($data, JSON_UNESCAPED_UNICODE);
    $cols = ['doc_no' => $f['doc_no'], 'doc_date' => $f['doc_date'] ?: null, 'project_id' => $f['project_id'] ?? null, 'pr_no' => $f['pr_no'] ?? null, 'party' => $f['party'] ?? null,
             'amount' => round((float)$f['amount'], 2), 'budget_class' => $f['budget_class'] ?? null, 'material' => $f['material'] ?? null, 'tpl_ver' => $f['tpl_ver'] ?? null];
    if (!$cur) {
        q('INSERT INTO erp_docs (doc_type, doc_no, rev, doc_date, project_id, pr_no, party, amount, budget_class, material, tpl_ver, data, created_by, created_at) VALUES (?,?,0,?,?,?,?,?,?,?,?,?,?,NOW())',
          [$type, $cols['doc_no'], $cols['doc_date'], $cols['project_id'], $cols['pr_no'], $cols['party'], $cols['amount'], $cols['budget_class'], $cols['material'], $cols['tpl_ver'], $j, uid()]);
        $id = (int)db()->lastInsertId();
        audit('erp_doc', $id, 'create', $type, null, $cols['doc_no'] . ' · ' . number_format($cols['amount'], 2));
        return $id;
    }
    $id = (int)$cur['id'];
    $same = $cur['data'] === $j && (string)$cur['doc_no'] === (string)$cols['doc_no'] && abs((float)$cur['amount'] - $cols['amount']) < 0.005 && (string)$cur['party'] === (string)$cols['party'] && (string)$cur['doc_date'] === (string)$cols['doc_date'] && (string)($cur['budget_class'] ?? '') === (string)($cols['budget_class'] ?? '');
    if ($same) return $id;
    q('INSERT INTO erp_doc_revisions (doc_id, rev, doc_no, amount, data, saved_by, saved_at) VALUES (?,?,?,?,?,?,NOW())', [$id, (int)$cur['rev'], $cur['doc_no'], $cur['amount'], $cur['data'], uid()]);
    q('UPDATE erp_docs SET doc_no = ?, rev = rev + 1, doc_date = ?, project_id = ?, pr_no = ?, party = ?, amount = ?, budget_class = ?, material = ?, data = ?, updated_by = ?, updated_at = NOW() WHERE id = ?',
      [$cols['doc_no'], $cols['doc_date'], $cols['project_id'], $cols['pr_no'], $cols['party'], $cols['amount'], $cols['budget_class'], $cols['material'], $j, uid(), $id]);
    audit('erp_doc', $id, 'update', 'revision', 'Rev ' . (int)$cur['rev'] . ' · ' . number_format((float)$cur['amount'], 2), 'Rev ' . ((int)$cur['rev'] + 1) . ' · ' . number_format($cols['amount'], 2));
    return $id;
}
function erp_doc_no_label(array $d): string { return $d['doc_no'] . ((int)$d['rev'] > 0 ? ' · Rev ' . (int)$d['rev'] : ''); }

/* ---------------------------------------------------------------- POs */
function po_total(array $lines, float $transport = 0.0): float { $t = 0.0; foreach ($lines as $l) if (empty($l['rm'])) $t += round(erp_num($l['qty'] ?? 0) * erp_num($l['rate'] ?? 0), 2); return round($t + $transport, 2); }
/** Lines sent by the PO form: desc[], material[], unit[], qty[], rate[], unit_id[], campus[] */
function po_lines_from_post(): array
{
    $out = []; $D = (array)($_POST['ln_desc'] ?? []);
    foreach ($D as $i => $desc) {
        $desc = trim(str_replace("\r", '', (string)$desc)); $qty = erp_num($_POST['ln_qty'][$i] ?? ''); $rate = erp_num($_POST['ln_rate'][$i] ?? '');
        if ($desc === '' && $qty == 0.0 && $rate == 0.0) continue;
        $ln = ['desc' => substr($desc, 0, 600), 'material' => substr(trim((string)($_POST['ln_material'][$i] ?? '')), 0, 60), 'unit' => substr(trim((string)($_POST['ln_unit'][$i] ?? '')), 0, 20),
                  'qty' => $qty, 'rate' => $rate, 'unit_id' => substr(preg_replace('/[^0-9\/ ,&]/', '', (string)($_POST['ln_unit_id'][$i] ?? '')), 0, 40), 'campus' => substr(trim((string)($_POST['ln_campus'][$i] ?? '')), 0, 200)];
        // v2.70.0: the line's own key (stays the same in every revision), the quantity read from the PR, and "removed" (kept, struck out)
        $k = preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['ln_k'][$i] ?? '')); if ($k !== '') $ln['k'] = substr($k, 0, 20);
        $pq = trim((string)($_POST['ln_prq'][$i] ?? '')); if ($pq !== '') $ln['prq'] = erp_num($pq);
        if ((string)($_POST['ln_rm'][$i] ?? '') === '1') $ln['rm'] = 1;
        $out[] = $ln;
    }
    $out = po_assign_keys($out);
    return $out;
}
function po_materials(array $lines): string { $m = []; foreach ($lines as $l) { if (!empty($l['rm'])) continue; $x = trim((string)($l['material'] ?? '')); if ($x !== '') $m[$x] = 1; } return implode(', ', array_keys($m)); }
/** The bills linked to a PO, with their dates. */
function po_links(int $docId): array
{
    $out = [];
    foreach (rows('SELECT * FROM po_links WHERE doc_id = ? ORDER BY id', [$docId]) as $l) {
        $b = null;
        if ($l['bill_src'] === 'np') $b = row("SELECT b.id, b.bill_type, b.bill_ref, b.erp_no, b.supplier_name, b.invoice_ref, b.invoice_date, b.ho_receiving_date, b.submission_date, b.payment_date, b.total_amount, p.name pname, p.unit_id, b.project_id, b.handover_date, b.scan_id, b.stage, b.amount_paid FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.id = ?", [$l['bill_id']]);
        elseif ($l['bill_src'] === 'sp') $b = row("SELECT b.id, b.bill_type, b.bill_ref, b.erp_no, b.supplier_name, b.invoice_ref, b.invoice_date, b.ho_receiving_date, b.submission_date, b.payment_date, b.workdone_amount total_amount, s.name pname, s.unit_id, b.solar_project_id project_id, b.handover_date, b.scan_id, b.stage, b.amount_paid, b.adv_deduction, b.net_payable FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id WHERE b.id = ?", [$l['bill_id']]);
        $out[] = $l + ['b' => $b];
    }
    return $out;
}
/** Status of a PO from its linked bills. [key, label, colour] */
const PO_ST = ['open' => ['Open — no bill yet', '#8a4b00'], 'received' => ['Bill received', '#1F4E79'], 'finance' => ['Submitted to Finance', '#1F4E79'],
               'part' => ['Partly billed — still open', '#8a4b00'], 'paid' => ['Billed & paid', '#145440'], 'closed' => ['Closed', '#145440'], 'cancelled' => ['Cancelled', '#86918B']];
function po_status(array $d, array $links): array
{
    $billed = 0.0; $paid = 0.0; $any = false; $allSub = true; $allPaid = true;
    foreach ($links as $l) { if (!$l['b']) continue; $any = true; $billed += (float)$l['amount'];
        if (!empty($l['b']['payment_date'])) $paid += (float)$l['amount']; else $allPaid = false;
        if (empty($l['b']['submission_date']) && empty($l['b']['payment_date'])) $allSub = false; }
    $amt = (float)$d['amount']; $open = max(0.0, $amt - $billed);
    if ($d['status'] === 'cancelled') $st = 'cancelled';
    elseif ($d['status'] === 'closed') $st = 'closed';
    elseif (!$any) $st = 'open';
    elseif (!$allSub) $st = 'received';
    elseif (!$allPaid) $st = 'finance';
    elseif ($open > 1) $st = 'part';
    else $st = 'paid';
    if (in_array($st, ['closed', 'cancelled'], true)) $open = 0.0;
    // v2.72.0: every PO item billed for less than the PO (invoices lower than the PO rates) -> nothing is left open; the difference is a saving
    $saving = 0.0;
    if ($any && $open > 1 && !in_array($st, ['closed', 'cancelled'], true) && function_exists('po_lines_ready') && po_lines_ready()) {
        $dd = $d['d'] ?? (json_decode((string)($d['data'] ?? ''), true) ?: []); $DD = ['id' => $d['id'], 'd' => $dd];
        $AL = po_alloc((int)$d['id']); $all = (bool)po_bill_lines_of($DD);
        foreach (po_bill_lines_of($DD) as $k => $ln) if ((float)($AL[$k]['qty'] ?? 0) < erp_num($ln['qty']) - 0.00001) { $all = false; break; }
        if ($all) { $saving = $open; $open = 0.0; if ($st === 'part') $st = 'paid'; }
    }
    return ['st' => $st, 'billed' => $billed, 'paid' => $paid, 'open' => $open, 'n' => count($links), 'saving' => $saving, 'over' => max(0.0, $billed - $amt)];
}
/** Bills Abbas can link to this PO: the project's OFM / material bills (OFM PO) or solar bills (Solar PO), not yet linked to it. */
function po_bill_candidates(array $d): array
{
    $taken = []; foreach (rows('SELECT bill_src, bill_id FROM po_links WHERE doc_id = ?', [$d['id']]) as $t) $taken[$t['bill_src'] . $t['bill_id']] = 1;
    $out = [];
    if ($d['doc_type'] === 'po_ofm' && $d['project_id']) {
        foreach (rows("SELECT b.id, b.bill_ref, b.erp_no, b.bill_type, b.supplier_name, b.invoice_ref, b.total_amount, b.workdone_amount FROM bills b WHERE b.project_id = ? AND b.bill_type IN ('ofm','material') ORDER BY b.id DESC", [$d['project_id']]) as $b)
            if (!isset($taken['np' . $b['id']])) $out['np:' . $b['id']] = [$b['bill_ref'] . ' · ' . ($b['erp_no'] ?: '') . ' · ' . ($b['supplier_name'] ?: '') . ' · Rs ' . number_format((float)$b['workdone_amount']), (float)$b['workdone_amount']];
    } else {
        foreach (rows("SELECT b.id, b.bill_ref, b.erp_no, b.supplier_name, b.workdone_amount, s.name pname FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id ORDER BY b.id DESC LIMIT 300") as $b)
            if (!isset($taken['sp' . $b['id']])) $out['sp:' . $b['id']] = [$b['pname'] . ' · ' . $b['bill_ref'] . ' · ' . ($b['erp_no'] ?: '') . ' · ' . ($b['supplier_name'] ?: '') . ' · Rs ' . number_format((float)$b['workdone_amount']), (float)$b['workdone_amount']];
        foreach (rows("SELECT b.id, b.bill_ref, b.erp_no, b.supplier_name, b.workdone_amount, p.name pname FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.bill_type IN ('solar','solar_final') ORDER BY b.id DESC LIMIT 300") as $b)
            if (!isset($taken['np' . $b['id']])) $out['np:' . $b['id']] = [$b['pname'] . ' · ' . $b['bill_ref'] . ' · ' . ($b['erp_no'] ?: '') . ' · ' . ($b['supplier_name'] ?: '') . ' · Rs ' . number_format((float)$b['workdone_amount']), (float)$b['workdone_amount']];
    }
    return $out;
}
/** All POs with their position, for the register and the dashboards. */
function po_register_rows(?string $type = null): array
{
    if (!erp_docs_ready()) return [];
    $w = $type ? " AND d.doc_type = '" . ($type === 'po_solar' ? 'po_solar' : 'po_ofm') . "'" : " AND d.doc_type IN ('po_ofm','po_solar')";
    $out = [];
    foreach (rows("SELECT d.*, p.name pname, p.unit_id punit FROM erp_docs d LEFT JOIN projects p ON p.id = d.project_id WHERE 1 = 1 $w ORDER BY d.id DESC") as $d) {
        $d['d'] = json_decode((string)$d['data'], true) ?: []; $L = po_links((int)$d['id']); $d['links'] = $L; $d['pos'] = po_status($d, $L); $out[] = $d;
    }
    return $out;
}
/** Committed money on open POs (PO amount − billed), by CAPEX / OPEX. */
function po_committed(): array
{
    $c = ['CAPEX' => 0.0, 'OPEX' => 0.0, 'n' => 0];
    foreach (po_register_rows() as $d) if ($d['pos']['open'] > 0.5) { $c[$d['budget_class'] === 'OPEX' ? 'OPEX' : 'CAPEX'] += $d['pos']['open']; $c['n']++; }
    return $c;
}

/* ---------------------------------------------------------------- OFM material of New Construction bills */
/** Material of a New Construction OFM bill: from the PO it is linked to, else from the supplier name / quantity in tons. */
function np_ofm_material(array $b, array $poMat = []): string
{
    if (!empty($poMat[(int)$b['id']])) return $poMat[(int)$b['id']];
    $s = strtolower((string)($b['supplier_name'] ?? ''));
    foreach (['paint' => 'Paint', 'cement' => 'Cement', 'brick' => 'Bricks', 'solar' => 'Solar Equipment', 'steel' => 'Steel'] as $k => $m) if (strpos($s, $k) !== false) return $m;
    if ((float)($b['qty_mt'] ?? 0) > 0) return 'Steel';
    return 'Other';
}

/* ---------------------------------------------------------------- PDF */
function pdf_po(array $D): void
{
    require_once APP_DIR . '/lib/DocPdf.php';
    $d = $D['d']; $p = new TcfPdf('P', 'mm', 'A4'); $p->SetMargins(14, 10, 14); $p->SetAutoPageBreak(true, 16); $p->SetTitle(pdf_t('Purchase Order ' . $D['doc_no'])); $p->AddPage();
    $W = 182.0; $L = 14.0;
    $p->SetFont('Helvetica', '', 8); $p->Cell($W, 4, pdf_t('TCF STRN & NTN: ' . ($d['strn'] ?? '')), 0, 1, 'R');
    $p->SetFont('Helvetica', 'B', 13); $p->Cell($W, 7, pdf_t($d['title'] ?? 'PURCHASE ORDER'), 0, 1, 'C'); $p->Ln(1);
    $y0 = $p->GetY(); $p->SetFont('Helvetica', '', 8.5);
    $left = [['M/S :', $d['supplier'] ?? ''], ['Address:', $d['address'] ?? ''], ['Contact Person:', $d['contact'] ?? ''], ['Cell #', $d['cell'] ?? ''], ['E-Mail :', $d['email'] ?? '']];
    $right = [['PO Number:', erp_doc_no_label($D)], ['PO Dated:', $D['doc_date'] ? date('d-m-Y', strtotime((string)$D['doc_date'])) : ''], ['Supplier Offer:', $d['offer'] ?? ''], ['Project Name:', $d['project_name'] ?? ''], ['Project ID:', $d['project_ids'] ?? '']];
    if ($D['doc_type'] === 'po_solar') $right[] = ['PR No.:', ($D['pr_no'] ?? '') . (!empty($d['pr_date']) ? ' (' . $d['pr_date'] . ')' : '')];
    foreach ($left as [$k, $v]) { $p->SetX($L); $p->SetFont('Helvetica', 'B', 8.5); $p->Cell(26, 4.6, pdf_t($k), 0, 0); $p->SetFont('Helvetica', $k === 'M/S :' ? 'B' : '', 8.5); $p->MultiCell(68, 4.6, pdf_t($v), 0, 'L'); }
    $yl = $p->GetY(); $p->SetY($y0);
    foreach ($right as [$k, $v]) { $p->SetX($L + 98); $p->SetFont('Helvetica', 'B', 8.5); $p->Cell(26, 4.6, pdf_t($k), 0, 0); $p->SetFont('Helvetica', '', 8.5); $p->MultiCell($W - 98 - 26, 4.6, pdf_t($v), 0, 'L'); }
    $p->SetY(max($yl, $p->GetY()) + 3);
    $p->SetFont('Helvetica', '', 9); $p->Cell($W, 5, pdf_t($d['salutation'] ?? 'Dear Sir,'), 0, 1); $p->MultiCell($W, 4.6, pdf_t($d['intro'] ?? ''), 0, 'L'); $p->Ln(2);
    $solar = $D['doc_type'] === 'po_solar';
    $cw = $solar ? [9, 79, 16, 12, 12, 24, 30] : [10, 92, 14, 18, 20, 28]; $hd = $solar ? ['S#', 'Item Description', 'Unit ID', 'Unit', 'Qty', 'Rate PKR', 'Amount (Rs)'] : ['S#', 'Item Description', 'Unit', 'Qty', 'Rate PKR', 'Amount (Rs)'];
    $p->SetFont('Helvetica', 'B', 8.5); $p->SetFillColor(234, 241, 236); foreach ($hd as $i => $h) $p->Cell($cw[$i], 6, $h, 1, 0, 'C', true); $p->Ln();
    $p->SetFont('Helvetica', '', 8.3); $qt = 0.0; $tot = 0.0;
    foreach (array_values(array_filter(($d['lines'] ?? []), fn($l) => empty($l['rm']))) as $i => $l) {   // v2.70.0: removed lines are not printed
        $amt = round(erp_num($l['qty']) * erp_num($l['rate']), 2); $tot += $amt; $qt += erp_num($l['qty']);
        $desc = (string)$l['desc'] . (trim((string)($l['campus'] ?? '')) !== '' && strpos((string)$l['desc'], (string)$l['campus']) === false ? "\n" . $l['campus'] : '');
        $h = max(5.2, pdf_nlines($p, $cw[1] - 1.2, $desc) * 4.0 + 1.2);
        if ($p->GetY() + $h > $p->GetPageHeight() - 22) { $p->AddPage(); $p->SetFont('Helvetica', 'B', 8.5); foreach ($hd as $k => $hh) $p->Cell($cw[$k], 6, $hh, 1, 0, 'C', true); $p->Ln(); $p->SetFont('Helvetica', '', 8.3); }
        $y = $p->GetY(); $x = $L; $vals = $solar ? [(string)($i + 1), null, (string)($l['unit_id'] ?? ''), (string)$l['unit'], erp_qty_txt($l['qty']), number_format(erp_num($l['rate']), 2), number_format($amt, 2)]
                                              : [(string)($i + 1), null, (string)$l['unit'], erp_qty_txt($l['qty']), number_format(erp_num($l['rate']), 2), number_format($amt, 2)];
        foreach ($vals as $k => $v) { $p->Rect($x, $y, $cw[$k], $h);
            if ($v === null) { $p->SetXY($x + 0.6, $y + 0.6); $p->MultiCell($cw[$k] - 1.2, 4.0, pdf_t($desc), 0, 'L'); }
            else { $p->SetXY($x, $y); $p->Cell($cw[$k], $h, pdf_t($v), 0, 0, $k === 0 || ($solar && $k <= 3) || (!$solar && $k === 2) ? 'C' : 'R'); }
            $x += $cw[$k]; }
        $p->SetXY($L, $y + $h);
    }
    $tr = erp_num($d['transport'] ?? 0); $grand = $tot + $tr; $wl = array_sum($cw) - end($cw);
    $p->SetFont('Helvetica', 'B', 8.5);
    $p->Cell($wl - ($solar ? 36 : 38), 5.6, pdf_t('Total Quantity' . (!empty($d['qty_label']) ? ' ' . $d['qty_label'] : '')), 1, 0, 'R'); $p->Cell($solar ? 36 : 38, 5.6, erp_qty_txt($qt), 1, 0, 'C'); $p->Cell(end($cw), 5.6, number_format($tot, 2), 1, 1, 'R');
    $p->SetFont('Helvetica', '', 8.5); $p->Cell($wl, 5.6, pdf_t('Transportation Charges (PKR): ' . ($d['transport_note'] ?? '')), 1, 0, 'L'); $p->Cell(end($cw), 5.6, number_format($tr, 2), 1, 1, 'R');
    $p->SetFont('Helvetica', 'B', 9); $p->Cell($wl, 6, pdf_t('Total Amount of Order Including Transport & GST (PKR)'), 1, 0, 'L'); $p->Cell(end($cw), 6, number_format($grand, 2), 1, 1, 'R');
    $p->SetFont('Helvetica', 'I', 8.5); $p->MultiCell($W, 5, pdf_t(rupee_words($grand)), 1, 'L'); $p->Ln(3);
    $p->SetFont('Helvetica', 'B', 9); $p->Cell($W, 5, 'TERMS AND CONDITIONS:', 0, 1); $p->SetFont('Helvetica', '', 8.2);
    foreach (erp_lines((string)($d['terms'] ?? '')) as $t) { if ($p->GetY() > $p->GetPageHeight() - 30) $p->AddPage(); $p->MultiCell($W, 4.1, pdf_t($t), 0, 'L'); $p->Ln(0.6); }
    $S = erp_signs((string)($d['signs'] ?? '')); if ($p->GetY() + 26 > $p->GetPageHeight() - 16) $p->AddPage();
    $p->Ln(13); $y = $p->GetY(); $n = max(1, count($S)); $sw = $W / $n;
    foreach ($S as $i => [$nm, $tt]) { $x = $L + $i * $sw; $p->Line($x + 6, $y, $x + $sw - 6, $y); $p->SetXY($x, $y + 1); $p->SetFont('Helvetica', 'B', 8.3); $p->Cell($sw, 4, pdf_t($nm), 0, 2, 'C'); $p->SetFont('Helvetica', '', 7.8); $p->MultiCell($sw, 3.6, pdf_t($tt), 0, 'C'); }
    $p->SetY($y + 12);
    if (trim((string)($d['note'] ?? '')) !== '') { $p->SetFont('Helvetica', 'B', 8); $p->MultiCell($W, 4, pdf_t('Note: ' . $d['note']), 0, 'L'); $p->Ln(1); }
    $p->SetFont('Helvetica', '', 8.3);
    foreach ([['Mobilized Contractor at Site:', $d['site_contractor'] ?? ''], ['Contact Persons for receipt of delivery:', $d['site_contacts'] ?? ''], ['Project Site Address/Site Location:', $d['site_address'] ?? '']] as [$k, $v]) {
        if (trim((string)$v) === '') continue; $p->SetFont('Helvetica', 'B', 8.3); $p->Cell(58, 4.6, pdf_t($k), 1, 0); $p->SetFont('Helvetica', '', 8.3); $p->MultiCell($W - 58, 4.6, pdf_t($v), 1, 'L'); }
    pdf_send($p, 'PO_' . $D['doc_no'] . ((int)$D['rev'] ? '_Rev' . (int)$D['rev'] : ''));
}

/** Solar LOA — letter in the layout of the Hasnain Techno LOA. */
function pdf_loa_solar(array $D): void
{
    require_once APP_DIR . '/lib/DocPdf.php';
    $d = $D['d']; $p = new TcfPdf('P', 'mm', 'A4'); $p->SetMargins(16, 10, 16); $p->SetAutoPageBreak(true, 18); $p->SetTitle(pdf_t('Letter of Award ' . $D['doc_no'])); $p->AddPage(); $W = 178.0; $L = 16.0;
    $p->SetFont('Helvetica', '', 9.5);
    $p->Cell($W / 2, 5, pdf_t('Date: ' . ($D['doc_date'] ? date('jS M, Y', strtotime((string)$D['doc_date'])) : '')), 0, 0); $p->Cell($W / 2, 5, pdf_t('LOA No.: ' . erp_doc_no_label($D)), 0, 1, 'R'); $p->Ln(3);
    $p->SetFont('Helvetica', 'B', 10); $p->Cell($W, 5, pdf_t('M/s. ' . ($d['contractor'] ?? '')), 0, 1); $p->Ln(3);
    $p->SetFont('Helvetica', 'B', 14); $p->Cell($W, 7, pdf_t($d['title'] ?? ''), 0, 1, 'C'); $p->SetFont('Helvetica', 'B', 11); $p->Cell($W, 6, pdf_t($d['subtitle'] ?? ''), 0, 1, 'C'); $p->Ln(3);
    $p->SetFont('Helvetica', '', 9.5); $p->Cell($W, 5, pdf_t('Dear ' . (trim((string)($d['dear'] ?? '')) ?: 'Sir') . ','), 0, 1); $p->Ln(1); $p->MultiCell($W, 4.8, pdf_t($d['intro'] ?? ''), 0, 'L'); $p->Ln(2);
    $tot = loa_solar_total($d); $amtTxt = 'Rs. ' . number_format($tot) . '/- (' . rupee_words($tot) . ')'; $cd = !empty($d['completion_date']) ? date('jS M, Y', strtotime((string)$d['completion_date'])) : '__________';
    $n = 0; $num = function (array $items) use ($p, &$n, $W, $L, $amtTxt, $cd) { foreach ($items as $t) { $n++; $t = str_replace(['{AMOUNT}', '{DATE}'], [$amtTxt, $cd], $t); $p->SetX($L); $p->Cell(8, 4.8, $n . '.', 0, 0); $p->MultiCell($W - 8, 4.8, pdf_t($t), 0, 'J'); $p->Ln(1); } };
    $num(erp_lines((string)($d['terms_a'] ?? '')));
    $p->Ln(1); $p->SetFont('Helvetica', 'B', 10); $p->Cell($W, 6, 'Award Summary', 0, 1, 'C');
    $cw = [8, 26, 48, 20, 13, 23, 22, 18]; $hd = ['S#', 'Work/Action', 'Campus', 'Area', 'kW', 'Awarded Amount', 'Price/kW', 'Completion'];
    $p->SetFont('Helvetica', 'B', 7.8); $p->SetFillColor(234, 241, 236); foreach ($hd as $i => $h) $p->Cell($cw[$i], 6, pdf_t($h), 1, 0, 'C', true); $p->Ln(); $p->SetFont('Helvetica', '', 7.8);
    foreach (($d['rows'] ?? []) as $i => $r) {
        $kw = erp_num($r['kw'] ?? 0); $am = erp_num($r['amount'] ?? 0);
        $vals = [(string)($i + 1), (string)$r['work'], (string)$r['campus'], (string)$r['area'], $kw ? erp_qty_txt($kw) : '', $am ? 'Rs. ' . number_format($am) . '/-' : '', $kw && $am ? 'Rs. ' . number_format($am / $kw) . '/-' : '', !empty($r['completion']) ? date('jS M\'y', strtotime((string)$r['completion'])) : $cd];
        $h = 5.0; foreach ([1, 2, 3] as $k) $h = max($h, pdf_nlines($p, $cw[$k] - 1, $vals[$k]) * 3.8 + 1.4);
        if ($p->GetY() + $h > $p->GetPageHeight() - 22) $p->AddPage();
        $y = $p->GetY(); $x = $L; foreach ($vals as $k => $v) { $p->Rect($x, $y, $cw[$k], $h); $p->SetXY($x + 0.5, $y + 0.7); $p->MultiCell($cw[$k] - 1, 3.8, pdf_t($v), 0, in_array($k, [1, 2, 3], true) ? 'L' : 'C'); $x += $cw[$k]; } $p->SetXY($L, $y + $h);
    }
    $p->SetFont('Helvetica', 'B', 8); $p->Cell($cw[0] + $cw[1] + $cw[2] + $cw[3] + $cw[4], 5.6, 'Total Amount', 1, 0, 'R'); $p->Cell($cw[5] + $cw[6] + $cw[7], 5.6, 'Rs. ' . number_format($tot) . '/-', 1, 1, 'C');
    $p->Ln(2); $p->SetFont('Helvetica', '', 9.5); $p->MultiCell($W, 4.8, pdf_t($d['amount_note'] ?? ''), 0, 'L'); $p->Ln(1);
    $num(erp_lines((string)($d['terms_b'] ?? '')));
    if ($p->GetY() > $p->GetPageHeight() - 60) $p->AddPage();
    $p->Ln(1); $p->SetFont('Helvetica', 'B', 9.5); $p->Cell($W, 5, 'MODE OF PAYMENTS:', 0, 1); $p->SetFont('Helvetica', '', 9.5);
    foreach (erp_lines((string)($d['pay'] ?? '')) as $t) { $p->MultiCell($W, 4.8, pdf_t($t), 0, 'L'); $p->Ln(1); }
    $p->Ln(1); foreach (erp_lines((string)($d['closing'] ?? '')) as $t) { $p->MultiCell($W, 4.8, pdf_t($t), 0, 'L'); $p->Ln(1); }
    $S = erp_signs((string)($d['signs'] ?? '')); $rowsS = array_chunk($S, 3); if ($p->GetY() + count($rowsS) * 26 + 30 > $p->GetPageHeight() - 18) $p->AddPage();
    foreach ($rowsS as $rw) { $p->Ln(16); $y = $p->GetY(); $sw = $W / count($rw);
        foreach ($rw as $i => [$nm, $tt]) { $x = $L + $i * $sw; $p->Line($x + 5, $y, $x + $sw - 5, $y); $p->SetXY($x, $y + 1); $p->SetFont('Helvetica', 'B', 8.5); $p->Cell($sw, 4, pdf_t($nm), 0, 2, 'C'); $p->SetFont('Helvetica', '', 8); $p->Cell($sw, 4, pdf_t($tt), 0, 0, 'C'); }
        $p->SetY($y + 9); }
    $p->Ln(6); $p->SetFont('Helvetica', '', 9.5); $p->Cell($W, 5, pdf_t($d['accept'] ?? ''), 0, 1); $p->Ln(14); $p->Line($L, $p->GetY(), $L + 70, $p->GetY()); $p->Ln(1); $p->Cell(70, 5, pdf_t($d['sign_line'] ?? ''), 0, 1, 'C');
    pdf_send($p, 'LOA_' . $D['doc_no'] . ((int)$D['rev'] ? '_Rev' . (int)$D['rev'] : ''));
}
/** Lines a MultiCell of width $w needs for $txt with the current font (word wrap the way FPDF does it). */
function pdf_nlines(FPDF $p, float $w, string $txt): int
{
    $max = $w - 2 * 1.0 - 0.01; $n = 0;
    foreach (explode("\n", pdf_t($txt)) as $line) {
        $cur = ''; $n++;
        foreach (preg_split('/ +/', $line) as $word) { $try = $cur === '' ? $word : $cur . ' ' . $word;
            if ($p->GetStringWidth($try) <= $max) { $cur = $try; continue; }
            if ($cur !== '') { $n++; $cur = $word; } else $cur = $word;
            while ($p->GetStringWidth($cur) > $max && strlen($cur) > 1) { $k = strlen($cur); while ($k > 1 && $p->GetStringWidth(substr($cur, 0, $k)) > $max) $k--; $cur = substr($cur, $k); $n++; } }
    }
    return max(1, $n);
}
function loa_solar_total(array $d): float { $t = 0.0; foreach (($d['rows'] ?? []) as $r) $t += erp_num($r['amount'] ?? 0); return round($t, 2); }

/* ---------------------------------------------------------------- New Construction LOA (uses the R&M LOA layout) */
/** Starting values of an NC LOA from the project. $part: services | material */
function nc_loa_auto(array $P, string $part): array
{
    $t = tpl_get('tpl_loa_nc');
    $lk = fn($id) => $id ? (string)val('SELECT value FROM lookups WHERE id = ?', [$id]) : '';
    $amount = $part === 'material' ? (float)($P['award_material'] ?? 0) : (float)($P['award_building'] ?? 0) + (float)($P['award_tax'] ?? 0);
    $con = $part === 'material' ? ((string)($P['supplier_name'] ?? '') ?: (string)($P['contractor_name'] ?? '')) : (string)($P['contractor_name'] ?? '');
    $region = $lk($P['region_id'] ?? null);
    $loaNo = $part === 'material' ? trim((string)($P['loa_no_material'] ?? '')) : trim((string)($P['loa_no_services'] ?? ''));
    $v = [
        'part' => $part, 'title' => $t['title'], 'title2' => $t['title2'], 'subtitle' => $t['subtitle'] . ($part === 'material' ? ' — Material Supply' : ''),
        'sme_name' => '', 'apm_name' => '', 'region_title' => $region === '' ? '' : (stripos($region, 'region') !== false ? $region : $region . ' Region'),
        'mqi_note' => ($lk($P['build_year_id'] ?? null) !== '' ? 'Build Year ' . $lk($P['build_year_id'] ?? null) : ''),
        'project_loa_no' => $loaNo, 'loa_date' => (string)($P['award_date'] ?? ''), 'bpr_no' => (string)($P['bpr_no'] ?? ''), 'unit_id' => (string)($P['unit_id'] ?? ''),
        'budget' => $lk($P['build_year_id'] ?? null), 'programme' => $lk($P['programme_id'] ?? null), 'award_part' => $part === 'material' ? 'Material Supply' : 'Building Works (Services)',
        'contractor' => $con, 'contractor_status' => 'Registered in ' . loa_tax_name($region), 'contractor_email' => loa_con_email($con),
        'completion_date' => !empty($P['award_date']) ? date('Y-m-d', strtotime($P['award_date'] . ' +10 months')) : '',
        'intro' => $t['intro'], 'terms_a' => $t['terms_a'], 'amount_note' => $t['amount_note'], 'terms_b' => $t['terms_b'], 'pay_intro' => $t['pay_intro'], 'pay' => $t['pay'], 'closing' => $t['closing'],
        'signs' => loa_signs((string)$t['signs'], $amount), 'accept' => $t['accept'], 'sign_line' => $t['sign_line'],
        'det_area' => (float)($P['award_area'] ?? 0) ? number_format((float)$P['award_area']) . ' Sft' : '', 'det_units' => $lk($P['unit_config_id'] ?? null), 'det_type' => $lk($P['project_type_id'] ?? null), 'det_donor' => $lk($P['donor_status_id'] ?? null), 'det_remarks' => '',
        'rows' => [['region' => $region, 'area' => '', 'location' => (string)$P['name'], 'campus' => (string)$P['name'], 'category' => $lk($P['unit_config_id'] ?? null), 'school' => '', 'unit' => str_replace('/', "\n", (string)($P['unit_id'] ?? '')), 'amount' => $amount]],
        'tpl_ver' => (int)$t['ver'],
    ];
    return $v;
}
const NC_LOA_FIELDS = [
    'loa_date' => ['LOA Date', 'date'], 'bpr_no' => ['BPR No.', 'text'], 'unit_id' => ['Unit ID', 'text'], 'budget' => ['Budget (Build Year)', 'text'], 'programme' => ['Programme', 'text'], 'award_part' => ['Award part', 'text'],
    'region_title' => ['Region (heading)', 'text'], 'mqi_note' => ['Note under the heading', 'text'], 'sme_name' => ['SME Name', 'text'], 'apm_name' => ['APM Name', 'text'], 'title' => ['Title of the letter', 'text'], 'title2' => ['Second line of the title', 'text'], 'subtitle' => ['Heading under the title', 'text'],
    'contractor' => ['Contractor Name', 'text'], 'contractor_status' => ['Contractor Status', 'text'], 'contractor_email' => ['Contractor E-Mail', 'text'], 'completion_date' => ['Completion date (printed in the terms)', 'date'],
    'intro' => ['Opening sentence', 'area'], 'terms_a' => ['Terms before the Award Summary — one per line', 'area'], 'amount_note' => ['Sentence under the Award Summary', 'area'], 'terms_b' => ['Terms after the Award Summary — one per line; {DATE} = completion date', 'area'],
    'pay_intro' => ['Mode of payments — opening sentence', 'area'], 'pay' => ['Mode of payments — one point per line', 'area'], 'closing' => ['Closing sentence', 'area'], 'signs' => ['Signatories — one per line (COO / CEO added by amount)', 'area'], 'accept' => ['Acceptance line', 'text'], 'sign_line' => ['Line under the contractor signature', 'text'],
    'det_area' => ['Project details — Covered area', 'text'], 'det_units' => ['Project details — Unit configuration', 'text'], 'det_type' => ['Project details — Project type', 'text'], 'det_donor' => ['Project details — Donor status', 'text'], 'det_remarks' => ['Project details — Remarks', 'area'],
];
/** Spec in the shape the R&M LOA preview / PDF uses (loa_html / pdf_loa). */
function nc_loa_spec(array $D): array
{
    $v = $D['d']; $lines = fn($t) => erp_lines((string)$t); $cd = loa_date($v['completion_date'] ?? '');
    $rowsT = array_map(fn($r) => ['region' => (string)$r['region'], 'area' => (string)$r['area'], 'location' => (string)$r['location'], 'campus' => (string)$r['campus'], 'category' => (string)$r['category'], 'school' => (string)$r['school'], 'unit' => (string)$r['unit'], 'amount' => erp_num($r['amount'])], $v['rows'] ?? []);
    $vv = $v; $vv['loa_ref'] = erp_doc_no_label($D);
    return ['v' => $vv, 'title' => trim((string)$v['title']), 'title2' => trim((string)$v['title2']), 'subtitle' => trim((string)$v['subtitle']), 'sme' => trim((string)$v['sme_name']), 'apm' => trim((string)$v['apm_name']),
        'head' => [['LOA Ref:', erp_doc_no_label($D)], ['LOA Date:', loa_date($v['loa_date'] ?? '')], ['BPR No.:', (string)$v['bpr_no']], ['Unit ID:', (string)$v['unit_id']], ['Budget:', (string)$v['budget']], ['Budget Category:', (string)$v['programme']], ['Award:', (string)$v['award_part']]],
        'region' => trim((string)$v['region_title']), 'mqi_note' => trim((string)$v['mqi_note']),
        'contractor' => [['Contractor Name:', (string)$v['contractor']], ['Contractor Status:', (string)$v['contractor_status']], ['Contractor E-Mail:', (string)$v['contractor_email']]],
        'intro' => trim((string)$v['intro']), 'terms_a' => $lines($v['terms_a']), 'rows' => $rowsT, 'total' => array_sum(array_column($rowsT, 'amount')), 'amount_note' => trim((string)$v['amount_note']),
        'terms_b' => array_map(fn($t) => str_replace('{DATE}', $cd !== '' ? $cd : '__________', $t), $lines($v['terms_b'])), 'pay_intro' => trim((string)$v['pay_intro']), 'pay' => $lines($v['pay']),
        'closing' => trim((string)$v['closing']), 'signs' => $lines($v['signs']), 'accept' => trim((string)$v['accept']), 'sign_line' => trim((string)$v['sign_line']),
        'history_title' => 'Project Details', 'history' => [['Covered Area:', (string)$v['det_area']], ['Unit Config:', (string)$v['det_units']], ['Project Type:', (string)$v['det_type']], ['Donor Status:', (string)$v['det_donor']], ['Remarks:', (string)$v['det_remarks']]],
        'file' => 'LOA_' . preg_replace('/[^A-Za-z0-9]+/', '_', $D['doc_no'] . '_' . $v['contractor']), 'group' => []];
}

/* ---------------------------------------------------------------- budget figures (same as the Budget vs Consumed page) */
/** The approved budget and consumed figures of a year, exactly as the Budget vs Consumed page works them out (that page is not changed).
 *  Returns [group => [[head, tracked_as, budget, consumed], ...]]. */
function budget_sections(string $fy): array
{
    [$f0, $f1] = fy_range($fy);
    $H = rows('SELECT * FROM budget_heads WHERE financial_year = ? ORDER BY FIELD(grp,"new_projects","solar","maintenance","opex"), sort_order', [$fy]);
    $fyId = (int)val("SELECT id FROM lookups WHERE list_name='financial_year' AND value=?", [$fy]);
    $np = []; foreach (rows("SELECT pg.value prog, SUM(" . NP_OPENING_SQL . ") op FROM projects p LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE p.build_year_id=? GROUP BY pg.value", [$fyId]) as $r) $np[$r['prog']] = (float)$r['op'];
    foreach (rows("SELECT pg.value prog, SUM(v.paid_value) pv FROM v_bill_paid v JOIN projects p ON p.id=v.project_id LEFT JOIN lookups pg ON pg.id=p.programme_id WHERE v.stage='Paid' AND v.bill_type NOT IN ('solar','solar_final') AND p.build_year_id=? GROUP BY pg.value", [$fyId]) as $r) $np[$r['prog']] = ($np[$r['prog']] ?? 0) + (float)$r['pv'];
    $solar = (float)val("SELECT IFNULL(SUM(v.paid_value),0) FROM v_bill_paid v JOIN projects p ON p.id=v.project_id WHERE v.stage='Paid' AND v.bill_type IN ('solar','solar_final') AND p.solar_build_year_id=?", [$fyId])
           + (float)val("SELECT IFNULL(SUM(b.workdone_amount),0) FROM solar_project_bills b JOIN solar_projects sp ON sp.id=b.solar_project_id WHERE b.payment_date IS NOT NULL AND sp.school_ref_id IS NULL AND sp.solar_build_year=?", [$fy])
           + (float)val('SELECT IFNULL(SUM(awarded_amount),0) FROM solar_schools WHERE budget_fy = ?', [$fy]);
    $MP = maint_split(rows('SELECT * FROM v_maint_projects WHERE financial_year=?', [$fy]));
    $mle = []; foreach ($MP as $r) $mle[$r['budget_category']] = ($mle[$r['budget_category']] ?? 0) + (float)$r['le_amount'];
    $ox = []; foreach (rows('SELECT head_name, SUM(paid_amount) p FROM opex_claims WHERE financial_year=? GROUP BY head_name', [$fy]) as $r) $ox[$r['head_name']] = (float)$r['p'];
    foreach ($H as $r) if ($r['grp'] === 'opex' && $r['opening_paid'] !== null) $ox[$r['name']] = ($ox[$r['name']] ?? 0) + (float)$r['opening_paid'];
    $out = ['new_projects' => [], 'solar' => [], 'maintenance' => [], 'opex' => []];
    $by = []; foreach ($H as $r) if ($r['grp'] === 'new_projects') $by[$r['tracked_as'] ?: $r['name']][] = $r;
    foreach ($by as $t => $list) $out['new_projects'][] = ['h' => implode(' + ', array_column($list, 'name')), 't' => $t, 'b' => array_sum(array_column($list, 'amount')), 'c' => $np[$t] ?? 0, 'codes' => implode(', ', array_filter(array_column($list, 'code')))];
    $sx = array_values(array_filter($H, fn($r) => $r['grp'] === 'solar'));
    if ($sx) $out['solar'][] = ['h' => implode(' + ', array_column($sx, 'name')), 't' => 'Solar', 'b' => array_sum(array_column($sx, 'amount')), 'c' => $solar, 'codes' => implode(', ', array_filter(array_column($sx, 'code')))];
    foreach ($H as $r) {
        if ($r['grp'] === 'maintenance') $out['maintenance'][] = ['h' => $r['name'], 't' => stripos((string)$r['subgroup'], 'regional') !== false ? 'Regional' : 'Engineering', 'b' => (float)$r['amount'], 'c' => $mle[$r['name']] ?? 0, 'codes' => ''];
        elseif ($r['grp'] === 'opex') $out['opex'][] = ['h' => $r['name'], 't' => (string)$r['tracked_as'], 'b' => (float)$r['amount'], 'c' => $ox[$r['name']] ?? 0, 'codes' => (string)$r['code']];
    }
    return $out;
}

/* ---------------------------------------------------------------- Data Check */
function dc_marks(string $check): array { $m = []; if (!erp_docs_ready()) return $m; foreach (rows('SELECT item_key, decision, note FROM data_check_marks WHERE check_key = ?', [$check]) as $r) $m[$r['item_key']] = $r; return $m; }
function dc_mark(string $check, string $item, string $decision, string $note = ''): void
{
    q('INSERT INTO data_check_marks (check_key, item_key, decision, note, marked_by, marked_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE decision = VALUES(decision), note = VALUES(note), marked_by = VALUES(marked_by), marked_at = NOW()',
      [$check, substr($item, 0, 190), $decision, substr($note, 0, 255), uid()]);
    audit('data_check', 0, 'update', $check, null, $item . ' → ' . $decision);
}
/** Name key for spotting the same supplier written two ways. */
function dc_name_key(string $s): string
{
    $s = strtolower(str_replace(['m/s', '&'], ['', ' and '], $s));
    $s = preg_replace('/\b(pvt|private|ltd|limited|the|ms|co|company|industries|industry|mills?|contractors?|construction|builders?|engineering|engg|services|enterprises?|and|smc)\b/', ' ', $s);
    return preg_replace('/[^a-z0-9]/', '', (string)$s);
}
/** Bills etc. hanging on a New Construction project (a project with any of these cannot be deleted here). */
function dc_np_children(int $pid): array
{
    $c = [];
    $n = (int)val('SELECT COUNT(*) FROM bills WHERE project_id = ?', [$pid]); if ($n) $c[] = $n . ' bill' . ($n > 1 ? 's' : '');
    $n = (int)val('SELECT COUNT(*) FROM advances WHERE project_id = ?', [$pid]); if ($n) $c[] = $n . ' advance' . ($n > 1 ? 's' : '');
    try { $n = (int)val('SELECT COUNT(*) FROM accrual_lines WHERE project_id = ?', [$pid]); if ($n) $c[] = $n . ' accrual line' . ($n > 1 ? 's' : ''); } catch (Throwable $e) {}
    try { $n = (int)val('SELECT COUNT(*) FROM erp_docs WHERE project_id = ?', [$pid]); if ($n) $c[] = $n . ' PO / LOA'; } catch (Throwable $e) {}
    return $c;
}

/** Solar LOA — on-screen preview (same content as the PDF). */
function loa_solar_html(array $D): string
{
    $d = $D['d']; $tot = loa_solar_total($d); $amtTxt = 'Rs. ' . number_format($tot) . '/- (' . rupee_words($tot) . ')'; $cd = !empty($d['completion_date']) ? date('jS M, Y', strtotime((string)$d['completion_date'])) : '__________';
    $n = 0; $ol = function (array $items) use (&$n, $amtTxt, $cd) { $o = '<table style="font-size:12.5px;margin:0 0 6px">'; foreach ($items as $t) { $n++; $o .= '<tr><td style="vertical-align:top;width:24px">' . $n . '.</td><td style="text-align:justify">' . h(str_replace(['{AMOUNT}', '{DATE}'], [$amtTxt, $cd], $t)) . '</td></tr>'; } return $o . '</table>'; };
    $h = '<div class="panel" style="padding:22px 26px;max-width:900px;font-size:12.5px;line-height:1.55">';
    $h .= '<div style="display:flex;justify-content:space-between"><span>Date: ' . h(!empty($D['doc_date']) ? date('jS M, Y', strtotime((string)$D['doc_date'])) : '') . '</span><span>LOA No.: <b>' . h(erp_doc_no_label($D)) . '</b></span></div>';
    $h .= '<p><b>M/s. ' . h($d['contractor'] ?? '') . '</b></p><div style="text-align:center;font-weight:700;font-size:16px;letter-spacing:2px">' . h($d['title'] ?? '') . '</div><div style="text-align:center;font-weight:700;font-size:13.5px;margin-bottom:10px">' . h($d['subtitle'] ?? '') . '</div>';
    $h .= '<p>Dear ' . h(trim((string)($d['dear'] ?? '')) ?: 'Sir') . ',</p><p>' . h($d['intro'] ?? '') . '</p>' . $ol(erp_lines((string)($d['terms_a'] ?? '')));
    $h .= '<p style="text-align:center;margin:8px 0 4px"><b>Award Summary</b></p><div class="scrollx"><table class="ledger"><thead><tr><th>S#</th><th>Work/Action</th><th>Campus</th><th>Area</th><th class="num">kW</th><th class="num">Awarded Amount</th><th class="num">Price/kW</th><th>Completion</th></tr></thead><tbody>';
    foreach (($d['rows'] ?? []) as $i => $r) { $kw = erp_num($r['kw'] ?? 0); $am = erp_num($r['amount'] ?? 0);
        $h .= '<tr><td>' . ($i + 1) . '</td><td>' . h($r['work']) . '</td><td>' . h($r['campus']) . '</td><td>' . h($r['area']) . '</td><td class="num">' . ($kw ? erp_qty_txt($kw) : '') . '</td><td class="num">' . ($am ? number_format($am) : '') . '</td><td class="num">' . ($kw && $am ? number_format($am / $kw) : '') . '</td><td>' . h(!empty($r['completion']) ? date('jS M\'y', strtotime((string)$r['completion'])) : $cd) . '</td></tr>'; }
    $h .= '<tr class="total"><td colspan="5">Total Amount</td><td class="num">' . number_format($tot) . '</td><td colspan="2"></td></tr></tbody></table></div>';
    $h .= '<p>' . h($d['amount_note'] ?? '') . '</p>' . $ol(erp_lines((string)($d['terms_b'] ?? '')));
    $h .= '<p style="margin:10px 0 4px"><b>MODE OF PAYMENTS:</b></p>'; foreach (erp_lines((string)($d['pay'] ?? '')) as $t) $h .= '<p style="margin:0 0 6px">' . h($t) . '</p>';
    foreach (erp_lines((string)($d['closing'] ?? '')) as $t) $h .= '<p style="margin:0 0 6px">' . h($t) . '</p>';
    $h .= '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:40px 16px;margin-top:34px">';
    foreach (erp_signs((string)($d['signs'] ?? '')) as [$nm, $tt]) $h .= '<div style="border-top:1px solid #333;padding-top:3px;text-align:center"><b>' . h($nm) . '</b><br>' . h($tt) . '</div>';
    return $h . '</div><p style="margin-top:28px">' . h($d['accept'] ?? '') . '</p><div style="margin-top:40px;border-top:1px solid #333;display:inline-block;padding-top:3px">' . h($d['sign_line'] ?? '') . '</div></div>';
}
/** Solar projects / schools that can be put on a Solar LOA: [label => [campus, area, unit, amount, kw]] */
function loa_solar_sources(): array
{
    $o = [];
    foreach (rows("SELECT name, unit_id, solar_awarded, solar_requisition FROM solar_projects ORDER BY name") as $r) $o[] = ['Solar Only · ' . $r['name'] . ($r['unit_id'] ? ' (' . $r['unit_id'] . ')' : ''), (string)$r['name'] . ($r['unit_id'] ? ' (' . $r['unit_id'] . ')' : ''), '', (string)$r['unit_id'], (float)($r['solar_awarded'] ?: $r['solar_requisition']), ''];
    foreach (rows("SELECT name, unit_id, solar_awarded, solar_requisition FROM projects WHERE IFNULL(solar_awarded,0) > 0 OR IFNULL(solar_requisition,0) > 0 ORDER BY name") as $r) $o[] = ['New school · ' . $r['name'] . ($r['unit_id'] ? ' (' . $r['unit_id'] . ')' : ''), (string)$r['name'] . ($r['unit_id'] ? ' (' . $r['unit_id'] . ')' : ''), '', (string)$r['unit_id'], (float)($r['solar_awarded'] ?: $r['solar_requisition']), ''];
    foreach (rows("SELECT school, unit_id, area, awarded_amount, size_kw FROM solar_schools WHERE IFNULL(awarded_amount,0) > 0 OR TRIM(IFNULL(vendor,'')) <> '' ORDER BY school LIMIT 2000") as $r) $o[] = ['Existing school · ' . $r['school'] . ' (' . $r['unit_id'] . ')', (string)$r['school'] . ' (' . $r['unit_id'] . ')', (string)$r['area'], (string)$r['unit_id'], (float)$r['awarded_amount'], (string)($r['size_kw'] ?? '')];
    return $o;
}

/* ---------------------------------------------------------------- New Construction dashboard: OFM block, project page panel */
/** OFM summary of the projects in view on the New Construction dashboard ($P = rows of v_project_financials). Material from the PO a bill is linked to,
 *  else from the supplier name / tons. New Construction OFM is never deducted from the contractor (as decided), so it is checked against the planned OFM cost. */
function ofm_dash_block(array $P): string
{
    $ids = array_map(fn($r) => (int)$r['project_id'], array_filter($P, fn($r) => (int)$r['is_awarded'] === 1)); $byId = []; foreach ($P as $r) $byId[(int)$r['project_id']] = $r;
    $poMat = []; if (erp_docs_ready()) foreach (rows("SELECT l.bill_id, d.material FROM po_links l JOIN erp_docs d ON d.id = l.doc_id WHERE l.bill_src = 'np' AND d.doc_type = 'po_ofm'") as $x) $poMat[(int)$x['bill_id']] = (string)$x['material'];
    $X = [];
    if ($ids) foreach (rows("SELECT id, project_id, supplier_name, qty_mt, workdone_amount, payment_date FROM bills WHERE bill_type = 'ofm' AND project_id IN (" . implode(',', $ids) . ")") as $b) {
        $pid = (int)$b['project_id']; $X[$pid] ??= ['issued' => 0.0, 'paid' => 0.0, 'mt' => 0.0, 'mat' => [], 'n' => 0];
        $X[$pid]['issued'] += (float)$b['workdone_amount']; $X[$pid]['mt'] += (float)$b['qty_mt']; $X[$pid]['n']++; if ($b['payment_date']) $X[$pid]['paid'] += (float)$b['workdone_amount'];
        foreach (array_map('trim', explode(',', np_ofm_material($b, $poMat))) as $m) $X[$pid]['mat'][$m] = 1;
    }
    foreach ($ids as $pid) { $o = (float)($byId[$pid]['opening_ofm_total'] ?? 0); if ($o > 0) { $X[$pid] ??= ['issued' => 0.0, 'paid' => 0.0, 'mt' => 0.0, 'mat' => [], 'n' => 0]; $X[$pid]['issued'] += $o; $X[$pid]['paid'] += $o; if (!$X[$pid]['mat']) $X[$pid]['mat']['Steel'] = 1; } }
    $planned = 0; foreach ($ids as $pid) if ((float)($byId[$pid]['ofm_expected_cost'] ?? 0) > 0) $planned++;
    $st = ['in' => 0, 'over' => 0, 'noplan' => 0, 'zero' => 0]; $rowsT = [];
    foreach ($X as $pid => $x) { $pl = (float)($byId[$pid]['ofm_expected_cost'] ?? 0);
        $k = $x['issued'] <= 0.5 ? 'zero' : ($pl <= 0 ? 'noplan' : ($x['issued'] > $pl + 1 ? 'over' : 'in')); $st[$k]++;
        $rowsT[] = ['pid' => $pid, 'n' => trim(($byId[$pid]['unit_id'] ? $byId[$pid]['unit_id'] . ' · ' : '') . $byId[$pid]['name']), 'pl' => $pl ?: null, 'is' => $x['issued'], 'mt' => $x['mt'] ?: null, 'diff' => $pl > 0 ? $x['issued'] - $pl : null, 'k' => $k, 'mat' => implode(', ', array_keys($x['mat']))]; }
    usort($rowsT, fn($a, $b) => ['over' => 0, 'noplan' => 1, 'zero' => 2, 'in' => 3][$a['k']] <=> ['over' => 0, 'noplan' => 1, 'zero' => 2, 'in' => 3][$b['k']] ?: $b['is'] <=> $a['is']);
    $MAT = ['Steel' => 0, 'Cement' => 0, 'Bricks' => 0, 'Paint' => 0, 'Solar Equipment' => 0]; $MV = $MAT;
    foreach ($X as $pid => $x) foreach (array_keys($x['mat']) as $m) { $mm = strpos($m, 'Solar') === 0 ? 'Solar Equipment' : $m; if (isset($MAT[$mm])) { $MAT[$mm]++; $MV[$mm] += $x['issued'] / max(1, count($x['mat'])); } }
    $tot = array_sum(array_column($X, 'issued')); $paid = array_sum(array_column($X, 'paid'));
    $LBL = ['in' => ['Within plan', '#145440'], 'over' => ['Above plan', '#b3261e'], 'noplan' => ['No plan entered', '#8a4b00'], 'zero' => ['Only Rs 0 bills', '#86918B']];
    $h = '<div class="section-title" style="margin-top:22px">OFM — Owner Furnished Material <span class="muted" style="font-weight:400;font-size:11px">material bought by TCF for awarded projects in view · New Construction OFM is never deducted from the contractor, so it is checked against the planned OFM cost (Expected Cost of material)</span></div>';
    $h .= kpis([['Awarded projects in view', (string)count($ids), '', [['With OFM planned', (string)$planned]]], ['Projects with OFM bought', (string)count($X), 't2', [['Without OFM', (string)(count($ids) - count($X))]]],
                ['OFM bought (supplier bills)', big($tot), 't3', [['Paid to suppliers', big($paid)]]], ['Within planned OFM cost', (string)$st['in'] . ' projects', 't4'],
                ['Above planned OFM cost', (string)$st['over'] . ' projects', 't5', [['No plan entered', (string)$st['noplan']], ['Only Rs 0 bills', (string)$st['zero']]]]], 'k5');
    $h .= '<div class="kpis k5" style="margin-top:8px">'; foreach ($MAT as $m => $n) $h .= '<div class="kpi"><div class="label">' . h($m) . '</div><div class="big">' . $n . '</div><div class="sub"><span>projects</span><b>' . ($n ? big($MV[$m]) : '—') . '</b></div></div>'; $h .= '</div>';
    $h .= '<!--pii-->' . ledger([['Project', fn($r) => '<a href="' . h(url('project', ['id' => $r['pid']])) . '">' . h($r['n']) . '</a>', 'html'], ['Material', 'mat'], ['Planned OFM', 'pl', 'money'], ['Bought', 'is', 'money'], ['Qty MT', fn($r) => $r['mt'] ? erp_qty_txt($r['mt']) : '—'],
        ['Difference', 'diff', 'money', ''], ['Status', fn($r) => '<b style="color:' . $LBL[$r['k']][1] . '">' . h($LBL[$r['k']][0]) . '</b>', 'html']], $rowsT, 'No OFM bought for the projects in view.', false) . '<!--/pii-->';
    return $h;
}
/** New Construction project page: planned vs bought OFM, and the POs / LOAs made for this project. */
function project_docs_panel(array $P): string
{
    if (!erp_docs_ready()) return '';
    $pid = (int)$P['id']; $D = rows("SELECT * FROM erp_docs WHERE project_id = ? ORDER BY id", [$pid]);
    $bought = (float)val("SELECT IFNULL(SUM(workdone_amount),0) FROM bills WHERE project_id = ? AND bill_type = 'ofm'", [$pid]); $pl = (float)($P['ofm_expected_cost'] ?? 0);
    $h = '';
    if ($pl > 0 || $bought > 0) $h .= '<div class="panel pad" style="margin-top:8px;font-size:12.5px">OFM planned (Expected Cost of material) <b>' . rs($pl) . '</b> · bought (OFM bills) <b>' . rs($bought) . '</b>'
        . ($pl > 0 ? ' · difference <b style="color:' . ($bought > $pl + 1 ? '#b3261e' : '#145440') . '">' . rs($bought - $pl) . ($bought > $pl + 1 ? ' — above plan' : ' — within plan') . '</b>' : ' · <span style="color:#8a4b00">no plan entered</span>')
        . ' <span class="muted">· New Construction OFM is not deducted from the contractor.</span></div>';
    $h .= '<div class="section-title" style="font-size:12px">Purchase Orders &amp; LOAs made in the ERP for this project'
        . (erp_doc_can_make('po_ofm') ? ' <a class="btn sm" style="margin-left:8px" href="' . h(url('po', ['new' => 'po_ofm', 'project' => $pid])) . '">+ OFM PO</a>' : '')
        . (erp_doc_can_make('loa_nc') ? ' <a class="btn sm" href="' . h(url('loa_doc', ['new' => 'loa_nc', 'project' => $pid])) . '">+ LOA (Services)</a>' . ((float)($P['award_material'] ?? 0) > 0 ? ' <a class="btn sm" href="' . h(url('loa_doc', ['new' => 'loa_nc', 'project' => $pid, 'part' => 'material'])) . '">+ LOA (Material)</a>' : '') : '') . '</div>';
    $h .= ledger([['Document', fn($d) => '<a href="' . h(url($d['doc_type'] === 'loa_nc' ? 'loa_doc' : 'po', ['id' => $d['id']])) . '">' . h(ERP_DOC_TYPES[$d['doc_type']]['short'] . ' ' . erp_doc_no_label($d)) . '</a>', 'html'], ['Date', 'doc_date', 'date'], ['Party', 'party'], ['Material / award', 'material'], ['Amount', 'amount', 'money'], ['Status', 'status']], $D, 'None yet.', false);
    return $h;
}

/* ---------------------------------------------------------------- v2.69.0: bill from a PO, Solar budget head, certificate amounts */
/** Solar budget heads of the current year that a Solar PO is tagged to. [code|name => label] */
function po_solar_heads(): array
{
    $o = []; foreach (rows("SELECT code, name FROM budget_heads WHERE financial_year = ? AND grp = 'solar' ORDER BY sort_order", [cur_fy()]) as $r) $o[trim(($r['code'] ?: '') . ' ' . $r['name'])] = trim(($r['code'] ? $r['code'] . ' — ' : '') . $r['name']);
    return $o;
}
/** Who may make the supplier's bill from a PO: the person who adds bills (Abbas, Section C) and Admin. */
function po_can_bill(?array $D = null): bool { return (!$D || $D['doc_type'] === 'po_ofm') && in_array(role(), ['admin', 'section_c'], true); }   // OFM PO: Abbas makes the bill from the PO. v2.71.0: a Solar PO bill is received by Abbas and detailed by Amanullah
/** Make the supplier's bill from a PO and link it to the PO. OFM PO -> OFM bill on its New Construction project.
 *  Solar PO -> a bill in the Solar Only project made for the PO (tagged to the PO's Solar budget head).
 *  v2.70.0: a PO can be billed many times, item by item. $pick = the PO lines in this bill: [[k, qty, rate, amount, unit], ...]
 *  (empty = a bill by amount, as in v2.69). Returns [src, bill id, url]. */
function po_make_bill(array $D, float $amount, string $inv, ?string $invDate, ?string $hoDate, string $wh = '', array $pick = [], bool $last = false): array
{
    $d = $D['d']; $no = (string)$D['doc_no'];
    if ($D['doc_type'] === 'po_ofm') {
        $pid = (int)$D['project_id']; if (!$pid) throw new RuntimeException('This PO has no project.');
        $seq = (int)val("SELECT IFNULL(MAX(seq_no),0) + 1 FROM bills WHERE project_id = ? AND bill_type = 'ofm'", [$pid]); $ref = bill_ref('ofm', $seq);
        $isTon = fn($u) => (bool)preg_match('/^(m\.?\s*)?tons?$|^mt$/i', trim((string)$u));
        if ($pick) { $tons = 0.0; $all = true; foreach ($pick as $x) { if ($x['k'] === 'T') continue; if ($isTon($x['unit'])) $tons += (float)$x['qty']; else $all = false; } $qty = ($all && $tons > 0) ? round($tons, 3) : null; }
        else { $tons = 0.0; $all = true; foreach (($d['lines'] ?? []) as $l) { if (!empty($l['rm'])) continue; if ($isTon($l['unit'])) $tons += erp_num($l['qty']); else $all = false; }
               $qty = ($all && $tons > 0 && abs($amount - (float)$D['amount']) < 1) ? round($tons, 3) : null; }   // full PO billed: tons of the PO; part bill: typed by Irfan as today
        q('INSERT INTO bills (project_id, bill_type, seq_no, bill_ref, supplier_name, workdone_amount, invoice_ref, invoice_date, ho_receiving_date, po_no, qty_mt, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
          [$pid, 'ofm', $seq, $ref, (string)$D['party'], round($amount, 2), $inv ?: null, $invDate, $hoDate, mb_substr($no, 0, 40), $qty, uid()]);
        $bid = (int)db()->lastInsertId();
        audit('bill', $bid, 'create', null, null, $ref . ' from PO ' . $no . ' · ' . number_format($amount, 2));
        try { if (function_exists('bill_pos_save')) bill_pos_save($bid, [['no' => $no, 'date' => (string)$D['doc_date'], 'amount' => (string)round($amount, 2), 'wh' => $wh]]); } catch (Throwable $e) {}
        recalc_project_advances($pid); erp_fill_missing();
        q('INSERT IGNORE INTO po_links (doc_id, bill_src, bill_id, amount, created_by) VALUES (?,?,?,?,?)', [$D['id'], 'np', $bid, round($amount, 2), uid()]);
        po_save_pick((int)$D['id'], 'np', $bid, $pick);
        return ['np', $bid, url('bill', ['id' => $bid])];
    }
    $spId = po_solar_project($D);
    $adv = erp_num($d['advance_pct'] ?? 0); $rec = $adv > 0 && $adv < 100 ? round($adv / 100, 4) : null;   // Option C: the advance % is recovered from every bill
    if ($last && !val("SELECT COUNT(*) FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = 'solar_final'", [$spId])) {
        $type = 'solar_final'; $seq = 1; $ref = 'Solar Final';   // the last bill of the PO recovers whatever advance is left
    } else {
        $type = 'solar'; $seq = (int)val("SELECT IFNULL(MAX(seq_no),0) + 1 FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = 'solar'", [$spId]);
        if ($seq > 99) throw new RuntimeException('This PO already has 99 bills.');
        $ref = 'Solar ' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
    }
    q('INSERT INTO solar_project_bills (solar_project_id, bill_type, seq_no, bill_ref, supplier_name, workdone_amount, invoice_ref, invoice_date, ho_receiving_date, recovery_pct, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$spId, $type, $seq, $ref, (string)$D['party'], round($amount, 2), $inv ?: null, $invDate, $hoDate, $type === 'solar' ? $rec : null, uid()]);
    $bid = (int)db()->lastInsertId();
    audit('solar_bill', $bid, 'create', null, null, $ref . ' from PO ' . $no . ' · ' . number_format($amount, 2));
    recalc_solar_project($spId); erp_fill_missing();
    q('INSERT IGNORE INTO po_links (doc_id, bill_src, bill_id, amount, created_by) VALUES (?,?,?,?,?)', [$D['id'], 'sp', $bid, round($amount, 2), uid()]);
    po_save_pick((int)$D['id'], 'sp', $bid, $pick);
    return ['sp', $bid, url('sp_bill', ['id' => $bid])];
}
/** The Solar Only project of a Solar PO (made the first time it is needed). */
function po_solar_project(array $D): int
{
    $d = $D['d']; $no = (string)$D['doc_no'];
    $head = trim((string)($d['solar_head'] ?? '')); if ($head === '') throw new RuntimeException('Choose the Solar budget head on the PO first (Change this PO).');
    $spId = (int)($d['sp_id'] ?? 0);
    if ($spId && row('SELECT id FROM solar_projects WHERE id = ?', [$spId])) return $spId;
    $n = count(array_filter($d['lines'] ?? [], fn($l) => empty($l['rm']))); $name = mb_substr('PO ' . $no . ' — ' . (trim((string)($d['purpose'] ?? '')) ?: 'Solar supply') . ' (' . $n . ' line' . ($n === 1 ? '' : 's') . ') · ' . $head, 0, 250);
    q('INSERT INTO solar_projects (unit_id, name, solar_build_year, contractor_name, solar_requisition, solar_awarded, created_by) VALUES (?,?,?,?,?,?,?)', [null, $name, cur_fy(), (string)$D['party'], (float)$D['amount'], (float)$D['amount'], uid()]);
    $spId = (int)db()->lastInsertId(); audit('solar_project', $spId, 'create', null, null, $name);
    $cur = json_decode((string)val('SELECT data FROM erp_docs WHERE id = ?', [$D['id']]), true) ?: $d; $cur['sp_id'] = $spId;
    q('UPDATE erp_docs SET data = ? WHERE id = ?', [json_encode($cur, JSON_UNESCAPED_UNICODE), $D['id']]);   // the PO remembers its Solar project (not a new revision: nothing printed changes)
    return $spId;
}

/* ---------------------------------------------------------------- v2.70.0: PO lines (add / remove), many bills per PO, bill stage, items paid */
/** true once database update 070 has been run. */
function po_lines_ready(): bool
{
    static $ok = null;
    if ($ok === null) { try { $ok = (int)val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'po_bill_lines'") === 1; } catch (Throwable $e) { $ok = false; } }
    return $ok;
}
/** Give every line its own key (L1, L2 …). A key never changes, so bills stay tied to their line in every revision. */
function po_assign_keys(array $lines): array
{
    $mx = 0; foreach ($lines as $l) if (preg_match('/^L(\d+)$/', (string)($l['k'] ?? ''), $m)) $mx = max($mx, (int)$m[1]);
    $seen = [];
    foreach ($lines as &$l) { $k = (string)($l['k'] ?? ''); if ($k === '' || isset($seen[$k])) { $k = 'L' . (++$mx); $l['k'] = $k; } $seen[$k] = 1; }
    unset($l);
    return $lines;
}
/** An older PO: give its lines their keys, and (Solar PO read from a PR, saved when the PO had to equal the PR) remember the PR quantity.
 *  Saved straight on the PO (not a new revision — nothing printed changes). Returns the PO. */
function po_ensure_keys(array $D): array
{
    $d = $D['d']; $L = $d['lines'] ?? []; if (!$L) return $D;
    $noKey = false; $anyPrq = false; foreach ($L as $l) { if (empty($l['k'])) $noKey = true; if (array_key_exists('prq', $l)) $anyPrq = true; }
    $setPrq = $D['doc_type'] === 'po_solar' && trim((string)($d['pr_total'] ?? '')) !== '' && !$anyPrq && abs(erp_num($d['pr_total']) - po_total($L)) <= 1;
    if (!$noKey && !$setPrq) return $D;
    $L = po_assign_keys($L);
    if ($setPrq) foreach ($L as &$l) $l['prq'] = erp_num($l['qty']);
    unset($l);
    $d['lines'] = $L; $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    q('UPDATE erp_docs SET data = ? WHERE id = ?', [$j, $D['id']]);
    $D['d'] = $d; $D['data'] = $j;
    return $D;
}
/** The lines a bill can be made from (removed lines left out), plus transport as its own line. [key => line + sno] */
function po_bill_lines_of(array $D): array
{
    $o = [];
    foreach (($D['d']['lines'] ?? []) as $i => $l) { if (!empty($l['rm'])) continue; $k = (string)($l['k'] ?? ('L' . ($i + 1))); $o[$k] = $l + ['k' => $k, 'sno' => $i + 1]; }
    $tr = erp_num($D['d']['transport'] ?? 0);
    if ($tr > 0) $o['T'] = ['k' => 'T', 'sno' => '', 'desc' => 'Transportation charges', 'unit' => 'Lump sum', 'qty' => 1, 'rate' => $tr, 'unit_id' => '', 'material' => '', 'campus' => ''];
    return $o;
}
/** How a Solar PO differs from its PR: lines removed / reduced, lines added / increased. */
function po_pr_diff(array $d): array
{
    $pr = erp_num($d['pr_total'] ?? 0); $minus = 0.0; $plus = 0.0; $nm = 0; $np = 0;
    foreach (($d['lines'] ?? []) as $l) {
        $r = erp_num($l['rate'] ?? 0); $q = erp_num($l['qty'] ?? 0); $pq = array_key_exists('prq', $l) ? (float)$l['prq'] : null;
        if (!empty($l['rm'])) { if ($pq !== null) { $minus += round($pq * $r, 2); $nm++; } continue; }
        if ($pq === null) { $plus += round($q * $r, 2); $np++; continue; }
        $dq = round(($q - $pq) * $r, 2); if ($dq < -0.004) { $minus -= $dq; $nm++; } elseif ($dq > 0.004) { $plus += $dq; $np++; }
    }
    $po = po_total($d['lines'] ?? [], erp_num($d['transport'] ?? 0));
    return ['diff' => abs($pr - $po) > 1 || $nm > 0 || $np > 0, 'pr' => $pr, 'minus' => round($minus, 2), 'plus' => round($plus, 2), 'nm' => $nm, 'np' => $np, 'po' => $po];
}
/** Short facts of one bill (cached). */
function po_bill_brief(string $src, int $id): ?array
{
    static $c = [];
    $k = $src . $id; if (array_key_exists($k, $c)) return $c[$k];
    $t = $src === 'sp' ? 'solar_project_bills' : 'bills';
    return $c[$k] = row("SELECT id, bill_type, bill_ref, erp_no, stage, ho_receiving_date, handover_date, submission_date, payment_date FROM $t WHERE id = ?", [$id]);
}
/** What is billed and paid of each PO line. [key => [qty, amt, pqty, pamt, bills => [[src, id, ref, stage, paid, qty]]]] */
function po_alloc(int $docId): array
{
    $o = []; if (!po_lines_ready()) return $o;
    foreach (rows('SELECT * FROM po_bill_lines WHERE doc_id = ? ORDER BY id', [$docId]) as $r) {
        $b = po_bill_brief((string)$r['bill_src'], (int)$r['bill_id']); if (!$b) continue;   // bill deleted: its quantity is open again
        $k = (string)$r['line_key']; $o[$k] ??= ['qty' => 0.0, 'amt' => 0.0, 'pqty' => 0.0, 'pamt' => 0.0, 'bills' => []];
        $o[$k]['qty'] += (float)$r['qty']; $o[$k]['amt'] += (float)$r['amount'];
        if (!empty($b['payment_date'])) { $o[$k]['pqty'] += (float)$r['qty']; $o[$k]['pamt'] += (float)$r['amount']; }
        $o[$k]['bills'][] = ['src' => $r['bill_src'], 'id' => (int)$r['bill_id'], 'ref' => (string)$b['bill_ref'], 'stage' => (string)$b['stage'], 'paid' => $b['payment_date'], 'qty' => (float)$r['qty']];
    }
    return $o;
}
/** Save which lines a bill covers. */
function po_save_pick(int $docId, string $src, int $billId, array $pick): void
{
    if (!$pick || !po_lines_ready()) return;
    foreach ($pick as $x) q('INSERT INTO po_bill_lines (doc_id, line_key, bill_src, bill_id, qty, rate, amount, created_by) VALUES (?,?,?,?,?,?,?,?)',
        [$docId, $x['k'], $src, $billId, round((float)$x['qty'], 4), round((float)$x['rate'], 4), round((float)$x['amount'], 2), uid()]);
}
/** Status of one PO line from its bills: [label, colour class]. */
function po_line_state(float $qty, array $a): array
{
    $bq = (float)($a['qty'] ?? 0); $pq = (float)($a['pqty'] ?? 0);
    if ($bq <= 0.00001) return ['Not billed', 'nb'];
    if ($pq >= $qty - 0.00001) return ['Paid', 'pd'];
    if ($pq > 0.00001) return ['Part paid · ' . erp_qty_txt($pq) . ' of ' . erp_qty_txt($qty), 'pp'];
    $st = []; foreach ($a['bills'] as $b) if (empty($b['paid'])) $st[$b['stage'] ?: 'Bill made'] = 1;
    $lab = $bq < $qty - 0.00001 ? 'Part billed · ' . erp_qty_txt($bq) . ' of ' . erp_qty_txt($qty) : implode(' / ', array_keys($st));
    return [$lab ?: 'Billed', 'bl'];
}
/** The 4 steps of a bill on the PO page. [column, label] */
const PO_STEPS = [['ho_receiving_date', 'At HO'], ['handover_date', 'With Accounts'], ['submission_date', 'In Finance'], ['payment_date', 'Paid']];
const PO_ADV_STEPS = [['adv_invoice_date', 'Advance invoice'], ['adv_submission_date', 'In Finance'], ['adv_paid_date', 'Paid']];
/** The next step a bill can move to (index into PO_STEPS), or null when paid. */
function po_next_step(array $b, array $steps = PO_STEPS): ?int
{
    foreach ($steps as $i => [$col]) if (empty($b[$col])) return $i;
    return null;
}
/** v2.70.1: who moves a PO bill (or the advance) to the step $col.
 *  Solar PO: Amanullah (Section F) up to "In Finance" (bill submitted); after that the ERP's own rights (Paid: Section B).
 *  OFM PO: the ERP's own rights of material bills (HO / With Accounts: Section C; In Finance / Paid: Section B). Admin: all. */
const PO_AMAN_STEPS = [];   // v2.71.0: no step is Amanullah's any more — Solar PO bills move by the ERP's own rights (Abbas: At HO, With Accounts; Accounts: In Finance, Paid)
function po_can_step(array $D, string $src, string $col): bool
{
    if (role() === 'admin') return true;
    if ($src === 'adv' && $col === 'adv_invoice_date') return role() === 'section_c';   // the advance invoice is received by Abbas
    return can_edit($src === 'adv' ? 'solar_project' : ($D['doc_type'] === 'po_solar' ? 'solar_bill' : 'mat_bill'), $col);
}
/** Who enters the step $col of a PO bill (for the "Next: … — by …" note). */
function po_step_who(array $D, string $col): string
{
    return in_array($col, ['ho_receiving_date', 'handover_date', 'adv_invoice_date'], true) ? 'Abbas' : 'Accounts (Irfan)';
}
/** Can this user move any bill of the PO at all? (for the help line) */
function po_can_stage(array $D): bool { foreach (PO_STEPS as [$c]) if (po_can_step($D, 'np', $c)) return true; return false; }
/** v2.70.1: can the advance of this Solar PO still change? '' = yes, else the reason. */
function po_adv_block(array $D): string
{
    $sp = (int)($D['d']['sp_id'] ?? 0); if (!$sp) return '';
    $P = row('SELECT adv_submission_date, adv_paid_date FROM solar_projects WHERE id = ?', [$sp]); if (!$P) return '';
    if (val('SELECT COUNT(*) FROM solar_project_bills WHERE solar_project_id = ? AND payment_date IS NOT NULL', [$sp])) return 'A bill of this PO is already paid, so its advance can no longer change.';
    if (!empty($P['adv_submission_date']) || !empty($P['adv_paid_date'])) return 'The advance is already submitted to Finance, so it can no longer change here.';
    return '';
}
/** v2.70.1: the advance % of a Solar PO is now $pct — its unpaid bills recover that %, and a recorded advance becomes $pct of the PO (removed at 0 %). */
function po_adv_apply(array $D, float $pct, float $poAmount): void
{
    $sp = (int)($D['d']['sp_id'] ?? 0); if (!$sp) return;
    $rec = $pct > 0 ? round($pct / 100, 4) : null;
    foreach (rows("SELECT id, recovery_pct FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = 'solar' AND payment_date IS NULL", [$sp]) as $b)
        if (($b['recovery_pct'] === null) !== ($rec === null) || abs((float)$b['recovery_pct'] - (float)$rec) > 0.00001) { q('UPDATE solar_project_bills SET recovery_pct = ?, updated_by = ? WHERE id = ?', [$rec, uid(), $b['id']]); audit('solar_bill', (int)$b['id'], 'update', 'recovery_pct', $b['recovery_pct'], $rec); }
    $P = row('SELECT adv_amount, adv_invoice_date FROM solar_projects WHERE id = ?', [$sp]);
    if ($P && (float)$P['adv_amount'] > 0) {
        $new = $pct > 0 ? round($poAmount * $pct / 100, 2) : null;
        if ($new === null) { q('UPDATE solar_projects SET adv_amount = NULL, adv_invoice_date = NULL, updated_by = ? WHERE id = ?', [uid(), $sp]); audit('solar_project', $sp, 'update', 'adv_amount', $P['adv_amount'], null); }
        elseif (abs($new - (float)$P['adv_amount']) > 0.004) { q('UPDATE solar_projects SET adv_amount = ?, updated_by = ? WHERE id = ?', [$new, uid(), $sp]); audit('solar_project', $sp, 'update', 'adv_amount', $P['adv_amount'], $new); }
    }
    recalc_solar_project($sp);
}
/** Advance of a Solar PO (Option C): [pct, amount due by the PO, the Solar project row or null]. */
function po_advance(array $D): array
{
    $pct = $D['doc_type'] === 'po_solar' ? erp_num($D['d']['advance_pct'] ?? 0) : 0.0; if ($pct <= 0 || $pct >= 100) $pct = 0.0;
    $sp = !empty($D['d']['sp_id']) ? row('SELECT * FROM solar_projects WHERE id = ?', [(int)$D['d']['sp_id']]) : null;
    return [$pct, round((float)$D['amount'] * $pct / 100, 2), $sp];
}

/** Work done and tax typed on a New Construction bill's own line of the Statement of Account (payment certificate), or null. */
function bill_cert_amounts(int $billId): ?array
{
    $doc = doc_get('np_bill', $billId); $e = (array)($doc['st_edit'][(string)$billId] ?? []);
    if (!isset($e['wd']) || (float)$e['wd'] <= 0) return null;
    return ['wd' => round((float)$e['wd'], 2), 'tax' => round((float)($e['tax'] ?? 0), 2)];
}
/** Copy the certificate's work done and tax into the bill when the bill's own Workdone is still empty. Never on a paid bill (locked),
 *  never on a bill whose Workdone is already filled. Running / final / escalation bills. Returns true when filled. */
function bill_fill_from_cert(int $billId): bool
{
    $b = row('SELECT id, project_id, bill_type, bill_ref, workdone_amount, tax_pct, tax_amount, payment_date FROM bills WHERE id = ?', [$billId]);
    if (!$b || $b['payment_date'] || !in_array($b['bill_type'], ['running', 'final', 'escalation'], true) || (float)$b['workdone_amount'] > 0) return false;
    $c = bill_cert_amounts($billId); if (!$c) return false;
    $pct = $c['wd'] > 0 ? round($c['tax'] / $c['wd'], 9) : 0.0;
    q('UPDATE bills SET workdone_amount = ?, tax_pct = ?, tax_amount = ?, updated_by = ? WHERE id = ?', [$c['wd'], $pct, $c['tax'], uid(), $billId]);
    audit('bill', $billId, 'update', 'workdone_amount', $b['workdone_amount'], $c['wd'] . ' (from the payment certificate)');
    audit('bill', $billId, 'update', 'tax_amount', $b['tax_amount'], $c['tax'] . ' (from the payment certificate)');
    recalc_project_advances((int)$b['project_id']);
    return true;
}
/** New Construction bills whose amount is only on the payment certificate (the bill's own Workdone is empty). */
function cert_only_bills(): array
{
    $o = [];
    foreach (rows("SELECT b.id, b.erp_no, b.bill_ref, b.bill_type, b.stage, b.payment_date, b.project_id, p.unit_id, p.name pname FROM bills b JOIN projects p ON p.id = b.project_id
                   JOIN bill_docs d ON d.entity = 'np_bill' AND d.ref_id = b.id WHERE IFNULL(b.workdone_amount,0) = 0 AND b.bill_type IN ('running','final','escalation','retention','material') ORDER BY b.id") as $r) {
        $c = bill_cert_amounts((int)$r['id']); $doc = doc_get('np_bill', (int)$r['id']);
        if (!$c && empty($doc['ipc_amt']) && empty($doc['st_edit'])) continue;
        $r['c'] = $c; $o[] = $r;
    }
    return $o;
}


/* ---------------------------------------------------------------- v2.71.0: Solar PO bills — Abbas receives & tags, Amanullah adds the item details, Irfan makes the sheets and pays */
/** true once database update 071 has been run. */
function po_det_ready(): bool
{
    static $ok = null;
    if ($ok === null) { try { $ok = (int)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'po_links' AND COLUMN_NAME = 'det_state'") === 1; } catch (Throwable $e) { $ok = false; } }
    return $ok;
}
/** Abbas (Section C) receives Solar bills at HO and tags them to the PO; Admin too. */
function po_can_receive(): bool { return in_array(role(), ['admin', 'section_c'], true); }
/** v2.73.0: Abbas (Section C) ticks the PO items (Unit IDs) of a Solar bill when he receives it; Admin too. Amanullah only revises the PO when an invoice is above it. */
function po_can_detail(): bool { return in_array(role(), ['admin', 'section_c'], true); }
/** Irfan (Section B) makes the Solar payment certificate and statement of account; Admin too. */
function sp_doc_can(): bool { return in_array(role(), ['admin', 'section_b'], true); }
/** Solar POs issued (not closed / cancelled) — a bill can be tagged to them: [doc row + d + open]. */
function po_solar_open(): array
{
    $o = [];
    foreach (rows("SELECT * FROM erp_docs WHERE doc_type = 'po_solar' AND status = 'issued' ORDER BY doc_date DESC, id DESC") as $D) {
        $D['d'] = json_decode((string)$D['data'], true) ?: []; $S = po_status($D, po_links((int)$D['id']));
        $D['open'] = $S['open']; $D['billed'] = $S['billed']; $o[] = $D;   // v2.73.0: a fully billed (not closed) PO is listed too — an invoice above it needs a PO revision
    }
    return $o;
}
/** The PO link of a Solar PO bill (with the state of its item details), or null. */
function po_link_of_sp(int $billId): ?array
{
    if (!po_lines_ready()) return null;
    return row("SELECT * FROM po_links WHERE bill_src = 'sp' AND bill_id = ?", [$billId]) ?: null;
}
/** State of the item details of a linked bill: pending (waiting for Amanullah), returned (sent back to Abbas), done. Older links: done. */
function po_det_state(array $link): string { return (string)($link['det_state'] ?? '') ?: 'done'; }
/** Abbas receives a Solar bill at HO and tags it to the PO: the bill is made in the PO's Solar project with the bill amount;
 *  its items are added by Amanullah. Returns the bill id. */
function po_receive_bill(array $D, float $amount, string $inv, ?string $invDate, ?string $hoDate, string $supplier = ''): int
{
    $spId = po_solar_project($D);
    $seq = (int)val("SELECT IFNULL(MAX(seq_no),0) + 1 FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = 'solar'", [$spId]);
    if ($seq > 99) throw new RuntimeException('This PO already has 99 bills.');
    $ref = 'Solar ' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
    $adv = erp_num($D['d']['advance_pct'] ?? 0); $rec = $adv > 0 && $adv < 100 ? round($adv / 100, 4) : null;
    q('INSERT INTO solar_project_bills (solar_project_id, bill_type, seq_no, bill_ref, supplier_name, workdone_amount, invoice_ref, invoice_date, ho_receiving_date, recovery_pct, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$spId, 'solar', $seq, $ref, $supplier !== '' ? $supplier : (string)$D['party'], round($amount, 2), $inv ?: null, $invDate, $hoDate, $rec, uid()]);
    $bid = (int)db()->lastInsertId();
    audit('solar_bill', $bid, 'create', null, null, $ref . ' received at HO for PO ' . $D['doc_no'] . ' · ' . number_format($amount, 2));
    recalc_solar_project($spId); erp_fill_missing();
    q('INSERT INTO po_links (doc_id, bill_src, bill_id, amount, det_state, created_by) VALUES (?,?,?,?,?,?)', [$D['id'], 'sp', $bid, round($amount, 2), 'pending', uid()]);
    return $bid;
}
/** Amanullah saves the item details of a received bill. The items must add up to the bill amount. The last bill of the PO recovers whatever advance is left. */
function po_save_details(array $D, int $billId, array $pick): void
{
    $L = po_link_of_sp($billId); $B = row('SELECT * FROM solar_project_bills WHERE id = ?', [$billId]);
    if (!$L || (int)$L['doc_id'] !== (int)$D['id'] || !$B) throw new RuntimeException('This bill is not on this PO.');
    if (!empty($B['payment_date']) || !empty($B['handover_date'])) throw new RuntimeException('This bill is already with Accounts, so its items cannot change.');
    $tot = round(array_sum(array_column($pick, 'amount')), 2); $amt = round((float)$B['workdone_amount'], 2);
    if ($tot < $amt - 1) throw new RuntimeException('The items (' . number_format($tot, 2) . ') are less than the bill (' . number_format($amt, 2) . ') by Rs ' . number_format($amt - $tot, 2) . '. The invoice is higher than the PO: revise the PO first (with the additional approval), or send the bill back to Abbas if the invoice is wrong.');
    $note = null;
    if ($tot > $amt + 1) {   // v2.72.0: invoice lower than the PO value of its items -> no PO revision; the items carry the invoice amount, the difference is a saving
        $note = 'Invoice Rs ' . number_format($amt, 2) . ' is less than the PO value of its items Rs ' . number_format($tot, 2) . ' — saving Rs ' . number_format($tot - $amt, 2);
        $f = $amt / $tot; $run = 0.0; $n = count($pick);
        foreach ($pick as $i => &$x) { $x['amount'] = $i === $n - 1 ? round($amt - $run, 2) : round($x['amount'] * $f, 2); $run += $x['amount']; }
        unset($x);
    }
    q("DELETE FROM po_bill_lines WHERE doc_id = ? AND bill_src = 'sp' AND bill_id = ?", [$D['id'], $billId]);
    po_save_pick((int)$D['id'], 'sp', $billId, $pick);
    q('UPDATE po_links SET det_state = ?, det_note = ?, det_by = ?, det_at = NOW() WHERE id = ?', ['done', $note, uid(), $L['id']]);
    $last = true; $AL = po_alloc((int)$D['id']); foreach (po_bill_lines_of($D) as $k => $ln) if ((float)($AL[$k]['qty'] ?? 0) < erp_num($ln['qty']) - 0.00001) { $last = false; break; }
    $adv = erp_num($D['d']['advance_pct'] ?? 0);
    if ($adv > 0 && $adv < 100) { $rec = $last ? 1.0 : round($adv / 100, 4);   // the last bill: the balance of the advance
        if (abs((float)$B['recovery_pct'] - $rec) > 0.00001) { q('UPDATE solar_project_bills SET recovery_pct = ?, updated_by = ? WHERE id = ?', [$rec, uid(), $billId]); audit('solar_bill', $billId, 'update', 'recovery_pct', $B['recovery_pct'], $rec); } }
    audit('solar_bill', $billId, 'update', 'po_items', null, count($pick) . ' item(s) of PO ' . $D['doc_no'] . ' · ' . number_format($tot, 2));
    recalc_solar_project((int)$B['solar_project_id']);
}
/** Figures of a Solar PO bill for its sheets: one row per campus, deductions, tax, payable. */
function sp_bill_figs(int $billId): ?array
{
    $B = row('SELECT b.*, s.adv_amount, s.adv_recovered FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id WHERE b.id = ?', [$billId]); if (!$B) return null;
    $doc = doc_get('sp_bill', $billId);
    $wd = (float)$B['workdone_amount']; $adv = (float)$B['adv_deduction'];
    $oth = []; foreach ([1, 2] as $i) if (trim((string)($doc['ded' . $i . '_t'] ?? '')) !== '' && (float)($doc['ded' . $i . '_v'] ?? 0) != 0) $oth[] = [(string)$doc['ded' . $i . '_t'], round((float)$doc['ded' . $i . '_v'], 2)];
    $othT = round(array_sum(array_column($oth, 1)), 2);
    $exc = ($doc['tax_mode'] ?? 'inc') === 'exc'; $whtP = $exc ? (float)($doc['wht_pct'] ?? 0) : 0.0;
    $base = round($wd - $adv - $othT, 2); $wht = $exc ? round($base * $whtP / 100, 2) : 0.0;
    return ['B' => $B, 'doc' => $doc, 'wd' => $wd, 'adv' => $adv, 'oth' => $oth, 'othT' => $othT, 'exc' => $exc, 'whtP' => $whtP, 'base' => $base, 'wht' => $wht, 'net' => round($base - $wht, 2),
            'recp' => (float)$B['recovery_pct']];
}
/** Net amount to pay on a Solar PO bill (after the withholding tax typed on its sheet), or null when it has no sheet figures. */
function sp_bill_net(int $billId): ?float { $F = sp_bill_figs($billId); return $F ? $F['net'] : null; }


/* ---------------------------------------------------------------- v2.72.0: invoice above the PO -> PO revision with additional approval; invoice below -> saving */
/** PO value of the items not yet billed (left qty x PO rate). */
function po_items_left_value(array $D): float
{
    $AL = po_alloc((int)$D['id']); $v = 0.0;
    foreach (po_bill_lines_of($D) as $k => $ln) $v += max(0.0, erp_num($ln['qty']) - (float)($AL[$k]['qty'] ?? 0)) * erp_num($ln['rate']);
    return round($v, 2);
}
/** How much a received bill (waiting for its items) is above what is left on the PO: 0 = fits. Bills waiting before it on the same PO are counted first. */
function po_bill_over(array $D, int $billId): float
{
    $left = po_items_left_value($D);
    foreach (rows("SELECT l.bill_id, b.workdone_amount FROM po_links l JOIN solar_project_bills b ON b.id = l.bill_id WHERE l.doc_id = ? AND l.bill_src = 'sp' AND l.det_state IN ('pending','returned') AND b.payment_date IS NULL ORDER BY l.id", [$D['id']]) as $r) {
        $a = (float)$r['workdone_amount'];
        if ((int)$r['bill_id'] === $billId) return round(max(0.0, $a - max(0.0, $left)), 2);
        $left -= $a;
    }
    return 0.0;
}
