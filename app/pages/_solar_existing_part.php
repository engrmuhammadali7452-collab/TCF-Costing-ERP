<?php /* ======================= B. EXISTING SCHOOLS / E-COMPOUNDS ======================= */
$cut = solar_ex_cutoff(); $XS = solar_ex_scope(); $xreg = getm('xregion'); $xq = trim((string)(is_array($_GET['xq'] ?? '') ? '' : get('xq', '')));
$ecf = (string)(is_array($_GET['ec'] ?? '') ? '' : get('ec', '')); if (!isset(SOLAR_EX_STATUS[$ecf]) && $ecf !== 'all') $ecf = '';
$xregions = array_values(array_unique(array_filter(array_column($XS, 'region')))); sort($xregions);
if ($xreg) $XS = array_values(array_filter($XS, fn($r) => in_array($r['region'], $xreg, true)));
$XE = solar_ex_compounds($XS);
$xaw = (string)(is_array($_GET['xaw'] ?? '') ? '' : get('xaw', $XPAGE === 'solar_existing' ? 'aw' : ''));   // 1 = list only the schools that have an awarded amount
$xt = count($XS); $xk = array_sum(array_map(fn($r) => (int)$r['solarized'], $XS));
$cnt = ['full' => 0, 'partial' => 0, 'none' => 0]; $cs = ['full' => 0, 'partial' => 0, 'none' => 0];
foreach ($XE as $e) { $cnt[$e['st']]++; $cs[$e['st']] += $e['n']; }
$RG = [];
foreach ($XS as $r) { $g = $r['region'] ?: '(Not set)'; $RG[$g] = $RG[$g] ?? ['r' => $g, 'n' => 0, 'k' => 0, 'ce' => 0, 'full' => 0, 'partial' => 0, 'none' => 0]; $RG[$g]['n']++; $RG[$g]['k'] += (int)$r['solarized']; }
foreach ($XE as $e) { $g = $e['region'] ?: '(Not set)'; if (isset($RG[$g])) { $RG[$g]['ce']++; $RG[$g][$e['st']]++; } }
ksort($RG); foreach ($RG as &$r) { $r['not'] = $r['n'] - $r['k']; $r['p'] = $r['n'] ? $r['k'] / $r['n'] : null; } unset($r);
$xbase = ['xregion' => $xreg] + ($XPAGE === 'solar_existing' ? ['xaw' => $xaw] : []); $canX = solar_ex_can_edit(); ?>
<div id="existing" class="section-title" style="font-size:15px;margin-top:34px;border-top:2px solid #1D6D52;padding-top:14px">B. Existing Schools / E-Compounds — solar
  <span class="muted" style="font-weight:400;font-size:11px">Flagship &amp; FAS · morning schools · established before <?= $cut ?> (schools from <?= $cut ?> onwards are in part A)</span></div>
<form class="rep-form no-print" method="get" action="index.php#existing"><input type="hidden" name="p" value="<?= h($XPAGE) ?>"><?php if ($ecf !== '') echo '<input type="hidden" name="ec" value="' . h($ecf) . '">'; ?>
<?= msel('xregion', array_combine($xregions, $xregions), $xreg, 'Region') ?>
<?php if ($XPAGE === 'solar_existing') echo sel('xaw', ['aw' => 'Awarded schools only', 'all' => 'All schools'], $xaw === 'aw' ? 'aw' : 'all', 'Show', false); ?>
<div><label>Search</label><input class="search" name="xq" value="<?= h($xq) ?>" placeholder="School ID, Unit ID, E-Compound or name"></div><div><button class="btn sm">Apply</button></div>
<?php if ($canX): ?><div><a class="btn sm ghost" href="<?= h(url('solar_school')) ?>">Edit / add / upload</a></div><?php endif; ?></form>
<?= kpis([['Existing schools', number_format($xt)], ['Solarized', number_format($xk), 't4', [['Coverage', $xt ? pct($xk / $xt) : '—']]], ['Not solarized (donor required)', number_format($xt - $xk), 't5'],
          ['E-Compounds', number_format(count($XE)), 't2']], '') ?>
<div class="section-title">E-Compound status <span class="muted" style="font-weight:400;font-size:11px">click a box to list its compounds and schools</span></div>
<div class="kpis k3">
<?php foreach (['full' => 't4', 'partial' => 't3', 'none' => 't5'] as $k => $tone): ?>
  <a class="kpi <?= $tone ?>" style="text-decoration:none;color:inherit;display:block<?= $ecf === $k ? ';outline:3px solid #1D6D52' : '' ?>" href="<?= h(url($XPAGE, $xbase + ['ec' => $k])) ?>#existing">
    <div class="label"><?= h(SOLAR_EX_STATUS[$k]) ?><?= $ecf === $k ? ' · showing' : '' ?></div><div class="big"><?= number_format($cnt[$k]) ?></div>
    <div class="foot"><?= number_format($cs[$k]) ?> schools · <?= $k === 'full' ? 'every School ID of the compound has solar' : ($k === 'partial' ? 'some School IDs have solar, some do not' : 'no School ID has solar') ?></div></a>
