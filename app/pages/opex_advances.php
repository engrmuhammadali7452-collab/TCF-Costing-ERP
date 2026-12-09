<?php
/** Staff Advances dashboard + register (v2.67). Every number opens the list behind it (same page, filtered); every row opens the advance.
 *  Aging in calendar days from the advance paid date, for advances not yet cleared (Issued / Partially Settled / Refund Pending). */
if (!oadv_ready()) {
    render_page('Staff Advances', '<div class="flash warn">Please run <b>Settings → Run updates</b> (update 067) to switch on the new Staff Advances.</div>'); return;
}
$od = (int)setting('opex_advance_overdue_days', 30);
$fEmp = getm('emp'); $fDept = getm('dept'); $fSt = getm('st'); $fAg = getm('ag');
$fCode = trim((string)get('code', '')); $fFrom = (string)get('from', ''); $fTo = (string)get('to', ''); $fOd = (int)get('od', 0);
foreach (['fFrom', 'fTo'] as $v) if ($$v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $$v)) $$v = '';
$ALL = oadv_rows();
$L = array_values(array_filter($ALL, function ($a) use ($fEmp, $fDept, $fSt, $fAg, $fCode, $fFrom, $fTo, $fOd) {
    if ($fEmp && !in_array($a['staff_name'], $fEmp, true)) return false;
    if ($fDept && !in_array((string)($a['department'] ?: '(none)'), $fDept, true)) return false;
    if ($fSt && !in_array($a['st'], $fSt, true)) return false;
    if ($fAg && !in_array($a['age'], $fAg, true)) return false;
    if ($fCode !== '' && stripos((string)$a['adv_code'], $fCode) === false) return false;
    if ($fFrom !== '' && (!$a['paid_date'] || $a['paid_date'] < $fFrom)) return false;
    if ($fTo !== '' && (!$a['paid_date'] || $a['paid_date'] > $fTo)) return false;
    if ($fOd && !$a['overdue']) return false;
    return true;
}));
$keep = array_filter(['emp' => $fEmp, 'dept' => $fDept, 'code' => $fCode, 'from' => $fFrom, 'to' => $fTo, 'st' => $fSt, 'ag' => $fAg, 'od' => $fOd ?: null], fn($v) => $v !== '' && $v !== [] && $v !== null);
$link = fn(array $set) => url('opex_advances', array_merge(array_diff_key($keep, ['st' => 1, 'ag' => 1, 'od' => 1]), $set)) . '#reg';
$sum = fn(array $x, string $k) => array_sum(array_map(fn($a) => (float)$a[$k], $x));
$in = fn(array $sts) => array_values(array_filter($L, fn($a) => in_array($a['st'], $sts, true)));
$isPaid = ['issued', 'partial', 'refund', 'settled', 'refunded'];
$open = ['issued', 'partial', 'refund'];

if (get('xlsx')) xlsx_send('Staff_Advances.xlsx', ['Advances' => ['title' => 'Staff advances — ' . date('d M Y'), 'head' => ['Employee', 'Department', 'Designation', 'Advance Code', 'Expected head', 'Request date', 'Requested', 'Submission', 'Paid date', 'Amount issued', 'Settled by claims', 'Refunded', 'Outstanding', 'Status', 'Days outstanding', 'Aging', 'Settlement claims', 'Verified expenses', 'Extra paid to employee', 'Purpose'],
    'types' => ['text', 'text', 'text', 'text', 'text', 'date', 'money', 'date', 'date', 'money', 'money', 'money', 'money', 'text', 'num', 'text', 'num', 'money', 'money', 'text'],
    'rows' => array_map(fn($a) => [$a['staff_name'], $a['department'], $a['designation'], $a['adv_code'], $a['head_name'], $a['request_date'], $a['requested_amount'], $a['submission_date'], $a['paid_date'], $a['issued'], $a['settled'], $a['refunded'], $a['out'], OADV_ST[$a['st']], $a['days'], OADV_AGE[$a['age']] ?? '', (int)$a['n_claims'], (float)$a['verified_exp'], (float)$a['extra_pay'], $a['purpose']], $L)]]);

/* ---------- tiles ---------- */
$paid = $in($isPaid); $outL = $in($open); $part = $in(['partial']); $done = $in(['settled', 'refunded']); $refP = $in(['refund']); $over = array_values(array_filter($L, fn($a) => $a['overdue'])); $notPaid = $in(['requested', 'finance']);
$tile = fn(string $lbl, $n, string $amt, string $href, string $tone = '', string $sub = '') => '<a class="sa-t ' . $tone . '" href="' . h($href) . '"><span class="l">' . h($lbl) . '</span><span class="v">' . $amt . '</span><span class="n">' . (int)$n . ' advance' . ((int)$n === 1 ? '' : 's') . ($sub !== '' ? ' · ' . h($sub) : '') . '</span></a>';
/* ---------- aging, department, employee ---------- */
$age = []; foreach (OADV_AGE as $k => $lbl) { $x = array_values(array_filter($outL, fn($a) => $a['age'] === $k)); $age[] = ['k' => $k, 'l' => $lbl, 'n' => count($x), 'v' => $sum($x, 'out')]; }
$dept = []; foreach ($L as $a) { $d = (string)($a['department'] ?: '(none)'); $r = &$dept[$d]; $r['d'] = $d; $r['p'][$a['staff_name']] = 1; $r['n'] = ($r['n'] ?? 0) + 1;
    foreach (['issued', 'settled', 'refunded', 'out'] as $k) $r[$k] = ($r[$k] ?? 0) + (float)$a[$k]; unset($r); }
