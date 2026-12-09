<?php
/** Import from Excel — wizard. Admin only. Nothing is written until "Import" is pressed. */
require_role('admin');
$maxMb = (int)setting('max_upload_mb', 20);
$iniToMb = function ($v) { $v = trim((string)$v); $n = (float)$v; $u = strtolower(substr($v, -1)); return $u === 'g' ? $n * 1024 : ($u === 'm' ? $n : ($u === 'k' ? $n / 1024 : $n / 1048576)); };
$serverMb = min($iniToMb(ini_get('upload_max_filesize')), $iniToMb(ini_get('post_max_size')));

function importer_for(array $b): WorkbookImporter
{
    $path = STORAGE_DIR . '/imports/' . $b['stored_file'];
    if (!is_file($path)) throw new RuntimeException('The uploaded file for this import is no longer on the server. Upload it again.');
    if ($b['import_type'] === 'accrual') return new AccrualImporter($path);
    $imp = new WorkbookImporter($path);
    $o = json_decode((string)($b['options_json'] ?? ''), true);
    if (!empty($o['only'])) $imp->only = array_values(array_intersect($o['only'], array_keys(WorkbookImporter::IMPORT_PARTS)));
    return $imp;
}
function stage_batch(int $id): void
{
    $b = row('SELECT * FROM import_batches WHERE id = ?', [$id]);
    $imp = importer_for($b);
    $summary = $imp->parse();
    q('UPDATE import_batches SET summary_json = ? WHERE id = ?', [json_encode(['parse' => $summary, 'issues' => $imp->issues, 'columns' => $imp->columns,
        'unknown' => $imp->unknownLookups()], JSON_INVALID_UTF8_SUBSTITUTE), $id]);
}

/* ---------- upload ---------- */
if (is_post() && post('action') === 'upload') {
    $f = $_FILES['file'] ?? null;
    $type = post('import_type') === 'accrual' ? 'accrual' : 'workbook';
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        $codes = [UPLOAD_ERR_INI_SIZE => "The file is larger than this server allows (" . round($serverMb) . " MB). Ask the host to raise upload_max_filesize.",
                  UPLOAD_ERR_FORM_SIZE => 'The file is too large.', UPLOAD_ERR_NO_FILE => 'Choose a file first.', UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Try again.'];
        flash($codes[$f['error'] ?? UPLOAD_ERR_NO_FILE] ?? 'Upload failed (code ' . ($f['error'] ?? '?') . ').', 'err');
        redirect('import');
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 4);
    if ($ext !== 'xlsx' || substr($head, 0, 2) !== 'PK') { flash('Only .xlsx files can be imported. In Excel use File → Save As → Excel Workbook (.xlsx).', 'err'); redirect('import'); }
    if ($f['size'] > $maxMb * 1048576) { flash("File is larger than the $maxMb MB limit set in Settings.", 'err'); redirect('import'); }
    $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
    if (!is_dir(STORAGE_DIR . '/imports')) @mkdir(STORAGE_DIR . '/imports', 0750, true);
    if (!move_uploaded_file($f['tmp_name'], STORAGE_DIR . '/imports/' . $stored)) { flash('Could not save the file on the server (check that storage/imports is writable).', 'err'); redirect('import'); }
    $parts = array_values(array_intersect((array)post('parts', []), array_keys(WorkbookImporter::IMPORT_PARTS)));
    $opts = (post('scope') === 'some' && $parts) ? json_encode(['only' => $parts]) : null;
    q('INSERT INTO import_batches (import_type, file_name, stored_file, created_by, options_json) VALUES (?,?,?,?,?)', [$type, substr(basename($f['name']), 0, 250), $stored, uid(), $opts]);
    $id = (int)db()->lastInsertId();
    try { stage_batch($id); }
    catch (Throwable $e) { q("UPDATE import_batches SET status='failed', summary_json=? WHERE id=?", [json_encode(['error' => $e->getMessage()]), $id]); flash('Could not read the file: ' . $e->getMessage(), 'err'); redirect('import'); }
    redirect('import', ['batch' => $id]);
}

$bid = (int)get('batch', 0);
$B = $bid ? row('SELECT * FROM import_batches WHERE id = ?', [$bid]) : null;

