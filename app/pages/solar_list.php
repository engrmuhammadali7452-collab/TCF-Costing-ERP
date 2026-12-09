<?php
/** Solar — projects with solar amounts, Solar Build Year, solar advance recovery and solar bills. */
$sfy = (string)get('sfy', '');
$onlySolar = get('show') === 'data';   // default: every New Project is listed here automatically
$hasSolar = '(p.solar_requisition IS NOT NULL OR p.solar_awarded IS NOT NULL OR p.solar_build_year_id IS NOT NULL OR EXISTS (SELECT 1 FROM bills b WHERE b.project_id=p.id AND b.bill_type IN ("solar","solar_final")) OR EXISTS (SELECT 1 FROM advances a WHERE a.project_id=p.id AND a.advance_type="solar"))';
$w = 'p.non_budgeted = 0' . ($onlySolar ? " AND $hasSolar" : '');
$qs = trim((string)get('q', '')); if ($qs !== '') $w .= ' AND (p.name LIKE ? OR p.unit_id LIKE ?)';
$pp = $qs !== '' ? ["%$qs%", "%$qs%"] : [];
if ($sfy !== '') { $w .= ' AND sy.value = ?'; $pp[] = $sfy; }
$P = rows("SELECT p.id, p.unit_id, p.name, p.solar_requisition, p.solar_awarded, sy.value AS solar_fy, a.amount AS adv, a.recovered_amount AS rec, a.pending_amount AS bal,
  (SELECT IFNULL(SUM(workdone_amount),0) FROM bills b WHERE b.project_id=p.id AND b.bill_type IN ('solar','solar_final')) AS wd,
  (SELECT IFNULL(SUM(CASE WHEN payment_date IS NOT NULL THEN workdone_amount ELSE 0 END),0) FROM bills b WHERE b.project_id=p.id AND b.bill_type IN ('solar','solar_final')) AS paid
  FROM projects p LEFT JOIN lookups sy ON sy.id=p.solar_build_year_id LEFT JOIN advances a ON a.project_id=p.id AND a.advance_type='solar' WHERE $w ORDER BY p.name", $pp);
$B = rows("SELECT b.*, v.net_payable, p.name FROM bills b JOIN v_bill_paid v ON v.id=b.id JOIN projects p ON p.id=b.project_id WHERE b.bill_type IN ('solar','solar_final') ORDER BY p.name, b.bill_type, b.seq_no");
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="solar_list"><?= sel('sfy', array_combine(fy_list(), fy_list()), $sfy, 'Solar Build Year') ?><?= sel('show', ['data' => 'Only projects with solar data'], $onlySolar ? 'data' : '', 'Show') ?>
<div><label>Search</label><input class="search" name="q" value="<?= h($qs) ?>" placeholder="Project or Unit ID"></div><div><button class="btn sm">Apply</button></div></form>
<div class="section-title">New Projects — solar <span class="muted" style="font-weight:400;font-size:11px">every project raised in New Projects appears here automatically · click a project to enter its solar details, solar advance and solar bills</span></div>
<?= ledger([['Unit ID', 'unit_id'], ['Project', fn($r) => '<a href="' . h(url('project', ['id' => $r['id'], 'sec' => 'solar'])) . '">' . h($r['name']) . '</a>', 'html'], ['Solar Build Year', 'solar_fy'], ['Requisition', 'solar_requisition', 'money'], ['Awarded', 'solar_awarded', 'money'],
    ['Solar advance', 'adv', 'money'], ['Recovered', 'rec', 'money'], ['Balance', 'bal', 'money'], ['Bills workdone', 'wd', 'money'], ['Paid', 'paid', 'money']], $P, 'No projects.', true, 0) ?>
<div class="section-title">Solar bills</div>
<?= ledger([['Project', 'name'], ['Bill', fn($b) => '<a href="' . h(url('bill', ['id' => $b['id']])) . '">' . h($b['bill_ref']) . '</a>', 'html'], ['Supplier', 'supplier_name'], ['Invoice', 'invoice_date', 'date'], ['Payment', 'payment_date', 'date'],
    ['Workdone', 'workdone_amount', 'money'], ['Recovery %', 'recovery_pct', 'pct'], ['Adv. deduction', 'adv_deduction', 'money'], ['Net payable', 'net_payable', 'money'], ['Stage', fn($b) => stage_stamp($b['stage']), 'html']], $B, 'No solar bills yet.') ?>
<div class="section-title" style="display:flex;justify-content:space-between;align-items:center">Solar Only projects <span class="muted" style="font-weight:400;font-size:11px">solar at existing schools — not new projects</span>
<?php if (in_array(role(), ['admin', 'section_f'], true)): ?><a class="btn sm no-print" href="<?= h(url('sp_project')) ?>">+ New Solar Only project</a><?php endif; ?></div>
<?php $SP = rows("SELECT sp.*, (SELECT IFNULL(SUM(workdone_amount),0) FROM solar_project_bills b WHERE b.solar_project_id=sp.id) wd,
  (SELECT IFNULL(SUM(CASE WHEN payment_date IS NOT NULL THEN workdone_amount ELSE 0 END),0) FROM solar_project_bills b WHERE b.solar_project_id=sp.id) paid,
  (SELECT IFNULL(SUM(CASE WHEN payment_date IS NULL AND stage IS NOT NULL THEN net_payable ELSE 0 END),0) FROM solar_project_bills b WHERE b.solar_project_id=sp.id) pend
  FROM solar_projects sp" . ($sfy !== '' ? ' WHERE sp.solar_build_year = ?' : '') . " ORDER BY sp.name", $sfy !== '' ? [$sfy] : []);
echo ledger([['Unit ID', 'unit_id'], ['Project', fn($r) => '<a href="' . h(url('sp_project', ['id' => $r['id']])) . '">' . h($r['name']) . '</a>', 'html'], ['Contractor / Supplier', 'contractor_name'], ['Build Year', 'solar_build_year'], ['Region', 'region'], ['Programme', 'programme'], ['Unit Config', 'unit_config'],
    ['Requisition', 'solar_requisition', 'money'], ['Awarded', 'solar_awarded', 'money'], ['Advance', 'adv_amount', 'money'], ['Recovered', 'adv_recovered', 'money'], ['Bills workdone', 'wd', 'money'],
    ['Paid', 'paid', 'money'], ['Pending payable', 'pend', 'money']], $SP, 'No Solar Only projects yet.'); ?>
<p class="muted" style="font-size:11.5px">No retention and no tax on solar: Net Payable = Workdone − advance deduction. The Solar Final bill recovers whatever solar advance is left. Solar Build Year decides which year's solar budget a project uses.</p>
<?php render_page('Solar Projects & Bills', ob_get_clean(), count($P) . ' projects with solar');