$emp = []; foreach ($L as $a) { $e = &$emp[$a['staff_name']]; $e['e'] = $a['staff_name']; $e['d'] = $a['department']; $e['g'] = $a['designation']; $e['n'] = ($e['n'] ?? 0) + 1;
    foreach (['issued', 'settled', 'refunded', 'out'] as $k) $e[$k] = ($e[$k] ?? 0) + (float)$a[$k]; $e['old'] = max($e['old'] ?? 0, (int)$a['days']); unset($e); }
uasort($emp, fn($a, $b) => [$b['out'], $b['old']] <=> [$a['out'], $a['old']]);
$oldest = $outL; usort($oldest, fn($a, $b) => (int)$b['days'] <=> (int)$a['days']);
$names = array_values(array_unique(array_column($ALL, 'staff_name'))); sort($names);
$depts = array_values(array_unique(array_map(fn($a) => (string)($a['department'] ?: '(none)'), $ALL))); sort($depts);
$anyFilter = (bool)$keep;

ob_start(); ?>
<style>
.sa-tiles{display:grid;grid-template-columns:repeat(7,1fr);gap:10px;margin-bottom:6px}.sa-t{display:flex;flex-direction:column;gap:3px;background:#fff;border:1px solid var(--line);border-left:4px solid #1D6D52;border-radius:6px;padding:10px 12px;color:inherit;text-decoration:none}
.sa-t:hover{box-shadow:0 1px 6px rgba(0,0,0,.1)}.sa-t .l{font-size:11.5px;color:var(--ink-soft)}.sa-t .v{font-size:19px;font-weight:700}.sa-t .n{font-size:11px;color:var(--ink-soft)}
.sa-t.warn{border-left-color:#F6921E}.sa-t.bad{border-left-color:#A63D2E}.sa-t.ok{border-left-color:#088C45}.sa-t.grey{border-left-color:#8B92A0}
.sa-sum{font-size:12px;color:var(--ink-soft);margin:4px 0 14px}.sa-sum b{color:var(--ink)}.sa-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:6px}
.sa-bar{height:8px;background:#F6921E;border-radius:4px;display:inline-block;vertical-align:middle}.sa-ftr{font-size:11.5px}
@media(max-width:1200px){.sa-tiles{grid-template-columns:repeat(4,1fr)}}@media(max-width:800px){.sa-tiles{grid-template-columns:repeat(2,1fr)}.sa-row{grid-template-columns:1fr}}
</style>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="opex_advances">
<!--pii--><?= msel('emp', array_combine($names, $names), $fEmp, 'Employee') ?><!--/pii--><?= msel('dept', array_combine($depts, $depts), $fDept, 'Department') ?>
<!--pii--><div><label>Advance Code</label><input type="text" name="code" value="<?= h($fCode) ?>" placeholder="search" style="width:120px"></div><!--/pii-->
<div><label>Paid from</label><input type="date" name="from" value="<?= h($fFrom) ?>"></div><div><label>Paid to</label><input type="date" name="to" value="<?= h($fTo) ?>"></div>
<?= msel('st', OADV_ST, $fSt, 'Status') ?><?= msel('ag', OADV_AGE, $fAg, 'Aging') ?>
<div><button class="btn sm">Apply</button></div><?php if ($anyFilter): ?><div><a class="btn sm ghost" href="<?= h(url('opex_advances')) ?>">Clear</a></div><?php endif; ?>
<div><a class="btn sm ghost" href="<?= h(url('opex_advances', $keep + ['xlsx' => 1])) ?>">Download Excel</a></div>
<?php if (can_create_bill('opex')): ?><div><a class="btn sm" href="<?= h(url('opex_advance', ['new' => 1])) ?>">+ Advance Request</a></div><div><a class="btn sm ghost" href="<?= h(url('opex_claim', ['new' => 1, 'type' => 'settle'])) ?>">+ Settlement claim</a></div><?php endif; ?>
</form>
<div class="sa-tiles">
<?= $tile('Total advances issued', count($paid), big($sum($paid, 'issued')), $link(['st' => $isPaid])) ?>
<?= $tile('Outstanding (not cleared)', count($outL), big($sum($outL, 'out')), $link(['st' => $open]), 'warn') ?>
<?= $tile('Partially Settled', count($part), big($sum($part, 'out')), $link(['st' => ['partial']]), 'warn', 'left') ?>
<?= $tile('Fully Settled / Closed', count($done), big($sum($done, 'issued')), $link(['st' => ['settled', 'refunded']]), 'ok', 'issued') ?>
<?= $tile('Refund Pending', count($refP), big($sum($refP, 'out')), $link(['st' => ['refund']]), 'bad', 'to refund') ?>
<?= $tile('Overdue (more than ' . $od . ' days)', count($over), big($sum($over, 'out')), $link(['od' => 1]), 'bad') ?>
<?= $tile('Requested, not paid yet', count($notPaid), big($sum($notPaid, 'requested_amount')), $link(['st' => ['requested', 'finance']]), 'grey', 'requested') ?>
</div>
<div class="sa-sum">Issued <b><?= rs($sum($paid, 'issued')) ?></b> · Verified expenses against advances <b><?= rs($sum($L, 'verified_exp')) ?></b> · Settled from advances <b><?= rs($sum($L, 'settled')) ?></b> · Refunded by employees <b><?= rs($sum($L, 'refunded')) ?></b> · Extra reimbursement payable <b><?= rs($sum($L, 'extra_pay')) ?></b> · Remaining unsettled <b><?= rs($sum($outL, 'out')) ?></b> <span class="muted">(advances are never counted in the OPEX budget — only verified expenses are, when paid / settled)</span></div>

<div class="sa-row"><div>
<div class="section-title">Aging of outstanding advances (days since paid)</div>
<?= chart(bar_chart(array_column($age, 'l'), ['Outstanding (Rs)' => array_column($age, 'v')]), 220) ?>
<?= ledger([['Aging', fn($r) => '<a href="' . h($link(['ag' => [$r['k']], 'st' => $open])) . '">' . h($r['l']) . '</a>', 'html'], ['Advances', 'n', 'num'], ['Outstanding', 'v', 'money']], $age) ?>
</div><div>
<!--pii--><div class="section-title">Oldest outstanding (top 10)</div>
<?= ledger([['Employee', fn($a) => '<a href="' . h(url('opex_advance', ['id' => $a['id']])) . '">' . h($a['staff_name']) . '</a>', 'html'], ['Advance Code', 'label'], ['Paid', 'paid_date', 'date'], ['Outstanding', 'out', 'money'], ['Days', 'days', 'num', ''], ['Status', fn($a) => oadv_chip($a['st']), 'html']], $oldest, 'No outstanding advance.', false, 10) ?><!--/pii-->
<div class="section-title">Department-wise</div>
<?= ledger([['Department', fn($r) => '<a href="' . h(url('opex_advances', array_merge($keep, ['dept' => [$r['d']]])) . '#reg') . '">' . h($r['d']) . '</a>', 'html'], ['People', fn($r) => count($r['p']), 'num'], ['Advances', 'n', 'num'], ['Issued', 'issued', 'money'], ['Settled', 'settled', 'money'], ['Refunded', 'refunded', 'money'], ['Outstanding', 'out', 'money']], array_values($dept), 'No advances.') ?>
</div></div>
<!--pii--><div class="section-title">Employee-wise</div>
<?= ledger([['Employee', fn($r) => '<a href="' . h(url('opex_advances', array_merge($keep, ['emp' => [$r['e']]])) . '#reg') . '">' . h($r['e']) . '</a>', 'html'], ['Department', 'd'], ['Designation', 'g'], ['Advances', 'n', 'num'], ['Issued', 'issued', 'money'], ['Settled', 'settled', 'money'], ['Refunded', 'refunded', 'money'], ['Outstanding', 'out', 'money'], ['Oldest open (days)', fn($r) => $r['old'] ?: null, 'num', '']], array_values($emp), 'No advances.') ?>
<div class="section-title" id="reg">Advance register<?= $anyFilter ? ' — filtered (' . count($L) . ')' : '' ?></div>
<?= ledger([['Employee', fn($a) => '<a href="' . h(url('opex_advance', ['id' => $a['id']])) . '">' . h($a['staff_name']) . '</a>', 'html'], ['Department', 'department'], ['Designation', 'designation'], ['Advance Code', fn($a) => '<a href="' . h(url('opex_advance', ['id' => $a['id']])) . '">' . h($a['label']) . '</a>', 'html'],
    ['Issue date', 'paid_date', 'date'], ['Amount', 'issued', 'money'], ['Settled', 'settled', 'money'], ['Refunded', 'refunded', 'money'], ['Outstanding', 'out', 'money'], ['Status', fn($a) => oadv_chip($a['st']), 'html'], ['Days outstanding', fn($a) => $a['days'] === null ? null : $a['days'], 'num', ''],
    ['Claims', fn($a) => (int)$a['n_claims'] ?: null, 'num', '']], $L, $anyFilter ? 'No advance matches these filters.' : 'No advances yet — use "+ Advance Request".') ?><!--/pii-->
<p class="muted sa-ftr">Status is worked out by the ERP: Requested → In Finance → Issued / Outstanding → Partially Settled → Fully Settled, or Refund Pending → Refunded / Closed (Cancelled is set with a reason). Overdue = outstanding for more than <?= $od ?> days (Settings: opex_advance_overdue_days). Old-style advances without an Advance Code keep the automatic Recovery % on claims of the same head.</p>
<?php render_page('Staff Advances', ob_get_clean(), 'Employee advances — issued, settled, refunded, outstanding and aging');
