<?php
require_role('admin');
/** Management report — A4 portrait, print / Save as PDF. Sections: new_projects, solar, maintenance, opex, all. */
$SEC = ['new_projects' => 'New Projects', 'solar' => 'Solar', 'maintenance' => 'School Building R&M', 'opex' => 'Departmental Opex'];
$sec = (string)get('section', 'new_projects'); if ($sec !== 'all' && !isset($SEC[$sec])) $sec = 'new_projects';
[$from, $to, $label] = date_range();
$y = (int)substr($to, 0, 4); $fy = (int)substr($to, 5, 2) >= 7 ? sprintf('%d-%02d', $y, ($y + 1) % 100) : sprintf('%d-%02d', $y - 1, $y % 100);
if (get('fy') && get('preset') === 'fy') $fy = (string)get('fy');
$detail = (bool)get('detail');
$me = row('SELECT full_name FROM users WHERE id = ?', [uid()]);
$M = fn($v) => $v === null || $v === '' ? '—' : number_format((float)$v);
$Mm = function ($v) { $v = (float)$v; if (abs($v) >= 1e9) return 'Rs ' . number_format($v / 1e9, 2) . ' bn'; if (abs($v) >= 1e6) return 'Rs ' . number_format($v / 1e6, 2) . ' M'; return 'Rs ' . number_format($v); };
$P = fn($v) => $v === null ? '—' : number_format((float)$v * 100, 1) . '%';
$sum = fn($l, $k) => array_sum(array_map(fn($r) => (float)($r[$k] ?? 0), $l));
$lbl = ['new_projects' => ['head' => 'Programme', 'adv' => 'Mobilization advances', 'party' => 'Contractor / supplier'],
        'solar' => ['head' => 'Category', 'adv' => 'Solar advances', 'party' => 'Contractor / supplier'],
        'maintenance' => ['head' => 'Budget category', 'adv' => '', 'party' => 'Contractor / supplier'],
        'opex' => ['head' => 'Budget head', 'adv' => 'Staff advances', 'party' => 'Department']];

function bar_svg(array $vals, array $labels, int $w = 680, int $h = 150): string
{
    if (array_sum($vals) <= 0) return '<div class="muted" style="font-size:8pt;padding:6px 0">No payments in this financial year up to the end date.</div>';
    $max = max(1, max($vals ?: [0])); $n = max(1, count($vals)); $bw = ($w - 40) / $n;
    $s = '<svg viewBox="0 0 ' . $w . ' ' . ($h + 34) . '" width="100%" xmlns="http://www.w3.org/2000/svg" style="display:block">';
    $s .= '<line x1="30" y1="' . $h . '" x2="' . $w . '" y2="' . $h . '" stroke="#C9D3CD" stroke-width="1"/>';
    $i = 0;
    foreach ($vals as $k => $v) {
        $bh = $v > 0 ? max(2, ($h - 18) * $v / $max) : 0; $x = 34 + $i * $bw;
        $s .= '<rect x="' . round($x + $bw * 0.15, 1) . '" y="' . round($h - $bh, 1) . '" width="' . round($bw * 0.7, 1) . '" height="' . round($bh, 1) . '" fill="#088C45" rx="2"/>';
        if ($v > 0) $s .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . round($h - $bh - 4, 1) . '" font-size="9" text-anchor="middle" fill="#1D6D52">' . ($v >= 1e6 ? number_format($v / 1e6, 1) . 'M' : number_format($v / 1e3) . 'k') . '</text>';
        $s .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($h + 14) . '" font-size="9" text-anchor="middle" fill="#4F5B55">' . h($labels[$i]) . '</text>';
        $i++;
    }
    return $s . '</svg>';
}
function pbar($p): string { $w = max(0, min(100, (float)$p * 100)); $c = $w > 100 ? '#C0392B' : ($w > 90 ? '#F6921E' : '#088C45');
    return '<div class="pb"><span style="width:' . round($w, 1) . '%;background:' . $c . '"></span></div>'; }
