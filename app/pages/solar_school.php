<?php
/** Solar - Existing Schools: edit every field of a school, add a school, upload a new OMS export / Solar Master File. Admin and Section F (Amanullah). */
if (!solar_ex_can_edit()) { flash('Only Admin and Section F can edit existing schools.', 'warn'); redirect('solar'); }
$F = ['e_compound' => 'E-Compound No', 'school_id' => 'School ID', 'unit_id' => 'Unit ID', 'school' => 'School name', 'shift' => 'Shift', 'school_type' => 'School Type',
      'program' => 'Program', 'sub_program' => 'Sub Program', 'est_year' => 'Establishment Year', 'unit_status' => 'Unit Status', 'region' => 'Region', 'province' => 'Province',
      'area' => 'Area', 'district' => 'District', 'town' => 'Town', 'cluster' => 'Cluster', 'principal' => 'Principal Name'];
$SF = ['master_status' => 'Status (Installed / Awarded ...)', 'install_period' => 'Installation Month / Year', 'vendor' => 'Vendor Name', 'size_kw' => 'Solar Size (kW)',
       'awarded_amount' => 'Awarded Amount (Rs)', 'budget_fy' => 'Budget Year (charges the Solar budget)', 'master_campus' => 'Campus name in Solar Master', 'remarks' => 'Remarks'];
$id = (int)get('id', 0); $S = $id ? row('SELECT * FROM solar_schools WHERE id = ?', [$id]) : null;
if ($id && !$S) { flash('School not found.', 'err'); redirect('solar_school'); }
$cellv = fn(array $cells, int $i) => trim(preg_replace('/\s+/', ' ', (string)($cells[$i]['v'] ?? '')));

