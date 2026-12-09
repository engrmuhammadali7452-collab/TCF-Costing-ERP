<?php
/** One project: details (Excel master columns), bills, advances, retention, history. */
$FIELDS = [
    'General' => [
        ['unit_id', 'Unit ID', 'text'], ['bpr_no', 'BPR No.', 'text'], ['name', 'Project Name', 'text'], ['contractor_name', 'Contractor Name (building — Running, Escalation & Final bills)', 'text'], ['supplier_name', 'Material Supplier Name (Material bills)', 'text'],
        ['build_year_id', 'Build Year', 'select', 'financial_year'], ['region_id', 'Region', 'select', 'region'], ['programme_id', 'Programme', 'select', 'programme'],
        ['unit_config_id', 'Unit Configuration', 'select', 'unit_config'], ['donor_status_id', 'Donor Status', 'select', 'donor_status'],
        ['project_type_id', 'Project Type', 'select', 'project_type'], ['no_of_units', 'No. of Units', 'int'], ['no_of_requisitions', 'No. of Requisition', 'int'],
        ['non_budgeted', 'Non-budgeted (Pitchlist) — consultancy bills only (Admin)', 'yn'],
    ],
    'Donor pitch' => [
        ['donor_building_cost', 'Donor Building Cost Amount', 'money'], ['donor_tax', 'Donor Construction Provincial Tax', 'money'],
        ['requisition_raised', 'Requisition Raised', 'yn'], ['requisition_area', 'Requisition Covered Area (SFT)', 'money'],
    ],
    'Construction budget' => [
        ['budget_consultancy', 'Consultancy Budget', 'money'], ['budget_building', 'Building Budget', 'money'], ['budget_tax', 'Provincial Tax Budget', 'money'],
        ['budget_submitted', 'Budget Submitted', 'yn'], ['submitted_budget', 'Submitted Budget — the TOTAL budget of the project (used everywhere when typed)', 'money'],
    ],
    'Award' => [
        ['award_building', 'Building Award Cost (for running, escalation & final bills)', 'money'], ['award_tax', 'Provincial Tax on Award Cost (goes with the building award)', 'money'], ['loa_no_services', 'LOA Ref No. — Services (building works)', 'text'],
        ['award_material', 'Material Supply Awarded (for material bills)', 'money'], ['loa_no_material', 'LOA Ref No. — Material Supply', 'text'], ['ofm_expected_cost', 'Expected Cost of OFM Steel (for OFM bills)', 'money'],
        ['ofm_from_services', 'OFM steel deducted from the services contract (steel bought by TCF is cut from the contractor\'s bills)', 'yn'], ['ofm_steel_boq_mt', 'OFM Steel — BOQ requirement (M.Tons)', 'qty'],
        ['award_area', 'Award Covered Area (SFT)', 'money'], ['award_date', 'Award Date (one date for both LOAs — Services and Material)', 'date'], ['is_awarded', 'Project Awarded', 'yn'],
        ['ofm_expected_saving', 'Expected Saving (2 LOA / OFM)', 'money'], ['engineering_estimate', 'Engineering Estimate — Construction', 'money'],
    ],
    'Closing & opening payments' => [
        ['is_closed', 'Project Closed', 'yn'], ['actual_area', 'Actual Covered Area (blank = Award Area)', 'money'],
        ['paid_till_jun_2026', 'Paid Till June 2026', 'money'], ['paid_jul_aug_2026', 'Paid Jul–Aug 2026', 'money'],
        ['paid_aug_services', 'Workdone till ' . date('j M Y', strtotime(np_open_date())) . ' — Services (contractor, without tax)', 'money'], ['open_tax_pct', 'Tax % on that workdone (e.g. 16)', 'pct'],
        ['paid_aug_ofm', 'Workdone till ' . date('j M Y', strtotime(np_open_date())) . ' — OFM (without tax)', 'money'], ['open_tax_pct_ofm', 'Tax % on OFM workdone', 'pct'],
        ['paid_aug_consultancy', 'Workdone till ' . date('j M Y', strtotime(np_open_date())) . ' — Consultancy (without tax)', 'money'], ['open_tax_pct_consultancy', 'Tax % on consultancy workdone', 'pct'],
        ['additional_donor_received', 'Additional Donor Amount Received', 'money'],
        ['opening_retention_held', 'Opening Retention Held (previous projects)', 'money'], ['opening_consultancy_paid', 'Opening Consultancy Paid (previous projects)', 'money'],
    ],
    'Material Supply till 30 Sep 2026 — like a material bill' => [
        ['open_mat_grn', 'GRN Amount', 'money'], ['open_mat_deesc', 'De-Escalation', 'money'], ['open_mat_esc', 'Escalation', 'money'],
        ['open_mat_material', 'Invoice Amount — Material', 'money'], ['open_mat_transport', 'Invoice Amount — Transportation', 'money'], ['open_mat_gst_pct', 'GST % (on material)', 'pct'],
        ['open_mat_esc_adj', 'Adj. of Escalation / Savings (deducted)', 'money'], ['open_mat_gst_wh_pct', 'GST withheld %', 'pct'], ['open_mat_tax_pct', 'Tax % on material + GST', 'pct'], ['open_mat_trans_tax_pct', 'Tax % on transportation', 'pct'],
    ],
    'Solar (Section F)' => [['solar_contractor_name', 'Solar Contractor Name (Solar bills)', 'text'], ['solar_build_year_id', 'Solar Build Year', 'select', 'financial_year'], ['solar_requisition', 'Solar Requisition Amount', 'money'], ['solar_awarded', 'Solar Awarded Amount', 'money'], ['solar_closed_cost', 'Solar Closed Cost (previous, not a bill)', 'money']],
];

