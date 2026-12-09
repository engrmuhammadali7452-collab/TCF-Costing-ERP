<?php
/** Projects where services are paid ahead of material / OFM (services paid % > 30% and > material paid %). */
require_role('admin');
$P = rows('SELECT f.*, p.award_building, p.award_tax, p.award_material FROM v_project_financials f JOIN projects p ON p.id = f.project_id ORDER BY f.name');
$pb = paid_by_type(); $L = [];
foreach ($P as $f) { $X = project_parts($f, $pb[(int)$f['project_id']] ?? []);
    if ($X['flag']) $L[] = ['id' => $f['project_id'], 'rq' => (int)$f['no_of_requisitions'], 'name' => $f['name'], 'fy' => $f['build_year'], 'c' => $f['contractor_name'], 'sa' => $X['parts']['services']['award'], 'sp' => $X['parts']['services']['pct_bills'],
        'ma' => $X['mat']['award'], 'mp' => $X['mat']['pct'], 'gap' => $X['parts']['services']['pct_bills'] - (float)$X['mat']['pct']]; }
usort($L, fn($a, $b) => $b['gap'] <=> $a['gap']);
$Pc = fn($v) => $v === null ? '—' : number_format((float)$v * 100, 1) . '%';
if (get('xlsx')) xlsx_send('Flagged_Projects.xlsx', ['Flagged' => ['title' => 'Projects with services paid ahead of material / OFM', 'head' => ['Project', 'Build Year', 'Contractor', 'Services awarded', 'Services paid %', 'Material/OFM awarded', 'Material/OFM paid %', 'Gap (points)'],
    'types' => ['text', 'text', 'text', 'money', 'pct', 'money', 'pct', 'pct'], 'rows' => array_map(fn($r) => [$r['name'], $r['fy'], $r['c'], $r['sa'], $r['sp'], $r['ma'], $r['mp'], $r['gap']], $L)]]);
$tools = '<a href="' . h(url('flagged', ['xlsx' => 1])) . '">Download Excel</a>';
echo str_replace('%TOOLS%', $tools, a4_open('Flagged Projects — Services ahead of Material', count($L) . ' project(s) flagged · ' . array_sum(array_column($L, 'rq')) . ' requisition(s)'));
?>
<div class="<?= $L ? 'flagbox' : 'okbox' ?>"><?= $L ? '<b>' . count($L) . ' project(s)</b> (' . array_sum(array_column($L, 'rq')) . ' requisitions) have services paid above 30% and ahead of material / OFM.' : 'No project is flagged.' ?></div>
<table class="t"><thead><tr><th>Project</th><th>Build Year</th><th>Contractor</th><th class="n">Services awarded</th><th class="n">Services paid</th><th class="n">Material/OFM awarded</th><th class="n">Material/OFM paid</th><th class="n">Gap</th></tr></thead><tbody>
<?php foreach ($L as $r): ?><tr class="flag"><td><a href="<?= h(url('project_report', ['id' => $r['id']])) ?>"><?= h($r['name']) ?></a></td><td><?= h($r['fy']) ?></td><td><?= h($r['c']) ?></td><td class="n"><?= number_format($r['sa']) ?></td><td class="n"><b><?= $Pc($r['sp']) ?></b></td><td class="n"><?= number_format($r['ma']) ?></td><td class="n"><?= $Pc($r['mp']) ?></td><td class="n"><?= number_format($r['gap'] * 100, 1) ?> pts</td></tr><?php endforeach; ?>
</tbody></table>
<?= a4_close('Rule: services paid % through Running / Final bills (old Paid Till lump sums are not split, so not used) is above 30% and higher than material / OFM paid % (Material + OFM bills vs Expected Cost of OFM Steel Material). Only projects with a material / OFM award are checked.') ?>
