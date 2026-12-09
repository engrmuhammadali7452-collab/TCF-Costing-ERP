<?php
/** v2.68.0 — PO lists: PO Register (all POs, Overview), OFM Purchase Orders (New Construction) and Solar POs (Solar). $LIST_TYPE: null | po_ofm | po_solar */
if (!erp_docs_ready()) { erp_docs_not_ready('PO Register'); return; }
if (!erp_doc_can_view()) redirect('dashboard');
$stF = (string)get('st', ''); $q = trim((string)get('q', ''));
$ALL = po_register_rows($LIST_TYPE);
$R = array_values(array_filter($ALL, function ($d) use ($stF, $q) {
    if ($stF !== '' && $d['pos']['st'] !== $stF) return false;
    if ($q !== '' && stripos($d['doc_no'] . ' ' . $d['party'] . ' ' . $d['pr_no'] . ' ' . $d['pname'] . ' ' . $d['punit'] . ' ' . ($d['d']['project_name'] ?? ''), $q) === false) return false;
    return true; }));
$live = array_filter($ALL, fn($d) => $d['status'] !== 'cancelled');
$cnt = fn(array $sts) => count(array_filter($live, fn($d) => in_array($d['pos']['st'], $sts, true)));
$sum = fn(string $k, array $set) => array_sum(array_map(fn($d) => (float)$d['pos'][$k], $set));
$page = $LIST_TYPE === 'po_solar' ? 'po_solar' : ($LIST_TYPE === 'po_ofm' ? 'po_ofm' : 'po_register');
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="<?= h($page) ?>">
<?= sel('st', array_map(fn($x) => $x[0], PO_ST), $stF, 'Status') ?><div><label>Search</label><input type="text" name="q" value="<?= h($q) ?>" placeholder="PO No., supplier, PR, project"></div>
<div><button class="btn sm">Apply</button></div>
<?php if ($LIST_TYPE !== 'po_solar' && erp_doc_can_make('po_ofm')): ?><div><a class="btn sm" href="<?= h(url('po', ['new' => 'po_ofm'])) ?>">+ New OFM PO</a></div><?php endif; ?>
<?php if ($LIST_TYPE !== 'po_ofm' && erp_doc_can_make('po_solar')): ?><div><a class="btn sm" href="<?= h(url('po', ['new' => 'po_solar'])) ?>">+ New Solar PO (from PR)</a></div><?php endif; ?>
</form>
<?= kpis([['POs issued', (string)count($live), '', [['PO value', big(array_sum(array_map(fn($d) => (float)$d['amount'], $live)))]]],
          ['Open — no bill yet', (string)$cnt(['open']), 't3', [['Value', big(array_sum(array_map(fn($d) => (float)$d['amount'], array_filter($live, fn($d) => $d['pos']['st'] === 'open'))))]]],
          ['Bill received, not in Finance', (string)$cnt(['received']), 't2'], ['In Finance — payment pending', (string)$cnt(['finance']), 't5'],
          ['Partly billed — still open', (string)$cnt(['part']), 't3'], ['Billed & paid / closed', (string)$cnt(['paid', 'closed']), 't4', [['Still open (committed)', big($sum('open', $live))]]]], 'k6') ?>
<?= ledger([['PO No.', fn($d) => '<a href="' . h(url('po', ['id' => $d['id']])) . '">' . h(erp_doc_no_label($d)) . '</a>', 'html'], ['Type', fn($d) => ERP_DOC_TYPES[$d['doc_type']]['short'] . ' · ' . $d['budget_class']],
    ['Date', 'doc_date', 'date'], ['Project / PR', fn($d) => $d['doc_type'] === 'po_solar' ? trim(($d['pr_no'] ?: '') . ' · ' . count(array_filter($d['d']['lines'] ?? [], fn($l) => empty($l['rm']))) . ' lines') : trim(($d['punit'] ? $d['punit'] . ' · ' : '') . ($d['pname'] ?? ''))],
    ['Supplier', 'party'], ['Material', 'material'], ['PO amount', 'amount', 'money'], ['Billed', fn($d) => $d['pos']['billed'], 'money'], ['Paid', fn($d) => $d['pos']['paid'], 'money'], ['Still open', fn($d) => $d['pos']['open'], 'money'],
    ['Status', fn($d) => '<span style="font-weight:600;color:' . PO_ST[$d['pos']['st']][1] . '">' . h(PO_ST[$d['pos']['st']][0]) . '</span>', 'html']], $R,
    $ALL ? 'No PO matches these filters.' : 'No PO made in the ERP yet.') ?>
<p class="muted" style="font-size:11.5px">Status comes from the bills linked to each PO: no bill → Open; bill not yet in Finance → Bill received; in Finance but not paid → Submitted to Finance; paid but less than the PO → Partly billed. "Still open" (PO − billed) is the money still committed; it is never added to the consumed budget twice. Bills are linked by Abbas (Section C) on the PO page. POs are made by Naveed (Section D) and Admin.</p>
<?php render_page($LIST_TYPE === 'po_solar' ? 'Solar Purchase Orders' : ($LIST_TYPE === 'po_ofm' ? 'OFM Purchase Orders' : 'PO Register'), ob_get_clean(),
    $LIST_TYPE === 'po_solar' ? 'Made from the approved PR · CAPEX / OPEX by the PR' : ($LIST_TYPE === 'po_ofm' ? 'New Construction — OFM material bought by TCF' : 'Every PO: issued → bill → Finance → payment'));