/* ---------- map unknown dropdown values ---------- */
if (is_post() && post('action') === 'map' && $B && $B['status'] === 'staged') {
    $n = 0;
    foreach ((array)post('map', []) as $i => $target) {
        $list = (string)($_POST['list'][$i] ?? ''); $value = trim((string)($_POST['value'][$i] ?? ''));
        if ($target === '' || $value === '' || !in_array($list, ['financial_year', 'region', 'programme', 'unit_config', 'donor_status', 'project_type'], true)) continue;
        if ($target === 'new') {
            q('INSERT IGNORE INTO lookups (list_name, value, sort_order) VALUES (?,?,999)', [$list, $value]);
            audit('lookup', (int)val('SELECT id FROM lookups WHERE list_name=? AND value=?', [$list, $value]), 'create', null, null, "$list: $value");
        } else {
            q('INSERT INTO lookup_aliases (list_name, alias, lookup_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE lookup_id = VALUES(lookup_id)', [$list, $value, (int)$target]);
            audit('lookup', (int)$target, 'update', 'alias', null, $value);
        }
        $n++;
    }
    stage_batch($bid);
    flash($n ? "$n value(s) mapped. The file was checked again." : 'Nothing was mapped.', $n ? 'ok' : 'warn');
    redirect('import', ['batch' => $bid]);
}
if (is_post() && post('action') === 'recheck' && $B && $B['status'] === 'staged') { stage_batch($bid); flash('File checked again.'); redirect('import', ['batch' => $bid]); }

/* ---------- commit ---------- */
if (is_post() && post('action') === 'commit' && $B && $B['status'] === 'staged') {
    $mode = in_array(post('mode'), ['first_load', 'fill_blanks', 'overwrite'], true) ? post('mode') : 'fill_blanks';
    try {
        $res = importer_for($B)->commit($bid, $mode);
        flash('Import finished.');
    } catch (Throwable $e) {
        flash('Nothing was imported: ' . $e->getMessage(), 'err');
    }
    redirect('import', ['batch' => $bid]);
}

/* ================= VIEW ================= */
ob_start();
if (!$B): ?>
<div class="steps"><div class="on">1 Upload</div><div>2 Detect</div><div>3 Validate</div><div>4 Review</div><div>5 Import</div><div>6 Reconcile</div></div>
<div class="grid2">
<form method="post" enctype="multipart/form-data" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <div class="fld" style="margin-bottom:12px"><label>What are you importing?</label>
    <select name="import_type" style="width:100%"><option value="workbook">Master workbook — all sections (New Projects, Solar, Maintenance, Opex, Budget)</option></select></div>
  <div class="fld" style="margin-bottom:14px"><label>Excel file (.xlsx, up to <?= min($maxMb, (int)$serverMb) ?> MB)</label><input type="file" name="file" accept=".xlsx" required style="width:100%;background:#fff"></div>
  <div class="fld" style="margin-bottom:14px"><label>What to import</label>
    <label style="display:block;font-weight:400"><input type="radio" name="scope" value="all" checked onclick="document.getElementById('parts').style.display='none'"> Everything in the workbook</label>
    <label style="display:block;font-weight:400"><input type="radio" name="scope" value="some" onclick="document.getElementById('parts').style.display='block'"> Only the parts I tick (other data in the ERP is not touched)</label>
    <div id="parts" style="display:none;margin:6px 0 0 18px">
    <?php foreach (WorkbookImporter::IMPORT_PARTS as $k => $l): ?><label style="display:block;font-weight:400"><input type="checkbox" name="parts[]" value="<?= h($k) ?>"> <?= h($l) ?></label><?php endforeach; ?>
    </div></div>
  <button class="btn">Upload and check</button>
  <p class="muted" style="font-size:11.5px;margin-bottom:0">Checking reads the file only. Nothing is saved until you press <b>Import</b> on the next screen.</p>