<?php endforeach; ?>
</div>
<div class="section-title">By region</div>
<?= ledger([['Region', 'r'], ['Schools', 'n', 'num'], ['Solarized', 'k', 'num'], ['Not solarized', 'not', 'num'], ['% Solarized', 'p', 'pct'], ['E-Compounds', 'ce', 'num'], ['E-Compound solarized', 'full', 'num'], ['Partially solarized', 'partial', 'num'], ['Non-solarized', 'none', 'num']], array_values($RG), 'No schools loaded yet.') ?>
<?php if ($XPAGE === 'solar_existing' && $ecf === '') $ecf = 'all';   // the dedicated page opens with the list
if ($ecf !== '' || $xq !== ''):
    $pick = array_filter($XE, fn($e) => $ecf === '' || $ecf === 'all' || $e['st'] === $ecf);
    $LS = array_values(array_filter($XS, function ($r) use ($pick, $xq, $xaw) {
        if (!isset($pick[(string)$r['e_compound']])) return false;
        if ($xaw === 'aw' && !((float)$r['awarded_amount'] > 0)) return false;
        if ($xq === '') return true;
        foreach (['school_id', 'unit_id', 'e_compound', 'school', 'town', 'area'] as $c) if (stripos((string)$r[$c], $xq) !== false) return true;
        return false; }));
    $shown = []; foreach ($LS as $r) $shown[(string)$r['e_compound']] = true;
    $LE = array_values(array_filter($pick, fn($e) => isset($shown[$e['ec']]))); ?>
<div class="section-title"><?= h($ecf !== '' && $ecf !== 'all' ? SOLAR_EX_STATUS[$ecf] : 'All E-Compounds') ?><?= $xq !== '' ? ' · search "' . h($xq) . '"' : '' ?> — <?= number_format(count($LE)) ?> compounds, <?= number_format(count($LS)) ?> schools
  <a class="btn sm ghost no-print" style="margin-left:8px" href="<?= h(url($XPAGE, $xbase)) ?>#existing">Close list</a></div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>E-Compound</th><th>Region</th><th>Area</th><th>School ID</th><th>Unit ID</th><th>School</th><th>Shift</th><th>Type</th><th class="num">Est.</th><th>Solar</th><th>Installed</th><th>Vendor</th><th>Size (kW)</th><th class="num">Awarded</th><th>Bills</th><?= $canX ? '<th></th>' : '' ?></tr></thead><tbody>
<?php $XB = []; try { foreach (rows('SELECT sp.school_ref_id s, sp.id, (SELECT COUNT(*) FROM solar_project_bills b WHERE b.solar_project_id = sp.id) n FROM solar_projects sp WHERE sp.school_ref_id IS NOT NULL') as $x_) $XB[(int)$x_['s']] = $x_; } catch (Throwable $e) {}
$canXB = can_create_bill('solar_only');   // the person who receives bills can add a bill against an awarded existing school
$lastEc = null; foreach ($LS as $r): $e = $XE[(string)$r['e_compound']]; if ($lastEc !== $r['e_compound']): $lastEc = $r['e_compound']; ?>
<tr class="total"><td class="mono"><?= h($r['e_compound']) ?></td><td><?= h($e['region']) ?></td><td><?= h($e['area']) ?></td><td colspan="<?= $canX ? 13 : 12 ?>"><?= h(SOLAR_EX_STATUS[$e['st']]) ?> — <?= $e['k'] ?> of <?= $e['n'] ?> schools solarized</td></tr>
<?php endif; ?>
<tr><td></td><td></td><td><?= h($r['town']) ?></td><td class="mono"><?= h($r['school_id']) ?></td><td class="mono"><?= h($r['unit_id']) ?></td><td><?= h($r['school']) ?></td><td><?= h($r['shift']) ?></td><td><?= h($r['school_type']) ?></td><td class="num"><?= h($r['est_year']) ?></td>
  <td><?= solar_stamp($r) ?></td><td><?= h($r['install_period']) ?></td><td><?= h($r['vendor']) ?></td><td><?= h($r['size_kw']) ?></td><td class="num"><?= (float)$r['awarded_amount'] > 0 ? rs($r['awarded_amount']) : '' ?></td>
  <td style="white-space:nowrap"><?php $xb_ = $XB[(int)$r['id']] ?? null;
    if ($xb_) echo '<a href="' . h(url('sp_project', ['id' => $xb_['id']])) . '">Bills (' . (int)$xb_['n'] . ')</a>';
    elseif ($canXB && (float)$r['awarded_amount'] > 0) echo '<a class="btn sm ghost" href="' . h(url('sp_bill', ['school' => $r['id'], 'type' => 'solar'])) . '">+ Add bill</a>'; ?></td>
  <?= $canX ? '<td><a href="' . h(url('solar_school', ['id' => $r['id']])) . '">Edit</a></td>' : '' ?></tr>
<?php endforeach; if (!$LS): ?><tr><td colspan="16" class="muted">Nothing matches.</td></tr><?php endif; ?>
</tbody></table></div>
<?php else: ?><p class="muted" style="font-size:12px">Click one of the three boxes above, or search, to see the compounds and schools. <a href="<?= h(url($XPAGE, $xbase + ['ec' => 'all'])) ?>#existing">Show all</a></p>
<?php endif; ?>