$id = (int)get('id', 0);
$isNew = (bool)get('new');
$NB = $isNew && get('nb');                       // new Non-budgeted (Pitchlist) project — consultancy bills only (Section C / A / Admin)
$SOLAR = !$isNew && get('sec') === 'solar';      // Solar section view of a New Project: solar details, solar bills, solar advance
if ($isNew && !$NB && !in_array(role(), ['admin', 'section_a'], true)) redirect('projects');
if ($NB && !in_array(role(), ['admin', 'section_a', 'section_c'], true)) redirect('projects');
if ($SOLAR) $FIELDS = ['Solar details (Section F)' => $FIELDS['Solar (Section F)']];
else { unset($FIELDS['Solar (Section F)']); $FIELDS['Solar requisition'] = [['solar_requisition', 'Solar Requisition Amount (Section A or F)', 'money']]; }
$SEC = $SOLAR ? ['sec' => 'solar'] : [];
/* ---------- payment stages of the project (Section B / Admin) ---------- */
if ($id && is_post() && in_array(post('action'), ['stages_save', 'stages_std'], true)) {
    if (!stages_can_edit()) { flash('Stages and their amounts are entered by Section B (bill details) or Admin.', 'warn'); redirect('project', ['id' => $id, 'tab' => 'stages']); }
    if (post('action') === 'stages_std') {
        if (val('SELECT COUNT(*) FROM project_stages WHERE project_id = ?', [$id])) flash('This project already has stages.', 'warn');
        else { foreach (STD_STAGES as $i => $n) q('INSERT INTO project_stages (project_id, sort_no, stage_name, amount, created_by) VALUES (?,?,?,0,?)', [$id, $i + 1, $n, uid()]); flash('Standard stages added — now type the amount of each stage and save.'); }
        redirect('project', ['id' => $id, 'tab' => 'stages']);
    }
    $n = 0; $touched = []; stages_ensure($id);
    foreach ((array)($_POST['st'] ?? []) as $sid => $r) {
        $s = row('SELECT s.*, b.payment_date FROM project_stages s LEFT JOIN bills b ON b.id = s.bill_id WHERE s.id = ? AND s.project_id = ?', [(int)$sid, $id]); if (!$s) continue;
        if (!empty($r['del'])) { if ($s['bill_id']) continue; q('DELETE FROM project_stages WHERE id = ?', [(int)$sid]); $n++; continue; }
        $name = mb_substr(trim((string)($r['name'] ?? '')), 0, 250); $amt = array_key_exists('amount', $r) ? doc_num($r['amount']) : (float)$s['amount']; $so = (int)($r['sort'] ?? $s['sort_no']);
        if ($s['bill_id'] && !empty($s['payment_date'])) $amt = (float)$s['amount'];   // billed and paid to the contractor: the amount is final
        elseif ($s['bill_id'] && abs($amt - (float)$s['amount']) > 0.004) $touched[(int)$s['bill_id']] = true;   // billed, not paid yet: the bill follows the new amount
        if ($name !== '' && ($name !== $s['stage_name'] || abs($amt - (float)$s['amount']) > 0.004 || $so !== (int)$s['sort_no'])) { q('UPDATE project_stages SET stage_name = ?, amount = ?, sort_no = ? WHERE id = ?', [$name, $amt, $so, (int)$sid]); $n++; }
    }
    $next = (int)val('SELECT IFNULL(MAX(sort_no),0) FROM project_stages WHERE project_id = ?', [$id]);
    foreach ((array)($_POST['new'] ?? []) as $r) { $name = mb_substr(trim((string)($r['name'] ?? '')), 0, 250); if ($name === '') continue;
        q('INSERT INTO project_stages (project_id, sort_no, stage_name, amount, created_by) VALUES (?,?,?,?,?)', [$id, ++$next, $name, doc_num($r['amount'] ?? 0), uid()]); $n++; }
    foreach (array_keys($touched) as $bid) stages_resync_bill((int)$bid);
    if ($n) audit('project', $id, 'update', 'payment_stages', null, "$n change(s)");
    flash(($n ? "$n stage change(s) saved." : 'Nothing changed.') . ($touched ? ' The Workdone of ' . count($touched) . ' bill(s) was updated to the new stage amounts.' : ''), $n ? 'ok' : 'warn'); redirect('project', ['id' => $id, 'tab' => 'stages']);
}
/* ---------- create a Non-budgeted (Pitchlist) project ---------- */
if ($NB && is_post() && post('action') === 'save_nb') {
    $name = trim((string)post('name')); $unit = trim((string)post('unit_id')); $by = (int)post('build_year_id'); $cons = trim((string)post('consultant_name'));
    if ($name === '' || !isset(lookups('financial_year', false)[$by])) { flash('Project Name and Build Year are needed.', 'err'); redirect('project', ['new' => 1, 'nb' => 1]); }
    q('INSERT INTO projects (name, unit_id, build_year_id, consultant_name, non_budgeted, no_of_requisitions, created_by) VALUES (?,?,?,?,1,0,?)', [mb_substr($name, 0, 250), $unit ?: null, $by, $cons ?: null, uid()]);
    $id = (int)db()->lastInsertId(); contractor_remember($cons, 'Consultant');
    q('UPDATE projects SET serial_no = ? WHERE id = ?', [(int)val('SELECT IFNULL(MAX(serial_no),0)+1 FROM projects'), $id]);
    audit('project', $id, 'create', null, null, $name . ' (Non-budgeted / Pitchlist)');
    flash('Non-budgeted (Pitchlist) project created. Now add its Consultancy bill.');
    redirect('project', ['id' => $id, 'tab' => 'bills']);
}
$P = $id ? row('SELECT * FROM projects WHERE id = ?', [$id]) : null;
if (!$isNew && !$P) { flash('Project not found.', 'err'); redirect('projects'); }
$tab = (string)get('tab', 'details');

/* ---------- save details ---------- */
if (is_post() && post('action') === 'save') {
    $changes = []; $errors = [];
    $SCL = null;   // solar contractors typed in the table (Solar section)
    if ($SOLAR && $P && ($scp = solar_cons_post()) !== null) {
        if (isset($scp['err'])) { flash('Not saved: ' . $scp['err'], 'err'); redirect('project', ['id' => $id] + $SEC); }
        $SCL = $scp['lines']; $scSum = array_sum(array_map(fn($l) => (float)$l['awarded_amount'], $SCL));
        if (can_edit('project', 'solar_contractor_name')) $_POST['solar_contractor_name'] = substr(implode(' & ', array_column($SCL, 'contractor_name')), 0, 400);
        if (can_edit('project', 'solar_awarded')) $_POST['solar_awarded'] = $scSum > 0 ? (string)round($scSum, 2) : '';
        if (!can_edit('project', 'solar_contractor_name') || !can_edit('project', 'solar_awarded')) $SCL = null;
    }
    foreach ($FIELDS as $group) foreach ($group as $f) {
        [$name, $label, $type] = $f;
        if (!can_edit('project', $name) || !array_key_exists($name, $_POST)) continue;
        [$ok, $v] = parse_input(post($name), $type);
        if (!$ok) { $errors[] = "$label: invalid value"; continue; }
        if ($type === 'select' && $v !== null && !isset(lookups($f[3], false)[$v])) { $errors[] = "$label: invalid choice"; continue; }
        if ($type === 'select' && $v === 0) $v = null;
        $old = $P[$name] ?? null;
        $same = ($old === null && $v === null) || ($old !== null && $v !== null && (is_numeric($old) && is_numeric($v) ? abs((float)$old - (float)$v) < 0.005 : (string)$old === (string)$v));
        if (!$same || $isNew) $changes[$name] = [$old, $v];
    }
    if ($isNew && empty($changes['name'][1])) $errors[] = 'Project Name is required.';
    if ($isNew && empty($changes['build_year_id'][1])) $errors[] = 'Build Year is required.';
    if (!$errors) foreach (['contractor_name' => 'Contractor', 'supplier_name' => 'Supplier', 'solar_contractor_name' => 'Contractor'] as $nf => $ct) if (!empty($changes[$nf][1]) && !($nf === 'solar_contractor_name' && $SCL !== null && count($SCL) >= 2)) contractor_remember($changes[$nf][1], $ct);   // typed names join the Contractor List
    if (!$errors && $SCL !== null && ($ch = solar_cons_store('np', (int)$id, $SCL))) {
        audit('project', $id, 'update', 'solar_contractors', $ch[0], $ch[1]); recalc_project_advances((int)$id);
        flash(count($SCL) >= 2 ? count($SCL) . ' solar contractors saved — choose the contractor on each solar bill.' : 'The project has one solar contractor again.');
    }
    if (!$errors && !$isNew && $P) foreach (['mobilization' => ['adv_open_amount', 'adv_open_recovered', 'Mobilization'], 'material' => ['adv_mat_amount', 'adv_mat_recovered', 'Material']] as $atype => [$kA, $kR, $lbl]) {   // advance issued / recovered before the ERP
        if (!array_key_exists($kA, $_POST) && !array_key_exists($kR, $_POST)) continue;
        $ma = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$id, $atype]); $av = [];
        foreach ([$kA => 'amount', $kR => 'opening_recovered'] as $pk => $col) {
            if (!array_key_exists($pk, $_POST) || !can_edit('advance', $col)) continue;
            [$ok, $v] = parse_input(post($pk), 'money'); if (!$ok) { $errors[] = $lbl . ' advance: invalid value'; continue; }
            $o = $ma[$col] ?? null; if (($o === null && $v === null) || ($o !== null && $v !== null && abs((float)$o - (float)$v) < 0.005)) continue; $av[$col] = [$o, $v]; }
        if (!$errors && $av) {
            if (!$ma) { q('INSERT INTO advances (project_id, advance_type, amount, opening_recovered, recovered_amount, updated_by) VALUES (?, ?, ?, ?, 0, ?)', [$id, $atype, $av['amount'][1] ?? null, $av['opening_recovered'][1] ?? null, uid()]); audit('advance', (int)db()->lastInsertId(), 'create', null, null, $atype); }
            else foreach ($av as $col => [$o, $v]) { q("UPDATE advances SET $col = ?, updated_by = ? WHERE id = ?", [$v, uid(), $ma['id']]); audit('advance', (int)$ma['id'], 'update', $col, $o, $v); }
            recalc_project_advances((int)$id);
            flash($lbl . ' advance saved — the balance is recovered from the new bills.'); $advSaved = true;
        }
    }
    if (!$errors && !$changes && !empty($advSaved)) redirect('project', ['id' => $id] + $SEC);
    if ($errors) { flash(implode(' · ', $errors), 'err'); }
    elseif ($isNew) {
        $cols = array_keys($changes);
        q('INSERT INTO projects (' . implode(',', $cols) . ', created_by) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ',?)', array_merge(array_column($changes, 1), [uid()]));
        $id = (int)db()->lastInsertId();
        q('UPDATE projects SET serial_no = ? WHERE id = ?', [(int)val('SELECT IFNULL(MAX(serial_no),0)+1 FROM projects'), $id]);
        audit('project', $id, 'create', null, null, $changes['name'][1]);
        flash('Project created.');
        redirect('project', ['id' => $id]);
    } elseif ($changes) {
        $set = []; $vals = [];
        foreach ($changes as $k => [$o, $n]) { $set[] = "$k = ?"; $vals[] = $n; audit('project', $id, 'update', $k, $o, $n); }
        q('UPDATE projects SET ' . implode(', ', $set) . ', updated_by = ? WHERE id = ?', array_merge($vals, [uid(), $id]));
        flash(count($changes) . ' field(s) saved.');
    } else flash('Nothing changed.', 'warn');
    redirect('project', ['id' => $id] + $SEC);
}
if (is_post() && post('action') === 'solar_feeds' && $P && (solar_ex_can_edit() || can_edit('project', 'solar_awarded'))) {   // this project's solar also feeds existing schools
    $ids = array_map('intval', (array)post('feeds', []));
    foreach (preg_split('/[^0-9]+/', (string)post('feeds_units', '')) as $u_) if ($u_ !== '') foreach (rows('SELECT id FROM solar_schools WHERE unit_id = ?', [$u_]) as $x_) $ids[] = (int)$x_['id'];
    $n = solar_feeds_save('fed_by_project_id', (int)$P['id'], $ids);
    flash($n ? 'Saved: the schools fed by this project\'s solar count as covered on the Solar Dashboard.' : 'Nothing changed.', $n ? 'ok' : 'warn'); redirect('project', ['id' => $P['id'], 'sec' => 'solar']);
}
if (is_post() && post('action') === 'delete' && is_admin() && $P) {
    audit('project', $id, 'delete', null, $P['name'], null);
    q('DELETE FROM projects WHERE id = ?', [$id]);
    flash('Project deleted.');
    redirect('projects');
}
/* ---------- save advance ---------- */
if (is_post() && post('action') === 'advance' && $P) {
    $type = in_array(post('advance_type'), ['solar', 'material'], true) ? (string)post('advance_type') : 'mobilization';
    $cur = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$id, $type]);
    $vals = []; $err = [];
    foreach ([['invoice_date', 'date'], ['submission_date', 'date'], ['issue_date', 'date'], ['amount', 'money'], ['opening_recovered', 'money']] as [$f, $t]) {
        if (!can_edit('advance', $f) || !array_key_exists($f, $_POST)) continue;
        [$ok, $v] = parse_input(post($f), $t);
        if (!$ok) $err[] = $f; else $vals[$f] = $v;
    }
    if ($err) flash('Invalid value in: ' . implode(', ', $err), 'err');
    elseif ($vals) {
        if (!$cur) {
            q('INSERT INTO advances (project_id, advance_type, invoice_date, submission_date, issue_date, amount, opening_recovered, recovered_amount, updated_by) VALUES (?,?,?,?,?,?,?,0,?)',
                [$id, $type, $vals['invoice_date'] ?? null, $vals['submission_date'] ?? null, $vals['issue_date'] ?? null, $vals['amount'] ?? null, $vals['opening_recovered'] ?? null, uid()]);
            audit('advance', (int)db()->lastInsertId(), 'create', null, null, $type);
        } else {
            foreach ($vals as $f => $v) {
                if ((string)$cur[$f] === (string)$v || (is_numeric($cur[$f]) && is_numeric($v) && abs((float)$cur[$f] - (float)$v) < 0.005)) continue;
                q("UPDATE advances SET $f = ?, updated_by = ? WHERE id = ?", [$v, uid(), $cur['id']]);
                audit('advance', (int)$cur['id'], 'update', $f, $cur[$f], $v);
            }
        }
        recalc_project_advances($id);
        flash(ucfirst($type) . ' advance saved.');
    }
    redirect('project', ['id' => $id, 'tab' => 'advances'] + $SEC);
}

