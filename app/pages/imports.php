<?php
/** Import history + undo. Admin only. */
require_role('admin');
if (is_post() && post('action') === 'undo') {
    try { $n = WorkbookImporter::undo((int)post('batch')); flash("Import #" . (int)post('batch') . " undone ($n changes reversed)."); }
    catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('imports');
}
$B = rows('SELECT b.*, u.full_name FROM import_batches b LEFT JOIN users u ON u.id = b.created_by ORDER BY b.id DESC LIMIT 200');
$latest = val("SELECT MAX(id) FROM import_batches WHERE status = 'imported'");
ob_start(); ?>
<div class="actions" style="margin-bottom:12px"><a class="btn" href="<?= h(url('import')) ?>">New import</a></div>
<div class="panel scrollx"><table class="ledger"><thead><tr><th>#</th><th>When</th><th>By</th><th>Type</th><th>File</th><th>Mode</th><th>Status</th><th>Result</th><th></th></tr></thead><tbody>
<?php foreach ($B as $b): $S = json_decode((string)$b['summary_json'], true) ?: []; $R = $S['result'] ?? []; ?>
<tr><td class="mono"><a href="<?= h(url('import', ['batch' => $b['id']])) ?>"><?= (int)$b['id'] ?></a></td><td class="mono" style="font-size:11px"><?= h($b['imported_at'] ?: $b['created_at']) ?></td><td><?= h($b['full_name']) ?></td>
<td><?= h($b['import_type']) ?></td><td style="font-size:12px"><?= h($b['file_name']) ?></td><td><?= h(str_replace('_', ' ', $b['mode'])) ?></td>
<td><span class="stamp stamp-<?= ['imported' => 'moss', 'staged' => 'amber', 'undone' => 'ink', 'failed' => 'brick'][$b['status']] ?>"><?= h(strtoupper($b['status'])) ?></span></td>
<td style="font-size:11.5px"><?php if ($R) { $parts = []; foreach (['projects_created' => 'projects +', 'projects_updated' => 'projects updated', 'bills_created' => 'bills +', 'bills_updated' => 'bills updated', 'accrual_lines' => 'accrual', 'fields_changed' => 'fields'] as $k => $l) if (!empty($R[$k])) $parts[] = $l . ' ' . (int)$R[$k]; echo h(implode(' · ', $parts) ?: 'no changes'); } ?></td>
<td><?php if ((int)$b['id'] === (int)$latest): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="undo"><input type="hidden" name="batch" value="<?= (int)$b['id'] ?>"><button class="btn sm danger" data-confirm="Undo import #<?= (int)$b['id'] ?>? Every record it created is removed and every value it changed is restored.">Undo</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$B): ?><tr><td colspan="9" class="muted">No imports yet.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="muted" style="font-size:11.5px">Only the most recent completed import can be undone; undo newer imports first to go further back.</p>
<?php render_page('Import History', ob_get_clean(), 'Every Excel import, with one-click undo of the latest');
