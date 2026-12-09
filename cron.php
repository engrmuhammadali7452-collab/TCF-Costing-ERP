<?php
/**
 * Scheduled tasks: daily database backup + clean-up, and (v2.65.9) the Finance overdue email at 09:30 on working days.
 * Run it EVERY 30 MINUTES (it does each job only once a day).
 *
 * cPanel / DirectAdmin cron (recommended): Minute "every 30" (0,30), all other fields "*"
 *     php /home/USER/public_html/erp/cron.php
 * If your host only allows URL cron jobs:
 *     wget -q -O /dev/null "https://your-domain/erp/cron.php?key=YOUR_CRON_KEY"
 * The cron key is in app/config.php and on the Settings page.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    $cfg = is_file(__DIR__ . '/app/config.php') ? require __DIR__ . '/app/config.php' : [];
    if (empty($cfg['cron_key']) || !hash_equals((string)$cfg['cron_key'], (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden'); }
}
require __DIR__ . '/app/bootstrap.php';
$log = STORAGE_DIR . '/logs/cron.log';
/* v2.65.9: safe to run every 30 minutes — the backup is made once a day, the Finance overdue email once on each working day after its time. */
$out = [];
try {
    $today = date('Ymd');
    $done = array_filter(Backup::list(), fn($b) => strpos($b['name'], 'tcf-erp_' . $today . '_') === 0 && strpos($b['name'], '_auto.') !== false);
    if (!$done) {
        $name = Backup::create(db(), 'auto');
        $pruned = Backup::prune((int)setting('backup_keep', 14));
        $out[] = "backup $name created, $pruned old backup(s) removed";
        // clean temporary files older than 1 day
        foreach (glob(STORAGE_DIR . '/tmp/*') ?: [] as $t) if (is_file($t) && filemtime($t) < time() - 86400) @unlink($t);
    }
} catch (Throwable $e) {
    $out[] = 'backup ERROR ' . $e->getMessage();
}
try {
    if ($m = sla_cron_alert()) $out[] = $m;
} catch (Throwable $e) {
    $out[] = 'finance alert ERROR ' . $e->getMessage();
}
$msg = $out ? date('c') . ' ' . implode(' | ', $out) . "\n" : '';
if ($msg !== '') file_put_contents($log, $msg, FILE_APPEND);
@touch(STORAGE_DIR . '/logs/cron.log');   // "last cron activity" on the Billing Alerts page
echo $msg;
