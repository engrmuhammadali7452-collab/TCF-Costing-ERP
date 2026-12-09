<?php
/** Projects list (replaces the Data sheet master view). */
[$where, $params, $sel] = project_filters();
$qtext = trim((string)get('q', ''));
if ($qtext !== '') { $where .= ' AND (name LIKE ? OR contractor_name LIKE ? OR unit_id LIKE ? OR region LIKE ? OR project_id IN (SELECT id FROM projects WHERE loa_no_services LIKE ? OR loa_no_material LIKE ? OR bpr_no LIKE ?))'; array_push($params, "%$qtext%", "%$qtext%", "%$qtext%", "%$qtext%", "%$qtext%", "%$qtext%", "%$qtext%"); }
$status = (string)get('status', '');
if ($status !== '') { $where .= ' AND project_status = ?'; $params[] = $status; }

// bulk: set Project Type for selected projects (admin / section A)
if (is_post() && post('bulk_type') !== null) {
    if (!can_edit('project', 'project_type_id')) { flash('You cannot change Project Type.', 'err'); redirect('projects'); }
    $type = (int)post('bulk_type'); $ids = array_map('intval', (array)post('ids', []));
    if (!$ids || !isset(lookups('project_type')[$type])) { flash('Choose projects and a Project Type first.', 'warn'); }
    else {
        foreach ($ids as $id) {
            $old = val('SELECT project_type_id FROM projects WHERE id = ?', [$id]);
            if ((string)$old === (string)$type) continue;
            q('UPDATE projects SET project_type_id = ?, updated_by = ? WHERE id = ?', [$type, uid(), $id]);
            audit('project', $id, 'update', 'project_type_id', $old, $type);
        }
        flash(count($ids) . ' project(s) set to ' . lookups('project_type')[$type] . '.');
    }
    redirect('projects', $_GET ? array_diff_key($_GET, ['p' => 1]) : []);
}

$per = 50; $pg = max(1, (int)get('pg', 1));
$total = (int)val("SELECT COUNT(*) FROM v_project_financials WHERE $where", $params);
$totalReq = (int)val("SELECT IFNULL(SUM(no_of_requisitions),0) FROM v_project_financials WHERE $where", $params);   // counts are by requisition (one project can carry more than one)
$sort = ['name' => 'name', 'fy' => 'build_year', 'region' => 'region', 'actual' => 'actual_total', 'award' => 'award_total', 'sno' => 'serial_no'][get('sort', 'sno')] ?? 'serial_no';
$P = rows("SELECT * FROM v_project_financials WHERE $where ORDER BY $sort " . (get('dir') === 'desc' ? 'DESC' : 'ASC') . ", project_id LIMIT $per OFFSET " . (($pg - 1) * $per), $params);
$status_map = bill_status_map(array_map(fn($r) => (int)$r['project_id'], $P));
$LOA = []; if ($P) foreach (rows('SELECT id, loa_no_services, loa_no_material FROM projects WHERE id IN (' . implode(',', array_map(fn($r) => (int)$r['project_id'], $P)) . ')') as $lr) $LOA[(int)$lr['id']] = np_loa_text($lr);
$canBulk = can_edit('project', 'project_type_id');
$keep = array_diff_key($_GET, ['p' => 1, 'pg' => 1]);