$V = $P ? row('SELECT * FROM v_project_financials WHERE project_id = ?', [$id]) : null;
$bills = $P ? rows('SELECT * FROM bills WHERE project_id = ? ORDER BY FIELD(bill_type,"running","escalation","final","retention","material","ofm","consultancy","solar","solar_final"), seq_no', [$id]) : [];
$bs = project_bill_status($bills);
$base = ['id' => $id] + $SEC;
$isNB = $P && !empty($P['non_budgeted']);
$solarBills = array_values(array_filter($bills, fn($b) => in_array($b['bill_type'], ['solar', 'solar_final'], true)));
$npBills = array_values(array_filter($bills, fn($b) => !in_array($b['bill_type'], ['solar', 'solar_final'], true)));

ob_start();
if ($NB): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_nb">
<fieldset><legend>New Non-budgeted (Pitchlist) project <span class="muted" style="font-weight:400">— not in the budget yet · only Consultancy bills can be added</span></legend><div class="form-grid g4">
<div class="fld"><label>Project Name</label><input type="text" name="name" maxlength="250" required></div>
<div class="fld"><label>Unit ID (if any)</label><input type="text" name="unit_id" maxlength="40"></div>
<div class="fld"><label>Build Year</label><select name="build_year_id"><?php $cf = setting('current_fy', '2026-27'); foreach (lookups('financial_year') as $k => $v) echo '<option value="' . $k . '"' . ($v === $cf ? ' selected' : '') . '>' . h($v) . '</option>'; ?></select></div>
<div class="fld"><label>Consultant name (optional) — pick or type</label><input type="text" name="consultant_name" maxlength="160" list="dl_contractors_nb"><datalist id="dl_contractors_nb"><?php foreach (rows('SELECT name FROM contractors WHERE is_active = 1 ORDER BY name') as $c) echo '<option value="' . h($c['name']) . '">'; ?></datalist></div>
</div><div class="actions" style="margin-top:12px"><button class="btn">Create Pitchlist project</button> <a class="btn ghost" href="<?= h(url('projects')) ?>">Back to projects</a></div>
<p class="muted" style="font-size:11.5px;margin:10px 0 0">It is not counted in the requisition numbers of the dashboard. When the project is budgeted later, Admin unticks "Non-budgeted" on the project and Section A fills the details.</p></fieldset></form>
<?php render_page('New Non-budgeted (Pitchlist) project', ob_get_clean(), 'For consultancy bills of projects that are not budgeted yet'); return; endif;
if ($P && $SOLAR): $sa = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'solar'", [$id]); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('solar_list')) ?>">← Solar projects</a> <a class="btn sm ghost" href="<?= h(url('project', ['id' => $id])) ?>">Open in New Projects</a></div>
<div class="kpis" style="margin-bottom:16px">
  <div class="kpi"><div class="label">Solar Requisition</div><div class="big"><?= big($P['solar_requisition']) ?></div></div>
  <div class="kpi t2"><div class="label">Solar Awarded</div><div class="big"><?= big($P['solar_awarded']) ?></div></div>
  <div class="kpi t4"><div class="label">Solar Closing (bills + previous)</div><div class="big"><?= big($V['solar_closing']) ?></div></div>
  <div class="kpi t5"><div class="label">Solar advance balance</div><div class="big"><?= big($sa['pending_amount'] ?? 0) ?></div></div>
</div>
<div class="tabs">
  <?php foreach (['details' => 'Solar details', 'bills' => 'Solar bills (' . count($solarBills) . ')', 'advances' => 'Solar advance'] as $k => $l): ?>
    <a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= h(url('project', $base + ['tab' => $k])) ?>"><?= h($l) ?></a>
  <?php endforeach; ?>
