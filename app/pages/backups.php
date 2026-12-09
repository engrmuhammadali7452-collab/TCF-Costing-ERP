<?php
/** Backups — create, download, restore, delete. Admin only. */
require_role('admin');
if (is_post()) {
    $a = post('action');
    try {
        if ($a === 'create') { $n = Backup::create(db(), 'manual'); audit('settings', 0, 'create', 'backup', null, $n); flash("Backup created: $n"); }
        if ($a === 'delete' && ($f = Backup::path((string)post('name')))) { unlink($f); audit('settings', 0, 'delete', 'backup', basename($f), null); flash('Backup deleted.'); }
        if ($a === 'restore' && ($f = Backup::path((string)post('name')))) {
            if (post('confirm') !== 'RESTORE') { flash('Type RESTORE in capitals to confirm.', 'err'); redirect('backups'); }
            $safety = Backup::create(db(), 'beforerestore');
            $me = user();
            $n = Backup::restore(db(), $f);
            // make sure the person restoring can still sign in afterwards
            if (!val('SELECT COUNT(*) FROM users WHERE id = ? AND role = "admin" AND is_active = 1', [$me['id']])) session_destroy();
            Migrator::run(db());
            audit('settings', 0, 'update', 'restore', $safety, basename($f));
            flash("Restored " . basename($f) . " ($n statements). A safety copy of the previous data was saved as $safety.");
        }
    } catch (Throwable $e) { flash('Failed: ' . $e->getMessage(), 'err'); }
    redirect('backups');
}
if (get('download') && ($f = Backup::path((string)get('download')))) {
    audit('settings', 0, 'login', 'backup_download', null, basename($f));
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($f) . '"');
    header('Content-Length: ' . filesize($f));
    readfile($f); exit;
}
$L = Backup::list();
$last = $L[0]['time'] ?? null;
ob_start(); ?>
<div class="kpis k3">
  <div class="kpi <?= $last && $last > time() - 8 * 86400 ? 't4' : 't5' ?>"><div class="label">Latest backup</div><div class="big" style="font-size:18px"><?= $last ? date('d-M-Y H:i', $last) : 'None yet' ?></div><div class="foot"><?= $last ? floor((time() - $last) / 86400) . ' day(s) ago' : 'Create one now' ?></div></div>
  <div class="kpi"><div class="label">Backups stored</div><div class="big"><?= count($L) ?></div><div class="foot"><?= number_format(array_sum(array_column($L, 'size')) / 1048576, 1) ?> MB in storage/backups</div></div>
  <div class="kpi t2"><div class="label">Automatic backups</div><div style="font-size:12px;margin-top:6px">Daily via cron — see the installation guide (section "Backups"). Keeps the newest <?= (int)setting('backup_keep', 14) ?>.</div></div>
</div>
<form method="post" class="actions" style="margin:16px 0"><?= csrf_field() ?><input type="hidden" name="action" value="create"><button class="btn">Create backup now</button>
<span class="muted" style="font-size:12px">Download backups regularly and keep a copy off the server (email, Google Drive, USB).</span></form>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>File</th><th>Created</th><th class="num">Size</th><th></th></tr></thead><tbody>
<?php foreach ($L as $b): ?><tr><td class="mono" style="font-size:12px"><?= h($b['name']) ?></td><td><?= date('d-M-Y H:i', $b['time']) ?></td><td class="num"><?= number_format($b['size'] / 1024, 0) ?> KB</td>
<td class="actions"><a class="btn sm ghost" href="<?= h(url('backups', ['download' => $b['name']])) ?>">Download</a>
<form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="name" value="<?= h($b['name']) ?>"><input class="search" name="confirm" placeholder="type RESTORE" style="width:110px"><button class="btn sm danger" data-confirm="Replace ALL current data with this backup? A safety backup of the current data is taken first.">Restore</button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?= h($b['name']) ?>"><button class="btn sm ghost" data-confirm="Delete this backup file?">Delete</button></form></td></tr><?php endforeach; ?>
<?php if (!$L): ?><tr><td colspan="4" class="muted">No backups yet.</td></tr><?php endif; ?></tbody></table></div>
<?php render_page('Backups', ob_get_clean(), 'Database backups — create, download, restore');
