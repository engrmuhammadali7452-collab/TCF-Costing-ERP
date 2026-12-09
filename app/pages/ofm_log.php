<?php
/** OFM Log Book (v2.66.0) — School Building R&M: OFM material issued, paid to the supplier and recovered from the contractor's bills, per project.
 *  For the year-end check. Read-only. Entries are made on the R&M project (Naveed / Inam) and on the contractor's bill (Ammad). */
$fy = (string)get('fy', cur_fy()); $stF = (string)get('st', '');
$mgmt = role() === 'management';
if (!ofm_ready()) { render_page('OFM Log Book', '<div class="flash warn">Run the database update first: Settings → Database updates → Run updates.</div>'); return; }
$PJ = []; foreach (rows('SELECT id, campus, manual_campus, unit_ids, region, manual_region, contractor_name, status, financial_year FROM v_maint_projects WHERE financial_year = ?', [$fy]) as $p) $PJ[(int)$p['id']] = $p;
$LG = ofm_ledgers(array_keys($PJ));
$ST = array_map(fn($x) => $x[0], OFM_ST);
$R = [];
foreach ($LG as $pid => $x) {
    if ($stF !== '' && $x['st'] !== $stF) continue;
    $p = $PJ[$pid];
    $R[] = ['pid' => $pid, 'n' => trim((string)($p['campus'] ?: $p['manual_campus'])) ?: '#' . $pid, 'u' => (string)$p['unit_ids'], 'rg' => trim((string)($p['region'] ?: $p['manual_region'])), 'c' => $mgmt ? '' : (string)$p['contractor_name'],
        'm' => $x['label'], 'is' => $x['issued'], 'sb' => $x['sup_billed'], 'sp' => $x['sup_paid'], 'rc' => $x['rec'], 'bl' => $x['bal'], 'st' => $x['st'], 'ps' => $p['status'], 'src' => $x['basis_src'],
        'notes' => implode(' | ', array_filter(array_map(fn($d) => $d['ofm_note'] ? $d['bill_ref'] . ': ' . $d['ofm_note'] : '', $x['deds'])))];
}
usort($R, fn($a, $b) => $b['bl'] <=> $a['bl']);
$IS = []; $SB = []; $DD = [];
foreach ($LG as $pid => $x) {
    if ($stF !== '' && $x['st'] !== $stF) continue;
    $nm = trim((string)($PJ[$pid]['campus'] ?: $PJ[$pid]['manual_campus'])) ?: '#' . $pid;
    foreach ($x['issues'] as $o) $IS[] = $o + ['pn' => $nm];
    foreach ($x['sup'] as $b) $SB[] = $b + ['pn' => $nm];
    foreach ($x['deds'] as $b) $DD[] = $b + ['pn' => $nm, 'con' => $mgmt ? '' : (string)$PJ[$pid]['contractor_name']];
}
$T = fn($k) => array_sum(array_column($R, $k));
if (get('xlsx') && is_admin()) {
    $sh = fn($title, $head, $types, $rows) => ['title' => $title, 'head' => $head, 'types' => $types, 'rows' => $rows];
    xlsx_send('OFM_Log_Book_RM_' . $fy . '.xlsx', [
        'By project' => $sh('OFM Log Book — School Building R&M — FY ' . $fy, ['Project', 'Unit ID', 'Region', 'Contractor', 'OFM material', 'Issued value', 'Supplier billed', 'Paid to supplier', 'Recovered from contractor', 'Balance to recover', 'Recovery status', 'Project status', 'To recover based on', 'Notes (less deducted)'],
            ['text', 'text', 'text', 'text', 'text', 'money', 'money', 'money', 'money', 'money', 'text', 'text', 'text', 'text'],
            array_map(fn($r) => [$r['n'], $r['u'], $r['rg'], $r['c'], $r['m'], $r['is'], $r['sb'], $r['sp'], $r['rc'], $r['bl'], $ST[$r['st']], $r['ps'], $r['src'], $r['notes']], $R)),
        'OFM issued' => $sh('OFM material issued', ['Date', 'Project', 'Material', 'Supplier', 'DC No.', 'Qty', 'Unit', 'Value', 'Status', 'Entered by', 'Remarks / cancel reason'], ['text', 'text', 'text', 'text', 'text', 'num', 'text', 'money', 'text', 'text', 'text'],
            array_map(fn($o) => [dmy($o['issue_date']), $o['pn'], $o['material'], $o['supplier'], $o['dc_no'], $o['qty'] !== null ? (float)$o['qty'] : null, $o['unit'], (float)$o['value'], $o['status'], $o['byname'], $o['status'] === 'cancelled' ? 'Cancelled: ' . $o['cancel_reason'] : $o['remarks']], $IS)),
        'Supplier bills' => $sh('OFM supplier bills', ['Project', 'Bill', 'ERP No.', 'Supplier', 'Amount', 'Stage', 'Paid on'], ['text', 'text', 'text', 'text', 'money', 'text', 'text'],
            array_map(fn($b) => [$b['pn'], $b['bill_ref'], $b['erp_no'], $b['supplier_name'], (float)$b['total_amount'], $b['stage'], dmy($b['payment_date'])], $SB)),
        'Recovered' => $sh('OFM recovered from contractor bills', ['Project', 'Contractor', 'Bill', 'ERP No.', 'OFM deducted', 'Note', 'Stage', 'Paid on'], ['text', 'text', 'text', 'text', 'money', 'text', 'text', 'text'],
            array_map(fn($b) => [$b['pn'], $b['con'], $b['bill_ref'], $b['erp_no'], (float)$b['ofm_deduct'], $b['ofm_note'], $b['stage'], dmy($b['payment_date'])], $DD))]);
}
$plink = fn($pid, $n) => $mgmt ? h($n) : '<a href="' . h(url('maint_project', ['id' => $pid])) . '">' . h($n) . '</a>';
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="ofm_log"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?><?= sel('st', $ST, $stF, 'Recovery status') ?>
<div><button class="btn sm">Apply</button></div><?php if (is_admin()): ?><div><a class="btn sm ghost" href="<?= h(url('ofm_log', ['fy' => $fy, 'st' => $stF ?: null, 'xlsx' => 1])) ?>">Download Excel</a></div><?php endif; ?>
<div><a class="btn sm ghost" href="<?= h(url('maint_dash')) ?>">← R&amp;M Dashboard</a></div></form>
<?= kpis([['OFM jobs', (string)count($R), '', [['Issued', big($T('is'))]]], ['Paid to supplier', big($T('sp')), 't4', [['Supplier billed', big($T('sb'))]]], ['Recovered from contractors', big($T('rc')), 't2'],
          ['Balance to recover', big(array_sum(array_map(fn($r) => max(0, $r['bl']), $R))), 't5', [['Projects', (string)count(array_filter($R, fn($r) => $r['bl'] > 0.5))]]],
          ['Recovered more than paid', big(array_sum(array_map(fn($r) => max(0, -$r['bl']), $R))), 't3', [['Projects', (string)count(array_filter($R, fn($r) => $r['bl'] < -0.5))]]]], 'k5') ?>