</div>
<?php elseif ($P): ?>
<?php if ($isNB): ?><div class="flash warn" style="margin-bottom:10px">Non-budgeted (Pitchlist) project — only Consultancy bills can be added.</div><?php endif; ?>
<div class="kpis k5" style="margin-bottom:16px">
  <div class="kpi"><div class="label">Donor Pitch</div><div class="big"><?= big($V['donor_total']) ?></div></div>
  <div class="kpi t2"><div class="label">Budget</div><div class="big"><?= big($V['budget_total']) ?></div></div>
  <div class="kpi t3"><div class="label">Award</div><div class="big"><?= big($V['award_total']) ?></div></div>
  <div class="kpi t4"><div class="label">Actual</div><div class="big"><?= big($V['actual_total']) ?></div></div>
  <div class="kpi t5"><div class="label">Bill status</div><div style="margin-top:8px"><?= $bs['stage'] ? stage_stamp($bs['stage'], $bs['ref']) : '<span class="muted">No bills yet</span>' ?></div>
    <div class="foot"><?= h($V['project_status']) ?></div></div>
</div>
<div class="tabs">
  <?php foreach (['details' => 'Details', 'stages' => 'Stages', 'bills' => 'Bills (' . count($npBills) . ')', 'advances' => 'Advances', 'retention' => 'Retention', 'history' => 'History'] as $k => $l): if ($k === 'stages' && $isNB) continue; ?>
    <a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= h(url('project', $base + ['tab' => $k])) ?>"><?= h($l) ?></a>
  <?php endforeach; ?>
</div>
<?php endif;

/* ======================= DETAILS ======================= */
if ($tab === 'details' || $isNew): ?>
<div class="legend-keys"><span class="k-a">Section A enters</span><span class="k-b">Section B enters</span><span class="k-c">Calculated automatically</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<?php foreach ($FIELDS as $group => $fields): if (str_starts_with($group, 'Material Supply till') && ($isNew || !$P || (int)($P['is_closed'] ?? 0) === 1)) continue;   // only on projects not closed ?>
  <fieldset><legend><?= h($group) ?></legend><?php if ($group === 'General'): ?><p class="muted" style="font-size:11.5px;margin:0 0 8px">Who is paid: <?= PARTY_HINT ?> (typed in the Solar section).</p><?php endif; ?>
    <?php $scHere = $SOLAR && $P && str_starts_with($group, 'Solar');
    if ($scHere) { $scB = []; foreach ($solarBills as $b_) { $k_ = trim((string)$b_['supplier_name']) ?: '(no name)'; $scB[$k_] = ($scB[$k_] ?? 0) + (float)$b_['workdone_amount']; }
        echo solar_cons_table(solar_cons('np', (int)$id), $P['solar_contractor_name'] ?? null, $P['solar_awarded'] ?? null, can_edit('project', 'solar_contractor_name') && can_edit('project', 'solar_awarded'), $scB); } ?>
    <div class="form-grid g4">
    <?php $isClosedP = $P && (int)($P['is_closed'] ?? 0) === 1;
    foreach ($fields as $f) { if ($scHere && in_array($f[0], ['solar_contractor_name', 'solar_awarded'], true)) continue;
        if ($isClosedP ? str_starts_with($f[0], 'paid_aug_') : in_array($f[0], ['paid_till_jun_2026', 'paid_jul_aug_2026'], true)) continue;   // closed: June + Jul-Aug as before; not closed: paid till the opening date in parts
        if ($isClosedP && str_starts_with($f[0], 'open_tax_pct')) continue;
        if (!$isClosedP && $f[0] === 'opening_retention_held') continue;   // not closed: retention is 5% of the workdone, worked out by the ERP
        if (!$isClosedP && $V && in_array($f[0], ['paid_aug_consultancy', 'additional_donor_received'], true)) {   // amount with tax of the part just above
            [$lb_, $ck_] = ['paid_aug_consultancy' => ['OFM', 'opening_ofm_total'], 'additional_donor_received' => ['Consultancy', 'opening_consultancy_total']][$f[0]];
            echo calc_field($lb_ . ' with tax (auto)', rs($V[$ck_])); }
        if (!$isClosedP && $V && $f[0] === 'paid_aug_ofm') { echo calc_field('Tax on that workdone (auto)', rs($V['opening_services_tax'])); echo calc_field('Retention ' . h(setting('retention_percent', 5)) . '% held (auto)', rs($V['opening_services_retention'])); }
        if (!$isClosedP && $P && $f[0] === 'additional_donor_received') {   // mobilization advance before the ERP: issued and recovered till the opening date; the balance is recovered from the new bills
            $ma_ = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'mobilization'", [$id]) ?: [];
            $od_ = date('j M Y', strtotime(np_open_date()));
            echo str_replace('name="amount"', 'name="adv_open_amount"', field('advance', 'amount', 'Mobilization advance issued (till ' . $od_ . ')', $ma_['amount'] ?? null, 'money'));
            echo str_replace('name="opening_recovered"', 'name="adv_open_recovered"', field('advance', 'opening_recovered', 'Mobilization advance recovered till ' . $od_, $ma_['opening_recovered'] ?? null, 'money'));
            echo calc_field('Advance balance — recovered from the new bills (auto)', $ma_ ? rs((float)($ma_['amount'] ?? 0) - (float)($ma_['opening_recovered'] ?? 0)) : '—');
            if ($V) echo calc_field('Services paid till ' . $od_ . ' (auto) = workdone + tax − retention − advance recovered', rs((float)$V['opening_services_paid'] - (float)($ma_['opening_recovered'] ?? 0)));
        }
        echo field('project', $f[0], $f[1], $P[$f[0]] ?? null, $f[2], $f[2] === 'select' ? lookups($f[3]) : []); }
    if ($V && $group === 'Donor pitch') { echo calc_field('Donor Commitment (Building + Tax)', rs($V['donor_total'])); echo calc_field('Donor Rs / SFT', $V['donor_per_sft'] ? rs($V['donor_per_sft']) : '—'); }
    if ($V && $group === 'Construction budget') { echo calc_field('Total Construction Budget (auto) — ' . ((float)($P['submitted_budget'] ?? 0) > 0 ? 'the Submitted Budget' : 'Building + Tax + Consultancy'), rs($V['budget_total'])); if ((float)($P['submitted_budget'] ?? 0) > 0 && isset($V['budget_parts_total'])) echo calc_field('Building + Tax + Consultancy (for information)', rs($V['budget_parts_total'])); echo calc_field('Budget Rs / SFT', $V['budget_per_sft'] ? rs($V['budget_per_sft']) : '—'); }
    if ($V && $group === 'Award') {
        echo calc_field('Consultancy Award (auto = consultancy bills entered)', rs($V['award_consultancy_eff'] ?? 0));
        echo calc_field('Total Construction Award', rs($V['award_construction'])); echo calc_field('Total Project Award', rs($V['award_total']));
        echo calc_field('Award Rs / SFT', $V['award_per_sft'] ? rs($V['award_per_sft']) : '—'); echo calc_field('Engineering Estimate — Project', rs($V['engineering_estimate_total']));
        echo calc_field('Contractor Profit %', pct($V['contractor_profit_pct']));
    }
    if ($P && str_starts_with($group, 'Material Supply till')) {   // the memo lines, worked out like a material bill
        $mad_ = row("SELECT * FROM advances WHERE project_id = ? AND advance_type = 'material'", [$id]) ?: [];
        echo str_replace('name="amount"', 'name="adv_mat_amount"', field('advance', 'amount', 'Material advance issued (till ' . date('j M Y', strtotime(np_open_date())) . ')', $mad_['amount'] ?? null, 'money'));
        echo str_replace('name="opening_recovered"', 'name="adv_mat_recovered"', field('advance', 'opening_recovered', 'Material advance recovered till ' . date('j M Y', strtotime(np_open_date())), $mad_['opening_recovered'] ?? null, 'money'));
        $mc_ = mat_calc(np_open_mat_bill($P, $mad_));
        echo calc_field('GRN net of de-escalation (auto)', $mc_['grn_net'] === null ? '—' : rs($mc_['grn_net'])); echo calc_field('GST (auto)', rs($mc_['gst'])); echo calc_field('Invoice with GST (auto)', rs($mc_['invoice']));
        echo calc_field('Amount payable (auto) = invoice − advance recovered − adj.', rs($mc_['payable'])); echo calc_field('GST withheld (auto)', rs($mc_['gst_wh']));
        echo calc_field('Tax on material + GST (auto)', rs($mc_['tax_mat'])); echo calc_field('Tax on transportation (auto)', rs($mc_['tax_trans'])); echo calc_field('Net paid to supplier (auto)', rs($mc_['net']));
        echo calc_field('Material advance balance — recovered from the new material bills (auto)', $mad_ ? rs((float)($mad_['amount'] ?? 0) - (float)($mad_['opening_recovered'] ?? 0)) : '—');
    }
    if ($V && $group === 'Closing & opening payments' && !$isClosedP) {   // each part against its own award
        $bt_ = row('SELECT * FROM v_bill_totals WHERE project_id = ?', [$id]) ?: [];
        $PT = [['Services (contractor)', 'Building award + Provincial Tax', (float)$P['award_building'] + (float)$P['award_tax'], 'paid_aug_services', (float)($bt_['building_workdone'] ?? 0) + (float)($bt_['building_tax'] ?? 0)],
               ['Material Supply', 'Material Supply Awarded', (float)$P['award_material'], 'paid_aug_material', (float)($bt_['material_bills_workdone'] ?? 0)],
               ['OFM', 'Expected Cost of OFM Steel', (float)$P['ofm_expected_cost'], 'paid_aug_ofm', (float)($bt_['ofm_bills_workdone'] ?? 0)],
               ['Consultancy', 'Consultancy award (= consultancy paid)', (float)$V['award_consultancy_eff'], 'paid_aug_consultancy', (float)($bt_['consultancy_workdone'] ?? 0)]];
        echo '</div><div class="scrollx" style="margin:12px 0 4px"><table class="ledger"><thead><tr><th>' . h(np_open_label()) . ' against the award</th><th class="num">Awarded</th><th class="num">Till ' . h(date('j M Y', strtotime(np_open_date()))) . '</th><th class="num">Bills in the ERP</th><th class="num">Balance</th></tr></thead><tbody>';
        $tt = [0, 0, 0];
        foreach ($PT as $i_ => [$n_, $a_, $aw_, $k_, $bl_]) { $pd_ = $i_ === 0 ? (float)($P[$k_] ?? 0) + (float)$V['opening_services_tax'] : (float)($V[['paid_aug_material' => 'opening_material_total', 'paid_aug_ofm' => 'opening_ofm_total', 'paid_aug_consultancy' => 'opening_consultancy_total'][$k_]] ?? 0);   // workdone + tax, like the bills
            $bal_ = $aw_ - $pd_ - $bl_; $ov_ = $aw_ > 0 && $bal_ < -0.5; $tt[0] += $pd_; $tt[1] += $bl_; $tt[2] += $aw_;
            echo '<tr' . ($ov_ ? ' style="background:#FDECEA"' : '') . '><td><b>' . h($n_) . '</b> <span class="muted" style="font-size:11.5px">— ' . h($a_) . ' · workdone + tax</span></td><td class="num mono">' . ($aw_ > 0 ? rs($aw_) : '<span class="muted">not entered</span>') . '</td><td class="num mono">' . rs($pd_) . '</td><td class="num mono">' . rs($bl_) . '</td><td class="num mono"' . ($ov_ ? ' style="color:#b3261e;font-weight:700"' : '') . '>' . ($aw_ > 0 ? rs($bal_) . ($ov_ ? ' · above award' : '') : '—') . '</td></tr>'; }
        echo '<tr class="total"><td>Total</td><td class="num mono">' . rs($tt[2]) . '</td><td class="num mono">' . rs($tt[0]) . '</td><td class="num mono">' . rs($tt[1]) . '</td><td class="num mono">' . rs($tt[2] - $tt[0] - $tt[1]) . '</td></tr></tbody></table>'
            . '<p class="muted" style="font-size:11.5px;margin:6px 0 0">Not closed project: the old Paid Till June / Jul–Aug amounts no longer count. Irfan (Section B) types the services workdone till ' . h(date('j M Y', strtotime(np_open_date()))) . ' with its Tax % (tax and retention are worked out), the workdone with its Tax % for material supply, OFM and consultancy, and the mobilization advance issued / recovered till then; the advance balance is recovered from the new bills, and bills entered in the ERP come on top.</p></div><div class="form-grid g4">';
    }
    if ($V && $group === 'Closing & opening payments') {
        echo calc_field('Actual Building (bills + opening)', rs($V['actual_building'])); echo calc_field('Actual Tax', rs($V['actual_tax']));
        echo calc_field('Actual OFM / Material', rs($V['actual_material_ofm'])); echo calc_field('Actual Consultancy', rs($V['actual_consultancy']));
        echo calc_field('Actual Construction', rs($V['actual_construction'])); echo calc_field('Actual Total Project Cost', rs($V['actual_total']));
        echo calc_field('Actual Rs / SFT', $V['actual_per_sft'] ? rs($V['actual_per_sft']) : '—');
        echo calc_field('Last payment', $V['last_payment_date'] ? dmy($V['last_payment_date']) : 'none recorded');
    }
    if ($V && str_starts_with($group, 'Solar')) echo calc_field('Solar Closing (bills + previous closed cost)', rs($V['solar_closing'])); ?>
  </div></fieldset>
