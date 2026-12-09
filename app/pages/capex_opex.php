<?php
/** v2.68.0 — OPEX / CAPEX view of the budget. The same approved budget and the same "consumed" figures as the Budget vs Consumed page
 *  (that page is not changed), grouped into CAPEX (new assets) and OPEX (running cost). As decided: every R&M head is OPEX.
 *  Open POs (PO amount − billed) are shown apart as committed, so no rupee is counted twice. Admin + Management. */
if (!in_array(role(), ['admin', 'management'], true)) { flash('This page is for Admin and Management.', 'warn'); redirect('dashboard'); }
$fy = cur_fy(); $S = budget_sections($fy); $mgmt = role() === 'management';
$open = ['po_ofm' => 0.0, 'solar_capex' => 0.0, 'solar_opex' => 0.0];
if (erp_docs_ready()) foreach (po_register_rows() as $d) { $o = (float)$d['pos']['open']; if ($o <= 0.5) continue;
    if ($d['doc_type'] === 'po_ofm') $open['po_ofm'] += $o; elseif ($d['budget_class'] === 'OPEX') $open['solar_opex'] += $o; else $open['solar_capex'] += $o; }
$CAP = []; $OPX = [];
foreach ($S['new_projects'] as $r) $CAP[] = ['h' => $r['h'], 'sub' => $r['codes'] ?: 'New Construction', 'b' => $r['b'], 'c' => $r['c'], 'po' => 0.0, 'go' => 'dashboard'];
if ($CAP) $CAP[0]['po'] = $open['po_ofm'];
foreach ($S['solar'] as $r) $CAP[] = ['h' => 'Solar Installation & Assets', 'sub' => $r['h'], 'b' => $r['b'], 'c' => $r['c'], 'po' => $open['solar_capex'], 'go' => 'solar'];
$eng = array_values(array_filter($S['maintenance'], fn($r) => $r['t'] !== 'Regional' && $r['h'] !== 'Non-Budgeted')); $reg = array_values(array_filter($S['maintenance'], fn($r) => $r['t'] === 'Regional')); $nb = array_values(array_filter($S['maintenance'], fn($r) => $r['h'] === 'Non-Budgeted'));
$sum = fn(array $a, string $k) => array_sum(array_column($a, $k));
$solM = array_values(array_filter($S['maintenance'], fn($r) => stripos($r['h'], 'solar') !== false));
$OPX[] = ['h' => 'R&M — Engineering (' . count($eng) . ' heads)', 'sub' => implode(' · ', array_column($eng, 'h')), 'b' => $sum($eng, 'b'), 'c' => $sum($eng, 'c'), 'po' => 0.0, 'go' => 'maint_le'];
foreach ($solM as $r) $OPX[] = ['h' => '   of which ' . $r['h'], 'sub' => 'the solar repair jobs; a battery / panel bought in them is CAPEX by its PO', 'b' => $r['b'], 'c' => $r['c'], 'po' => $open['solar_opex'], 'go' => 'maint_le', 'part' => true];
$OPX[] = ['h' => 'R&M — Regional (' . count($reg) . ' heads)', 'sub' => implode(' · ', array_column($reg, 'h')), 'b' => $sum($reg, 'b'), 'c' => $sum($reg, 'c'), 'po' => 0.0, 'go' => 'maint_le'];
if ($nb) $OPX[] = ['h' => 'R&M — Non-Budgeted', 'sub' => '', 'b' => $sum($nb, 'b'), 'c' => $sum($nb, 'c'), 'po' => 0.0, 'go' => 'maint_le'];
$OPX[] = ['h' => 'Departmental OPEX (' . count($S['opex']) . ' heads)', 'sub' => implode(' · ', array_column($S['opex'], 'h')), 'b' => $sum($S['opex'], 'b'), 'c' => $sum($S['opex'], 'c'), 'po' => 0.0, 'go' => 'opex_dash'];
$tot = function (array $rows) { $r = array_values(array_filter($rows, fn($x) => empty($x['part']))); return ['b' => array_sum(array_column($r, 'b')), 'c' => array_sum(array_column($r, 'c')), 'po' => array_sum(array_column($rows, 'po'))]; };
$TC = $tot($CAP); $TO = $tot($OPX); $GB = $TC['b'] + $TO['b']; $GC = $TC['c'] + $TO['c'];
$table = function (array $rows, array $T, string $title, string $tone) {
    $h = '<div class="panel scrollx"><div style="padding:9px 12px;font-weight:600;' . $tone . '">' . h($title) . '</div><table class="ledger"><thead><tr><th>Budget head</th><th class="num">Approved Budget</th><th class="num">Consumed</th><th class="num">Balance</th><th class="num">% Used</th><th class="num">Open POs (committed)</th></tr></thead><tbody>';
    foreach ($rows as $r) { $p = !empty($r['part']);
        $h .= '<tr' . ($p ? ' style="color:#4F5B55"' : '') . '><td' . ($p ? ' style="padding-left:26px"' : '') . '><a href="' . h(url($r['go'])) . '">' . h(trim($r['h'])) . '</a>' . ($r['sub'] !== '' ? '<div class="muted" style="font-size:11px;max-width:640px">' . h($r['sub']) . '</div>' : '') . '</td>'
            . '<td class="num">' . rs($r['b']) . '</td><td class="num">' . rs($r['c']) . '</td><td class="num">' . rs($r['b'] - $r['c']) . '</td><td class="num">' . ($r['b'] > 0 ? pct($r['c'] / $r['b']) : '—') . '</td><td class="num">' . ($r['po'] > 0.5 ? rs($r['po']) : '—') . '</td></tr>'; }
    return $h . '<tr class="total"><td>Total</td><td class="num">' . rs($T['b']) . '</td><td class="num">' . rs($T['c']) . '</td><td class="num">' . rs($T['b'] - $T['c']) . '</td><td class="num">' . ($T['b'] > 0 ? pct($T['c'] / $T['b']) : '—') . '</td><td class="num">' . ($T['po'] > 0.5 ? rs($T['po']) : '—') . '</td></tr></tbody></table></div>';
};
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="capex_opex"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?><div><button class="btn sm">Apply</button></div>
<?php if (!$mgmt): ?><div><a class="btn sm ghost" href="<?= h(url('budget', ['fy' => $fy])) ?>">Budget vs Consumed (4 sections, as before)</a></div><?php endif; ?><div><button type="button" class="btn sm ghost" onclick="window.print()">Print / PDF</button></div></form>
<?= kpis([['Total budget ' . $fy, big($GB), '', [['Consumed', big($GC)], ['% Used', $GB > 0 ? pct($GC / $GB) : '—']]], ['Balance', big($GB - $GC), 't4', [['Open POs (committed)', big($TC['po'] + $TO['po'])]]],
          ['CAPEX — new assets', big($TC['b']), 't3', [['Consumed', big($TC['c'])], ['% Used', $TC['b'] > 0 ? pct($TC['c'] / $TC['b']) : '—']]], ['OPEX — running cost', big($TO['b']), 't2', [['Consumed', big($TO['c'])], ['% Used', $TO['b'] > 0 ? pct($TO['c'] / $TO['b']) : '—']]]]) ?>
