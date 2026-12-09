<?php
/** Billing alerts & holidays (v2.65.9) — Admin only. Holiday list (working days), Finance overdue email (To / CC / time / test), history of emails and urgent marks.
 *  Nothing here changes a bill. */
require_role('admin');
if (!sla_ready()) { render_page('Billing Alerts & Holidays', '<div class="flash warn">Run the database update first: <a href="' . h(url('settings')) . '">Settings → Database updates → Run updates</a>.</div>'); return; }
$set = fn(string $k, string $v) => q('INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$k, $v]);
if (is_post()) {
    $a = (string)post('action');
    if ($a === 'save_alert') {
        $to = implode(', ', sla_emails((string)post('alert_to'))); $cc = implode(', ', sla_emails((string)post('alert_cc')));
        $t = trim((string)post('alert_time')); if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $t)) $t = '09:30';
        $n = max(1, min(30, (int)post('sla_normal_days'))); $u = max(1, min($n, (int)post('sla_urgent_days')));
        foreach (['alert_enabled' => post('alert_enabled') ? '1' : '0', 'alert_time' => str_pad($t, 5, '0', STR_PAD_LEFT), 'alert_to' => mb_substr($to, 0, 255), 'alert_cc' => mb_substr($cc, 0, 255),
                  'sla_normal_days' => (string)$n, 'sla_urgent_days' => (string)$u] as $k => $v) { $old = setting($k); if ((string)$old !== $v) { $set($k, $v); audit('settings', 0, 'update', $k, $old, $v); } }
        flash('Alert settings saved.'); redirect('sla_settings');
    }
    if ($a === 'hol_add') {
        $d = (string)post('hdate'); $nm = trim((string)post('hname'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $nm === '') flash('Enter a date and a name.', 'err');
        elseif (val('SELECT 1 FROM holidays WHERE hdate = ?', [$d])) flash(dmy($d) . ' is already on the list.', 'warn');
        else { q('INSERT INTO holidays (hdate, name, created_by) VALUES (?,?,?)', [$d, mb_substr($nm, 0, 120), uid()]); audit('settings', (int)db()->lastInsertId(), 'create', 'holiday', null, $d . ' ' . $nm); flash('Holiday added: ' . dmy($d) . ' — ' . $nm . '.'); }
        redirect('sla_settings', ['y' => substr($d, 0, 4)]);
    }
    if ($a === 'hol_del') {
        $hr = row('SELECT * FROM holidays WHERE id = ?', [(int)post('id')]);
        if ($hr) { q('DELETE FROM holidays WHERE id = ?', [$hr['id']]); audit('settings', (int)$hr['id'], 'delete', 'holiday', $hr['hdate'] . ' ' . $hr['name'], null); flash('Holiday removed: ' . dmy($hr['hdate']) . '.'); }
        redirect('sla_settings', ['y' => $hr ? substr((string)$hr['hdate'], 0, 4) : null]);
    }
    if ($a === 'send_test') { [$st, $m] = sla_send_alert('test', (string)post('test_to')); flash($m, $st === 'sent' ? 'ok' : 'err'); redirect('sla_settings'); }
    if ($a === 'send_now') { [$st, $m] = sla_send_alert('manual'); flash($m, $st === 'failed' ? 'err' : 'ok'); redirect('sla_settings'); }
}
$today = date('Y-m-d');
$OD = sla_overdue($today);
$years = array_map('intval', array_column(rows('SELECT DISTINCT YEAR(hdate) y FROM holidays ORDER BY y'), 'y'));
$y = (int)get('y', date('Y')); if (!in_array($y, $years, true) && $years) $years[] = $y; sort($years);
$H = rows('SELECT * FROM holidays WHERE YEAR(hdate) = ? ORDER BY hdate', [$y]);
$AL = rows('SELECT id, alert_date, kind, to_list, cc_list, n_normal, n_urgent, status, error, created_at FROM finance_alerts ORDER BY id DESC LIMIT 30');
$UM = rows("SELECT m.*, a.full_name byname, c.full_name clrname FROM urgent_marks m LEFT JOIN users a ON a.id = m.marked_by LEFT JOIN users c ON c.id = m.cleared_by ORDER BY m.id DESC LIMIT 50");
$lastCron = @filemtime(STORAGE_DIR . '/logs/cron.log');
$wdToday = sla_is_wd($today);
$sent = val("SELECT CONCAT(status, ' at ', DATE_FORMAT(created_at, '%H:%i')) FROM finance_alerts WHERE alert_date = ? AND kind = 'daily' ORDER BY id DESC LIMIT 1", [$today]);
global $CONFIG;
ob_start(); ?>
<div class="grid2">
<div>
<div class="section-title" style="margin-top:0">Finance overdue email</div>
<form method="post" class="panel pad"><?= csrf_field() ?><input type="hidden" name="action" value="save_alert">
  <p class="muted" style="margin-top:0;font-size:12px">Sent once on each working day after the time below, while bills are pending in Finance: aging summary of every bill in Finance, then the overdue bills (urgent over <?= sla_u() ?> working days, normal over <?= sla_n() ?>), then the rest.</p>
  <div style="margin:0 0 10px"><label style="display:inline-flex;gap:8px;align-items:center;font-size:13px;font-weight:600"><input type="checkbox" name="alert_enabled" value="1" style="width:auto;margin:0" <?= setting('alert_enabled', '1') === '1' ? 'checked' : '' ?>> Send the daily email</label></div>
  <div class="fld"><label>Time (Pakistan time)</label><input name="alert_time" value="<?= h(setting('alert_time', '09:30')) ?>" style="width:90px"></div>
  <div class="fld"><label>To (comma separated)</label><input name="alert_to" value="<?= h(setting('alert_to', '')) ?>" style="width:100%" placeholder="irfan@…, ammad@…"></div>
  <div class="fld"><label>CC (comma separated)</label><input name="alert_cc" value="<?= h(setting('alert_cc', '')) ?>" style="width:100%" placeholder="inam@…, abbas@…, your email"></div>
  <div style="display:flex;gap:14px;flex-wrap:wrap">
    <div class="fld"><label>Normal timeline (working days)</label><input type="number" min="1" max="30" name="sla_normal_days" value="<?= sla_n() ?>" style="width:90px"></div>
    <div class="fld"><label>Urgent timeline (working days)</label><input type="number" min="1" max="30" name="sla_urgent_days" value="<?= sla_u() ?>" style="width:90px"></div>
  </div>
  <button class="btn">Save</button>