<div class="section-title">By project <span class="muted" style="font-weight:400;font-size:11px">to recover = paid to the supplier (else the supplier's bill, else the issued value) − recovered from the contractor</span></div>
<?= ledger(array_merge([['Project', fn($r) => $plink($r['pid'], $r['n']), 'html'], ['Unit ID', 'u'], ['Region', 'rg']], $mgmt ? [] : [['Contractor', 'c']], [['OFM material', 'm'], ['Issued', 'is', 'money'], ['Supplier billed', 'sb', 'money'], ['Paid to supplier', 'sp', 'money'],
    ['Recovered', 'rc', 'money'], ['Balance', 'bl', 'money'], ['Recovery status', fn($r) => '<span style="font-weight:600;color:' . OFM_ST[$r['st']][1] . '">' . h(OFM_ST[$r['st']][0]) . '</span>', 'html'], ['Project status', 'ps'], ['Notes (less deducted)', 'notes']]), $R, 'No OFM on R&M projects of FY ' . $fy . ' yet.') ?>
<div class="grid2" style="margin-top:16px"><div>
<div class="section-title">OFM material issued</div>
<?= ledger([['Date', 'issue_date', 'date'], ['Project', fn($o) => $plink((int)$o['maint_project_id'], $o['pn']), 'html'], ['Material', 'material'], ['Supplier', 'supplier'], ['DC No.', 'dc_no'], ['Qty', fn($o) => $o['qty'] !== null ? rtrim(rtrim(number_format((float)$o['qty'], 3), '0'), '.') . ' ' . h((string)$o['unit']) : '', 'html'], ['Value', 'value', 'money'],
    ['Status', fn($o) => $o['status'] === 'active' ? 'Active' : '<span class="muted">Cancelled — ' . h((string)$o['cancel_reason']) . '</span>', 'html'], ['By', 'byname']], $IS, 'No OFM issue entered yet.', false) ?>
<div class="section-title">OFM supplier bills (paid to supplier)</div>
<?= ledger([['Project', fn($b) => $plink((int)$b['maint_project_id'], $b['pn']), 'html'], ['Bill', 'bill_ref'], ['Supplier', 'supplier_name'], ['Amount', 'total_amount', 'money'], ['Stage', 'stage'], ['Paid on', 'payment_date', 'date']], $SB, 'No OFM supplier bill.') ?>
</div><div>
<div class="section-title">Recovered from contractor bills</div>
<?= ledger(array_merge([['Project', fn($b) => $plink((int)$b['maint_project_id'], $b['pn']), 'html']], $mgmt ? [] : [['Contractor', 'con']], [['Bill', fn($b) => $mgmt ? h($b['bill_ref']) : '<a href="' . h(url('maint_bill', ['id' => $b['id']])) . '">' . h($b['bill_ref']) . '</a>', 'html'], ['OFM deducted', 'ofm_deduct', 'money'], ['Note', 'ofm_note'], ['Stage', 'stage'], ['Paid on', 'payment_date', 'date']]), $DD, 'Nothing recovered yet.') ?>
</div></div>
<p class="muted" style="font-size:11.5px">Naveed (Section D) or Inam (Section A) records OFM material on the R&amp;M project; the supplier is paid through the project's OFM bill; Ammad (Section E) deducts it on the contractor's running / final bill ("OFM deduction"), with a note when less is deducted. Nothing here can be changed or deleted.</p>
<?php render_page('OFM Log Book — R&M', ob_get_clean(), 'OFM material: paid to supplier vs recovered from contractors · FY ' . $fy);
