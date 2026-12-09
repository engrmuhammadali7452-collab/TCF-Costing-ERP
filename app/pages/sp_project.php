<?php
/** One Solar Only project (solar at an existing school — not a new project). */
$id = (int)get('id', 0);
$P = $id ? row('SELECT * FROM solar_projects WHERE id = ?', [$id]) : null;
if ($id && !$P) { flash('Solar project not found.', 'err'); redirect('solar_list'); }
if (!$P && !in_array(role(), ['admin', 'section_f'], true)) redirect('solar_list');
$regions = array_column(rows("SELECT value FROM lookups WHERE list_name='region' ORDER BY sort_order"), 'value');
$progs = array_column(rows("SELECT value FROM lookups WHERE list_name='programme' ORDER BY sort_order"), 'value');
$cfgs = array_column(rows("SELECT value FROM lookups WHERE list_name='unit_config' ORDER BY sort_order"), 'value');
$F = ['unit_id' => ['Unit ID', 'text'], 'name' => ['Project Name', 'text'], 'contractor_name' => ['Solar Contractor Name (Solar bills)', 'text'], 'solar_build_year' => ['Build Year', 'select'],
      'region' => ['Region', 'select'], 'programme' => ['Programme', 'select'], 'unit_config' => ['Unit Configuration', 'select'],
      'solar_requisition' => ['Solar Requisition Amount', 'money'], 'solar_awarded' => ['Solar Awarded Amount', 'money'],
      'adv_invoice_date' => ['Advance Invoice Date', 'date'], 'adv_submission_date' => ['Advance Submission in Finance', 'date'], 'adv_paid_date' => ['Advance Paid Date', 'date'],
      'adv_amount' => ['Advance Amount', 'money'], 'adv_opening_recovered' => ['Opening Recovered', 'money']];