if (is_post()) {
    // (the CSRF token is already checked in index.php)
    $a = post('action');
    /* ---------- save one school (every field) ---------- */
    if ($a === 'save') {
        $v = [];
        foreach (array_merge($F, $SF) as $f => $_) { $x = trim((string)post($f, '')); $v[$f] = $x === '' ? null : mb_substr($x, 0, $f === 'school' || $f === 'master_campus' ? 200 : ($f === 'remarks' ? 300 : 120)); }
        if ($v['est_year'] !== null) $v['est_year'] = preg_match('/\d{4}/', $v['est_year'], $m) ? (int)$m[0] : null;
        if ($v['awarded_amount'] !== null) { $n = preg_replace('/[^0-9.]/', '', $v['awarded_amount']); $v['awarded_amount'] = $n === '' ? null : (float)$n; }
        $v['solarized'] = post('solarized') === '1' ? 1 : 0;
        if ($v['budget_fy'] !== null && !in_array($v['budget_fy'], fy_list(), true)) $v['budget_fy'] = null;
        if (!$v['unit_id'] || !$v['school_id'] || !$v['e_compound']) { flash('E-Compound No, School ID and Unit ID are needed.', 'err'); redirect('solar_school', $id ? ['id' => $id] : ['new' => 1]); }
        if (val('SELECT id FROM solar_schools WHERE unit_id = ? AND id <> ?', [$v['unit_id'], $id])) { flash('Unit ID ' . $v['unit_id'] . ' is already in the list.', 'err'); redirect('solar_school', $id ? ['id' => $id] : ['new' => 1]); }
        if ($S) {
            $n = 0;
            foreach ($v as $f => $x) if ((string)($S[$f] ?? '') !== (string)($x ?? '')) { audit('solar_school', $id, 'update', $f, $S[$f], $x); $n++; }
            if ($n) q('UPDATE solar_schools SET ' . implode(' = ?, ', array_keys($v)) . ' = ?, edited_in_erp = 1, updated_by = ?, updated_at = NOW() WHERE id = ?', array_merge(array_values($v), [uid(), $id]));
            if ($n) solar_ex_sync($id);
            flash($n ? "$n field(s) saved." : 'Nothing changed.', $n ? 'ok' : 'warn');
        } else {
            q('INSERT INTO solar_schools (' . implode(',', array_keys($v)) . ', edited_in_erp, updated_by, updated_at) VALUES (' . rtrim(str_repeat('?,', count($v)), ',') . ',1,?,NOW())', array_merge(array_values($v), [uid()]));
            $id = (int)db()->lastInsertId(); audit('solar_school', $id, 'create', null, null, $v['school'] . ' / unit ' . $v['unit_id']); flash('School added.');
        }
        redirect('solar_school', ['id' => $id]);
    }
    if ($a === 'feeds' && $S) {   // this school's solar also feeds other campuses of its e-compound
        $ok = array_column(rows('SELECT id FROM solar_schools WHERE e_compound = ? AND id <> ?', [$S['e_compound'], $id]), 'id');
        $n = solar_feeds_save('fed_by_id', $id, array_values(array_intersect(array_map('intval', (array)post('feeds', [])), array_map('intval', $ok))));
        flash($n ? 'Saved: the campuses fed by this solar count as covered on the Solar Dashboard (the cost stays with this school).' : 'Nothing changed.', $n ? 'ok' : 'warn'); redirect('solar_school', ['id' => $id]);
    }
    if ($a === 'delete' && $S && is_admin()) { q('DELETE FROM solar_schools WHERE id = ?', [$id]); audit('solar_school', $id, 'delete', null, $S['school'] . ' / unit ' . $S['unit_id'], null); flash('School removed from the list.'); redirect('solar_school'); }
    /* ---------- upload a new OMS export or Solar Master File ---------- */
    if ($a === 'upload_oms' || $a === 'upload_master') {
        $f = $_FILES['file'] ?? null;
        try {
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'xlsx') throw new RuntimeException('Choose an Excel .xlsx file.');
            $x = new XlsxReader($f['tmp_name']);
            if ($a === 'upload_oms') {
                $sheet = $x->hasSheet('Export') ? 'Export' : $x->sheetNames()[0];
                $map = ['region' => 'Region', 'province' => 'Province', 'area' => 'Area', 'district' => 'District', 'town' => 'Town', 'cluster' => 'Cluster', 'e_compound' => 'E Compound No', 'unit_id' => 'Unit ID',
                        'unit_status' => 'Unit Status', 'school_id' => 'School ID', 'school' => 'School', 'shift' => 'Shift', 'school_type' => 'School Type', 'program' => 'Program', 'sub_program' => 'Sub Program',
                        'est_year' => 'Unit Establishment Year', 'principal' => 'Principal Name'];
                $col = []; $new = 0; $upd = 0;
                $x->eachRow($sheet, function ($r, $cells) use (&$col, &$new, &$upd, $map, $cellv) {
                    if (!$col) { foreach ($cells as $i => $c) { $k = array_search(trim((string)$c['v']), $map, true); if ($k !== false) $col[$k] = $i; }
                        if (!isset($col['unit_id'], $col['school_id'], $col['e_compound'])) throw new RuntimeException('This does not look like the OMS export: columns "E Compound No", "Unit ID" and "School ID" were not found in the first row.');
                        return true; }
                    $v = []; foreach ($col as $k => $i) $v[$k] = $cellv($cells, $i) ?: null;
                    if (!$v['unit_id'] || !$v['school_id'] || !ctype_digit((string)$v['unit_id'])) return true;
                    if (isset($v['est_year'])) $v['est_year'] = preg_match('/\d{4}/', (string)$v['est_year'], $m) ? (int)$m[0] : null;
                    foreach (['school' => 200, 'principal' => 120, 'cluster' => 120] as $k => $len) if (isset($v[$k])) $v[$k] = mb_substr($v[$k], 0, $len);
                    $ex = val('SELECT id FROM solar_schools WHERE unit_id = ?', [$v['unit_id']]);
                    if ($ex) { q('UPDATE solar_schools SET ' . implode(' = ?, ', array_keys($v)) . ' = ? WHERE id = ? AND edited_in_erp = 0', array_merge(array_values($v), [$ex])); $upd++; }
                    else { $sol = row('SELECT solarized, master_status, install_period, vendor, size_kw, awarded_amount, master_campus FROM solar_schools WHERE school_id = ? AND solarized = 1 LIMIT 1', [$v['school_id']]) ?: [];
                        $v += $sol; q('INSERT INTO solar_schools (' . implode(',', array_keys($v)) . ') VALUES (' . rtrim(str_repeat('?,', count($v)), ',') . ')', array_values($v)); $new++; }
                    return true;
                });
                audit('solar_school', 0, 'import', 'OMS export', null, "$new new, $upd updated");
                flash("OMS list uploaded: $new new school(s) added, $upd existing line(s) refreshed. Lines edited in the ERP were not overwritten, and nothing was removed.");
            } else {
                if (!$x->hasSheet('Master Sheet')) throw new RuntimeException('This does not look like the Solar Master File: the tab "Master Sheet" was not found.');
                $n = 0; $extra = []; $seen = [];
                $x->eachRow('Master Sheet', function ($r, $cells) use (&$n, &$extra, &$seen, $cellv) {
                    preg_match_all('/\d+/', $cellv($cells, 3), $m);   // C = SID (may hold two IDs: "1337 & 1483")
                    foreach ($m[0] as $sid) {
                        if (isset($seen[$sid])) continue; $seen[$sid] = true;
                        $amt = preg_replace('/[^0-9.]/', '', $cellv($cells, 17));
                        $d = [mb_substr($cellv($cells, 12), 0, 80) ?: null, mb_substr($cellv($cells, 13), 0, 60) ?: null, mb_substr($cellv($cells, 14), 0, 120) ?: null, mb_substr($cellv($cells, 18), 0, 60) ?: null,
                              $amt === '' ? null : (float)$amt, mb_substr($cellv($cells, 5), 0, 200) ?: null];
                        if (val('SELECT 1 FROM solar_schools WHERE school_id = ? LIMIT 1', [$sid])) {
                            $n += q('UPDATE solar_schools SET solarized = 1, master_status = ?, install_period = ?, vendor = ?, size_kw = ?, awarded_amount = ?, master_campus = ? WHERE school_id = ? AND edited_in_erp = 0', array_merge($d, [$sid]))->rowCount();
                        } else $extra[] = [$sid, $d[5], mb_substr($cellv($cells, 2), 0, 40) ?: null, $d[0], $d[1], $d[2]];
                    }
                    return true;
                }, null, 4);
                if (!$seen) throw new RuntimeException('No School IDs were found in column C of the Master Sheet.');
                q('DELETE FROM solar_master_extra');
                foreach ($extra as $e) q('INSERT INTO solar_master_extra (school_id, campus, e_compound, master_status, install_period, vendor) VALUES (?,?,?,?,?,?)', $e);
                audit('solar_school', 0, 'import', 'Solar Master File', null, count($seen) . ' School IDs');
                flash('Solar Master File uploaded: ' . count($seen) . " School IDs read, $n school line(s) updated as solarized, " . count($extra) . ' not found in the OMS list. Lines edited in the ERP were not overwritten; no school was switched back to "Not solarized".');
            }
        } catch (Throwable $e) { flash('Upload not done: ' . $e->getMessage(), 'err'); }
        redirect('solar_school');
    }
}

