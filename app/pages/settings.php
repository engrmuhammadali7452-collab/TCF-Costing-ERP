<?php
/** Settings, system health, database updates. Admin only. */
require_role('admin');
global $CONFIG;
$rules = ['retention_percent' => '/^\d{1,2}(\.\d{1,2})?$/', 'stale_days' => '/^\d{1,4}$/', 'fallback_last_payment_date' => '/^\d{4}-\d{2}-\d{2}$/', 'current_fy' => '/^\d{4}-\d{2}$/',
    'weekend_days' => '/^((Mon|Tue|Wed|Thu|Fri|Sat|Sun)(,\s*)?)*$/', 'opening_cutoff_date' => '/^\d{4}-\d{2}-\d{2}$/', 'part2_start_month' => '/^\d{4}-\d{2}$/', 'part2_end_month' => '/^\d{4}-\d{2}$/',
    'max_upload_mb' => '/^\d{1,3}$/', 'currency_code' => '/^[A-Z]{3}$/', 'currency_symbol' => '/^.{1,6}$/u', 'backup_keep' => '/^\d{1,3}$/', 'force_https' => '/^[01]$/',
    'company_email' => '/^$|^[^@\s]+@[^@\s]+\.[^@\s]+$/'];
foreach (['st_rate_srb', 'st_rate_pra', 'st_wh_srb_reg', 'st_wh_srb_unreg', 'st_wh_pra_reg', 'st_wh_pra_unreg', 'st_wh_pra_company'] as $k_) $rules[$k_] = '/^\d{1,3}(\.\d{1,4})?$/';   // v2.65.0 sales tax %
$installDir = APP_ROOT . '/install';

