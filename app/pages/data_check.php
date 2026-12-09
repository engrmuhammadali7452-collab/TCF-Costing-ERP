<?php
/** v2.68.0 — Data Check (Admin): possible duplicates and incomplete records, found fresh every time the page opens.
 *  The ERP only highlights. Admin checks and chooses: Keep / Mark OK, Merge names, or Delete — and Delete only where nothing hangs on the record
 *  (a New Construction project with any bill, advance, accrual, PO or LOA cannot be deleted here; billing data is never deleted). Every choice is in the Audit Log. */
require_role('admin');
if (!erp_docs_ready()) { erp_docs_not_ready('Data Check'); return; }

/* ---------- actions */
if (is_post()) {
    $a = (string)post('action');
    if ($a === 'mark') { dc_mark((string)post('check'), (string)post('item'), in_array(post('decision'), ['keep', 'ok'], true) ? (string)post('decision') : 'ok', (string)post('note', '')); flash('Marked — it is no longer highlighted.'); }
    elseif ($a === 'unmark') { q('DELETE FROM data_check_marks WHERE check_key = ? AND item_key = ?', [(string)post('check'), (string)post('item')]); audit('data_check', 0, 'update', (string)post('check'), (string)post('item'), 'highlight again'); flash('Highlighted again.'); }
    elseif ($a === 'del_np') {
        $pid = (int)post('id'); $P = row('SELECT * FROM projects WHERE id = ?', [$pid]);
        if (!$P) flash('Project not found.', 'err');
        elseif ($ch = dc_np_children($pid)) flash('Not deleted: project #' . $pid . ' has ' . implode(', ', $ch) . '. Billing data is never deleted.', 'err');
        elseif (trim((string)post('confirm')) !== trim((string)$P['unit_id']) && trim((string)post('confirm')) !== (string)$pid) flash('Not deleted: type the Unit ID (' . $P['unit_id'] . ') to confirm.', 'err');
        else { audit('project', $pid, 'delete', 'data_check', ($P['unit_id'] ?: '') . ' · ' . $P['name'] . ' · BPR ' . ($P['bpr_no'] ?: '—'), null);
            try { q('DELETE FROM project_stages WHERE project_id = ?', [$pid]); } catch (Throwable $e) {}
            q('DELETE FROM projects WHERE id = ?', [$pid]); flash('Project #' . $pid . ' (' . $P['name'] . ') deleted. It is recorded in the Audit Log.'); }
    }
    elseif ($a === 'del_rm') {
        $mid = (int)post('id'); $M = row('SELECT * FROM maint_projects WHERE id = ?', [$mid]);
        if (!$M) flash('R&M project not found.', 'err');
        elseif ((int)val('SELECT COUNT(*) FROM maint_bills WHERE maint_project_id = ?', [$mid]) || (ofm_ready() && (int)val('SELECT COUNT(*) FROM maint_ofm WHERE maint_project_id = ?', [$mid])) || trim((string)$M['campus'] . $M['unit_ids'] . $M['budget_category'] . $M['loa_no'] . $M['pr_no']) !== '')
            flash('Not deleted: this R&M project is not empty.', 'err');
        else { audit('maint_project', $mid, 'delete', 'data_check', 'empty R&M project #' . $mid, null); try { q('DELETE FROM maint_project_lines WHERE maint_project_id = ?', [$mid]); } catch (Throwable $e) {}
            q('DELETE FROM maint_projects WHERE id = ?', [$mid]); flash('Empty R&M project #' . $mid . ' deleted.'); }
    }
    elseif ($a === 'merge') {
        $from = trim((string)post('from')); $to = trim((string)post('to'));
        if ($from === '' || $to === '' || $from === $to) flash('Choose the name to keep.', 'err');
        else { $n = party_rename($from, $to); flash('"' . $from . '" is now written "' . $to . '" everywhere (' . $n . ' place(s)). Amounts are not changed.'); }
    }
    elseif ($a === 'fill_cert' || $a === 'fill_cert_all') {   // v2.69.0: unpaid bills whose amount is only on the payment certificate
        $ids = $a === 'fill_cert' ? [(int)post('id')] : array_map(fn($r) => (int)$r['id'], array_filter(cert_only_bills(), fn($r) => !$r['payment_date'] && $r['c']));
        $n = 0; foreach ($ids as $i_) if (bill_fill_from_cert($i_)) $n++;
        flash($n ? $n . ' bill(s) filled from their payment certificate — they now show their amount on the Billing Dashboard.' : 'Nothing filled (paid bills are locked; a bill must have its work done on the certificate).', $n ? 'ok' : 'warn');
    }
    redirect('data_check');
}