<?php endforeach; ?>
<div class="actions">
  <?php if (in_array(role(), ['admin', 'section_a', 'section_b', 'section_f'], true) || np_b()): ?><button class="btn"><?= $isNew ? 'Create project' : 'Save changes' ?></button><?php endif; ?>
  <a class="btn ghost" href="<?= h($SOLAR ? url('solar_list') : url('projects')) ?>"><?= $SOLAR ? 'Back to solar projects' : 'Back to projects' ?></a>
  <?php if ($P && !$SOLAR && !$isNB): ?><a class="btn ghost" href="<?= h(url('project', ['id' => $id, 'sec' => 'solar'])) ?>">Solar details &amp; bills → Solar section</a><?php endif; ?>
</div>
</form>
<?php if ($SOLAR && $P && !$isNew):   /* this project's solar can also feed existing schools (same e-compound) */
    $ec_ = val('SELECT e_compound FROM solar_schools WHERE unit_id = ? LIMIT 1', [preg_replace('/[^0-9].*$/', '', (string)$P['unit_id'])]);
    $FD_ = solar_fed_mark(rows('SELECT * FROM solar_schools WHERE fed_by_project_id = ?' . ($ec_ ? ' OR e_compound = ?' : '') . ' ORDER BY e_compound, school', $ec_ ? [$P['id'], $ec_] : [$P['id']]));
    $canF_ = solar_ex_can_edit() || can_edit('project', 'solar_awarded'); ?>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="solar_feeds">
<fieldset><legend>This solar also feeds <span class="muted" style="font-weight:400">— existing campuses powered by this project's solar<?= $ec_ ? ' (e-compound ' . h($ec_) . ')' : '' ?></span></legend>
<?php if ($FD_): ?><div class="form-grid g4"><?php foreach ($FD_ as $o_): $mine_ = (int)($o_['fed_by_project_id'] ?? 0) === (int)$P['id']; ?>
  <label style="font-size:12.5px"><input type="checkbox" name="feeds[]" value="<?= (int)$o_['id'] ?>"<?= $mine_ ? ' checked' : '' ?><?= $o_['solar_own'] ? ' disabled' : '' ?>> Unit <?= h($o_['unit_id']) ?> · <?= h($o_['school']) ?> <span class="muted">(<?= h($o_['shift']) ?>)</span><?= $o_['solar_own'] ? '<span class="muted"> — has its own solar</span>' : (!$mine_ && $o_['fed_from'] !== '' ? '<span class="muted"> — fed by ' . h($o_['fed_from']) . '</span>' : '') ?></label>