function tbl(array $cols, array $rows, bool $total = true, string $cls = ''): string
{
    $h = '<table class="t ' . $cls . '"><thead><tr>';
    foreach ($cols as $c) $h .= '<th class="' . ($c[2] ?? '') . '">' . h($c[0]) . '</th>';
    $h .= '</tr></thead><tbody>';
    $tot = [];
    foreach ($rows as $r) { $h .= '<tr>'; foreach ($cols as $i => $c) { $v = $c[1] instanceof Closure ? $c[1]($r) : ($r[$c[1]] ?? ''); $raw = $c[3] ?? null;
        if (($c[2] ?? '') === 'n' && $raw !== 'nosum') $tot[$i] = ($tot[$i] ?? 0) + (float)(is_numeric($r[$c[1]] ?? null) ? $r[$c[1]] : 0);
        $h .= '<td class="' . ($c[2] ?? '') . '">' . (($c[2] ?? '') === 'n' && is_numeric($v) ? number_format((float)$v) : $v) . '</td>'; } $h .= '</tr>'; }
    if (!$rows) $h .= '<tr><td colspan="' . count($cols) . '" class="muted">None in this period.</td></tr>';
    elseif ($total) { $h .= '<tr class="tot">'; foreach ($cols as $i => $c) $h .= '<td class="' . ($c[2] ?? '') . '">' . ($i === 0 ? 'Total' : (isset($tot[$i]) ? number_format($tot[$i]) : '')) . '</td>'; $h .= '</tr>'; }
    return $h . '</tbody></table>';
}

$sections = $sec === 'all' ? array_keys($SEC) : [$sec];
$DATA = [];
foreach ($sections as $s) { $D = report_data($s, $from, $to, $fy); $D['X'] = report_extras($D, $fy); $DATA[$s] = $D; }
$title = $sec === 'all' ? 'All Sections — Management Report' : $SEC[$sec] . ' — Management Report';