<div style="margin-top:6px"><?= $table($CAP, $TC, 'CAPEX — new assets (New Construction, Solar installation & assets)', 'background:#FDEFDD;color:#7A4100') ?></div>
<div style="margin-top:14px"><?= $table($OPX, $TO, 'OPEX — running cost (all R&M heads, Departmental OPEX)', 'background:#DDEBF7;color:#1F4E79') ?></div>
<div class="grid2" style="margin-top:14px"><div class="panel pad"><b>Solar — each line decides, not the project</b>
<table class="ledger" style="margin-top:6px"><tbody><tr><td>Repair of an existing solar system</td><td><b style="color:#1F4E79">OPEX</b></td></tr><tr><td>Battery / panel / inverter purchase</td><td><b style="color:#7A4100">CAPEX</b></td></tr>
<tr><td>New installation (new or existing school)</td><td><b style="color:#7A4100">CAPEX</b></td></tr><tr><td>PO made from a PR marked "Fixed assets"</td><td><b style="color:#7A4100">CAPEX</b> (set on the PO)</td></tr></tbody></table></div>
<div class="panel pad"><b>How the figures are made</b><p class="muted" style="font-size:12px;margin:6px 0 0">Approved budget and consumed are exactly the figures of the Budget vs Consumed page: New Construction = paid for projects of this Build Year; Solar = paid solar bills + existing schools charged to this year; R&amp;M = Latest Estimate (PR amount, actual once closed); Departmental OPEX = paid claims. All R&amp;M heads are OPEX (as decided). "Open POs" is PO amount less the bills linked to it — money promised but not yet billed; it is shown apart and never added to consumed.</p></div></div>
<?php render_page('Budget — OPEX / CAPEX View', ob_get_clean(), 'FY ' . $fy . ' · same figures as Budget vs Consumed, grouped into CAPEX and OPEX');