ob_start();
if ($S || get('new')): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend>Solar <span class="muted" style="font-weight:400">— is solar installed at this school?</span></legend><div class="form-grid g4">
<div class="fld"><label>Solar status</label><select name="solarized"><option value="0">Not solarized</option><option value="1"<?= (int)($S['solarized'] ?? 0) ? ' selected' : '' ?>>Solarized</option></select></div>
<?php foreach ($SF as $f => $lab): if ($f === 'budget_fy') { ?><div class="fld"><label><?= h($lab) ?></label><select name="budget_fy"><option value="">— not charged —</option><?php foreach (fy_list() as $y) echo '<option' . (($S['budget_fy'] ?? '') === $y ? ' selected' : '') . '>' . h($y) . '</option>'; ?></select></div><?php continue; } ?>
<div class="fld"><label><?= h($lab) ?></label><input type="text" name="<?= $f ?>" value="<?= h($f === 'awarded_amount' && isset($S[$f]) ? number_format((float)$S[$f]) : ($S[$f] ?? '')) ?>"<?= $f === 'vendor' ? ' list="dl_contractors_x" placeholder="pick from the list or type"' : '' ?>></div><?php endforeach; ?>
<datalist id="dl_contractors_x"><?php foreach (rows('SELECT name FROM contractors WHERE is_active = 1 ORDER BY name') as $c) echo '<option value="' . h($c['name']) . '">'; ?></datalist>
</div>
<p class="muted" style="font-size:11.5px;margin:8px 0 0">To charge this installation to the Solar budget, type the Awarded Amount and choose the Budget Year. Old installations with no Budget Year are not charged. If the same installation is also entered as a Solar Only project with bills, leave the Budget Year blank here so it is not counted twice.</p></fieldset>
<fieldset><legend>School details <span class="muted" style="font-weight:400">— from the OMS list; every box can be changed</span></legend><div class="form-grid g4">
<?php foreach ($F as $f => $lab): ?><div class="fld"><label><?= h($lab) ?></label><input type="text" name="<?= $f ?>" value="<?= h($S[$f] ?? '') ?>"<?= in_array($f, ['e_compound', 'school_id', 'unit_id'], true) ? ' required' : '' ?>></div><?php endforeach; ?>
</div></fieldset>
<div class="actions" style="margin-top:12px"><button class="btn"><?= $S ? 'Save changes' : 'Add school' ?></button> <a class="btn ghost" href="<?= h(url('solar_school')) ?>">Back to the list</a> <a class="btn ghost" href="<?= h(url('solar')) ?>#existing">Solar Dashboard</a></div>
<p class="muted" style="font-size:11.5px;margin-top:8px">Counted in part B of the Solar Dashboard when: Sub Program is Flagship or FAS, Shift is Morning, and Establishment Year is before <?= solar_ex_cutoff() ?>. A line you save here is not overwritten by a later upload.</p>
</form>
<?php if ($S): $EC_ = solar_fed_mark(rows('SELECT * FROM solar_schools WHERE e_compound = ? AND id <> ? ORDER BY school', [$S['e_compound'], $id])); $me_ = solar_fed_mark([$S])[0]; ?>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="feeds">
<fieldset><legend>This solar also feeds <span class="muted" style="font-weight:400">— other campuses of e-compound <?= h($S['e_compound']) ?> powered by this installation</span></legend>
<?php if (!empty($me_['fed_from']) && !(int)$S['solarized']): ?><div class="flash" style="margin:0 0 8px">This school is <b>fed by the solar of <?= h($me_['fed_from']) ?></b> — it counts as covered. To change it, open that school (or project) and untick this school.</div><?php endif; ?>
<?php if (!$EC_): ?><p class="muted" style="margin:0">No other campus in this e-compound.</p>
<?php else: ?><div class="form-grid g4"><?php foreach ($EC_ as $o_): $mine_ = (int)($o_['fed_by_id'] ?? 0) === $id; $other_ = !$mine_ && $o_['fed_from'] !== ''; ?>
  <label style="font-size:12.5px"><input type="checkbox" name="feeds[]" value="<?= (int)$o_['id'] ?>"<?= $mine_ ? ' checked' : '' ?><?= (int)$o_['solarized'] && $o_['solar_own'] ? ' disabled' : '' ?>> Unit <?= h($o_['unit_id']) ?> · <?= h($o_['school']) ?> <span class="muted">(<?= h($o_['shift']) ?>)</span>
    <?= $o_['solar_own'] ? '<span class="muted"> — has its own solar</span>' : ($other_ ? '<span class="muted"> — fed by ' . h($o_['fed_from']) . '</span>' : '') ?></label>
