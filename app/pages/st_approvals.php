<?php
/** v2.65.0 — Sales tax treatment of contractor bills waiting for Admin approval (New Projects and R&M). Admin only. */
require_role('admin');
if (is_post() && post('action') === 'approve') {
    $n = 0; foreach ((array)($_POST['ok'] ?? []) as $key) { [$kd, $bid] = array_pad(explode(':', (string)$key), 2, 0); if (in_array($kd, ['np', 'rm'], true) && st_approve($kd, (int)$bid)) $n++; }
    flash($n ? "$n bill(s) approved." : 'Nothing ticked.', $n ? 'ok' : 'warn'); redirect('st_approvals');
}
$L = array_merge(
    array_map(fn($r) => $r + ['k' => 'np'], rows("SELECT b.id, b.bill_ref, b.st_auth, b.st_reg, b.st_method, b.st_suggested, b.st_rate, b.st_gross, b.st_wh_pct, b.workdone_amount, b.tax_amount, b.invoice_date, b.stage, p.name AS proj, p.contractor_name AS con
        FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.st_auth IS NOT NULL AND b.st_ok_at IS NULL ORDER BY b.id")),
    array_map(fn($r) => $r + ['k' => 'rm'], rows("SELECT b.id, b.bill_ref, b.st_auth, b.st_reg, b.st_method, b.st_suggested, b.st_rate, b.st_gross, b.st_wh_pct, b.workdone_amount, b.tax_amount, b.invoice_date, b.stage, COALESCE(NULLIF(b.bill_campus,''), m.campus) AS proj, m.contractor_name AS con
        FROM maint_bills b JOIN v_maint_projects m ON m.id = b.maint_project_id WHERE b.st_auth IS NOT NULL AND b.st_ok_at IS NULL ORDER BY b.id")));
ob_start(); ?>
<p class="muted" style="font-size:12.5px;margin:0 0 10px">Bills whose SRB / PRA treatment is saved but not yet approved. Their IPC, Statement and Sales Tax Sheet PDFs wait for this approval. Any later change on the bill (authority, registration, method or amount) asks for approval again. Open a bill to check it, then tick and approve.</p>
<?php if (!$L): ?><div class="panel pad muted">Nothing waiting for approval.</div><?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="approve">
<div class="panel scrollx"><table class="ledger"><thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.okb').forEach(function(c){c.checked=this.checked}.bind(this))"></th><th>Section</th><th>Project / campus</th><th>Bill</th><th>Contractor</th><th>Authority</th><th>Registration</th><th>Method</th><th class="num">Basic</th><th class="num">Tax</th><th class="num">Gross</th><th class="num">Withheld</th><th>Stage</th></tr></thead><tbody>
<?php foreach ($L as $r): $chg = $r['st_method'] !== $r['st_suggested']; ?><tr>
<td><input type="checkbox" class="okb" name="ok[]" value="<?= h($r['k'] . ':' . $r['id']) ?>"></td><td><?= $r['k'] === 'rm' ? 'R&amp;M' : 'New Projects' ?></td><td><?= h($r['proj']) ?></td>
<td><a href="<?= h(url($r['k'] === 'rm' ? 'maint_bill' : 'bill', ['id' => $r['id']])) ?>"><?= h($r['bill_ref']) ?></a></td><td><?= h($r['con']) ?></td>
<td><?= h($r['st_auth']) ?><?= $r['st_auth'] !== 'NA' ? ' ' . h(st_pct_txt((float)$r['st_rate'])) : '' ?></td><td><?= h(ST_REG[$r['st_reg']] ?? '') ?></td>
<td<?= $chg ? ' style="color:#b3261e"' : '' ?>><?= $r['st_method'] === 'R' ? 'Reverse' : 'Straight' ?><?= $chg ? ' (changed by hand)' : '' ?></td>
<td class="num"><?= rs($r['workdone_amount'], 2) ?></td><td class="num"><?= rs($r['tax_amount'], 2) ?></td><td class="num"><?= rs((float)$r['workdone_amount'] + (float)$r['tax_amount'], 2) ?></td>
<td class="num"><?= h(st_pct_txt((float)$r['st_wh_pct'])) ?> = <?= rs(round((float)$r['tax_amount'] * (float)$r['st_wh_pct'], 2), 2) ?></td><td><?= stage_stamp($r['stage']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><div class="actions" style="margin-top:10px"><button class="btn">Approve the ticked bills</button></div></form><?php endif;
render_page('Sales Tax Approvals', ob_get_clean(), count($L) . ' bill(s) waiting · SRB / PRA treatment of contractor bills');
