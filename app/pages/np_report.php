<?php
/** New Construction — Project Report (year-wise), with options: fiscal years (Build year), which projects, filters, detail level,
 *  cost stages (Donor Pitched / Engineering Estimate / Awarded / Closing / Paid / Retention), extras (variance %, per sft, Nos, area, chart),
 *  layout (years one under the other, or side by side). On screen, Excel, Print / PDF; options can be saved as a named view (e.g. "COO view"). */

$canSave = is_admin() || role() === 'management' || np_b();
$VK = 'np_report_views';
$views = json_decode((string)setting($VK, '{}'), true); if (!is_array($views)) $views = [];

// ---- saved views (shared by everyone who opens the report)
if (is_post() && $canSave) {
    $a = (string)post('action');
    if ($a === 'save_view') {
        $nm = mb_substr(trim((string)post('view_name')), 0, 40); $qs = (string)post('view_qs');
        parse_str($qs, $chk); unset($chk['p'], $chk['xlsx'], $chk['view']);
        if ($nm === '') { flash('Type a name for the view.', 'warn'); redirect('np_report', $chk); }
        $views[$nm] = http_build_query($chk);
    } elseif ($a === 'del_view' && is_admin()) unset($views[(string)post('view_name')]);
    if (in_array($a, ['save_view', 'del_view'], true)) {
        $js = json_encode($views, JSON_UNESCAPED_UNICODE);
        q('INSERT INTO settings (setting_key, setting_value, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$VK, $js, 'New Construction Project Report: saved views (name -> options)']);
        audit('settings', 0, 'update', $VK, null, $a === 'save_view' ? 'saved view ' . post('view_name') : 'deleted view ' . post('view_name'));
        flash($a === 'save_view' ? 'View "' . post('view_name') . '" saved.' : 'View deleted.');
        if ($a === 'save_view') { parse_str((string)post('view_qs'), $back); unset($back['p'], $back['xlsx']); redirect('np_report', $back); }
        redirect('np_report');
    }
}
if (($vn = (string)get('view', '')) !== '' && isset($views[$vn]) && !isset($_GET['go'])) { parse_str($views[$vn], $vq); redirect('np_report', $vq + ['go' => 1, 'vn' => $vn]); }

// ---- options
$ALLY = array_values(array_filter(array_column(rows('SELECT DISTINCT build_year FROM v_project_financials WHERE build_year IS NOT NULL ORDER BY build_year'), 'build_year')));
$go = isset($_GET['go']);
$arr = fn(string $k) => array_values(array_map('strval', array_filter((array)($_GET[$k] ?? []), fn($v) => !is_array($v))));
$FY = array_values(array_intersect($ALLY, $arr('fy'))); if (!$FY) $FY = $ALLY;
$W = in_array(get('w'), ['all', 'awarded', 'closed', 'pending'], true) ? (string)get('w') : 'all';
$F = ['region' => (string)get('region', ''), 'programme' => (string)get('programme', ''), 'unit_config' => (string)get('unit_config', ''), 'contractor_name' => (string)get('contractor_name', '')];
$LV = ['sum' => 'Summary — one line per year', 'region' => 'By region', 'programme' => 'By programme', 'unit_config' => 'By unit config', 'contractor_name' => 'By contractor', 'proj' => 'Project-wise — every project'];
$lvl = isset($LV[(string)get('lvl')]) ? (string)get('lvl') : 'sum';
// stage => [label, value column, area column, closed projects only]
$ST = ['dp' => ['Donor Pitched', 'donor_total', 'requisition_area', false], 'ee' => ['Engineering Estimate', 'engineering_estimate_total', 'requisition_area', false],
       'aw' => ['Awarded', 'award_total', 'award_area', false], 'cl' => ['Closing (actual)', 'actual_total', 'actual_area_eff', true],
       'paid' => ['Paid to date', 'total_paid', null, false], 'ret' => ['Retention held', 'retention_pending', null, false]];
$st = $go ? array_values(array_intersect(array_keys($ST), $arr('st'))) : ['dp', 'ee', 'aw', 'cl'];
if (!$st) $st = ['dp', 'aw'];
$XO = ['var' => 'Variance % between stages', 'psf' => 'Cost per sft', 'n' => 'No. of projects', 'area' => 'Area (sft)', 'chart' => 'Bar chart', 'mil' => 'Amounts in millions'];
$x = $go ? array_values(array_intersect(array_keys($XO), $arr('x'))) : ['var', 'psf', 'n', 'mil'];
$X = array_flip($x);
$lay = get('lay') === 'side' ? 'side' : 'rows';
$WL = ['all' => 'All projects of the year', 'awarded' => 'Awarded (in progress + closed)', 'closed' => 'Closed only — like-for-like', 'pending' => 'Not yet awarded (pitched / budget)'];

// ---- data
$ph = implode(',', array_fill(0, count($FY), '?')); $args = $FY; $wh = "build_year IN ($ph)";
if ($W === 'awarded') $wh .= ' AND is_awarded = 1'; elseif ($W === 'closed') $wh .= ' AND is_closed = 1'; elseif ($W === 'pending') $wh .= ' AND is_awarded = 0';
foreach ($F as $k => $v) if ($v !== '') { $wh .= " AND IFNULL($k,'') = ?"; $args[] = $v; }
$R = rows("SELECT project_id, unit_id, name, build_year, region, programme, unit_config, contractor_name, project_status, is_awarded, is_closed, requisition_area, award_area, actual_area_eff,
           donor_total, engineering_estimate_total, award_total, actual_total, total_paid, retention_pending FROM v_project_financials WHERE $wh ORDER BY build_year, region, name", $args);
$opt = fn(string $c) => array_values(array_filter(array_column(rows("SELECT DISTINCT $c FROM v_project_financials WHERE $c IS NOT NULL AND $c <> '' ORDER BY $c"), $c)));

/** Totals of a set of projects: per stage sum, how many have it, per sft; variances on projects that have both stages. */
$VARS = array_values(array_filter([['aw', 'dp'], ['aw', 'ee'], ['cl', 'aw'], ['cl', 'dp']], fn($p) => in_array($p[0], $st, true) && in_array($p[1], $st, true)));
$valOf = function (array $r, string $s) use ($ST): float { [, $col, , $closed] = $ST[$s]; return $closed && empty($r['is_closed']) ? 0.0 : (float)($r[$col] ?? 0); };
$agg = function (array $rs) use ($st, $ST, $valOf, $VARS): array {
    $a = ['n' => count($rs), 'area' => array_sum(array_map(fn($r) => (float)$r['requisition_area'], $rs))];
    foreach ($st as $s) { $sum = 0.0; $c = 0; $ps = 0.0; $pa = 0.0; $ac = $ST[$s][2];
        foreach ($rs as $r) { $v = $valOf($r, $s); if (abs($v) < 0.5) continue; $sum += $v; $c++; if ($ac && (float)$r[$ac] > 0) { $ps += $v; $pa += (float)$r[$ac]; } }
        $a[$s] = $sum; $a[$s . '_c'] = $c; $a[$s . '_psf'] = $pa > 0 ? $ps / $pa : null; }
    foreach ($VARS as [$p, $q]) { $sp = 0.0; $sq = 0.0;
        foreach ($rs as $r) { $vp = $valOf($r, $p); $vq = $valOf($r, $q); if (abs($vp) < 0.5 || abs($vq) < 0.5) continue; $sp += $vp; $sq += $vq; }
        $a["v_{$p}_{$q}"] = $sq > 0 ? $sp / $sq - 1 : null; }
    return $a;
};
$byY = []; foreach ($R as $r) $byY[$r['build_year']][] = $r;

// ---- formatting
$M = isset($X['mil']);
$amt = fn($v) => $v === null || abs((float)$v) < 0.5 ? '—' : ($M ? number_format((float)$v / 1e6, 1) . 'M' : number_format((float)$v));
$pct = fn($v) => $v === null ? '<td class="num">—</td>' : '<td class="num" style="color:' . ($v > 0.0005 ? '#b3261e' : '#1b7a43') . '">' . ($v > 0 ? '+' : '') . number_format($v * 100, 1) . '%</td>';
$vl = ['aw_dp' => 'Awarded vs Donor', 'aw_ee' => 'Awarded vs Estimate', 'cl_aw' => 'Closing vs Awarded', 'cl_dp' => 'Closing vs Donor'];
$qs = function (array $chg) { $q = $_GET; unset($q['p'], $q['xlsx'], $q['view'], $q['vn']); $q['go'] = 1; foreach ($chg as $k => $v) $q[$k] = $v; return url('np_report', $q); };
$grpKey = $lvl === 'proj' ? 'region' : ($lvl === 'sum' ? null : $lvl);

$head = function (string $first) use ($X, $st, $ST, $VARS, $vl, $lvl): string {
    $h = '<tr><th>' . h($first) . '</th>' . ($lvl === 'proj' ? '<th>Status</th>' : '') . (isset($X['n']) && $lvl !== 'proj' ? '<th class="num">Projects</th>' : '') . (isset($X['area']) ? '<th class="num">Area (sft)</th>' : '');
    foreach ($st as $s) $h .= '<th class="num">' . h($ST[$s][0]) . (isset($X['psf']) && $ST[$s][2] ? '<br><span class="muted" style="font-weight:400">per sft</span>' : '') . '</th>';
    foreach ($VARS as [$p, $q]) if (isset($X['var'])) $h .= '<th class="num">' . h($vl["{$p}_{$q}"]) . '</th>';
    return $h . '</tr>';
};
$line = function (string $label, array $a, string $cls = '', ?array $r = null) use ($X, $st, $ST, $VARS, $amt, $pct, $lvl): string {
    $h = '<tr' . ($cls ? ' class="' . $cls . '"' : '') . '><td>' . $label . '</td>' . ($lvl === 'proj' ? '<td style="font-size:12px">' . ($r ? h($r['project_status']) : '') . '</td>' : '')
       . (isset($X['n']) && $lvl !== 'proj' ? '<td class="num">' . $a['n'] . '</td>' : '') . (isset($X['area']) ? '<td class="num">' . ($a['area'] > 0 ? number_format($a['area']) : '—') . '</td>' : '');
    foreach ($st as $s) {
        $c = $a[$s . '_c']; $miss = $r === null && $c > 0 && $c < $a['n'];
        $h .= '<td class="num mono">' . $amt($a[$s]) . ($miss ? ' <span class="muted" style="font-size:11px" title="projects that have this figure">(' . $c . ')</span>' : '')
            . (isset($X['psf']) && $ST[$s][2] && $a[$s . '_psf'] ? '<br><span class="muted" style="font-size:11px">' . number_format($a[$s . '_psf']) . ' /sft</span>' : '') . '</td>';
    }
    foreach ($VARS as [$p, $q]) if (isset($X['var'])) $h .= $pct($a["v_{$p}_{$q}"]);
    return $h . '</tr>';
};
$chart = function (array $a) use ($st, $ST, $amt): string {
    $mx = max(1.0, ...array_map(fn($s) => (float)$a[$s], $st)); $col = ['dp' => '#9fb8a8', 'ee' => '#5b8a6e', 'aw' => '#0e5a33', 'cl' => '#c98a1b', 'paid' => '#3d6fa8', 'ret' => '#8a5a9b'];
    $h = '<div style="display:grid;grid-template-columns:170px 1fr;gap:5px 12px;align-items:center;font-size:13px;margin:8px 0 4px">';
    foreach ($st as $s) $h .= '<div>' . h($ST[$s][0]) . '</div><div><span style="display:inline-block;vertical-align:middle;height:15px;border-radius:3px;background:' . $col[$s] . ';width:' . round(max(0, (float)$a[$s]) / $mx * 70, 2) . '%"></span> <span class="mono">' . $amt($a[$s]) . '</span>' . ($a[$s . '_c'] && $a[$s . '_c'] < $a['n'] ? ' <span class="muted" style="font-size:11px">(' . $a[$s . '_c'] . ' projects)</span>' : '') . '</div>';
    return $h . '</div>';
};
$grpRows = function (array $rs, string $key): array { $g = []; foreach ($rs as $r) $g[(string)($r[$key] ?? '') ?: '(not set)'][] = $r; ksort($g, SORT_NATURAL | SORT_FLAG_CASE); return $g; };

// ---- Excel
if (get('xlsx')) {
    $hd = ['Fiscal year', $lvl === 'proj' ? 'Project' : ($grpKey ? $LV[$lvl] : ''), 'Unit ID', 'Status', 'Projects', 'Area (sft)']; $ty = ['text', 'text', 'text', 'text', 'num', 'num'];
    foreach ($st as $s) { $hd[] = $ST[$s][0]; $ty[] = 'money'; $hd[] = $ST[$s][0] . ' — projects having it'; $ty[] = 'num'; if ($ST[$s][2]) { $hd[] = $ST[$s][0] . ' per sft'; $ty[] = 'money'; } }
    foreach ($VARS as [$p, $q]) { $hd[] = $vl["{$p}_{$q}"]; $ty[] = 'pct'; }
    $out = [];
    $put = function (string $fy, string $lab, string $uid, string $stt, array $a) use (&$out, $st, $ST, $VARS) { $row = [$fy, $lab, $uid, $stt, $a['n'], $a['area'] ?: null];
        foreach ($st as $s) { $row[] = $a[$s] ?: null; $row[] = $a[$s . '_c']; if ($ST[$s][2]) $row[] = $a[$s . '_psf'] !== null ? round($a[$s . '_psf']) : null; }
        foreach ($VARS as [$p, $q]) $row[] = $a["v_{$p}_{$q}"]; $out[] = $row; };
    foreach ($byY as $fy => $rs) {
        if ($lvl === 'proj') foreach ($rs as $r) $put($fy, (string)$r['name'], (string)$r['unit_id'], (string)$r['project_status'], $agg([$r]));
        elseif ($grpKey) foreach ($grpRows($rs, $grpKey) as $g => $gr) $put($fy, $g, '', '', $agg($gr));
        $put($fy, 'FY ' . $fy . ' total', '', '', $agg($rs));
    }
    if (count($byY) > 1) $put('All', 'Total of the years chosen', '', '', $agg($R));
    xlsx_send('New_Construction_Project_Report_' . implode('_', $FY) . '.xlsx', ['Report' => ['title' => 'New Construction Project Report — FY ' . implode(', ', $FY) . ' — ' . $WL[$W] . ' — ' . $LV[$lvl], 'head' => $hd, 'types' => $ty, 'rows' => $out]], true);
}

// ---- page
ob_start();
$cb = fn(string $name, string $val, string $lab, bool $on, string $type = 'checkbox') => '<label style="display:block;font-weight:400;margin:3px 0;cursor:pointer"><input type="' . $type . '" name="' . $name . '" value="' . h($val) . '"' . ($on ? ' checked' : '') . ' style="width:auto;margin-right:7px">' . h($lab) . '</label>';
?>
<style>
.nr-opt{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px 16px}.nr-box{border:1px solid #dfe5df;border-radius:8px;padding:10px 14px;background:#fff}
.nr-box h3{margin:0 0 6px;font-size:12px;color:#0e5a33;text-transform:uppercase;letter-spacing:.04em}.nr-box select{width:100%}.nr-chip{display:inline-block;background:#eef3ef;border-radius:12px;padding:2px 10px;font-size:12px;margin:0 4px 4px 0}
@media (max-width:900px){.nr-opt{grid-template-columns:1fr}}
@media print{.nr-opts{display:none}}
</style>
<form method="get" class="nr-opts no-print"><input type="hidden" name="p" value="np_report"><input type="hidden" name="go" value="1">
<div class="nr-opt">
  <div class="nr-box"><h3>1. Fiscal year (Build year)</h3><?php foreach ($ALLY as $y) echo $cb('fy[]', $y, $y, in_array($y, $FY, true)); ?><div class="muted" style="font-size:11.5px">none ticked = all years</div></div>
  <div class="nr-box"><h3>2. Which projects</h3><?php foreach ($WL as $k => $l) echo $cb('w', $k, $l, $W === $k, 'radio'); ?></div>
  <div class="nr-box"><h3>3. Filter</h3>
    <?php foreach (['region' => 'Region', 'programme' => 'Programme', 'unit_config' => 'Unit config', 'contractor_name' => 'Contractor'] as $k => $l): ?>
    <div style="display:grid;grid-template-columns:90px 1fr;align-items:center;gap:8px;margin:4px 0"><span style="font-size:13px"><?= h($l) ?></span><select name="<?= $k ?>"><option value="">All</option><?php foreach ($opt($k) as $o) echo '<option value="' . h($o) . '"' . ($F[$k] === (string)$o ? ' selected' : '') . '>' . h($o) . '</option>'; ?></select></div>
    <?php endforeach; ?></div>
  <div class="nr-box"><h3>4. Detail level</h3><?php foreach ($LV as $k => $l) echo $cb('lvl', $k, $l, $lvl === $k, 'radio'); ?></div>
  <div class="nr-box"><h3>5. Cost stages to show</h3><?php foreach ($ST as $k => $s) echo $cb('st[]', $k, $s[0], in_array($k, $st, true)); ?></div>
  <div class="nr-box"><h3>6. Extras</h3><?php foreach ($XO as $k => $l) echo $cb('x[]', $k, $l, isset($X[$k])); ?>
    <div style="margin-top:6px;font-size:13px">Layout <select name="lay" style="width:auto"><option value="rows"<?= $lay === 'rows' ? ' selected' : '' ?>>Years one under the other</option><option value="side"<?= $lay === 'side' ? ' selected' : '' ?>>Years side by side</option></select></div></div>
</div>
<div class="actions" style="margin:12px 0 4px;display:flex;flex-wrap:wrap;gap:8px;align-items:center">
  <button class="btn">Show report</button>
  <?php if (is_admin() || role() === 'management' || np_b()): ?><a class="btn ghost" href="<?= h($qs(['xlsx' => 1])) ?>">Download Excel</a><?php endif; ?>
  <button type="button" class="btn ghost" onclick="window.print()">Print / PDF</button>
  <a class="btn ghost" href="<?= h(url('np_report')) ?>">Reset</a>
  <?php if ($views): ?><span class="muted" style="margin-left:auto;font-size:13px">Saved views: <?php $i = 0; foreach ($views as $vn_ => $vq_): ?><?= $i++ ? ' · ' : '' ?><a href="<?= h(url('np_report', ['view' => $vn_])) ?>"><?= h($vn_) ?></a><?php endforeach; ?></span><?php endif; ?>
</div>
</form>
<?php if ($canSave): ?>
<form method="post" class="no-print" style="display:flex;gap:8px;align-items:center;margin:2px 0 10px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="save_view">
  <input type="hidden" name="view_qs" value="<?= h(http_build_query(array_diff_key($_GET, ['p' => 1, 'xlsx' => 1, 'view' => 1, 'vn' => 1]) + ['go' => 1])) ?>">
  <input type="text" name="view_name" placeholder='Save these options as… e.g. "COO view"' value="<?= h((string)get('vn', '')) ?>" style="max-width:280px"><button class="btn sm ghost">Save view</button>
  <span class="muted" style="font-size:11.5px">press Show report first, then save — the same name overwrites the view</span>
</form>
<?php if (is_admin() && $views): ?><form method="post" class="no-print" style="display:flex;gap:6px;align-items:center;margin:-4px 0 10px;font-size:12px"><?= csrf_field() ?><input type="hidden" name="action" value="del_view"><span class="muted">Delete a saved view:</span><select name="view_name" style="width:auto"><?php foreach (array_keys($views) as $vn_) echo '<option>' . h($vn_) . '</option>'; ?></select><button class="btn sm ghost" onclick="return confirm('Delete this saved view?')">Delete</button></form><?php endif; ?>
<?php endif; ?>

<div style="margin:6px 0 10px"><span class="nr-chip">FY <?= h(implode(', ', $FY)) ?></span><span class="nr-chip"><?= h($WL[$W]) ?></span><span class="nr-chip"><?= h($LV[$lvl]) ?></span>
<?php foreach ($F as $k => $v) if ($v !== '') echo '<span class="nr-chip">' . h(ucwords(str_replace('_', ' ', $k))) . ': ' . h($v) . '</span>'; ?>
<span class="nr-chip"><?= count($st) ?> stage(s)</span><?php foreach ($x as $k) echo '<span class="nr-chip">' . h($XO[$k]) . '</span>'; ?></div>

<?php if (!$R): ?><div class="panel"><p class="muted">No projects match these options.</p></div>
<?php elseif ($lay === 'side'):   // stages as rows, years as columns
    $A = []; foreach ($byY as $fy => $rs) $A[$fy] = $agg($rs); if (count($A) > 1) $A['Total'] = $agg($R); ?>
  <div class="panel scrollx"><table class="ledger"><thead><tr><th>Stage</th><?php foreach (array_keys($A) as $k) echo '<th class="num">' . h($k === 'Total' ? 'Total' : 'FY ' . $k) . '</th>'; ?></tr></thead><tbody>
  <?php if (isset($X['n'])): ?><tr><td><b>No. of projects</b></td><?php foreach ($A as $a) echo '<td class="num">' . $a['n'] . '</td>'; ?></tr><?php endif; ?>
  <?php if (isset($X['area'])): ?><tr><td>Area (sft)</td><?php foreach ($A as $a) echo '<td class="num">' . number_format($a['area']) . '</td>'; ?></tr><?php endif; ?>
  <?php foreach ($st as $s): ?><tr><td><?= h($ST[$s][0]) ?></td><?php foreach ($A as $a) echo '<td class="num mono">' . $amt($a[$s]) . ($a[$s . '_c'] && $a[$s . '_c'] < $a['n'] ? ' <span class="muted" style="font-size:11px">(' . $a[$s . '_c'] . ')</span>' : '') . (isset($X['psf']) && $ST[$s][2] && $a[$s . '_psf'] ? '<br><span class="muted" style="font-size:11px">' . number_format($a[$s . '_psf']) . ' /sft</span>' : '') . '</td>'; ?></tr><?php endforeach; ?>
  <?php if (isset($X['var'])) foreach ($VARS as [$p, $q]): ?><tr><td><?= h($vl["{$p}_{$q}"]) ?></td><?php foreach ($A as $a) echo $pct($a["v_{$p}_{$q}"]); ?></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if (isset($X['chart'])) foreach ($A as $k => $a) echo '<div class="section-title" style="font-size:13px">' . h($k === 'Total' ? 'Total' : 'FY ' . $k) . '</div>' . $chart($a); ?>
  <?php if ($lvl !== 'sum'): ?><p class="muted" style="font-size:12px">Side by side shows the year totals — choose "Years one under the other" to see the <?= h(strtolower($LV[$lvl])) ?> detail.</p><?php endif; ?>
<?php elseif ($lvl === 'sum'):   // one line per year ?>
  <div class="panel scrollx"><table class="ledger"><thead><?= $head('Fiscal year') ?></thead><tbody>
  <?php foreach ($byY as $fy => $rs) echo $line('<a href="' . h($qs(['fy' => [$fy], 'lvl' => 'region'])) . '" title="Open this year by region">' . h($fy) . '</a>', $agg($rs)); ?>
  <?php if (count($byY) > 1) echo $line('<b>Total</b>', $agg($R), 'total'); ?>
  </tbody></table></div>
  <?php if (isset($X['chart'])) foreach ($byY as $fy => $rs) echo '<div class="section-title" style="font-size:13px">FY ' . h($fy) . '</div>' . $chart($agg($rs)); ?>
<?php else:   // by group, or project-wise grouped by region, one table per year
  foreach ($byY as $fy => $rs): $T = $agg($rs); ?>
  <div class="section-title">FY <?= h($fy) ?> — <?= count($rs) ?> project(s) <span class="muted" style="font-weight:400;font-size:12px"><?= h($WL[$W]) ?></span></div>
  <?php if (isset($X['chart'])) echo $chart($T); ?>
  <div class="panel scrollx"><table class="ledger"><thead><?= $head(['region' => 'Region', 'programme' => 'Programme', 'unit_config' => 'Unit config', 'contractor_name' => 'Contractor', 'proj' => 'Unit ID · Project'][$lvl]) ?></thead><tbody>
  <?php foreach ($grpRows($rs, $grpKey) as $g => $gr):
      if ($lvl === 'proj') {
          echo '<tr><td colspan="30" style="background:#f6f8f6;font-weight:700">' . h($g) . ' — ' . count($gr) . ' project(s)</td></tr>';
          foreach ($gr as $r) echo $line('<span class="mono">' . h((string)$r['unit_id']) . '</span> · <a href="' . h(url('project', ['id' => $r['project_id']])) . '">' . h(mb_strimwidth((string)$r['name'], 0, 60, '…')) . '</a>', $agg([$r]), '', $r);
          if (count($gr) > 1) echo $line(h($g) . ' subtotal', $agg($gr), 'total');
      } else echo $line('<a href="' . h($qs(['fy' => [$fy], 'lvl' => 'proj', $grpKey => $g === '(not set)' ? '' : $g])) . '" title="Open the projects">' . h($g) . '</a>', $agg($gr));
  endforeach; ?>
  <?= $line('<b>FY ' . h($fy) . ' total</b>', $T, 'total') ?>
  </tbody></table></div>
  <?php endforeach;
  if (count($byY) > 1): ?><div class="panel scrollx"><table class="ledger"><thead><?= $head('All years chosen') ?></thead><tbody><?= $line('<b>Total — ' . count($R) . ' projects</b>', $agg($R), 'total') ?></tbody></table></div><?php endif; ?>
<?php endif; ?>
<p class="muted" style="font-size:11.5px;margin-top:10px">Fiscal year = the project's Build year. All amounts with taxes; Engineering Estimate and Awarded include consultancy (as in the project's figures). Closing = actual cost of closed projects only.
(n) = number of projects that have that figure. Variance % is worked out only on projects that have both figures (like-for-like); red = higher, green = lower.
Per sft: Donor and Estimate on the requisition area, Awarded on the awarded area, Closing on the actual area.</p>
<?php
render_page('New Construction — Project Report', ob_get_clean(), 'Year-wise: Donor Pitched · Engineering Estimate · Awarded · Closing — choose the options, then Show report');