$isPitch = get('pitch') === '1'; $nPitch = (int)val('SELECT COUNT(*) FROM projects WHERE non_budgeted = 1');
ob_start(); ?>
<div class="tabs" style="margin-bottom:12px"><a class="<?= $isPitch ? '' : 'active' ?>" href="<?= h(url('projects')) ?>">New Projects</a><a class="<?= $isPitch ? 'active' : '' ?>" href="<?= h(url('projects', ['pitch' => 1])) ?>">Pitchlist — non-budgeted (<?= $nPitch ?>)</a></div>
<?php if ($isPitch): ?><p class="muted" style="font-size:12px;margin:0 0 10px">Non-budgeted (Pitchlist) projects — consultancy bills only. They are not counted in the New Projects list or dashboard.</p><?php endif; ?>
<form method="get" class="actions" style="margin-bottom:12px">
  <input type="hidden" name="p" value="projects"><?= $isPitch ? '<input type="hidden" name="pitch" value="1">' : '' ?>
  <?php foreach ($sel as $k => $v) foreach ((array)$v as $one) if ($one !== '' && $one !== 'all') echo '<input type="hidden" name="' . h($k) . (is_array($v) ? '[]' : '') . '" value="' . h($one) . '">'; ?>
  <input class="search" name="q" value="<?= h($qtext) ?>" placeholder="Search name, contractor, unit ID, BPR No., region, LOA No." style="width:300px">
  <select name="status" class="search" onchange="this.form.submit()"><option value="">Any status</option>
    <?php foreach (['Donor Pitched', 'Budget Submitted', 'Project Awarded', 'Project Closed'] as $s) echo '<option' . ($status === $s ? ' selected' : '') . '>' . h($s) . '</option>'; ?></select>
  <button class="btn ghost">Search</button>
  <?php if (in_array(role(), ['admin', 'section_a'], true)): ?><a class="btn" href="<?= h(url('project', ['new' => 1])) ?>">+ New project</a><?php endif; ?>
  <?php if (in_array(role(), ['admin', 'section_a', 'section_c'], true)): ?><a class="btn ghost" href="<?= h(url('project', ['new' => 1, 'nb' => 1])) ?>">+ Non-budgeted (Pitchlist) project</a><?php endif; ?>
  <a class="btn ghost" href="<?= h(url('export', array_merge($keep, ['what' => 'projects']))) ?>">Export CSV</a>
</form>
<form method="post"><?= csrf_field() ?>
<div class="panel scrollx"><table class="ledger">
  <thead><tr><?php if ($canBulk): ?><th><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)" aria-label="Select all"></th><?php endif; ?>
  <th>S.No</th><th>Unit ID</th><th>BPR No.</th><th>Project</th><th>FY</th><th>LOA No.</th><th>Region</th><th>Type</th><th>Bill status</th><th>Status</th><th class="num">Req.</th><th class="num">Donor</th><th class="num">Award</th><th class="num">Actual</th></tr></thead><tbody>
  <?php foreach ($P as $r): $bs = $status_map[(int)$r['project_id']] ?? ['text' => '-', 'stage' => null, 'ref' => '']; ?>
  <tr>
    <?php if ($canBulk): ?><td><input type="checkbox" class="pick" name="ids[]" value="<?= (int)$r['project_id'] ?>"></td><?php endif; ?>
    <td class="mono"><?= (int)$r['serial_no'] ?></td><td class="mono"><?= h($r['unit_id']) ?></td><td class="mono" style="font-size:11.5px;white-space:nowrap"><?= h($r['bpr_no'] ?? '') ?: '<span class="muted">—</span>' ?></td>
    <td><a href="<?= h(url('project', ['id' => $r['project_id']])) ?>"><?= h($r['name']) ?></a><?php if ($r['contractor_name']): ?><div class="muted" style="font-size:11px"><?= h($r['contractor_name']) ?></div><?php endif; ?></td>
    <td><?= h($r['build_year']) ?></td><td style="font-size:11.5px"><?= h($LOA[(int)$r['project_id']] ?? '') ?: '<span class="muted">—</span>' ?></td><td><?= h($r['region']) ?></td><td><?= h($r['project_type'] ?: '—') ?></td>
    <td><?= $bs['stage'] ? stage_stamp($bs['stage'], $bs['ref']) : '<span class="muted">-</span>' ?></td>
    <td style="font-size:11.5px"><?= h($r['project_status']) ?></td>
    <td class="num"><?= (int)$r['no_of_requisitions'] ?></td><td class="num"><?= big($r['donor_total']) ?></td><td class="num"><?= big($r['award_total']) ?></td><td class="num"><?= big($r['actual_total']) ?></td>
  </tr>
  <?php endforeach; if (!$P): ?><tr><td colspan="15" class="muted">No projects match.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="actions" style="justify-content:space-between;margin-top:10px">
  <span class="muted"><b><?= number_format($totalReq) ?> requisition(s)</b> in <?= $total ?> project(s)</span>
  <?php if ($canBulk && $P): ?><span class="actions">Set Project Type for selected:
    <select name="bulk_type" class="search"><?php foreach (lookups('project_type') as $id => $v) echo '<option value="' . $id . '">' . h($v) . '</option>'; ?></select>
    <button class="btn sm">Apply</button></span><?php endif; ?>
</div>
</form>
<?= paginate($total, $per, $pg, $keep) ?>
<?php
render_page('Projects', ob_get_clean(), 'Project master data — click a project to open its record, bills and advances', filter_bar($sel, null, array_filter(['q' => $qtext, 'status' => $status])));