<?php endforeach; ?></div><?php else: ?><p class="muted" style="margin:0 0 6px">No existing school found with this project's Unit ID — type the Unit IDs of the campuses this solar feeds.</p><?php endif; ?>
<?php if ($canF_): ?><div class="form-grid g4" style="margin-top:8px"><div class="fld"><label>Other campuses — Unit IDs (e.g. 6481 &amp; 6482)</label><input type="text" name="feeds_units"></div></div>
<div class="actions" style="margin-top:10px"><button class="btn sm">Save — fed campuses</button></div><?php endif; ?>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">A ticked campus shows as covered ("Fed by solar of …") on the Solar Dashboard, part B; the cost and bills stay with this project.</p>
</fieldset></form>
<?php endif; ?>
<?php if (!$SOLAR): ?>
<script>
/* Live totals: the yellow boxes change while you type (they are stored when you press Save). */
(function () {
  var donorFixed = <?= json_encode($P && $P['donor_commitment'] !== null ? (float)$P['donor_commitment'] : null) ?>;
  function inp(n) { return document.querySelector('[name="' + n + '"]'); }
  function num(n) { var e = inp(n); if (!e) return 0; var v = parseFloat(String(e.value).replace(/,/g, '')); return isNaN(v) ? 0 : v; }
  function has(n) { var e = inp(n); return !!e && String(e.value).trim() !== ''; }
  function fmt(v) { return Math.round(v).toLocaleString('en-US'); }
  var boxes = {};
  document.querySelectorAll('.fld').forEach(function (f) { var l = f.querySelector('label'), c = f.querySelector('.calc'); if (l && c) boxes[l.textContent.trim()] = c; });
  function put(label, text) { var c = boxes[label]; if (!c || c.textContent === text) return; c.textContent = text; c.style.outline = '2px solid #F6921E'; c.title = 'Updated while typing - press Save to store'; }
  function calc() {
    var donor = donorFixed !== null ? donorFixed : num('donor_building_cost') + num('donor_tax');
    var budget = num('budget_consultancy') + num('budget_building') + num('budget_tax');
    var cons = num('award_building') + num('award_tax') + num('ofm_expected_cost') + num('award_material');
    var consult = <?= json_encode((float)($V['award_consultancy_eff'] ?? 0)) ?>;   // consultancy award = consultancy bills entered
    var ra = num('requisition_area'), aa = num('award_area'), ee = num('engineering_estimate');
    put('Donor Commitment (Building + Tax)', fmt(donor));
    put('Donor Rs / SFT', ra > 0 && donor ? fmt(donor / ra) : '—');
    put('Total Construction Budget', fmt(budget));
    put('Budget Rs / SFT', ra > 0 && budget ? fmt(budget / ra) : '—');
    put('Total Construction Award', fmt(cons));
    put('Total Project Award', fmt(consult + cons));
    put('Award Rs / SFT', aa > 0 && cons ? fmt(cons / aa) : '—');
    put('Contractor Profit %', ee > 0 && cons ? (((cons + num('ofm_expected_saving')) / ee - 0.85) * 100).toFixed(1) + '%' : '—');
  }
  if (!Object.keys(boxes).length) return;
  ['donor_building_cost', 'donor_tax', 'requisition_area', 'budget_consultancy', 'budget_building', 'budget_tax', 'award_building', 'award_tax', 'award_material', 'ofm_expected_cost', 'award_area', 'engineering_estimate', 'ofm_expected_saving']
    .forEach(function (n) { var e = inp(n); if (e) { e.addEventListener('input', calc); e.addEventListener('change', calc); } });
})();
</script>
<?php endif; ?>
<?php if (is_admin() && $P && !$SOLAR): ?>
<form method="post" style="margin-top:28px"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
  <button class="btn sm danger" data-confirm="Delete this project and all its bills and advances? This is recorded in the audit log.">Delete project</button></form>
<?php endif;

