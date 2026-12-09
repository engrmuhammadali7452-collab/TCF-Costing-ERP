<?php
/** Contractor / Supplier / Vendor / Consultant list — names and emails used for payment emails. */
require_role('admin', 'section_d');   // Admin and Section D (R&M project details) keep the list; only Admin deletes
$T = ['Contractor', 'Supplier', 'Vendor', 'Consultant'];
$fixed = party_cleanup();   // no "M/S" in front of a name; agreed spellings applied everywhere
if (is_post() && post('action') === 'save') {
    $id = (int)post('id'); $name = trim(preg_replace('/\s+/', ' ', (string)post('name'))); $em = trim((string)post('email'));
    if ($name === '') { flash('Name is required.', 'err'); redirect('contractors'); }
    if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) { flash('That email address does not look right.', 'err'); redirect('contractors', $id ? ['edit' => $id] : []); }
    $vals = ['name' => mb_substr($name, 0, 160), 'ctype' => in_array(post('ctype'), $T, true) ? post('ctype') : 'Contractor', 'email' => $em ?: null, 'phone' => trim((string)post('phone')) ?: null, 'is_active' => post('is_active') === '0' ? 0 : 1,
        'tax_status' => array_key_exists((string)post('tax_status'), ST_CONTRACTOR_STATUS) ? (string)post('tax_status') : null, 'active_company' => post('active_company') === '1' ? 1 : 0];   // v2.65.0 sales tax registration
    try {
        if ($id) { $o = row('SELECT * FROM contractors WHERE id = ?', [$id]);
            $vals['name'] = party_clean($vals['name']);
            if ($o && $vals['name'] !== '' && $vals['name'] !== trim((string)$o['name'])) {   // the name was corrected: write the new spelling everywhere it is used (two spellings become one line)
                $np = party_rename((string)$o['name'], $vals['name']);
                flash('"' . $o['name'] . '" is now "' . $vals['name'] . '" in ' . $np . ' place(s): projects, bills, solar, R&M and this list.');
                $o = row('SELECT * FROM contractors WHERE BINARY TRIM(name) = BINARY ?', [$vals['name']]) ?: $o; $id = (int)$o['id'];
            }
            foreach ($vals as $f => $v) if ((string)$o[$f] !== (string)$v) { q("UPDATE contractors SET $f = ? WHERE id = ?", [$v, $id]); audit('contractor', $id, 'update', $f, $o[$f], $v); } }
        else { $vals['name'] = party_clean($vals['name']); q('INSERT INTO contractors (' . implode(', ', array_keys($vals)) . ') VALUES (' . rtrim(str_repeat('?,', count($vals)), ',') . ')', array_values($vals)); audit('contractor', (int)db()->lastInsertId(), 'create', null, null, $name); }
        flash('Saved.');
    } catch (PDOException $e) { flash('That name is already in the list.', 'err'); }
    redirect('contractors');
}
if (is_post() && post('action') === 'delete' && is_admin()) { $o = row('SELECT * FROM contractors WHERE id = ?', [(int)post('id')]);
    if ($o) { audit('contractor', (int)$o['id'], 'delete', null, $o['name'], null); q('DELETE FROM contractors WHERE id = ?', [$o['id']]); flash('Deleted.'); } redirect('contractors'); }
/* ---- every name used anywhere in the ERP, with where it is used ---- */
$SRC = [['New Projects — contractor', 'projects', 'contractor_name', 'Contractor'], ['New Projects — material supplier', 'projects', 'supplier_name', 'Supplier'], ['New Projects — OFM supplier', 'projects', 'ofm_supplier_name', 'Supplier'],
        ['New Projects — consultant', 'projects', 'consultant_name', 'Consultant'], ['Solar (new project) — contractor', 'projects', 'solar_contractor_name', 'Contractor'], ['New Projects — bills', 'bills', 'supplier_name', 'Supplier'],
        ['R&M — contractor', 'maint_projects', 'contractor_name', 'Contractor'], ['R&M — material supplier', 'maint_projects', 'supplier_name', 'Supplier'], ['R&M — OFM supplier', 'maint_projects', 'ofm_supplier_name', 'Supplier'],
        ['R&M — consultant', 'maint_projects', 'consultant_name', 'Consultant'], ['R&M — bills', 'maint_bills', 'supplier_name', 'Supplier'], ['Solar Only — contractor', 'solar_projects', 'contractor_name', 'Contractor'],
        ['Solar Only — bills', 'solar_project_bills', 'supplier_name', 'Contractor'], ['Solar — contractor lines', 'solar_contractors', 'contractor_name', 'Contractor'], ['Solar existing schools — vendor', 'solar_schools', 'vendor', 'Vendor']];