</form>
<div class="panel pad" style="font-size:12.5px">
  <b>How the check works</b>
  <ul style="padding-left:18px;margin:8px 0 0">
    <li>Columns are matched by their header names, so moved or inserted columns are fine.</li>
    <li>Formula columns (totals, per SFT, status, helpers) are skipped — the ERP calculates them.</li>
    <li><b>Errors</b> block the import; <b>warnings</b> can be accepted; <b>info</b> items were fixed automatically.</li>
    <li>Projects are matched on Unit ID + Build Year (or Name + Build Year when Unit ID is blank).</li>
    <li>After import, ERP totals are compared with the Excel's own totals for every project.</li>
    <li>A finished import can be undone from <a href="<?= h(url('imports')) ?>">Import History</a>.</li>
  </ul>
</div></div>
<?php if ($serverMb < 8): ?><div class="flash warn" style="margin-top:14px">This server only accepts uploads up to <?= round($serverMb, 1) ?> MB. If your workbook is larger, ask the host (or cPanel → Select PHP Version → Options) to raise upload_max_filesize and post_max_size to 24M.</div><?php endif; ?>
<?php
else:
    $S = json_decode((string)$B['summary_json'], true) ?: [];
    $parse = $S['parse'] ?? [];
    $issues = $S['issues'] ?? [];
    $done = $B['status'] === 'imported';
    $steps = ['1 Upload', '2 Detect', '3 Validate', '4 Review', '5 Import', '6 Reconcile'];
    $at = $done ? 6 : ($B['status'] === 'staged' ? 4 : 1);
    echo '<div class="steps">';
    foreach ($steps as $i => $s) echo '<div class="' . ($i + 1 < $at ? 'done' : ($i + 1 === $at ? 'on' : '')) . '">' . h($s) . ($i + 1 < $at ? ' ✓' : '') . '</div>';
    echo '</div>';
    if ($B['status'] === 'failed'): ?><div class="flash err"><?= h($S['error'] ?? 'This import failed.') ?></div><a class="btn" href="<?= h(url('import')) ?>">Upload again</a><?php
    elseif ($B['status'] === 'undone'): ?><div class="flash warn">This import was undone on <?= h($B['undone_at']) ?>.</div><?php
    else: ?>
<div class="kpis k6">
  <div class="kpi"><div class="label">File</div><div style="font-size:12.5px;margin-top:6px;word-break:break-all"><?= h($B['file_name']) ?></div><div class="foot">sheet "<?= h($parse['sheet'] ?? '') ?>", headers on row <?= (int)($parse['header_row'] ?? 0) ?></div></div>
  <?php $bo = json_decode((string)($B['options_json'] ?? ''), true); if (!empty($bo['only'])): ?></div><div class="flash warn" style="margin:10px 0">Only these parts are imported: <b><?= h(implode(' · ', array_map(fn($k) => WorkbookImporter::IMPORT_PARTS[$k] ?? $k, $bo['only']))) ?></b>. Everything else in the ERP stays as it is.</div><div class="kpis k6"><?php endif; ?>
  <?php if ($B['import_type'] === 'workbook'): ?>
  <div class="kpi t2"><div class="label">Projects</div><div class="big"><?= (int)($parse['projects'] ?? 0) ?></div></div>
  <div class="kpi t2"><div class="label">Bills with data</div><div class="big"><?= (int)($parse['bills'] ?? 0) ?></div><div class="foot"><?= h(implode(' · ', array_map(fn($k, $v) => bill_types()[$k]['label'] . ' ' . $v, array_keys($parse['bills_by_type'] ?? []), $parse['bills_by_type'] ?? []))) ?></div></div>
  <div class="kpi t2"><div class="label">Mobilization / Solar advances</div><div class="big"><?= (int)($parse['advances'] ?? 0) ?></div></div>
  </div><div class="kpis k5" style="margin-top:10px"><?php $v2 = $parse['v2'] ?? []; ?>
  <div class="kpi t3"><div class="label">Budget heads</div><div class="big"><?= (int)($v2['budget_heads'] ?? 0) ?></div></div>
  <div class="kpi t3"><div class="label">R&amp;M projects · bills · Solar Only</div><div class="big" style="font-size:18px"><?= (int)($v2['maint_projects'] ?? 0) ?> · <?= (int)($v2['maint_bills'] ?? 0) ?> · <?= (int)($v2['solar_only'] ?? 0) ?></div><div class="foot">Campus list: <?= (int)($v2['campuses'] ?? 0) ?> units</div></div>
  <div class="kpi t4"><div class="label">Opex staff · claims · advances</div><div class="big" style="font-size:18px"><?= (int)($v2['opex_staff'] ?? 0) ?> · <?= (int)($v2['opex_claims'] ?? 0) ?> · <?= (int)($v2['opex_advances'] ?? 0) ?></div></div>
  <?php else: ?><div class="kpi t2"><div class="label">Accrual lines</div><div class="big"><?= (int)($parse['accrual_lines'] ?? 0) ?></div></div><?php endif; ?>
  <div class="kpi <?= ($parse['issues']['error'] ?? 0) ? 't5' : 't4' ?>"><div class="label">Errors / warnings / info</div><div class="big"><?= (int)($parse['issues']['error'] ?? 0) ?> / <?= (int)($parse['issues']['warning'] ?? 0) ?> / <?= (int)($parse['issues']['info'] ?? 0) ?></div></div>
  <div class="kpi"><div class="label">Columns</div><div style="font-size:12px;margin-top:6px"><?php foreach (($parse['columns'] ?? []) as $k => $v) echo h($k) . ' ' . (int)$v . '<br>'; ?></div></div>