/* ======================= BILLS ======================= */
elseif ($tab === 'bills'):
    $canAdd = in_array(role(), ['admin', 'section_b', 'section_c', 'section_d', 'section_f'], true) || np_b();
    $byType = [];
    foreach ($bills as $b) $byType[$b['bill_type']][] = $b;
    if (!$SOLAR && !$isNB && $P && (int)$P['is_closed'] !== 1 && np_b()) { ?>
    <div class="panel pad" style="margin-bottom:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;border-left:4px solid #0F7A4A"><a class="btn" href="<?= h(url('np_lastpay', ['id' => $id])) ?>">Update last payment status</a>
      <span class="muted" style="font-size:12px">Services and Material: upload the Excel Statement of Account — the ERP reads it and fills the paid bills, retention, advance, work done and tax. OFM and Consultancy: add the paid bills.</span></div>
    <?php }
    if (!$SOLAR && !$isNB) {   // each award with its own bills: awarded, billed, balance
        $bsum = function (array $types, bool $tax) use ($byType) { $s = 0.0; foreach ($types as $t) foreach ($byType[$t] ?? [] as $b) $s += (float)$b['workdone_amount'] + ($tax ? (float)$b['tax_amount'] : 0); return $s; };
        $openP = (int)($P['is_closed'] ?? 0) !== 1;   // not closed: paid till the opening date is typed per part and counts with its own award
        $early = $openP ? 0.0 : (float)($P['paid_till_jun_2026'] ?? 0) + (float)($P['paid_jul_aug_2026'] ?? 0);
        $pa_ = fn($k) => $openP ? (float)($P[$k] ?? 0) : 0.0; $pt_ = fn($k) => $pa_($k) > 0 ? '; with ' . strtolower(np_open_label()) : '';
        $svOpen_ = $openP && $V ? (float)$V['opening_services_tax'] : 0.0;   // services before the ERP = workdone + tax
        $AW = [['Building + Provincial Tax', 'Running, Escalation and Final bills (workdone + tax)' . $pt_('paid_aug_services'), (float)$P['award_building'] + (float)$P['award_tax'], $bsum(['running', 'escalation', 'final'], true) + $pa_('paid_aug_services') + $svOpen_],
               ['Material Supply Awarded', 'Material bills' . $pt_('paid_aug_material'), (float)$P['award_material'], $bsum(['material'], false) + ($openP && $V ? (float)$V['opening_material_total'] : 0.0)],
               ['Expected Cost of OFM Steel', 'OFM bills' . $pt_('paid_aug_ofm'), (float)$P['ofm_expected_cost'], $bsum(['ofm'], false) + ($openP && $V ? (float)$V['opening_ofm_total'] : 0.0)]];
        $caS_ = np_adds_all((int)$id, 'services'); $caM_ = np_adds_all((int)$id, 'material');   // v2.64.0: contract additions (Additional Work / Escalation / CRF) -> revised award
        if ($caS_) { $pjd_ = np_doc_project((int)$id); $rv_ = np_contract_rev($pjd_['contract'], $pjd_['contract_tax'], $pjd_['st_pct'], $caS_); $AW[0][2] += $rv_['add_total']; $AW[0][1] .= ' · revised: + ' . count($caS_) . ' addition(s) Rs ' . rs($rv_['add_total']) . ' with tax'; }
        if ($caM_) { $am_ = array_sum(array_map(fn($a) => (float)$a['amount'], $caM_)); $AW[1][2] += $am_; $AW[1][1] .= ' · revised: + ' . count($caM_) . ' addition(s) Rs ' . rs($am_); }
        $AW = array_values(array_filter($AW, fn($r) => $r[2] > 0 || $r[3] > 0));
        if ($early > 0) $AW[] = ['Earlier payments', 'Paid till June 2026 + July–August 2026 (lump sums, not split between the awards)', 0.0, $early];
        if ($AW): ?>
    <div class="section-title" style="margin-top:0">Award and its bills <span class="muted" style="font-weight:400;font-size:11px">— each award is used only by its own bills</span></div>
    <div class="panel scrollx" style="margin-bottom:14px"><table class="ledger"><thead><tr><th>Award</th><th>Used by</th><th class="num">Awarded</th><th class="num">Billed</th><th class="num">Balance</th><th class="num">Used</th></tr></thead><tbody>
    <?php foreach ($AW as [$n, $u, $a, $bl]): $over = $a > 0 && $bl > $a + 0.5; ?>
      <tr<?= $over ? ' style="background:#FDECEA"' : '' ?>><td><b><?= h($n) ?></b></td><td class="muted" style="font-size:12px"><?= h($u) ?></td><td class="num mono"><?= $a > 0 ? rs($a) : '<span class="muted">' . ($n === 'Earlier payments' ? '—' : 'not entered') . '</span>' ?></td><td class="num mono"><?= rs($bl) ?></td>
        <td class="num mono"<?= $over ? ' style="color:#b3261e;font-weight:700"' : '' ?>><?= $a > 0 ? rs($a - $bl) : '—' ?></td><td class="num mono"<?= $over ? ' style="color:#b3261e;font-weight:700"' : '' ?>><?= $a > 0 ? number_format($bl / $a * 100, 1) . '%' : '—' ?><?= $over ? ' · above award' : '' ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php endif; }
    foreach (bill_types() as $type => $t):
        $solarType = in_array($type, ['solar', 'solar_final'], true);
        if ($solarType !== $SOLAR) continue;                       // solar bills only in the Solar section, all others only in New Projects
        if ($isNB && $type !== 'consultancy') continue;            // Pitchlist project: consultancy bills only
        $list = $byType[$type] ?? [];
        $scN = $solarType ? count(solar_cons('np', (int)$id)) : 0;   // several solar contractors: one Solar Final each
        $full = (!empty($t['single']) && count($list) >= max(1, $type === 'solar_final' ? $scN : 1)) || (isset($t['max']) && count($list) >= $t['max']) ;   // consultancy: never full (extra ones: Architectural Works, other — v2.64.1) ?>
    <div class="section-title"><?= h(preg_match('/Bill$/', $t['label']) ? $t['label'] . 's' : $t['label'] . ' Bills') ?> <span class="muted" style="font-weight:400;font-size:11px"><?= count($list) ?></span>
      <?php if ($canAdd && can_create_bill('np', $type) && !$full): ?><a class="btn sm ghost" href="<?= h(url('bill', ['project' => $id, 'type' => $type])) ?>">+ Add</a><?php endif; ?>
      <?php if (in_array($type, ['running', 'material'], true) && !$SOLAR && !$isNB && $P && (int)$P['is_closed'] !== 1 && np_b()): ?><a class="btn sm ghost" href="<?= h(url('np_lastpay', ['id' => $id, 't' => $type === 'running' ? 'svc' : 'mat'])) ?>">⇪ Upload <?= $type === 'running' ? 'Statement of Account' : 'Material Statement' ?> (Excel)</a><?php endif; ?></div>
    <?php if ($list): ?>
    <div class="panel scrollx"><table class="ledger"><thead><tr><th>Ref</th><?= (in_array('supplier_name', $t['fields'], true) || ($type === 'solar_final' && $scN >= 2)) ? '<th>' . ($solarType ? 'Contractor' : 'Supplier') . '</th>' : '' ?><th>HO Receiving</th><th>Handover</th><th>Invoice</th><th>Submission</th><th>Payment</th><th class="num"><?= $type === 'material' ? 'Invoice with GST' : 'Workdone' ?></th><?= in_array('tax_amount', $t['fields'], true) ? '<th class="num">Tax</th><th class="num">Total</th>' : '' ?><th>Stage</th><th class="num">Aging (WD)</th></tr></thead><tbody>
    <?php foreach ($list as $b): [$ai, $ah] = bill_aging($b); ?>
      <tr><td class="mono"><a href="<?= h(url('bill', ['id' => $b['id']])) ?>"><?= h($b['bill_ref']) ?></a></td>
      <?= (in_array('supplier_name', $t['fields'], true) || ($type === 'solar_final' && $scN >= 2)) ? '<td>' . h($b['supplier_name']) . '</td>' : '' ?>
      <td><?= dmy($b['ho_receiving_date']) ?></td><td><?= dmy($b['handover_date']) ?></td><td><?= dmy($b['invoice_date']) ?><?= $b['invoice_ref'] ? '<div class="muted mono" style="font-size:10.5px">' . h($b['invoice_ref']) . '</div>' : '' ?></td>
      <td><?= dmy($b['submission_date']) ?></td><td><?= dmy($b['payment_date']) ?></td><td class="num"><?= rs($b['workdone_amount']) ?></td>
      <?= in_array('tax_amount', $t['fields'], true) ? '<td class="num">' . rs($b['tax_amount']) . '</td><td class="num">' . rs($b['total_amount']) . '</td>' : '' ?>
      <td><?= stage_stamp($b['stage']) ?></td><td class="num"><?= $ai ?? $ah ?? '—' ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php if ($type === 'material' && ($ML = array_values(array_filter($list, 'mat_has_details')))):
        $mk = ['mat_material_amount', 'mat_transport_amount', 'mat_gst_amount', 'workdone_amount', 'adv_deduction', 'mat_esc_adj', 'mat_payable', 'mat_gst_wh_amount', 'mat_trans_tax_amount', 'mat_tax_amount', 'mat_net_amount'];
        $neg = ['adv_deduction', 'mat_esc_adj', 'mat_gst_wh_amount', 'mat_trans_tax_amount', 'mat_tax_amount']; $tot = array_fill_keys($mk, 0.0); ?>
    <div class="section-title" style="font-size:12px">Material bills — statement of account</div>
    <div class="panel scrollx"><table class="ledger"><thead><tr><th>Date</th><th>R.B. #</th><th>Invoice #</th><th class="num">Material</th><th class="num">Transportation</th><th class="num">GST</th><th class="num">Invoice with GST</th><th class="num">Mob. Advance</th><th class="num">Esc. / Savings adj.</th><th class="num">Amount Payable</th><th class="num">GST withheld</th><th class="num">Tax (transport)</th><th class="num">Tax (material)</th><th class="num">Net Amount</th></tr></thead><tbody>
    <?php foreach ($ML as $b): ?><tr><td style="white-space:nowrap"><?= dmy($b['invoice_date']) ?></td><td class="mono" style="white-space:nowrap"><a href="<?= h(url('bill', ['id' => $b['id']])) ?>"><?= h($b['bill_ref']) ?></a></td><td class="mono"><?= h($b['invoice_ref']) ?></td>
      <?php foreach ($mk as $k) { $x = (float)($b[$k] ?? 0); $tot[$k] += $x; echo '<td class="num">' . ($k === 'mat_net_amount' ? '<b>' : '') . rs(in_array($k, $neg, true) ? -$x : $x) . ($k === 'mat_net_amount' ? '</b>' : '') . '</td>'; } ?></tr>
    <?php endforeach; ?>
    <tr class="total"><td colspan="3">Total (<?= count($ML) ?>)</td><?php foreach ($mk as $k) echo '<td class="num">' . rs(in_array($k, $neg, true) ? -$tot[$k] : $tot[$k]) . '</td>'; ?></tr>
    </tbody></table></div>
    <?php endif; ?>
    <?php endif;
    if ($type === 'ofm' && !$SOLAR && !$isNB && ($list || !empty($P['ofm_from_services']) || (float)($P['ofm_steel_boq_mt'] ?? 0) > 0)): echo ofm_steel_panel($P, $list); endif;
    if ($type === 'ofm' && !$SOLAR && !$isNB) echo project_docs_panel($P);   // v2.68.0: planned vs bought OFM, POs and LOAs of this project
    endforeach;
    if (!$SOLAR && !$isNB): ?><p class="muted" style="font-size:11.5px;margin-top:14px">Solar bills of this project are entered in the Solar section: <a href="<?= h(url('project', ['id' => $id, 'sec' => 'solar', 'tab' => 'bills'])) ?>">open solar bills</a>.</p><?php endif;