$key = fn($n) => strtolower(trim((string)preg_replace('/\s+/', ' ', (string)$n)));
$USE = [];   // key => ['name' => as typed, 'type' => guess, 'w' => [section => count]]
foreach ($SRC as [$lab, $tb, $col, $ty]) {
    try { $rs = rows("SELECT $col n, COUNT(*) c FROM $tb WHERE $col IS NOT NULL AND TRIM($col) <> '' GROUP BY $col"); } catch (Throwable $e) { continue; }
    foreach ($rs as $r) { $nm = trim((string)preg_replace('/\s+/', ' ', (string)$r['n']));
        if (strlen($nm) > 160) continue;
        $k = $key($nm); $USE[$k]['name'] = $USE[$k]['name'] ?? $nm; $USE[$k]['type'] = $USE[$k]['type'] ?? $ty; $USE[$k]['w'][$lab] = ($USE[$k]['w'][$lab] ?? 0) + (int)$r['c']; }
}
// a solar project given to several contractors stores "A & B" as its display name: the single names are already counted from the contractor lines
try { foreach (rows("SELECT sc.entity, sc.ref_id, GROUP_CONCAT(sc.contractor_name ORDER BY sc.sort_order, sc.id SEPARATOR ' & ') j FROM solar_contractors sc GROUP BY sc.entity, sc.ref_id") as $r) unset($USE[$key($r['j'])]); } catch (Throwable $e) {}
// put every used name into the list, so the tab shows all of them
$have = []; foreach (rows('SELECT name FROM contractors') as $r) $have[$key($r['name'])] = true;
$added = 0;
foreach ($USE as $k => $u) if (!isset($have[$k])) { try { q('INSERT IGNORE INTO contractors (name, ctype, is_active) VALUES (?,?,1)', [$u['name'], $u['type']]); $added++; $have[$k] = true; } catch (Throwable $e) {} }
if ($added) audit('contractor', 0, 'create', null, null, $added . ' name(s) used in the sections added to the list');
$qq = trim((string)get('q', '')); $show = (string)get('show', '');
$C = rows('SELECT * FROM contractors' . ($qq !== '' ? ' WHERE name LIKE ? OR email LIKE ?' : '') . ' ORDER BY is_active DESC, name', $qq !== '' ? ["%$qq%", "%$qq%"] : []);
foreach ($C as &$c) { $u = $USE[$key($c['name'])] ?? null; $c['uses'] = $u ? array_sum($u['w']) : 0;
    $c['where'] = $u ? implode(' · ', array_map(fn($l, $n) => $l . ' (' . $n . ')', array_keys($u['w']), $u['w'])) : ''; } unset($c);