</div>

<?php if ($done):
    $R = (json_decode((string)$B['summary_json'], true)['result'] ?? []);
    $rec = $R['reconcile'] ?? null; unset($R['reconcile']); ?>
  <div class="section-title">Result — imported <?= h($B['imported_at']) ?> (mode: <?= h(str_replace('_', ' ', $B['mode'])) ?>)</div>
  <div class="panel scrollx"><table class="ledger"><tbody><?php foreach ($R as $k => $v) echo '<tr><td>' . h(ucfirst(str_replace('_', ' ', $k))) . '</td><td class="num">' . (is_float($v) ? rs($v) : (int)$v) . '</td></tr>'; ?></tbody></table></div>
  <?php if ($rec): ?>
  <div class="section-title">Reconciliation — ERP totals vs Excel totals</div>
  <?php if (!$rec['differences']): ?><div class="flash ok">All <?= (int)$rec['checked'] ?> totals (Donor, Budget, Award, Actual for every project) match the Excel exactly.</div>
  <?php else: ?><div class="flash warn"><?= count($rec['differences']) ?> of <?= (int)$rec['checked'] ?> totals differ by more than Rs 1.</div>
  <div class="panel scrollx"><table class="ledger"><thead><tr><th>Row</th><th>Project</th><th>Total</th><th class="num">Excel</th><th class="num">ERP</th><th class="num">Difference</th></tr></thead><tbody>
  <?php foreach ($rec['differences'] as $d): ?><tr><td class="mono"><?= (int)$d['row'] ?></td><td><?= h($d['project']) ?></td><td><?= h($d['total']) ?></td><td class="num"><?= rs($d['excel']) ?></td><td class="num"><?= rs($d['erp']) ?></td><td class="num err"><?= rs($d['diff']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; endif; ?>
  <div class="actions" style="margin-top:14px"><a class="btn" href="<?= h(url('dashboard')) ?>">Go to dashboard</a><a class="btn ghost" href="<?= h(url('imports')) ?>">Import history (undo)</a></div>

<?php else:
    $errors = array_filter($issues, fn($i) => $i['level'] === 'error');
    $existing = (int)val('SELECT COUNT(*) FROM projects');
    $unknown = $S['unknown'] ?? []; ?>
  <?php if ($unknown): ?>
  <div class="section-title">Values not in your dropdown lists — choose what each one means</div>
  <form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="map">
    <table class="ledger"><thead><tr><th>List</th><th>Value in Excel</th><th>Treat as</th></tr></thead><tbody>
    <?php foreach ($unknown as $i => $u): ?><tr><td><?= h(ucwords(str_replace('_', ' ', $u['list']))) ?></td><td class="mono"><?= h($u['value']) ?>
      <input type="hidden" name="list[<?= $i ?>]" value="<?= h($u['list']) ?>"><input type="hidden" name="value[<?= $i ?>]" value="<?= h($u['value']) ?>"></td>
      <td><select name="map[<?= $i ?>]" class="search"><option value="">— choose —</option><option value="new">Add "<?= h($u['value']) ?>" as a new value</option>
      <?php foreach (lookups($u['list']) as $lid => $lv) echo '<option value="' . $lid . '">Same as: ' . h($lv) . '</option>'; ?></select></td></tr><?php endforeach; ?>
    </tbody></table>
    <div class="actions" style="margin-top:10px"><button class="btn">Save and check again</button></div>
  </form>
  <?php endif; ?>

  <div class="section-title">Issues found <span class="muted" style="font-weight:400;font-size:11px">errors first</span></div>
  <?php if (!$issues): ?><div class="flash ok">No issues — the file is clean.</div><?php else: ?>
  <div class="panel scrollx" style="max-height:420px;overflow-y:auto"><table class="ledger"><thead><tr><th>Level</th><th>Cell</th><th>Column</th><th>Value</th><th>What it means</th></tr></thead><tbody>
  <?php usort($issues, fn($a, $b) => array_search($a['level'], ['error', 'warning', 'info']) <=> array_search($b['level'], ['error', 'warning', 'info']));
  foreach (array_slice($issues, 0, 500) as $i): ?>
    <tr><td><span class="stamp stamp-<?= ['error' => 'brick', 'warning' => 'amber', 'info' => 'ink'][$i['level']] ?>"><?= h(strtoupper($i['level'])) ?></span></td>
    <td class="mono" style="font-size:11.5px"><?= h($i['cell']) ?></td><td style="font-size:12px"><?= h($i['field']) ?></td><td class="mono" style="font-size:11.5px"><?= h(mb_strimwidth((string)$i['value'], 0, 50, '…')) ?></td><td style="font-size:12px"><?= h($i['msg']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if (count($issues) > 500) echo '<div class="muted">Showing the first 500 of ' . count($issues) . '.</div>'; endif; ?>

  <details style="margin-top:14px"><summary style="cursor:pointer;font-weight:600;font-size:13px">Column detection (<?= count($S['columns'] ?? []) ?> columns)</summary>
  <div class="panel scrollx" style="max-height:360px;overflow-y:auto;margin-top:8px"><table class="ledger"><thead><tr><th>Col</th><th>Header in Excel</th><th>Result</th><th>Goes to</th></tr></thead><tbody>
  <?php foreach (($S['columns'] ?? []) as $c): ?><tr><td class="mono"><?= h($c['col']) ?></td><td><?= h($c['header']) ?></td>
    <td><span class="stamp stamp-<?= ['matched' => 'moss', 'ignored' => 'ink', 'reconcile' => 'teal', 'unknown' => 'amber'][$c['status']] ?? 'ink' ?>"><?= h($c['status']) ?></span></td><td class="mono" style="font-size:11.5px"><?= h($c['to']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></details>

  <div class="section-title">Import</div>
  <form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="commit">
    <div class="fld" style="max-width:520px;margin-bottom:12px"><label>Mode</label><select name="mode" style="width:100%">
      <?php if ($B['import_type'] === 'workbook'): ?><option value="first_load"<?= $existing ? ' disabled' : ' selected' ?>>First load — database is empty<?= $existing ? " (not available: $existing projects exist)" : '' ?></option><?php endif; ?>
      <option value="fill_blanks"<?= ($existing && $B['import_type'] === 'workbook') ? ' selected' : '' ?>>Update — fill only fields that are blank in the ERP</option>
      <option value="overwrite"<?= $B['import_type'] === 'accrual' ? ' selected' : '' ?>>Update — overwrite ERP values with the Excel values</option>
    </select></div>
    <?php if ($errors): ?><div class="flash err"><?= count($errors) ?> error(s) must be fixed first — correct them in Excel and upload again<?= $unknown ? ', or map the list values above' : '' ?>.</div><?php endif; ?>
    <div class="actions"><button class="btn" <?= $errors ? 'disabled' : '' ?> data-confirm="Import now? Everything is written in one step and can be undone from Import History.">Import</button>
      <button class="btn ghost" name="action" value="recheck" formnovalidate>Check again</button>
      <a class="btn ghost" href="<?= h(url('import')) ?>">Upload a different file</a></div>
  </form>
<?php endif; endif; endif;
render_page('Import from Excel', ob_get_clean(), 'Load the master Excel — all four sections in one import');