/* ======================= STAGES ======================= */
elseif ($tab === 'stages' && !$SOLAR):
    stages_ensure($id);
    $ST = rows('SELECT s.*, b.bill_ref, b.payment_date FROM project_stages s LEFT JOIN bills b ON b.id = s.bill_id WHERE s.project_id = ? ORDER BY s.sort_no, s.id', [$id]); $canSt = stages_can_edit();
    $stTot = array_sum(array_column($ST, 'amount')); $stBilled = array_sum(array_map(fn($s) => $s['bill_id'] ? (float)$s['amount'] : 0, $ST)); ?>
    <div class="section-title">Payment stages <span class="muted" style="font-weight:400;font-size:11px">entered by Section B when the project is awarded: the stages of the building works with the amount of each (without sales tax). Section B then ticks the stages on each Running or Final bill.</span></div>
    <?= kpis([['Building award (without tax)', big($P['award_building'])], ['Total of stages', big($stTot), abs($stTot - (float)$P['award_building']) < 1 ? 't4' : 't3'], ['Billed so far', big($stBilled), 't2'], ['Stages still to bill', big($stTot - $stBilled), 't5']], '') ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="stages_save">
    <div class="panel scrollx"><table class="ledger"><thead><tr><th style="width:60px">#</th><th>Stage</th><th class="num" style="width:170px">Amount (Rs)</th><th style="width:120px">Billed in</th><?= $canSt ? '<th style="width:70px">Remove</th>' : '' ?></tr></thead><tbody>
    <?php foreach ($ST as $s): $sid = (int)$s['id']; ?><tr>
      <td><?= $canSt ? '<input type="text" class="mono" style="width:44px" name="st[' . $sid . '][sort]" value="' . (int)$s['sort_no'] . '">' : (int)$s['sort_no'] ?></td>
      <td><?= $canSt ? '<input type="text" style="width:100%" maxlength="250" name="st[' . $sid . '][name]" value="' . h($s['stage_name']) . '">' : h($s['stage_name']) ?></td>
      <td class="num"><?= $canSt && !($s['bill_id'] && $s['payment_date']) ? '<input type="text" class="mono" style="width:150px;text-align:right" name="st[' . $sid . '][amount]" value="' . h(number_format((float)$s['amount'])) . '">' : rs($s['amount']) ?></td>
      <td><?= $s['bill_id'] ? '<a href="' . h(url('bill', ['id' => $s['bill_id']])) . '">' . h($s['bill_ref']) . '</a>' . ($s['payment_date'] ? ' <span class="muted">· paid</span>' : '') : '—' ?></td>
      <?= $canSt ? '<td>' . ($s['bill_id'] ? '' : '<input type="checkbox" name="st[' . $sid . '][del]" value="1">') . '</td>' : '' ?></tr><?php endforeach; ?>
    <?php if ($canSt) for ($i = 0; $i < 5; $i++): ?><tr><td class="muted">new</td><td><input type="text" style="width:100%" maxlength="250" name="new[<?= $i ?>][name]" placeholder="New stage — e.g. On completion of ..."></td><td class="num"><input type="text" class="mono" style="width:150px;text-align:right" name="new[<?= $i ?>][amount]"></td><td></td><td></td></tr><?php endfor; ?>
    <tr class="total"><td colspan="2">Total (<?= count($ST) ?> stages)</td><td class="num"><?= rs($stTot) ?></td><td colspan="<?= $canSt ? 2 : 1 ?>"></td></tr></tbody></table></div>
    <?php if ($canSt): ?><div class="actions" style="margin-top:10px"><button class="btn">Save stages</button></div><?php endif; ?></form>
    <?php if ($canSt): ?><p class="muted" style="font-size:11.5px;margin-top:8px">Every project starts with the 13 standard stages. Change the wording if needed, type the amount of each, and use the "new" rows to add more stages (five more blank rows appear after each save). Tick Remove to drop a stage that is not needed.</p><?php endif; ?>
    <p class="muted" style="font-size:11.5px;margin-top:10px">To bill a stage: Section B opens the Running or Final bill, ticks the stage(s) under "Stages billed with this bill" and saves — the Workdone fills by itself. The amount of a billed stage can still be changed until its bill is paid to the contractor (the bill's Workdone follows); after payment it is final. If a bill is deleted, its stages become free again.</p>

<?php
/* ======================= ADVANCES ======================= */
elseif ($tab === 'advances'):
    foreach (['mobilization' => 'Mobilization advance', 'material' => 'Material advance (mobilization on material — recovered by % on material bills)', 'solar' => 'Solar advance'] as $type => $label):
        if (($type === 'solar') !== $SOLAR) continue;   // solar advance only in the Solar section
        $a = row('SELECT * FROM advances WHERE project_id = ? AND advance_type = ?', [$id, $type]); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="advance_type" value="<?= $type ?>">
    <fieldset><legend><?= h($label) ?></legend><div class="form-grid g4">
      <?= field('advance', 'invoice_date', 'Invoice Date', $a['invoice_date'] ?? null, 'date') ?>
      <?= field('advance', 'submission_date', 'Submission in Finance', $a['submission_date'] ?? null, 'date') ?>
      <?= field('advance', 'issue_date', 'Paid Date (payment transfer)', $a['issue_date'] ?? null, 'date') ?>
      <?= field('advance', 'amount', 'Advance Amount', $a['amount'] ?? null, 'money') ?>
      <?= field('advance', 'opening_recovered', 'Opening Recovered', $a['opening_recovered'] ?? null, 'money') ?>
      <?= calc_field('Recovered from bills (auto)', $a ? rs((float)$a['recovered_amount'] - (float)$a['opening_recovered']) : '—') ?>
      <?= calc_field('Total Recovered (auto)', $a ? rs($a['recovered_amount']) : '—') ?>
      <?= calc_field('Balance to Recover (auto)', $a ? rs($a['pending_amount']) : '—') ?>
      <?php if ($type === 'mobilization' && $a && doc_can_edit('np')): ?><div class="fld"><label>Sheets</label><a class="btn sm ghost" href="<?= h(url('bill_doc', ['k' => 'adv', 'id' => $a['id']])) ?>">Statement of Account &amp; IPC — edit / download PDF</a></div><?php endif; ?>
      <?= calc_field('Working days since issue', $a && $a['issue_date'] ? (string)workdays($a['issue_date']) : '—') ?>
    </div>
    <?php if (can_edit('advance', 'amount')): ?><div class="actions" style="margin-top:12px"><button class="btn sm">Save <?= h(strtolower(strtok($label, '('))) ?></button></div><?php endif; ?>
    </fieldset></form>
<?php endforeach;

/* ======================= RETENTION ======================= */
elseif ($tab === 'retention'): ?>
  <div class="kpis k3">
    <div class="kpi"><div class="label">Retention hold (<?= h(setting('retention_percent', 5)) ?>% of running + escalation + final workdone, tax excluded)</div><div class="big"><?= big($V['retention_hold']) ?></div></div>
    <div class="kpi t4"><div class="label">Released (RM 01 + RM 02)</div><div class="big"><?= big($V['retention_released']) ?></div></div>
    <div class="kpi t5"><div class="label">Pending</div><div class="big"><?= big($V['retention_pending']) ?></div></div>
  </div>
  <p class="muted">Release amounts are entered as Retention Bills (RM 01, RM 02) on the <a href="<?= h(url('project', $base + ['tab' => 'bills'])) ?>">Bills tab</a>. They do not count toward workdone or actual cost.</p>
<?php
/* ======================= HISTORY ======================= */
elseif ($tab === 'history'):
    $ids = array_map(fn($b) => (int)$b['id'], $bills);
    $advIds = array_map(fn($r) => (int)$r['id'], rows('SELECT id FROM advances WHERE project_id = ?', [$id]));
    $cond = "(entity='project' AND entity_id=$id)" . ($ids ? " OR (entity='bill' AND entity_id IN (" . implode(',', $ids) . '))' : '') . ($advIds ? " OR (entity='advance' AND entity_id IN (" . implode(',', $advIds) . '))' : '');
    $log = rows("SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE $cond ORDER BY a.id DESC LIMIT 300"); ?>
  <div class="panel scrollx"><table class="ledger"><thead><tr><th>When</th><th>Who</th><th>What</th><th>Field</th><th>Old</th><th>New</th></tr></thead><tbody>
  <?php foreach ($log as $l): ?><tr><td class="mono" style="font-size:11px"><?= h($l['created_at']) ?></td><td><?= h($l['full_name'] ?: 'System') ?><?= $l['import_batch_id'] ? ' <span class="muted">(import #' . (int)$l['import_batch_id'] . ')</span>' : '' ?></td>
    <td><?= h($l['action'] . ' ' . $l['entity']) ?></td><td class="mono"><?= h($l['field_name']) ?></td><td><?= h($l['old_value']) ?></td><td><?= h($l['new_value']) ?></td></tr><?php endforeach; ?>
  <?php if (!$log): ?><tr><td colspan="6" class="muted">No changes recorded yet.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php endif;

$title = $isNew ? 'New project' : ($SOLAR ? 'Solar — ' : '') . $P['name'];
$sub = $isNew ? 'Section A / Admin' : trim(($V['unit_id'] ? 'Unit ' . $V['unit_id'] . ' · ' : '') . ($V['build_year'] ?? '') . ' · ' . ($V['region'] ?? '') . ' · ' . ($V['contractor_name'] ?? ''), ' ·');
render_page($title, ob_get_clean(), $sub);