<?php endforeach; ?></div>
<?php if (solar_ex_can_edit()): ?><div class="actions" style="margin-top:10px"><button class="btn sm">Save — fed campuses</button></div><?php endif; ?>
<p class="muted" style="font-size:11.5px;margin:6px 0 0">A ticked campus shows as covered ("Fed by solar of …") on the Solar Dashboard and in the E-Compound totals; the awarded amount, bills and budget stay with this school only.</p><?php endif; ?>
</fieldset></form>
<?php endif; ?>
<?php if ($S && is_admin()): ?><form method="post" style="margin-top:22px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn danger sm" data-confirm="Remove this school from the solar list?">Remove school (Admin)</button></form><?php endif; ?>
<?php render_page($S ? 'Existing school — ' . $S['school'] : 'Add an existing school', ob_get_clean(), 'Solar · Existing Schools / E-Compounds'); return; endif;

if (get('list') === 'extra'): $X = rows('SELECT * FROM solar_master_extra ORDER BY CAST(school_id AS UNSIGNED)'); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('solar_school')) ?>">← Back</a></div>
<?= ledger([['School ID', 'school_id'], ['Campus name in Solar Master', 'campus'], ['E-Compound', 'e_compound'], ['Status', 'master_status'], ['Installed', 'install_period'], ['Vendor', 'vendor']], $X, 'None.') ?>
<p class="muted" style="font-size:11.5px">These School IDs are in the Solar Master Sheet but not in the OMS list (closed or merged schools, or a wrong ID). If one belongs to a listed school, correct the ID in the Master File and upload it again, or mark the school Solarized here.</p>
<?php render_page('Solar Master schools not in the OMS list', ob_get_clean(), count($X) . ' School IDs'); return; endif;