ob_start(); ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><title><?= h($title . ' · ' . $label) ?></title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
@page{size:A4 portrait;margin:13mm 12mm 15mm 12mm;
  @bottom-left{content:"TCF Cost & Accounts Control · <?= str_replace(['"', '<', '>'], '', $title) ?>";font:8pt Arial,sans-serif;color:#86918B}
  @bottom-right{content:"Page " counter(page) " of " counter(pages);font:8pt Arial,sans-serif;color:#86918B}}
*{box-sizing:border-box}
body{margin:0;background:#E9EEEB;font:9.5pt/1.35 "Segoe UI",Arial,sans-serif;color:#26302B}
.toolbar{position:sticky;top:0;background:#1D6D52;color:#fff;padding:8px 16px;display:flex;gap:10px;align-items:center;z-index:5}
.toolbar a,.toolbar button{background:#fff;color:#1D6D52;border:0;border-radius:3px;padding:6px 12px;font-weight:600;font-size:12px;cursor:pointer;text-decoration:none}
.toolbar span{font-size:12px;opacity:.9}
.sheet{width:210mm;min-height:297mm;margin:14px auto;background:#fff;padding:13mm 12mm;box-shadow:0 2px 10px rgba(0,0,0,.15)}
.head{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:3px solid #088C45;padding-bottom:8px;margin-bottom:12px}
.head img{height:52px}
.head .r{text-align:right}.head .r .k{font-size:8pt;letter-spacing:.08em;color:#F6921E;font-weight:700;text-transform:uppercase}
.head .r h1{margin:2px 0 3px;font-size:16pt;color:#1D6D52}.head .r .m{font-size:8.5pt;color:#4F5B55}
h2{font-size:11pt;color:#1D6D52;margin:14px 0 6px;padding-bottom:3px;border-bottom:1px solid #D5DDD8;break-after:avoid}
h3{font-size:9.5pt;margin:8px 0 4px;color:#26302B;break-after:avoid}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:6px}
.kpi{border:1px solid #D5DDD8;border-top:3px solid #088C45;border-radius:3px;padding:7px 9px}
.kpi:nth-child(2){border-top-color:#1D6D52}.kpi:nth-child(3){border-top-color:#F6921E}.kpi:nth-child(4){border-top-color:#86918B}
.kpi .l{font-size:7.5pt;color:#4F5B55;text-transform:uppercase;letter-spacing:.04em}.kpi .v{font-size:13pt;font-weight:700;margin-top:2px}.kpi .s{font-size:7.5pt;color:#86918B}
.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
table.t{width:100%;border-collapse:collapse;font-size:8.5pt;margin-bottom:6px}
table.t th{background:#EAF1EC;color:#1D6D52;text-align:left;font-weight:600;padding:4px 6px;border-bottom:1px solid #C9D3CD}
table.t td{padding:3px 6px;border-bottom:1px solid #EEF2EF;vertical-align:top}
table.t .n{text-align:right;white-space:nowrap}
table.t tr.tot td{font-weight:700;border-top:1px solid #9FB0A6;background:#F6F8F7}
table.t thead{display:table-header-group} table.t tr{break-inside:avoid}
table.small{font-size:7.5pt}
.pb{height:7px;background:#EEF2EF;border-radius:4px;overflow:hidden;min-width:60px}.pb span{display:block;height:100%}
.muted{color:#86918B}.note{font-size:7.5pt;color:#86918B;margin-top:10px;border-top:1px solid #EEF2EF;padding-top:6px}
.block{break-inside:avoid}.newpage{break-before:page}
.sig{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:26px;font-size:8.5pt}.sig div{border-top:1px solid #9FB0A6;padding-top:4px;color:#4F5B55}
@media print{body{background:#fff}.toolbar{display:none}.sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}}
</style></head><body>
<div class="toolbar"><button onclick="window.print()">Print / Save as PDF</button><a href="<?= h(url('reports', ['section' => $sec === 'all' ? 'new_projects' : $sec, 'from' => $from, 'to' => $to])) ?>">← Back to Reports</a>
<span>A4 portrait · in the print window choose “Save as PDF”, paper A4, margins Default, and tick “Background graphics”.</span></div>
<div class="sheet">
<div class="head"><img src="assets/tcf-logo.png" alt="The Citizens Foundation">
<div class="r"><div class="k">Engineering Department · Management Report</div><h1><?= h($title) ?></h1>
<div class="m">Period: <b><?= h($label) ?></b> · Budget year <?= h($fy) ?> · Prepared <?= date('d-M-Y') ?><?= $me ? ' by ' . h($me['full_name']) : '' ?></div></div></div>

<?php if ($sec === 'all'): ?>
<h2>1. Summary by section</h2>
<?php $rowsS = []; $mAll = []; foreach ($DATA as $s => $D) {
    $rowsS[] = ['s' => $SEC[$s], 'rv' => $sum($D['received'], 'value'), 'rn' => count($D['received']), 'pv' => $sum($D['paid'], 'paidv'), 'pn' => count($D['paid']),
                'qv' => $sum($D['pending'], 'value'), 'qn' => count($D['pending']), 'b' => $sum($D['bud'], 'b'), 'c' => $sum($D['bud'], 'c')];
    foreach ($D['X']['months'] as $k => $v) $mAll[$k] = ($mAll[$k] ?? 0) + $v; }
$tb = $sum($rowsS, 'b'); $tc = $sum($rowsS, 'c'); ?>
<div class="kpis">
 <div class="kpi"><div class="l">Bills received</div><div class="v"><?= $Mm($sum($rowsS, 'rv')) ?></div><div class="s"><?= (int)$sum($rowsS, 'rn') ?> bills / claims</div></div>
 <div class="kpi"><div class="l">Paid in period</div><div class="v"><?= $Mm($sum($rowsS, 'pv')) ?></div><div class="s"><?= (int)$sum($rowsS, 'pn') ?> payments</div></div>
 <div class="kpi"><div class="l">Pending on <?= dmy($to) ?></div><div class="v"><?= $Mm($sum($rowsS, 'qv')) ?></div><div class="s"><?= (int)$sum($rowsS, 'qn') ?> bills / claims</div></div>
 <div class="kpi"><div class="l">Budget used <?= h($fy) ?></div><div class="v"><?= $P($tb ? $tc / $tb : null) ?></div><div class="s"><?= $Mm($tc) ?> of <?= $Mm($tb) ?></div></div>
</div>
<?= tbl([['Section', 's'], ['Received', 'rv', 'n'], ['Paid', 'pv', 'n'], ['Pending', 'qv', 'n'], ['Budget', 'b', 'n'], ['Consumed', 'c', 'n'], ['Used', fn($r) => $P($r['b'] ? $r['c'] / $r['b'] : null) . pbar($r['b'] ? $r['c'] / $r['b'] : 0), 'n', 'nosum']], $rowsS) ?>
<h2>2. Month-wise payments — all sections (FY <?= h($fy) ?>)</h2>
<div class="block"><?= bar_svg(array_values($mAll), array_map(fn($k) => date('M', strtotime($k . '-01')), array_keys($mAll))) ?></div>
<h2>3. Budget vs consumed up to <?= dmy($to) ?></h2>
<?php foreach ($DATA as $s => $D): ?><h3><?= h($SEC[$s]) ?></h3>
<?= tbl([['Budget head', 'h'], ['Approved', 'b', 'n'], ['Consumed', 'c', 'n'], ['Balance', 'bal', 'n'], ['Used', fn($r) => $P($r['u']) . pbar($r['u'] ?? 0), 'n', 'nosum']], $D['bud'], true, 'small') ?>
<?php endforeach; ?>
<?php endif; ?>

<?php $secNo = 0; foreach ($DATA as $s => $D): $X = $D['X']; $L = $lbl[$s]; $secNo++; $pfx = $sec === 'all' ? ($secNo + 3) . '. ' . $SEC[$s] . ' — ' : ''; ?>
<?php if ($sec === 'all'): ?><div class="newpage"></div><?php endif; ?>
<?php if ($sec !== 'all'): ?>
<h2>1. Key figures</h2>
<?php endif; ?>
<?php if ($sec === 'all'): ?><h2><?= h(($secNo + 3) . '. ' . $SEC[$s]) ?></h2><?php endif; ?>
<?php $bb = $sum($D['bud'], 'b'); $bc = $sum($D['bud'], 'c'); ?>
<div class="kpis">
 <div class="kpi"><div class="l">Bills received</div><div class="v"><?= $Mm($sum($D['received'], 'value')) ?></div><div class="s"><?= count($D['received']) ?> in period</div></div>
 <div class="kpi"><div class="l">Paid in period</div><div class="v"><?= $Mm($sum($D['paid'], 'paidv')) ?></div><div class="s"><?= count($D['paid']) ?> payments</div></div>
 <div class="kpi"><div class="l">Pending on <?= dmy($to) ?></div><div class="v"><?= $Mm($sum($D['pending'], 'value')) ?></div><div class="s"><?= count($D['pending']) ?> bills / claims</div></div>
 <div class="kpi"><div class="l">Budget used <?= h($fy) ?></div><div class="v"><?= $P($bb ? $bc / $bb : null) ?></div><div class="s"><?= $Mm($bc) ?> of <?= $Mm($bb) ?></div></div>
</div>
<h2><?= $sec === 'all' ? '' : '2. ' ?>Budget vs consumed up to <?= dmy($to) ?></h2>
<?= tbl([['Budget head', 'h'], ['Approved', 'b', 'n'], ['Consumed', 'c', 'n'], ['Balance', 'bal', 'n'], ['Used', fn($r) => $P($r['u']) . pbar($r['u'] ?? 0), 'n', 'nosum']], $D['bud']) ?>
<h2><?= $sec === 'all' ? '' : '3. ' ?>Payments in the period</h2>
<div class="two block"><div><h3>By bill type</h3><?= tbl([['Type', 'g'], ['Nos', 'n', 'n'], ['Amount', 'v', 'n']], $D['byType'], true, 'small') ?></div>
<div><h3>By <?= h(strtolower($L['head'])) ?></h3><?= tbl([[$L['head'], 'g'], ['Nos', 'n', 'n'], ['Amount', 'v', 'n']], $D['byHead'], true, 'small') ?></div></div>
<div class="two block"><div><h3>By <?= $s === 'opex' ? 'department' : 'region' ?></h3><?= tbl([[$s === 'opex' ? 'Department' : 'Region', 'g'], ['Nos', 'n', 'n'], ['Amount', 'v', 'n']], $D['byRegion'], true, 'small') ?></div>
<div><h3>Top 10 <?= $s === 'opex' ? 'persons' : 'payees' ?></h3><?= tbl([[$s === 'opex' ? 'Person' : $L['party'], 'g'], ['Nos', 'n', 'n'], ['Amount', 'v', 'n']], array_slice($s === 'opex' ? $D['byPerson'] : $D['byParty'], 0, 10), false, 'small') ?></div></div>
<h3>Month-wise payments (FY <?= h($fy) ?>)</h3>
<div class="block"><?= bar_svg(array_values($X['months']), array_map(fn($k) => date('M', strtotime($k . '-01')), array_keys($X['months']))) ?></div>
<?php if ($D['adv']): ?>
<h2><?= $sec === 'all' ? '' : '4. ' ?><?= h($L['adv']) ?></h2>
<?= tbl([[$s === 'opex' ? 'Person — head' : 'Project', 'n'], ['Paid date', fn($r) => dmy($r['d'])], ['Advance', 'amt', 'n'], ['Given in period', 'g', 'n'], [$s === 'opex' ? 'Deducted to date' : 'Recovered in period', 'r', 'n'], ['Outstanding', 'o', 'n']], array_slice($D['adv'], 0, 25), true, 'small') ?>
<?php if (count($D['adv']) > 25): ?><div class="muted" style="font-size:7.5pt">Showing 25 of <?= count($D['adv']) ?> — full list in the Excel download.</div><?php endif; ?>
<?php endif; ?>
<h2><?= $sec === 'all' ? '' : '5. ' ?>Pending bills on <?= dmy($to) ?></h2>
<div class="two block"><div><h3>By stage</h3><?php $st = []; foreach ($X['stages'] as $k => [$n, $v]) $st[] = ['g' => $k, 'n' => $n, 'v' => $v]; echo tbl([['Stage', 'g'], ['Nos', 'n', 'n'], ['Amount', 'v', 'n']], $st, true, 'small'); ?></div>
<div><h3>By age (working days)</h3><?php $ag = []; foreach ($X['buckets'] as $k => [$n, $v]) if ($n) $ag[] = ['g' => $k, 'n' => $n, 'v' => $v]; echo tbl([['Age', 'g'], ['Nos', 'n', 'n'], ['Amount', 'v', 'n']], $ag, true, 'small'); ?></div></div>
<h3>Oldest pending (top 10)</h3>
<?= tbl([[$s === 'opex' ? 'Person' : 'Project / campus', 'name'], ['Bill', 'bill_ref'], [$L['party'], 'party'], ['Stage', 'stage_end'], ['Amount', 'value', 'n'], ['Days', fn($r) => $r['age'] === null ? '—' : (int)$r['age'], 'n', 'nosum']], array_slice($D['pending'], 0, 10), false, 'small') ?>
<?php if ($detail): ?>
<div class="newpage"></div><h2>Annex — <?= h($SEC[$s]) ?>: bills paid in the period (<?= count($D['paid']) ?>)</h2>
<?= tbl([['Project / campus / person', 'name'], ['Bill', 'bill_ref'], ['Type', 'type'], [$L['party'], 'party'], ['Paid on', fn($r) => dmy($r['payment_date'])], ['Counted as paid', 'paidv', 'n']], $D['paid'], true, 'small') ?>
<h2>Annex — <?= h($SEC[$s]) ?>: pending bills on <?= dmy($to) ?> (<?= count($D['pending']) ?>)</h2>
<?= tbl([['Project / campus / person', 'name'], ['Bill', 'bill_ref'], ['Type', 'type'], ['Stage', 'stage_end'], ['Amount', 'value', 'n'], ['Days', fn($r) => $r['age'] === null ? '—' : (int)$r['age'], 'n', 'nosum']], $D['pending'], true, 'small') ?>
<?php endif; ?>
<?php endforeach; ?>

<div class="note">Paid = payment transfer date in the period. Running / Final bills are counted as Workdone − retention + Tax; advances are never counted as payments. School Building R&amp;M consumed = Latest Estimate (awarded; actual once closed). Opex consumed = paid claims. Pending = bills / claims received on or before <?= dmy($to) ?> and not paid by that date; age in working days.</div>
<div class="sig"><div>Prepared by</div><div>Reviewed by</div><div>Approved by</div></div>
</div></body></html>
<?php echo ob_get_clean();