$opts = ['region' => array_combine($regions, $regions), 'solar_build_year' => array_combine(fy_list(), fy_list()), 'programme' => array_combine($progs, $progs), 'unit_config' => array_combine($cfgs, $cfgs)];
if (is_post() && post('action') === 'delete' && is_admin() && $P) {
    audit('solar_project', $id, 'delete', null, $P['name'], null); try { q("DELETE FROM solar_contractors WHERE entity = 'sp' AND ref_id = ?", [$id]); } catch (Throwable $e) {} q('DELETE FROM solar_projects WHERE id = ?', [$id]); flash('Solar project deleted.'); redirect('solar_list');
}
$canSC = can_edit('solar_project', 'contractor_name') && can_edit('solar_project', 'solar_awarded');
if (is_post() && post('action') === 'save') {
    $vals = []; $err = [];
    $SCL = null;   // solar contractors typed in the table
    if (($scp = solar_cons_post()) !== null) {
        if (isset($scp['err'])) { flash('Not saved: ' . $scp['err'], 'err'); redirect('sp_project', $P ? ['id' => $id] : []); }
        $scSum = array_sum(array_map(fn($l) => (float)$l['awarded_amount'], $scp['lines']));
        if (can_edit('solar_project', 'contractor_name')) $_POST['contractor_name'] = substr(implode(' & ', array_column($scp['lines'], 'contractor_name')), 0, 400);
        if (can_edit('solar_project', 'solar_awarded')) $_POST['solar_awarded'] = $scSum > 0 ? (string)round($scSum, 2) : '';
        if ($canSC) $SCL = $scp['lines'];
    }
    foreach ($F as $f => [$lab, $t]) {
        if (!can_edit('solar_project', $f) || !array_key_exists($f, $_POST)) continue;
        if ($t === 'select') { $v = trim((string)post($f)); $vals[$f] = $v === '' ? null : (isset($opts[$f][$v]) ? $v : null); continue; }
        [$ok, $v] = parse_input(post($f), $t); if (!$ok) $err[] = $lab; else $vals[$f] = $v;
    }
    if (!$P && empty($vals['name'])) $err[] = 'Project Name';
    if ($err) { flash('Please check: ' . implode(', ', $err), 'err'); redirect('sp_project', $P ? ['id' => $id] : []); }
    if (!$P) {
        $vals = array_filter($vals, fn($v) => $v !== null);
        q('INSERT INTO solar_projects (' . implode(',', array_keys($vals)) . ', created_by) VALUES (' . rtrim(str_repeat('?,', count($vals)), ',') . ',?)', array_merge(array_values($vals), [uid()]));
        $id = (int)db()->lastInsertId(); audit('solar_project', $id, 'create', null, null, $vals['name']);
        flash('Solar project created.');
    } else {
        $n = 0;
        foreach ($vals as $f => $v) { $o = $P[$f]; if (($o === null && $v === null) || ($o !== null && $v !== null && (is_numeric($o) && is_numeric($v) ? abs((float)$o - (float)$v) < 0.005 : (string)$o === (string)$v))) continue;
            q("UPDATE solar_projects SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $id]); audit('solar_project', $id, 'update', $f, $o, $v); $n++; }
        flash($n ? "$n field(s) saved." : 'Nothing changed.', $n ? 'ok' : 'warn');
    }
    if ($SCL !== null && ($ch = solar_cons_store('sp', (int)$id, $SCL))) {
        audit('solar_project', $id, 'update', 'solar_contractors', $ch[0], $ch[1]);
        flash(count($SCL) >= 2 ? count($SCL) . ' solar contractors saved — each one has its own Solar Bill 01 and Solar Final Bill.' : 'The project has one solar contractor again.');
    }
    recalc_solar_project($id); redirect('sp_project', ['id' => $id]);
}
$B = $P ? rows('SELECT * FROM solar_project_bills WHERE solar_project_id = ? ORDER BY bill_type, seq_no', [$id]) : [];
$status = $P ? solar_project_status($P, $B) : '—';
$stage = '—'; foreach (['solar_final' => 'Solar Final', 'solar' => 'Solar 01'] as $t => $l) { foreach ($B as $b) if ($b['bill_type'] === $t && $b['stage']) { $stage = $l . ' - ' . $b['stage']; break 2; } }
if ($P && $stage === '—') $stage = (float)$P['solar_awarded'] > 0 ? 'Awarded - no bill yet' : 'Requisition';
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('solar_list')) ?>">← Solar projects</a></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<?php if (!empty($P['school_ref_id'])): ?><div class="flash" style="margin-bottom:10px">This carries the bills of an <b>existing school</b> (Solar Dashboard, part B). Contractor, awarded amount and budget year come from the school's own entry; its awarded amount hits the solar budget, so these bills are not counted a second time.</div><?php endif; ?>
<fieldset><legend>Solar Only project <span class="muted" style="font-weight:400">— not a new project · pink = F, blue = B</span></legend>
<?php $SC = $P ? solar_cons('sp', $id) : []; $scB = []; foreach ($B as $b_) { $k_ = trim((string)$b_['supplier_name']) ?: (count($SC) >= 2 ? ($SC[(int)$b_['seq_no'] - 1]['contractor_name'] ?? '(no name)') : (string)($P['contractor_name'] ?? '')); $scB[$k_] = ($scB[$k_] ?? 0) + (float)$b_['workdone_amount']; }
echo solar_cons_table($SC, $P['contractor_name'] ?? null, $P['solar_awarded'] ?? null, $canSC, $scB); ?>
<div class="form-grid g4">
<?php foreach ($F as $f => [$lab, $t]) { if (in_array($f, ['contractor_name', 'solar_awarded'], true)) continue; echo field('solar_project', $f, $lab, $P[$f] ?? null, $t, $opts[$f] ?? []); } ?>
<?php if ($P): ?><?= calc_field('Advance recovered (auto)', rs($P['adv_recovered'])) ?><?= calc_field('Advance balance (auto)', rs((float)$P['adv_amount'] - (float)$P['adv_recovered'])) ?>
<?= calc_field('Status (Bill Stage) (auto)', $stage) ?><?php endif; ?>
</div><?php if (in_array(role(), ['admin', 'section_f', 'section_b'], true)): ?><div class="actions" style="margin-top:12px"><button class="btn"><?= $P ? 'Save changes' : 'Create solar project' ?></button></div><?php endif; ?></fieldset></form>
<?php if ($P): ?>
<div class="section-title">Solar bills <span class="muted" style="font-weight:400;font-size:11px">no retention or tax · Net Payable = Workdone − advance deduction</span></div>
<?php if (can_create_bill('solar_only')): ?><div class="actions no-print" style="margin-bottom:8px">
<?php $needB = max(1, count($SC));   // several contractors: one Solar Bill 01 and one Solar Final for each
if (count(array_filter($B, fn($b) => $b['bill_type'] === 'solar')) < $needB): ?><a class="btn sm ghost" href="<?= h(url('sp_bill', ['project' => $id, 'type' => 'solar'])) ?>">+ Solar Bill 01</a><?php endif; ?>
<?php if (count(array_filter($B, fn($b) => $b['bill_type'] === 'solar_final')) < $needB): ?><a class="btn sm ghost" href="<?= h(url('sp_bill', ['project' => $id, 'type' => 'solar_final'])) ?>">+ Solar Final Bill</a><?php endif; ?></div><?php endif; ?>
<?= ledger([['Bill', fn($b) => '<a href="' . h(url('sp_bill', ['id' => $b['id']])) . '">' . h($b['bill_ref']) . '</a>', 'html'], ['Engineering Ref Code', 'erp_no'], ['Contractor', fn($b) => h(trim((string)$b['supplier_name']) ?: (string)($P['contractor_name'] ?? '')), 'html'], ['HO Receiving', 'ho_receiving_date', 'date'], ['Invoice', 'invoice_date', 'date'],
    ['Payment', 'payment_date', 'date'], ['Workdone', 'workdone_amount', 'money'], ['Recovery %', 'recovery_pct', 'pct'], ['Adv. deduction', 'adv_deduction', 'money'], ['Net payable', 'net_payable', 'money'], ['Stage', fn($b) => stage_stamp($b['stage']), 'html']], $B, 'No bills yet.') ?>
<?php if (is_admin()): ?><form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm danger" data-confirm="Delete this solar project and its bills?">Delete solar project</button></form><?php endif; ?>
<?php endif;
render_page($P ? 'Solar: ' . $P['name'] : 'New Solar Only project', ob_get_clean(), 'Solar at an existing school — counted in Solar only, never in New Projects');
