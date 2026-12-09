<?php
/** Departmental Opex claims — one line per person x head, months across (paid amounts; pending shown in brackets). */
$fy = cur_fy(); $head = getm('head'); $who = getm('who');
[$f0] = fy_range($fy); $y = (int)substr($fy, 0, 4);
$months = ['lump' => 'Jul–Sep'];
for ($m = 10; $m <= 18; $m++) { $d = sprintf('%04d-%02d-01', $m > 12 ? $y + 1 : $y, $m > 12 ? $m - 12 : $m); $months[$d] = date('M-y', strtotime($d)); }
$w = 'financial_year = ?'; $pp = [$fy];
in_sql('head_name', $head, $w, $pp); in_sql('staff_name', $who, $w, $pp);
$C = rows("SELECT c.*, s.designation, s.department FROM opex_claims c LEFT JOIN opex_staff s ON s.name = c.staff_name WHERE $w ORDER BY staff_name, head_name, period_month, claim_date, c.id", $pp);
$grid = [];
foreach ($C as $c) {
    $k = ($c['staff_name'] ?? '(no name)') . '|' . $c['head_name'];
    $g = &$grid[$k];
    $g['staff'] = $c['staff_name']; $g['head'] = $c['head_name']; $g['dept'] = $c['department'];
    $mk = $c['is_lump'] ? 'lump' : $c['period_month'];
    $g['m'][$mk][] = $c;   // several claims of a month (or of one day) are listed in the same cell
    $g['paid'] = ($g['paid'] ?? 0) + (float)$c['paid_amount'];
    $g['claimed'] = ($g['claimed'] ?? 0) + (float)$c['amount'];
    $g['adj'] = ($g['adj'] ?? 0) + (float)$c['adv_adjusted'];
    unset($g);
}
$heads = array_column(rows("SELECT name FROM budget_heads WHERE grp='opex' AND financial_year = ? ORDER BY sort_order", [$fy]), 'name');
$staff = array_column(rows('SELECT name FROM opex_staff WHERE is_active = 1 ORDER BY name'), 'name');
if (get('xlsx')) {
    $rowsX = [];
    foreach ($C as $c) $rowsX[] = [$c['staff_name'], $c['designation'], $c['department'], OCLAIM_SHORT[$c['claim_type'] ?? 'reimb'] ?? 'Self Expense Claim', $c['head_name'], $c['is_lump'] ? 'Jul–Sep (opening)' : date('M-y', strtotime($c['period_month'])), $c['claim_date'], (string)$c['claim_details'], $c['ho_receiving_date'], $c['handover_date'], $c['submission_date'], $c['payment_date'], $c['amount'], $c['adv_adjusted'], (float)$c['amount'] - (float)$c['adv_adjusted'], $c['stage']];
    xlsx_send('Opex_Claims_' . $fy . '.xlsx', ['Claims' => ['title' => 'Departmental Opex claims — FY ' . $fy, 'head' => ['Name', 'Designation', 'Department', 'Category', 'Budget Head', 'Month', 'Claim date', 'Claim details', 'HO Receiving', 'Handover', 'Submission', 'Payment', 'Amount', 'Advance Adjusted', 'Net Payable', 'Stage'],
        'types' => ['text', 'text', 'text', 'text', 'text', 'text', 'date', 'text', 'date', 'date', 'date', 'date', 'money', 'money', 'money', 'text'], 'rows' => $rowsX]]);
}
$canAdd = can_create_bill('opex');
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="opex_claims">
<?= sel('fy', array_combine(fy_list(), fy_list()), $fy, 'Financial Year', false) ?><?= msel('head', array_combine($heads, $heads), $head, 'Budget Head') ?><?= msel('who', array_combine($staff, $staff), $who, 'Person') ?>
<div><button class="btn sm">Apply</button></div><div><a class="btn sm ghost" href="<?= h(url('opex_claims', ['fy' => $fy, 'head' => $head, 'who' => $who, 'xlsx' => 1])) ?>">Download Excel</a></div>
<?php if ($canAdd): ?><div><a class="btn sm" href="<?= h(url('opex_claim', ['new' => 1, 'fy' => $fy])) ?>">+ New entry</a></div><?php endif; ?></form>
<p class="muted" style="font-size:11.5px">Each cell = amount of that month's claim (several claims of a month are listed one under the other, with their date). <b>Bold</b> = paid (counts as consumed). Grey = not paid yet. "adv" = advance adjusted in that claim. <span class="chip" style="font-size:9.5px;padding:0 5px;background:#E4DFEC">S</span> = advance settlement claim. Click a cell to open the claim.</p>
<div class="panel scrollx"><table class="ledger" style="font-size:11.5px"><thead><tr><th>Name</th><th>Department</th><th>Budget Head</th><?php foreach ($months as $l) echo '<th class="num">' . h($l) . '</th>'; ?><th class="num">Claimed</th><th class="num">Paid</th><th class="num">Adv. adjusted</th></tr></thead><tbody>
<?php foreach ($grid as $g): ?><tr><td><?= h($g['staff'] ?? '(no name)') ?></td><td><?= h($g['dept']) ?></td><td><?= h($g['head']) ?></td>
<?php foreach ($months as $mk => $l): $cs = $g['m'][$mk] ?? []; ?><td class="num"><?php foreach ($cs as $j_ => $c): ?><div<?= $j_ ? ' style="border-top:1px dotted #ccd;margin-top:2px"' : '' ?>><a href="<?= h(url('opex_claim', ['id' => $c['id']])) ?>" title="<?= h(trim(($c['claim_date'] ? dmy($c['claim_date']) . ' · ' : '') . (string)$c['claim_details'])) ?>" style="<?= $c['stage'] === 'Paid' ? 'font-weight:600' : 'color:#8B92A0' ?>"><?= $c['amount'] !== null ? number_format((float)$c['amount']) : h($c['stage']) ?></a><?= count($cs) > 1 && $c['claim_date'] ? '<span class="muted" style="font-size:9.5px"> ' . h(date('j M', strtotime($c['claim_date']))) . '</span>' : '' ?><?= ($c['claim_type'] ?? '') === 'settle' ? '<span class="chip" style="font-size:9.5px;padding:0 5px;background:#E4DFEC" title="Advance settlement">S</span>' : '' ?><?= (float)$c['adv_adjusted'] > 0 ? '<div class="muted" style="font-size:10px">adv ' . number_format((float)$c['adv_adjusted']) . '</div>' : '' ?></div><?php endforeach; ?></td><?php endforeach; ?>
<td class="num"><?= rs($g['claimed']) ?></td><td class="num"><b><?= rs($g['paid']) ?></b></td><td class="num"><?= rs($g['adj']) ?></td></tr><?php endforeach; ?>
<?php if (!$grid): ?><tr><td colspan="<?= count($months) + 6 ?>" class="muted">No claims for these filters.</td></tr><?php else: ?>
<tr class="total"><td colspan="3">Total (<?= count($grid) ?> lines)</td><?php foreach ($months as $mk => $l): $s = 0; foreach ($grid as $g) foreach ($g['m'][$mk] ?? [] as $c_) $s += (float)$c_['paid_amount']; ?><td class="num"><?= $s ? number_format($s) : '' ?></td><?php endforeach; ?>
<td class="num"><?= rs(array_sum(array_column($grid, 'claimed'))) ?></td><td class="num"><?= rs(array_sum(array_column($grid, 'paid'))) ?></td><td class="num"><?= rs(array_sum(array_column($grid, 'adj'))) ?></td></tr><?php endif; ?>
</tbody></table></div>
<?php render_page('Opex Claims', ob_get_clean(), 'FY ' . $fy . ' · person × budget head × month');