if ($show === 'unused') $C = array_values(array_filter($C, fn($c) => !$c['uses']));
if ($show === 'noemail') $C = array_values(array_filter($C, fn($c) => trim((string)$c['email']) === ''));
/* ---- names that look alike ---- */
$STOP = array_flip(['pvt', 'private', 'ltd', 'limited', 'co', 'company', 'and', 'the', 'ms', 'm', 's', 'mr', 'smc', 'messrs']);
$norm = function ($n) { $t = strtolower((string)$n); $t = preg_replace('/\(.*?\)/', ' ', $t); $t = str_replace('&', ' and ', $t); $t = preg_replace('/[^a-z0-9 ]/', ' ', $t); return trim(preg_replace('/\s+/', ' ', $t)); };
$core = function ($n) use ($norm, $STOP) { return implode(' ', array_filter(explode(' ', $norm($n)), fn($w) => $w !== '' && !isset($STOP[$w]))); };
$GEN = array_flip(['engineering', 'engineers', 'engineer', 'enterprises', 'enterprise', 'construction', 'constructions', 'builders', 'builder', 'services', 'service', 'associates', 'traders', 'solar', 'energy', 'energies', 'power', 'technologies', 'contractors', 'contractor', 'brothers', 'sons', 'solutions', 'consulting', 'steel', 'pakistan']);
$dist = function ($c) use ($GEN) { return implode(' ', array_filter(explode(' ', $c), fn($w) => !isset($GEN[$w]))); };   // the part of a name that tells it apart
$tight = function ($n) { $t = strtolower((string)$n); $t = preg_replace('#^\s*m\s*/\s*s\.?\s*#', '', $t); return preg_replace('/[^a-z0-9]/', '', $t); };
$ALL = rows('SELECT * FROM contractors ORDER BY name'); $nA = count($ALL); $par = range(0, max(0, $nA - 1)); $why = [];
$find = function ($x) use (&$par) { while ($par[$x] !== $x) { $par[$x] = $par[$par[$x]]; $x = $par[$x]; } return $x; };
$pre = []; foreach ($ALL as $i => $c) $pre[$i] = [$norm($c['name']), $core($c['name']), $tight($c['name'])];
if ($nA <= 600) for ($i = 0; $i < $nA; $i++) for ($j = $i + 1; $j < $nA; $j++) {
    [$na, $ca, $ta] = $pre[$i]; [$nb, $cb, $tb_] = $pre[$j]; $r = '';
    if (preg_match('/^adva\w* for /i', $ALL[$i]['name']) || preg_match('/^adva\w* for /i', $ALL[$j]['name'])) continue;   // "Advance for Minor R&M ..." lines are descriptions, not party names
    if ($ta !== '' && $ta === $tb_) $r = 'same name — only dots, spaces, capitals or "M/S" differ';
    elseif ($ca !== '' && $ca === $cb) $r = 'same name — the ending differs (Pvt / Ltd / & Co)';
    elseif ($ca !== '' && $cb !== '' && min(strlen($ca), strlen($cb)) >= 6) {
        $wa = explode(' ', $ca); $wb = explode(' ', $cb);
        if (count($wa) >= 2 && count($wb) >= 2 && (!array_diff($wa, $wb) || !array_diff($wb, $wa))) $r = 'one name is inside the other';
        else { similar_text($ca, $cb, $p); $da = $dist($ca); $db = $dist($cb); $p2 = 0; if ($da !== '' && $db !== '') similar_text($da, $db, $p2);
            if ($p >= 88 && $p2 >= 85 && min(strlen($da), strlen($db)) >= 4) $r = 'spelling differs slightly'; }
    }
    if ($r !== '') { $a = $find($i); $b = $find($j); if ($a !== $b) $par[$a] = $b; $why[$i] = $why[$i] ?? $r; $why[$j] = $why[$j] ?? $r; }
}
$GR = []; for ($i = 0; $i < $nA; $i++) $GR[$find($i)][] = $i;
$SIM = [];
foreach ($GR as $g) if (count($g) > 1) { $row = [];
    foreach ($g as $i) { $u = $USE[$key($ALL[$i]['name'])] ?? null; $row[] = $ALL[$i] + ['uses' => $u ? array_sum($u['w']) : 0, 'where' => $u ? implode(' · ', array_map(fn($l, $n) => $l . ' (' . $n . ')', array_keys($u['w']), $u['w'])) : '', 'why' => $why[$i] ?? '']; }
    usort($row, fn($a, $b) => $b['uses'] <=> $a['uses']); $SIM[] = $row; }
usort($SIM, fn($a, $b) => strcasecmp($a[0]['name'], $b[0]['name']));
if (get('xlsx')) {
    $sr = []; foreach ($SIM as $gi => $g) foreach ($g as $x) $sr[] = [$gi + 1, $x['name'], $x['ctype'], $x['uses'], $x['where'], $x['why'], $x['email']];
    xlsx_send('Contractor_List.xlsx', ['Looks similar' => ['title' => 'Names that look alike — check and decide which one to keep', 'head' => ['Group', 'Name', 'Type', 'Times used', 'Used in', 'Why it looks similar', 'Email'], 'types' => ['num', 'text', 'text', 'num', 'text', 'text', 'text'], 'rows' => $sr],
        'All names' => ['title' => 'Contractor / Supplier / Vendor / Consultant list', 'head' => ['Name', 'Type', 'Email', 'Phone', 'Times used', 'Used in', 'Active'], 'types' => ['text', 'text', 'text', 'text', 'num', 'text', 'text'],
                        'rows' => array_map(fn($c) => [$c['name'], $c['ctype'], $c['email'], $c['phone'], $c['uses'], $c['where'], (int)$c['is_active'] ? 'Yes' : 'No'], $C)]]);
}
$used = [];
$E = (int)get('edit') ? row('SELECT * FROM contractors WHERE id = ?', [(int)get('edit')]) : null;
ob_start(); ?>
<?php if ($fixed): ?><div class="flash">Names tidied in <?= (int)$fixed ?> place(s): "M/S" removed and the agreed spellings applied everywhere.</div><?php endif; ?>
<?php if ($added): ?><div class="flash"><?= (int)$added ?> name(s) that were typed in the sections have been added to this list.</div><?php endif; ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="contractors"><div><label>Search</label><input type="text" name="q" value="<?= h($qq) ?>"></div>
<?= sel('show', ['unused' => 'Not used anywhere', 'noemail' => 'No email yet'], $show, 'Show') ?><div><button class="btn sm">Apply</button></div>
<div><a class="btn sm ghost" href="<?= h(url('contractors', ['xlsx' => 1])) ?>">Download Excel</a></div></form>
<?php if ($SIM && $qq === '' && $show === ''): ?>
<div class="section-title">Names that look alike — <?= count($SIM) ?> group(s) <span class="muted" style="font-weight:400;font-size:11px">probably the same party typed in two ways · nothing is changed automatically</span></div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>#</th><th>Name</th><th>Type</th><th class="num">Times used</th><th>Used in</th><th>Why it looks similar</th><th></th></tr></thead><tbody>
<?php foreach ($SIM as $gi => $g) foreach ($g as $xi => $x): ?><tr<?= $xi === 0 ? ' style="border-top:2px solid #1D6D52"' : '' ?>><td class="mono"><?= $xi === 0 ? $gi + 1 : '' ?></td><td><b><?= h($x['name']) ?></b></td><td><?= h($x['ctype']) ?></td><td class="num"><?= (int)$x['uses'] ?></td><td class="muted" style="font-size:11.5px"><?= h($x['where']) ?: 'not used anywhere' ?></td><td class="muted" style="font-size:11.5px"><?= h($x['why']) ?></td>
  <td><a href="<?= h(url('contractors', ['edit' => $x['id']])) ?>#form">Edit</a></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<div class="section-title">All names — <?= count($C) ?> <span class="muted" style="font-weight:400;font-size:11px">every name typed in New Projects, Solar and R&amp;M is here; "Used in" shows where and how many times</span></div>