</form>
<div class="panel pad" style="margin-top:10px;font-size:12.5px">
  <b>Today (<?= h(dmy($today)) ?>):</b> <?= count($OD['urgent']) ?> urgent and <?= count($OD['normal']) ?> normal bills overdue in Finance. <?= count($OD['all']) ?> bills in Finance in total. <?= $wdToday ? 'Working day.' : '<b>Not a working day</b> — no email today.' ?>
  Daily email today: <b><?= h($sent ?: 'not yet') ?></b>.
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px">
    <form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="send_test"><input name="test_to" type="email" required placeholder="your email" class="search" style="width:200px"><button class="btn sm ghost">Send test to me</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send_now"><button class="btn sm" data-confirm="Send today's overdue email now to the To and CC list?">Send now to To / CC</button></form>
  </div>
  <p class="muted" style="margin:8px 0 0;font-size:11.5px">The test goes only to the address you type (marked [TEST]). Emails use the same sending settings as the payment emails (Payment Emails → Email settings).</p>
</div>
<div class="section-title">Cron job (needed for the daily email)</div>
<div class="panel pad" style="font-size:12px">DirectAdmin → Cron Jobs: Minute <code>*/30</code>, Hour <code>*</code>, Day of Month <code>*</code>, Month <code>*</code>, Day of Week <code>*</code>. Command:<br>
<code class="mono" style="word-break:break-all">/usr/local/bin/php <?= h(APP_ROOT) ?>/cron.php &gt;/dev/null 2&gt;&amp;1</code><br>
It runs every 30 minutes: one backup a day, and the overdue email once after <?= h(setting('alert_time', '09:30')) ?> on working days.<br>
Last cron activity: <b><?= $lastCron ? h(date('d-M-Y H:i', $lastCron)) : 'never' ?></b></div>
<div class="section-title">Emails sent (last 30)</div>
<?= ledger([['Date', fn($r) => h(dmy($r['alert_date'])) . ' ' . h(substr((string)$r['created_at'], 11, 5)), 'html'], ['Type', 'kind'], ['Status', fn($r) => h($r['status']) . ($r['error'] ? '<br><span class="muted" style="font-size:11px">' . h($r['error']) . '</span>' : ''), 'html'],
            ['Urgent', 'n_urgent', 'num'], ['Normal', 'n_normal', 'num'], ['To / CC', fn($r) => h((string)$r['to_list']) . ($r['cc_list'] ? '<br><span class="muted" style="font-size:11px">CC ' . h($r['cc_list']) . '</span>' : ''), 'html']], $AL, 'No email yet.', false) ?>
