<?php
/** Departmental Opex — Paid till September 2026 (opening), head-wise. Entered by Section E (Ammad); counts in consumption / L.E. */
$fy = (string)get('fy', cur_fy()); if (!in_array($fy, fy_list(), true)) $fy = cur_fy();
$canWrite = in_array(role(), ['admin', 'section_e'], true);
$H = rows("SELECT * FROM budget_heads WHERE grp='opex' AND financial_year = ? ORDER BY sort_order, name", [$fy]);
if (is_post() && post('action') === 'save' && $canWrite) {
    $err = [];
    foreach ($H as $h) { if (!array_key_exists('o' . $h['id'], $_POST)) continue;
        [$ok, $v] = parse_input(post('o' . $h['id']), 'money'); if (!$ok) { $err[] = $h['name']; continue; }
        if ((string)$h['opening_paid'] === (string)$v || (is_numeric($h['opening_paid']) && is_numeric($v) && abs((float)$h['opening_paid'] - (float)$v) < 0.005)) continue;
        q('UPDATE budget_heads SET opening_paid = ? WHERE id = ?', [$v, $h['id']]); audit('budget_head', (int)$h['id'], 'update', 'opening_paid', $h['opening_paid'], $v); }
    flash($err ? 'Please check: ' . implode(', ', $err) : 'Saved.', $err ? 'err' : 'ok'); redirect('opex_opening', ['fy' => $fy]);
}
$paidClaims = []; foreach (rows('SELECT head_name, SUM(paid_amount) p FROM opex_claims WHERE financial_year = ? GROUP BY head_name', [$fy]) as $r) $paidClaims[$r['head_name']] = (float)$r['p'];
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="opex_opening"><?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?><div><button class="btn sm">Show</button></div></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<div class="panel scrollx"><table class="ledger"><thead><tr><th>Budget head</th><th class="num">Approved budget</th><th class="num">Paid till Sep <?= h(substr($fy, 0, 4)) ?> (opening)</th><th class="num">Paid claims (from Oct)</th><th class="num">Consumed</th><th class="num">Balance</th><th class="num">% used</th></tr></thead><tbody>
<?php $t = [0, 0, 0]; foreach ($H as $h): $o = (float)$h['opening_paid']; $pc = $paidClaims[$h['name']] ?? 0; $c = $o + $pc; $t[0] += (float)$h['amount']; $t[1] += $o; $t[2] += $pc; ?>
<tr><td><?= h($h['name']) ?></td><td class="num"><?= number_format((float)$h['amount']) ?></td>
<td class="num"><?php if ($canWrite): ?><input type="text" name="o<?= (int)$h['id'] ?>" value="<?= $h['opening_paid'] !== null ? h(number_format((float)$h['opening_paid'], 0, '.', '')) : '' ?>" class="mono" style="width:130px;text-align:right;background:#D9F2F0"><?php else: ?><?= number_format($o) ?><?php endif; ?></td>
<td class="num"><?= number_format($pc) ?></td><td class="num"><b><?= number_format($c) ?></b></td><td class="num"><?= number_format((float)$h['amount'] - $c) ?></td><td class="num"><?= pct((float)$h['amount'] ? $c / (float)$h['amount'] : null) ?></td></tr>
<?php endforeach; if (!$H): ?><tr><td colspan="7" class="muted">No Opex budget heads for <?= h($fy) ?> (Admin → Budget Heads).</td></tr><?php else: ?>
<tr class="total"><td>Total</td><td class="num"><?= number_format($t[0]) ?></td><td class="num"><?= number_format($t[1]) ?></td><td class="num"><?= number_format($t[2]) ?></td><td class="num"><?= number_format($t[1] + $t[2]) ?></td><td class="num"><?= number_format($t[0] - $t[1] - $t[2]) ?></td><td class="num"><?= pct($t[0] ? ($t[1] + $t[2]) / $t[0] : null) ?></td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canWrite): ?><div class="actions" style="margin-top:10px"><button class="btn">Save</button></div><?php endif; ?></form>
<p class="muted" style="font-size:11.5px">Paid till September is entered head-wise (teal = Section E). It counts as consumed in the Opex budget, dashboard and reports, together with paid claims from October onward.</p>
<?php render_page('Opex — Paid till September (opening)', ob_get_clean(), 'Head-wise opening amounts · FY ' . $fy);