<?= ledger([['Name', 'name'], ['Type', 'ctype'], ['Email', 'email'], ['Phone', 'phone'], ['Times used', 'uses', 'num'], ['Used in', fn($c) => '<span class="muted" style="font-size:11.5px">' . (h($c['where']) ?: 'not used anywhere') . '</span>', 'html'], ['Tax status (SRB / PRA)', fn($c) => h(ST_CONTRACTOR_STATUS[$c['tax_status'] ?? ''] ?? '—') . (!empty($c['active_company']) ? ' · active company' : ''), 'html'], ['Active', fn($c) => yn($c['is_active'])], ['', fn($c) => '<a href="' . h(url('contractors', ['edit' => $c['id']])) . '#form">Edit</a>', 'html']], $C, 'The list is empty — add contractors, suppliers, vendors and consultants below.', false) ?>
<form method="post" id="form" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($E['id'] ?? 0) ?>">
<fieldset><legend><?= $E ? 'Edit' : 'Add' ?> contractor / supplier</legend><div class="form-grid g4">
<div class="fld"><label><?= $E ? 'Name — changing it corrects this name everywhere it is used' : 'Name (without M/S)' ?></label><input type="text" name="name" list="dl_unlisted" value="<?= h($E['name'] ?? '') ?>" maxlength="160"></div>
<div class="fld"><label>Type</label><select name="ctype"><?php foreach ($T as $t): ?><option<?= ($E['ctype'] ?? '') === $t ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
<div class="fld"><label>Email</label><input type="email" name="email" value="<?= h($E['email'] ?? '') ?>" maxlength="160"></div>
<div class="fld"><label>Phone</label><input type="text" name="phone" value="<?= h($E['phone'] ?? '') ?>" maxlength="60"></div>
<div class="fld"><label>Sales tax registration (SRB / PRA)</label><select name="tax_status"><option value="">— not set —</option><?php foreach (ST_CONTRACTOR_STATUS as $k_ => $l_): ?><option value="<?= $k_ ?>"<?= ($E['tax_status'] ?? '') === $k_ ? ' selected' : '' ?>><?= h($l_) ?></option><?php endforeach; ?></select></div>
<div class="fld"><label>PRA: active-taxpayer company?</label><select name="active_company"><option value="0">No</option><option value="1"<?= !empty($E['active_company']) ? ' selected' : '' ?>>Yes — no PRA withheld (as Settings)</option></select></div>
<div class="fld"><label>Active</label><select name="is_active"><option value="1">Yes</option><option value="0"<?= isset($E['is_active']) && !(int)$E['is_active'] ? ' selected' : '' ?>>No</option></select></div>
</div><div class="actions" style="margin-top:12px"><button class="btn">Save</button></div></fieldset></form>
<datalist id="dl_unlisted"><?php foreach ($used as $n): ?><option value="<?= h($n) ?>"><?php endforeach; ?></datalist>
<?php if ($E && is_admin()): ?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$E['id'] ?>"><button class="btn sm danger" data-confirm="Delete?">Delete</button></form><?php endif; ?>
<?php render_page('Contractor List', ob_get_clean(), 'Every contractor, supplier, vendor and consultant used in the ERP · names and emails for the payment emails');