</div>
<div>
<div class="section-title" style="margin-top:0">Public holidays (not counted as working days)</div>
<div class="panel pad">
  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px"><?php foreach ($years as $yy): ?><a class="btn sm<?= $yy === $y ? '' : ' ghost' ?>" href="<?= h(url('sla_settings', ['y' => $yy])) ?>"><?= $yy ?></a><?php endforeach; ?></div>
  <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px"><?= csrf_field() ?><input type="hidden" name="action" value="hol_add">
    <input type="date" name="hdate" required class="search"><input name="hname" required maxlength="120" placeholder="Name, e.g. Eid-ul-Fitr" class="search" style="width:220px"><button class="btn sm">Add holiday</button></form>
  <table class="ledger"><thead><tr><th>Date</th><th>Day</th><th>Holiday</th><th></th></tr></thead><tbody>
  <?php foreach ($H as $r): ?><tr><td><?= h(dmy($r['hdate'])) ?></td><td><?= h(date('D', strtotime($r['hdate']))) ?></td><td><?= h($r['name']) ?></td>
    <td><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="hol_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm ghost" data-confirm="Remove <?= h(dmy($r['hdate'])) ?> from the holiday list?">Remove</button></form></td></tr><?php endforeach; ?>
  <?php if (!$H): ?><tr><td colspan="4" class="muted">No holidays for <?= $y ?>.</td></tr><?php endif; ?>
  </tbody></table>
  <p class="muted" style="font-size:11.5px;margin:8px 0 0">Eid, Ashura and Eid Milad dates depend on the moon: add or correct them when the Cabinet Division notifies them. Saturday / Sunday holidays make no difference (already off).</p>
</div>
<div class="section-title">Urgent marks (last 50)</div>
<?php $EN = ['bill' => 'NC / Solar bill', 'solar_bill' => 'Solar (existing school) bill', 'maint_bill' => 'R&M bill', 'opex_claim' => 'OPEX claim']; ?>
<?= ledger([['Bill', fn($r) => h(($EN[$r['entity']] ?? $r['entity']) . ' #' . (int)$r['bill_id']) . ' · <a href="' . h(url('bill_dash', ['open' => $r['entity'] . ':' . $r['bill_id']])) . '">open</a>', 'html'], ['Marked', fn($r) => h(dmy($r['mark_date'])) . '<br><span class="muted" style="font-size:11px">' . h((string)$r['byname']) . '</span>', 'html'],
            ['Reason', 'reason'], ['Removed', fn($r) => $r['cleared_at'] ? h(dmy($r['cleared_at'])) . '<br><span class="muted" style="font-size:11px">' . h((string)$r['clrname']) . ' — ' . h((string)$r['clear_reason']) . '</span>' : '<b style="color:#B0281A">active</b>', 'html']], $UM, 'No bill has been marked urgent yet.', false) ?>
</div>
</div>
<?php render_page('Billing Alerts & Holidays', ob_get_clean(), 'Holidays for working days · daily Finance overdue email · urgent payment history');