if (is_post()) {
    $a = post('action', 'save');
    if ($a === 'migrate') {
        try { $log = Migrator::run(db()); if ($log) { erp_fill_missing(); recalc_maint_all(); } party_cleanup(); Backup::create(db(), 'afterupdate'); flash($log ? count($log) . ' update(s) applied: ' . implode(', ', array_column($log, 1)) : 'Database is already up to date.'); }
        catch (Throwable $e) { flash('Update failed: ' . $e->getMessage() . ' — restore the latest backup if anything looks wrong.', 'err'); }
        redirect('settings');
    }
    if ($a === 'remove_installer') {
        $del = function ($d) use (&$del) { foreach (array_diff(scandir($d) ?: [], ['.', '..']) as $f) { $p = "$d/$f"; is_dir($p) ? $del($p) : @unlink($p); } return @rmdir($d); };
        $ok = is_dir($installDir) && $del($installDir);
        audit('settings', 0, 'delete', 'install_folder', 'present', $ok ? 'removed' : 'failed');
        flash($ok ? 'Installer folder removed.' : 'Could not remove the install folder — delete it in File Manager.', $ok ? 'ok' : 'warn');
        redirect('settings');
    }
    $bad = [];
    $isHttpsNow = !empty($GLOBALS['https']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    foreach ((array)post('s', []) as $k => $v) {
        $old = row('SELECT * FROM settings WHERE setting_key = ?', [$k]); if (!$old) continue;
        $v = trim((string)$v);
        if ($k === 'force_https' && $v === '1' && !$isHttpsNow) { $bad[] = 'force_https (open this page over https:// first, so you cannot lock yourself out)'; continue; }
        if (isset($rules[$k]) && !preg_match($rules[$k], $v)) { $bad[] = $k; continue; }
        if ($v !== $old['setting_value']) { q('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$v, $k]); audit('settings', 0, 'update', $k, $old['setting_value'], $v); }
    }
    flash($bad ? 'Not saved: ' . implode(', ', $bad) : 'Settings saved.', $bad ? 'warn' : 'ok');
    redirect('settings');
}

$S = rows('SELECT * FROM settings ORDER BY FIELD(setting_key,"current_fy","currency_symbol","currency_code","company_email","company_phone","company_address","company_name") DESC, setting_key');
$pending = Migrator::pending(db());
$toMb = function ($v) { $v = trim((string)$v); $n = (float)$v; $u = strtolower(substr($v, -1)); return $u === 'g' ? $n * 1024 : ($u === 'm' ? $n : ($u === 'k' ? $n / 1024 : $n / 1048576)); };
$lastBackup = Backup::list()[0]['time'] ?? null;
$isHttps = !empty($GLOBALS['https']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$checks = [
    ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : (version_compare(PHP_VERSION, '8.0', '>=') ? 'warn' : 'bad'), '8.1 or newer recommended'],
    ['Database', (string)val('SELECT VERSION()'), 'ok', ''],
    ['Database updates', $pending ? count($pending) . ' pending' : 'up to date (v' . Migrator::currentVersion(db()) . ')', $pending ? 'bad' : 'ok', $pending ? 'Press "Run updates" below' : ''],
    ['HTTPS', $isHttps ? 'on' : 'off', $isHttps ? 'ok' : 'warn', $isHttps ? (setting('force_https') === '1' ? 'forced' : 'set force_https = 1 to force it') : "Install a free SSL certificate (AutoSSL / Let's Encrypt)"],
    ['Installer folder', is_dir($installDir) ? 'present (locked)' : 'removed', is_dir($installDir) ? 'warn' : 'ok', is_dir($installDir) ? 'Remove it with the button below' : ''],
    ['Debug mode', !empty($CONFIG['debug']) ? 'ON' : 'off', !empty($CONFIG['debug']) ? 'bad' : 'ok', !empty($CONFIG['debug']) ? "Set 'debug' => false in app/config.php" : ''],
    ['Upload limit', ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size'), min($toMb(ini_get('upload_max_filesize')), $toMb(ini_get('post_max_size'))) >= 16 ? 'ok' : 'warn', 'Your workbook is about 7 MB; 24M recommended'],
    ['Memory limit', ini_get('memory_limit'), ($toMb(ini_get('memory_limit')) >= 128 || ini_get('memory_limit') === '-1') ? 'ok' : 'warn', '128M or more'],
    ['Storage folders writable', is_writable(STORAGE_DIR . '/backups') && is_writable(STORAGE_DIR . '/imports') && is_writable(STORAGE_DIR . '/logs') ? 'yes' : 'no', is_writable(STORAGE_DIR . '/backups') ? 'ok' : 'bad', 'storage and its sub-folders must be 755'],
    ['Latest backup', $lastBackup ? date('d-M-Y H:i', $lastBackup) : 'none', $lastBackup && $lastBackup > time() - 8 * 86400 ? 'ok' : 'warn', 'Set up the daily cron job'],
    ['Config file writable by web', is_writable(APP_DIR . '/config.php') ? 'yes' : 'no', is_writable(APP_DIR . '/config.php') ? 'warn' : 'ok', 'Optional hardening: set app/config.php to 440'],
    ['PHP extensions', implode(', ', array_filter(['pdo_mysql', 'zip', 'xmlreader', 'zlib', 'mbstring'], 'extension_loaded')), extension_loaded('zlib') ? 'ok' : 'warn', extension_loaded('zlib') ? '' : 'zlib missing: backups are saved uncompressed'],
];
ob_start(); ?>
<div class="grid2">
<div>
<div class="section-title" style="margin-top:0">System health</div>
<div class="panel scrollx"><table class="ledger"><tbody>
<?php foreach ($checks as [$l, $v, $st, $hint]): ?><tr><td><?= h($l) ?></td><td class="mono" style="font-size:12px"><?= h($v) ?></td>
<td><span class="stamp stamp-<?= ['ok' => 'moss', 'warn' => 'amber', 'bad' => 'brick'][$st] ?>"><?= ['ok' => 'OK', 'warn' => 'CHECK', 'bad' => 'FIX'][$st] ?></span></td><td style="font-size:11.5px" class="muted"><?= $st === 'ok' ? '' : h($hint) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="section-title">Database updates</div>
<div class="panel pad">
  <?php if ($pending): ?><p style="margin-top:0">These updates came with the new program files and are not applied yet: <b><?= h(implode(', ', array_map('basename', $pending))) ?></b>. A backup is created afterwards.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="migrate"><button class="btn" data-confirm="Apply database updates now? Download a backup first if you have not.">Run updates</button></form>
  <?php else: ?><span class="stamp stamp-moss">UP TO DATE</span> <span class="muted">Database version <?= h(Migrator::currentVersion(db())) ?> · program v<?= APP_VERSION ?></span><?php endif; ?>
</div>
<?php if (is_dir($installDir)): ?>
<div class="section-title">Installer</div>
<div class="panel pad"><p style="margin-top:0">The installer is locked, but removing its folder is the safest option.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove_installer"><button class="btn danger" data-confirm="Delete the /install folder from the server?">Remove installer folder</button></form></div>
<?php endif; ?>
<div class="section-title">Scheduled backup (cron)</div>
<div class="panel pad" style="font-size:12px">Command (cPanel / DirectAdmin → Cron Jobs, <b>every 30 minutes</b>: Minute */30, all other boxes *). It makes one backup a day and sends the Finance overdue email once on working days:<br>
<code class="mono" style="word-break:break-all">/usr/local/bin/php <?= h(APP_ROOT) ?>/cron.php &gt;/dev/null 2&gt;&amp;1</code><br><br>URL version (only if your host has no command cron):<br>
<code class="mono" style="word-break:break-all"><?= h(($isHttps ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'your-domain') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/')) ?>/cron.php?key=<?= h($CONFIG['cron_key'] ?? '(missing in app/config.php)') ?></code></div>
</div>
<div>
<div class="section-title" style="margin-top:0">Settings</div>
<form method="post" class="panel scrollx"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<table class="ledger"><thead><tr><th>Setting</th><th>Value</th><th>What it does</th></tr></thead><tbody>
<?php foreach ($S as $s): ?><tr><td class="mono" style="font-size:11px"><?= h($s['setting_key']) ?></td><td><input class="search mono" name="s[<?= h($s['setting_key']) ?>]" value="<?= h($s['setting_value']) ?>" style="width:190px"></td><td style="font-size:11.5px"><?= h($s['description']) ?></td></tr><?php endforeach; ?>
</tbody></table><div class="pad"><button class="btn">Save settings</button></div></form>
</div></div>
<?php render_page('Settings', ob_get_clean(), 'System health, database updates and rules used across the system');