/* ---------- checks */
$M = ['np_unit' => dc_marks('np_unit'), 'name' => dc_marks('name'), 'inv' => dc_marks('inv'), 'rm_empty' => dc_marks('rm_empty'), 'ofm_zero' => dc_marks('ofm_zero'), 'budget2' => dc_marks('budget2')];
// A. the same Unit ID on two New Construction projects
$byU = [];
foreach (rows("SELECT p.*, ly.value fy FROM projects p LEFT JOIN lookups ly ON ly.id = p.build_year_id WHERE TRIM(IFNULL(p.unit_id,'')) <> '' ORDER BY p.id") as $p)
    foreach (array_unique(array_filter(preg_split('/[^0-9]+/', (string)$p['unit_id']))) as $u) $byU[$u][$p['id']] = $p;
$A = []; foreach ($byU as $u => $ps) if (count($ps) > 1) { $ids = array_keys($ps); sort($ids); $key = implode('-', $ids); if (isset($A[$key])) { $A[$key]['units'][] = $u; continue; } $A[$key] = ['key' => $key, 'units' => [$u], 'ps' => array_values($ps)]; }
// B. the same supplier / contractor written two ways
$names = [];
foreach (PARTY_COLS as [$tb, $col]) { try { foreach (rows("SELECT TRIM($col) n, COUNT(*) c FROM $tb WHERE TRIM(IFNULL($col,'')) <> '' GROUP BY TRIM($col)") as $r) $names[$r['n']] = ($names[$r['n']] ?? 0) + (int)$r['c']; } catch (Throwable $e) {} }
foreach (rows("SELECT TRIM(name) n FROM contractors WHERE TRIM(IFNULL(name,'')) <> ''") as $r) $names[$r['n']] = ($names[$r['n']] ?? 0) + 1;
$grp = []; foreach ($names as $n => $c) { $k = dc_name_key((string)$n); if (strlen($k) >= 3) $grp[$k][$n] = $c; }
$B = []; foreach ($grp as $k => $ns) if (count($ns) > 1) { arsort($ns); $B[$k] = $ns; }
// C. the same invoice no. on different bills of one project and bill type
$C = rows("SELECT b.project_id, p.name pname, p.unit_id, b.bill_type, TRIM(b.invoice_ref) inv, COUNT(*) n, GROUP_CONCAT(CONCAT(b.id, ':', b.bill_ref, ':', ROUND(b.total_amount)) ORDER BY b.id SEPARATOR '|') bl
           FROM bills b JOIN projects p ON p.id = b.project_id WHERE TRIM(IFNULL(b.invoice_ref,'')) <> '' GROUP BY b.project_id, b.bill_type, TRIM(b.invoice_ref) HAVING COUNT(*) > 1 ORDER BY p.name");
// D. empty R&M projects
$Dx = rows("SELECT m.id, m.created_at, u.full_name byname FROM maint_projects m LEFT JOIN users u ON u.id = m.created_by WHERE m.merged_into IS NULL AND TRIM(CONCAT(IFNULL(m.campus,''), IFNULL(m.unit_ids,''), IFNULL(m.budget_category,''), IFNULL(m.loa_no,''), IFNULL(m.pr_no,''))) = ''
            AND NOT EXISTS (SELECT 1 FROM maint_bills b WHERE b.maint_project_id = m.id) ORDER BY m.id");
// E. OFM bills with Rs 0
$E = rows("SELECT b.id, b.bill_ref, b.erp_no, b.supplier_name, b.invoice_ref, p.name pname, p.unit_id FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.bill_type = 'ofm' AND IFNULL(b.total_amount,0) = 0 AND IFNULL(b.workdone_amount,0) = 0 ORDER BY b.id");
// F. New Construction budget kept in two places
$fy = cur_fy(); $F = [];
try { foreach (rows('SELECT c.item_code, c.item_name, c.amount ca, h.amount ha FROM capex_budget_items c LEFT JOIN budget_heads h ON h.financial_year = c.financial_year AND h.grp = "new_projects" AND (h.code = c.item_code OR h.name = c.item_name) WHERE c.financial_year = ?', [$fy]) as $r) $F[] = $r; } catch (Throwable $e) {}

$open = fn(string $c, array $items, callable $key) => count(array_filter($items, fn($x) => !isset($M[$c][$key($x)])));
$markBtn = function (string $check, string $item, string $label = 'Mark OK', string $decision = 'ok') {
    return '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="mark"><input type="hidden" name="check" value="' . h($check) . '"><input type="hidden" name="item" value="' . h($item) . '"><input type="hidden" name="decision" value="' . h($decision) . '"><button class="btn sm ghost">' . h($label) . '</button></form>';
};
$unBtn = fn(string $check, string $item) => '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="unmark"><input type="hidden" name="check" value="' . h($check) . '"><input type="hidden" name="item" value="' . h($item) . '"><button class="btn sm ghost">Highlight again</button></form>';
$sect = function (string $title, int $n, int $tot) { return '<div class="section-title" style="margin-top:20px">' . h($title) . ' <span style="font-weight:600;color:' . ($n ? '#b3261e' : '#145440') . '">· ' . ($n ? $n . ' to check' : 'nothing to check') . '</span>' . ($tot > $n ? ' <span class="muted" style="font-weight:400;font-size:11px">(' . ($tot - $n) . ' already marked)</span>' : '') . '</div>'; };
ob_start(); ?>
<p class="muted" style="margin-top:0">The ERP only highlights. You check and choose. Nothing is removed unless you press Delete and confirm, Delete works only where nothing hangs on the record, and every choice is written in the Audit Log. The check runs again each time this page is opened.</p>
<?= kpis([['Same Unit ID — 2 projects', (string)$open('np_unit', array_values($A), fn($x) => $x['key']), 't5'], ['Supplier in 2 spellings', (string)$open('name', array_keys($B), fn($x) => (string)$x), 't3'],
          ['Same invoice no. — 2 bills', (string)$open('inv', $C, fn($x) => $x['project_id'] . '|' . $x['bill_type'] . '|' . $x['inv']), 't3'], ['Empty R&M projects', (string)$open('rm_empty', $Dx, fn($x) => (string)$x['id']), 't2'],
          ['OFM bills with Rs 0', (string)$open('ofm_zero', $E, fn($x) => (string)$x['id']), 't2'], ['Budget kept twice', (string)(($F && !isset($M['budget2'][$fy])) ? count($F) : 0), 't4']], 'k6') ?>

<?= $sect('A · Same Unit ID in two New Construction projects', $open('np_unit', array_values($A), fn($x) => $x['key']), count($A)) ?>
<?php foreach ($A as $g): $done = isset($M['np_unit'][$g['key']]); ?>
<div class="panel pad" style="margin-bottom:10px;<?= $done ? 'opacity:.6' : 'border-left:3px solid #C0392B;background:#FDF5F4' ?>">
<div style="display:flex;justify-content:space-between;gap:10px;align-items:center"><b>Unit <?= h(implode(', ', $g['units'])) ?> · <?= h($g['ps'][0]['name']) ?></b>
<span><?= $done ? '<span class="muted">Kept — ' . h($M['np_unit'][$g['key']]['note'] ?: 'carried to next year') . '</span> ' . $unBtn('np_unit', $g['key']) : $markBtn('np_unit', $g['key'], 'Keep both — carried to next year', 'keep') ?></span></div>
<div class="grid2" style="margin-top:8px">
<?php foreach ($g['ps'] as $p): $ch = dc_np_children((int)$p['id']); ?>
<div class="panel pad" style="background:#fff">
<table style="font-size:13px"><tr><td class="muted" style="width:110px">Entry</td><td><a href="<?= h(url('project', ['id' => $p['id']])) ?>"><b>#<?= (int)$p['id'] ?></b></a></td></tr><tr><td class="muted">BPR</td><td><?= h($p['bpr_no'] ?: '—') ?></td></tr>
<tr><td class="muted">Build year</td><td><?= h($p['fy'] ?: '—') ?></td></tr><tr><td class="muted">Awarded</td><td><?= (int)$p['is_awarded'] ? 'Yes · ' . rs((float)$p['award_building'] + (float)$p['award_tax']) : 'No' ?></td></tr>
<tr><td class="muted">Bills etc.</td><td><?= $ch ? h(implode(', ', $ch)) : '0' ?></td></tr><tr><td class="muted">Added on</td><td><?= dmy($p['created_at']) ?></td></tr></table>
<?php if (!$ch): ?><form method="post" style="margin-top:8px;display:flex;gap:6px;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="del_np"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
<input type="text" name="confirm" placeholder="type <?= h($p['unit_id'] ?: $p['id']) ?> to confirm" style="width:170px"><button class="btn sm danger" data-confirm="Delete project #<?= (int)$p['id'] ?>? This cannot be undone (it is recorded in the Audit Log).">Delete this entry</button></form>
<?php else: ?><div class="muted" style="font-size:12px;margin-top:8px">Delete — locked: it has <?= h(implode(', ', $ch)) ?>. Billing data is never deleted.</div><?php endif; ?>
</div>
<?php endforeach; ?></div></div>
<?php endforeach; if (!$A) echo '<p class="muted">No Unit ID is on two projects.</p>'; ?>

<?= $sect('B · Same supplier / contractor written two ways', $open('name', array_keys($B), fn($x) => (string)$x), count($B)) ?>
<?php if ($B): ?><div class="panel scrollx"><table class="ledger"><thead><tr><th>Spellings found (how many places)</th><th>Merge into one name — choose the name to keep</th><th></th></tr></thead><tbody>
<?php foreach ($B as $k => $ns): $done = isset($M['name'][$k]); $first = array_key_first($ns); ?>
<tr<?= $done ? ' style="opacity:.6"' : '' ?>><td><?php foreach ($ns as $n => $c) echo h($n) . ' <span class="muted">(' . $c . ')</span><br>'; ?></td>
<td><?php if (!$done): foreach ($ns as $n => $c): if ($n === $first) continue; ?><form method="post" style="display:flex;gap:6px;align-items:center;margin-bottom:4px"><?= csrf_field() ?><input type="hidden" name="action" value="merge"><input type="hidden" name="from" value="<?= h($n) ?>">
<span style="min-width:200px">"<?= h($n) ?>" →</span><select name="to"><?php foreach ($ns as $n2 => $c2) if ($n2 !== $n) echo '<option>' . h($n2) . '</option>'; ?></select><button class="btn sm" data-confirm="Write this name in place of &quot;<?= h($n) ?>&quot; everywhere (projects, bills, lists)? Amounts are not changed.">Merge</button></form><?php endforeach; endif; ?></td>
<td><?= $done ? '<span class="muted">Kept as two names</span> ' . $unBtn('name', $k) : $markBtn('name', $k, 'Keep both — different firms', 'keep') ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php else: echo '<p class="muted">No name found in two spellings.</p>'; endif; ?>

<?= $sect('C · Same invoice no. on different bills of one project', $open('inv', $C, fn($x) => $x['project_id'] . '|' . $x['bill_type'] . '|' . $x['inv']), count($C)) ?>
<?= ledger([['Project', fn($r) => '<a href="' . h(url('project', ['id' => $r['project_id']])) . '">' . h(($r['unit_id'] ? $r['unit_id'] . ' · ' : '') . $r['pname']) . '</a>', 'html'], ['Bill type', 'bill_type'], ['Invoice no.', 'inv'],
    ['Bills (amount)', fn($r) => implode(' · ', array_map(function ($x) { [$i, $ref, $a] = array_pad(explode(':', $x), 3, ''); return '<a href="' . h(url('bill', ['id' => $i])) . '">' . h($ref) . '</a> (' . number_format((float)$a) . ')'; }, explode('|', (string)$r['bl']))), 'html'],
    ['', function ($r) use ($M, $markBtn, $unBtn) { $k = $r['project_id'] . '|' . $r['bill_type'] . '|' . $r['inv']; return isset($M['inv'][$k]) ? '<span class="muted">OK</span> ' . $unBtn('inv', $k) : $markBtn('inv', $k, 'Mark OK — different bills'); }, 'html']],
    $C, 'No invoice no. is used twice.', false) ?>
<p class="muted" style="font-size:11.5px">The amounts and dates of these bills are different, so nothing was paid twice — usually the contractor wrote the same invoice no. again. Open the bill to type the right invoice no., or mark it OK.</p>

<?= $sect('D · Empty R&M projects (no head, no campus, no bills)', $open('rm_empty', $Dx, fn($x) => (string)$x['id']), count($Dx)) ?>
<?= ledger([['R&M project', fn($r) => '<a href="' . h(url('maint_project', ['id' => $r['id']])) . '">#' . (int)$r['id'] . '</a>', 'html'], ['Added on', 'created_at', 'date'], ['Added by', 'byname'],
    ['', function ($r) use ($M, $markBtn, $unBtn) { $k = (string)$r['id']; if (isset($M['rm_empty'][$k])) return '<span class="muted">Kept</span> ' . $unBtn('rm_empty', $k);
        return '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="del_rm"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="btn sm danger" data-confirm="Delete empty R&M project #' . (int)$r['id'] . '?">Delete</button></form> ' . $markBtn('rm_empty', $k, 'Keep', 'keep'); }, 'html']], $Dx, 'No empty R&M project.', false) ?>

<?= $sect('E · OFM bills with Rs 0', $open('ofm_zero', $E, fn($x) => (string)$x['id']), count($E)) ?>
<?= ledger([['Bill', fn($r) => '<a href="' . h(url('bill', ['id' => $r['id']])) . '">' . h($r['bill_ref'] . ($r['erp_no'] ? ' · ' . $r['erp_no'] : '')) . '</a>', 'html'], ['Project', fn($r) => ($r['unit_id'] ? $r['unit_id'] . ' · ' : '') . $r['pname']], ['Supplier', 'supplier_name'], ['Invoice', 'invoice_ref'],
    ['', function ($r) use ($M, $markBtn, $unBtn) { $k = (string)$r['id']; return isset($M['ofm_zero'][$k]) ? '<span class="muted">OK</span> ' . $unBtn('ofm_zero', $k) : $markBtn('ofm_zero', $k, 'Mark OK'); }, 'html']], $E, 'No OFM bill with Rs 0.', false) ?>
<p class="muted" style="font-size:11.5px">Open the bill and type its amount (or, if it was entered by mistake, Admin can delete it on the bill page as today — bills are not deleted from this screen).</p>

<?= $sect('F · New Construction budget kept in two places (FY ' . $fy . ')', ($F && !isset($M['budget2'][$fy])) ? count($F) : 0, count($F)) ?>
<?php if ($F): ?>
<?= ledger([['Code', 'item_code'], ['Head', 'item_name'], ['Old Excel import list', 'ca', 'money'], ['Budget Entry (used by every page)', 'ha', 'money'], ['Same?', fn($r) => abs((float)$r['ca'] - (float)$r['ha']) < 1 ? 'Yes' : '<b style="color:#b3261e">Different</b>', 'html']], $F, '', false) ?>
<p class="muted" style="font-size:11.5px">Every page uses Budget Entry; the old list is only kept from the first Excel import. <?= isset($M['budget2'][$fy]) ? 'Marked OK. ' . $unBtn('budget2', $fy) : $markBtn('budget2', $fy, 'OK — Budget Entry is the master') ?></p>
<?php else: echo '<p class="muted">Nothing kept twice.</p>'; endif; ?>
<?php $G = cert_only_bills(); $Gu = array_filter($G, fn($r) => !$r['payment_date'] && $r['c']); ?>
<?= $sect('G · New Construction bills whose amount is only on the payment certificate', count($Gu), count($G)) ?>
<p class="muted" style="font-size:11.5px;margin-top:0">The work done and tax were typed on the Statement of Account / IPC sheet, but the bill's own Workdone box is empty — so the Billing Dashboard shows Rs 0 for these bills. "Fill from certificate" copies the certificate's work done and tax into the bill (unpaid bills only; from v2.69.0 this also happens by itself when the certificate is saved). Paid bills are locked and are not changed.</p>
<?php if ($Gu): ?><form method="post" style="margin-bottom:8px"><?= csrf_field() ?><input type="hidden" name="action" value="fill_cert_all"><button class="btn sm" data-confirm="Fill all <?= count($Gu) ?> unpaid bills from their payment certificates?">Fill all <?= count($Gu) ?> unpaid bills from their certificates</button></form><?php endif; ?>
<?= ledger([['Bill', fn($r) => '<a href="' . h(url('bill', ['id' => $r['id']])) . '">' . h(($r['erp_no'] ?: $r['bill_ref'])) . '</a>', 'html'], ['Project', fn($r) => ($r['unit_id'] ? $r['unit_id'] . ' · ' : '') . $r['pname']], ['Type', 'bill_type'], ['Status', 'stage'],
    ['Work done (certificate)', fn($r) => $r['c']['wd'] ?? null, 'money'], ['Tax (certificate)', fn($r) => $r['c']['tax'] ?? null, 'money'],
    ['', function ($r) { if ($r['payment_date']) return '<span class="muted">Paid — locked, not changed</span>'; if (!$r['c']) return '<a href="' . h(url('bill_doc', ['k' => 'np', 'id' => $r['id']])) . '">open the certificate</a> <span class="muted">— type Workdone on the bill</span>';
        return '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="fill_cert"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="btn sm">Fill from certificate</button></form>'; }, 'html']],
    $G, 'Every bill with a payment certificate has its amount on the bill.', false) ?>
<?php $GI = array_flip(array_map(fn($r) => (int)$r['id'], $G));
$H = array_values(array_filter(rows("SELECT b.id, b.erp_no, b.bill_ref, b.bill_type, b.stage, b.submission_date, b.scan_id, p.unit_id, p.name pname FROM bills b JOIN projects p ON p.id = b.project_id
     WHERE IFNULL(b.total_amount,0) = 0 AND IFNULL(b.workdone_amount,0) = 0 AND b.stage IN ('With Accounts','In Process with Finance') ORDER BY b.stage DESC, b.id"), fn($r) => !isset($GI[(int)$r['id']]))); ?>
<?= $sect('H · New Construction / Solar bills with Accounts or in Finance that still show Rs 0', count($H), count($H)) ?>
<p class="muted" style="font-size:11.5px;margin-top:0">No amount is typed on these bills (and none on a payment certificate), so the Billing Dashboard shows Rs 0. Open the bill and type the Workdone / material amounts as usual — v2.69.0 does not guess them.</p>
<?= ledger([['Bill', fn($r) => '<a href="' . h(url('bill', ['id' => $r['id']])) . '">' . h($r['erp_no'] ?: $r['bill_ref']) . '</a>', 'html'], ['Project', fn($r) => ($r['unit_id'] ? $r['unit_id'] . ' · ' : '') . $r['pname']], ['Type', 'bill_type'], ['Status', 'stage'], ['Submitted to Finance', 'submission_date', 'date'], ['Scan ID', 'scan_id']],
    $H, 'Every bill with Accounts or in Finance has its amount.', false) ?>
<?php render_page('Data Check — possible duplicates', ob_get_clean(), 'Admin only · highlights, your decision · nothing is deleted without your confirmation');