$qs = trim((string)get('q', '')); $only = (string)get('show', '');
$w = '1=1'; $pp = [];
if ($qs !== '') { $w .= ' AND (school_id LIKE ? OR unit_id LIKE ? OR e_compound LIKE ? OR school LIKE ?)'; array_push($pp, "%$qs%", "%$qs%", "%$qs%", "%$qs%"); }
if ($only === 'sol') $w .= ' AND solarized = 1'; if ($only === 'fed') $w .= ' AND solarized = 0 AND (fed_by_id IS NOT NULL OR fed_by_project_id IS NOT NULL)'; if ($only === 'not') $w .= ' AND solarized = 0 AND fed_by_id IS NULL AND fed_by_project_id IS NULL'; if ($only === 'edited') $w .= ' AND edited_in_erp = 1';
$tot = (int)val("SELECT COUNT(*) FROM solar_schools WHERE $w", $pp);
$L = solar_fed_mark(rows("SELECT * FROM solar_schools WHERE $w ORDER BY e_compound, school LIMIT 300", $pp)); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="solar_school">
<div><label>Search</label><input class="search" name="q" value="<?= h($qs) ?>" placeholder="School ID, Unit ID, E-Compound or name"></div>
<?= sel('show', ['sol' => 'Solarized (own solar)', 'fed' => 'Fed by another campus\'s solar', 'not' => 'Not solarized', 'edited' => 'Edited in ERP'], $only, 'Show') ?><div><button class="btn sm">Apply</button></div>
<div><a class="btn sm" href="<?= h(url('solar_school', ['new' => 1])) ?>">+ Add school</a></div><div><a class="btn sm ghost" href="<?= h(url('solar')) ?>#existing">Solar Dashboard</a></div></form>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>E-Compound</th><th>School ID</th><th>Unit ID</th><th>School</th><th>Shift</th><th>Sub Program</th><th class="num">Est.</th><th>Region</th><th>Solar</th><th>Installed</th><th>Vendor</th><th></th></tr></thead><tbody>
<?php foreach ($L as $r): ?><tr><td class="mono"><?= h($r['e_compound']) ?></td><td class="mono"><?= h($r['school_id']) ?></td><td class="mono"><?= h($r['unit_id']) ?></td><td><?= h($r['school']) ?></td><td><?= h($r['shift']) ?></td><td><?= h($r['sub_program']) ?></td><td class="num"><?= h($r['est_year']) ?></td><td><?= h($r['region']) ?></td>
<td><?= solar_stamp($r) ?></td><td><?= h($r['install_period']) ?></td><td><?= h($r['vendor']) ?></td><td><a href="<?= h(url('solar_school', ['id' => $r['id']])) ?>">Edit</a></td></tr><?php endforeach; ?>
<?php if (!$L): ?><tr><td colspan="12" class="muted">No schools match.</td></tr><?php endif; ?></tbody></table></div>
<p class="muted" style="font-size:11.5px"><?= number_format($tot) ?> school line(s)<?= $tot > 300 ? ' — showing the first 300; use Search to find a school' : '' ?>. This is the whole OMS list (all programmes and shifts).</p>
<div class="grid2" style="margin-top:18px">
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="upload_oms"><fieldset><legend>Upload a new OMS export</legend>
<p class="muted" style="font-size:12px">The OMS Excel export (tab "Export") with the columns E Compound No, Unit ID, School ID … New schools are added and existing lines refreshed. Nothing is removed.</p>
<input type="file" name="file" accept=".xlsx" required> <button class="btn sm">Upload OMS list</button></fieldset></form>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="upload_master"><fieldset><legend>Upload a new Solar Master File</legend>
<p class="muted" style="font-size:12px">The Solar Master Excel (tab "Master Sheet"). Every School ID listed in it is marked Solarized, with its status, installation date, vendor, size and awarded amount.</p>
<input type="file" name="file" accept=".xlsx" required> <button class="btn sm">Upload Solar Master</button></fieldset></form>
</div>
<p class="muted" style="font-size:11.5px"><a href="<?= h(url('solar_school', ['list' => 'extra'])) ?>">Solar Master schools not in the OMS list (<?= (int)val('SELECT COUNT(*) FROM solar_master_extra') ?>)</a></p>
<?php render_page('Existing Schools — edit / upload', ob_get_clean(), 'Solar · the OMS school list with solar status · Admin and Section F');
