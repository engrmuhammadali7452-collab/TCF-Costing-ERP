<?php
/** v2.68.0 — LOA lists: New Construction (made by Abbas) and Solar (made by Amanullah). $LOA_TYPE: loa_nc | loa_solar. The R&M LOA stays on each R&M project, as before. */
if (!erp_docs_ready()) { erp_docs_not_ready('Letters of Award'); return; }
if (!erp_doc_can_view()) redirect('dashboard');
$q = trim((string)get('q', ''));
$R = rows("SELECT d.*, p.name pname, p.unit_id punit FROM erp_docs d LEFT JOIN projects p ON p.id = d.project_id WHERE d.doc_type = ? ORDER BY d.id DESC", [$LOA_TYPE]);
if ($q !== '') $R = array_values(array_filter($R, fn($d) => stripos($d['doc_no'] . ' ' . $d['party'] . ' ' . $d['pname'] . ' ' . $d['punit'] . ' ' . $d['data'], $q) !== false));
$sol = $LOA_TYPE === 'loa_solar';
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="<?= h($LOA_TYPE) ?>"><div><label>Search</label><input type="text" name="q" value="<?= h($q) ?>" placeholder="LOA No., contractor, project, campus"></div><div><button class="btn sm">Apply</button></div>
<?php if (erp_doc_can_make($LOA_TYPE)): ?><div><a class="btn sm" href="<?= h(url('loa_doc', ['new' => $LOA_TYPE])) ?>">+ New <?= $sol ? 'Solar' : 'New Construction' ?> LOA</a></div><?php endif; ?></form>
<?= kpis([['LOAs issued', (string)count(array_filter($R, fn($d) => $d['status'] !== 'cancelled'))], ['Awarded amount', big(array_sum(array_map(fn($d) => $d['status'] !== 'cancelled' ? (float)$d['amount'] : 0, $R))), 't2'],
          ['Cancelled', (string)count(array_filter($R, fn($d) => $d['status'] === 'cancelled')), 't5']], 'k3') ?>
<?= ledger([['LOA No.', fn($d) => '<a href="' . h(url('loa_doc', ['id' => $d['id']])) . '">' . h(erp_doc_no_label($d)) . '</a>', 'html'], ['Date', 'doc_date', 'date'],
    $sol ? ['Job', 'material'] : ['Project', fn($d) => trim(($d['punit'] ? $d['punit'] . ' · ' : '') . $d['pname'] . ' · ' . $d['material'])], ['Contractor', 'party'], ['Amount', 'amount', 'money'],
    ['Status', fn($d) => $d['status'] === 'cancelled' ? '<span class="muted">Cancelled</span>' : 'Issued', 'html'], ['PDF', fn($d) => '<a href="' . h(url('loa_doc', ['id' => $d['id'], 'pdf' => 1])) . '">Download</a>', 'html']], $R, 'No LOA made in the ERP yet.') ?>
<p class="muted" style="font-size:11.5px"><?= $sol ? 'Solar LOAs are made by Amanullah (Section F) and Admin, in the layout of the Hasnain Techno LOA. Job type Solar New Installation counts as CAPEX, Solar Repair & Maintenance as OPEX.' : 'New Construction LOAs are made by Abbas (Section C) and Admin, in the R&M LOA layout, from the project\'s award (Services or Material Supply). The LOA No. typed on the project by Irfan is not changed.' ?> LOA numbers follow the ERP No. pattern (<?= $sol ? '2627-SOL-LOA-001' : '2627-NC-LOA-001' ?>) and can be typed over. Wording comes from Setup → PO &amp; LOA Templates.</p>
<?php render_page($sol ? 'Solar LOA' : 'New Construction LOA', ob_get_clean(), $sol ? 'Letters of Award — Solar (new installation and repair)' : 'Letters of Award — New Construction');
