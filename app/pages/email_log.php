<?php
/** Payment emails — settings, test, log and resend. */
require_role('admin');
$keys = ['email_enabled', 'email_start_date', 'email_from', 'email_from_name', 'email_cc', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_secure', 'app_url'];
if (is_post() && post('action') === 'settings') {
    foreach ($keys as $k) { if ($k === 'smtp_pass' && post($k) === '') continue; $v = trim((string)post($k));
        q('INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$k, $v]); }
    audit('settings', 0, 'update', 'email', null, 'email settings'); flash('Email settings saved.'); redirect('email_log');
}
if (is_post() && post('action') === 'test') {
    $to = trim((string)post('to')); $err = null;
    $ok = filter_var($to, FILTER_VALIDATE_EMAIL) && smtp_send($to, [], 'TCF ERP — test email', '<p>This is a test email from TCF Cost &amp; Accounts Control. If you can read this, payment emails will work.</p>', $err);
    flash($ok ? "Test email sent to $to." : 'Test failed: ' . ($err ?: 'enter a valid address'), $ok ? 'ok' : 'err'); redirect('email_log');
}
if (is_post() && post('action') === 'resend') {
    $l = row('SELECT * FROM email_log WHERE id = ?', [(int)post('id')]);
    if ($l) { $m = payment_notify($l['entity'], (int)$l['entity_id'], true); flash($m ?: 'Nothing to send (amount or payment date missing).', $m && strpos($m, 'sent to') !== false ? 'ok' : 'warn'); }
    redirect('email_log');
}
$st = (string)get('status', '');
$Lg = rows('SELECT * FROM email_log' . ($st !== '' ? ' WHERE status = ?' : '') . ' ORDER BY id DESC LIMIT 300', $st !== '' ? [$st] : []);
$S = []; foreach ($keys as $k) $S[$k] = (string)setting($k, '');
$cnt = []; foreach (rows('SELECT status, COUNT(*) n FROM email_log GROUP BY status') as $r) $cnt[$r['status']] = (int)$r['n'];
ob_start(); ?>
<?= kpis([['Sent', (string)($cnt['sent'] ?? 0)], ['Failed', (string)($cnt['failed'] ?? 0), 't5'], ['No email address', (string)($cnt['no_email'] ?? 0), 't3']]) ?>
<form class="rep-form no-print" method="get" style="margin-top:12px"><input type="hidden" name="p" value="email_log"><?= sel('status', ['sent' => 'Sent', 'failed' => 'Failed', 'no_email' => 'No email address'], $st, 'Show') ?><div><button class="btn sm">Apply</button></div></form>
<?= ledger([['When', 'created_at'], ['To', fn($l) => h($l['to_name']) . ($l['to_email'] ? '<div class="muted" style="font-size:11px">' . h($l['to_email']) . '</div>' : ''), 'html'], ['Subject', 'subject'],
    ['Status', fn($l) => '<span class="chip ' . ($l['status'] === 'sent' ? 'ok' : ($l['status'] === 'failed' ? 'bad' : 'warn')) . '">' . h($l['status'] === 'no_email' ? 'no email' : $l['status']) . '</span>' . ($l['error'] ? '<div class="muted" style="font-size:11px">' . h($l['error']) . '</div>' : ''), 'html'],
    ['', fn($l) => '<form method="post" style="margin:0">' . csrf_field() . '<input type="hidden" name="action" value="resend"><input type="hidden" name="id" value="' . (int)$l['id'] . '"><button class="btn sm ghost">Resend</button></form>', 'html']], $Lg, 'No payment emails yet.', false) ?>
<form method="post" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="action" value="settings"><fieldset><legend>Email settings</legend><div class="form-grid g4">
<div class="fld"><label>Send payment emails</label><select name="email_enabled"><option value="1">Yes</option><option value="0"<?= $S['email_enabled'] === '0' ? ' selected' : '' ?>>No (switched off)</option></select></div>
<div class="fld"><label>Only for payments on / after</label><input type="date" name="email_start_date" value="<?= h($S['email_start_date']) ?>"></div>
<div class="fld"><label>Sending address (From)</label><input type="email" name="email_from" value="<?= h($S['email_from']) ?>" placeholder="payments@tcfengineering.org"></div>
<div class="fld"><label>Sender name</label><input type="text" name="email_from_name" value="<?= h($S['email_from_name']) ?>"></div>
<div class="fld"><label>CC (TCF copy, comma separated)</label><input type="text" name="email_cc" value="<?= h($S['email_cc']) ?>"></div>
<div class="fld"><label>SMTP server</label><input type="text" name="smtp_host" value="<?= h($S['smtp_host']) ?>" placeholder="mail.tcfengineering.org"></div>
<div class="fld"><label>SMTP port</label><input type="text" name="smtp_port" value="<?= h($S['smtp_port']) ?>"></div>
<div class="fld"><label>Security</label><select name="smtp_secure"><?php foreach (['ssl' => 'SSL (port 465)', 'tls' => 'TLS (port 587)', 'none' => 'None'] as $k => $l): ?><option value="<?= $k ?>"<?= $S['smtp_secure'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
<div class="fld"><label>SMTP user</label><input type="text" name="smtp_user" value="<?= h($S['smtp_user']) ?>"></div>
<div class="fld"><label>SMTP password <?= $S['smtp_pass'] !== '' ? '(saved — leave blank to keep)' : '' ?></label><input type="password" name="smtp_pass" value="" autocomplete="new-password"></div>
<div class="fld"><label>ERP web address (for password reset links)</label><input type="url" name="app_url" value="<?= h($S['app_url']) ?>" placeholder="https://tcfengineering.org/erp"></div>
</div><div class="actions" style="margin-top:12px"><button class="btn">Save settings</button></div></fieldset></form>
<form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="test"><fieldset><legend>Send a test email</legend><div class="form-grid g4"><div class="fld"><label>To</label><input type="email" name="to" placeholder="you@tcf.org.pk"></div></div>
<div class="actions" style="margin-top:10px"><button class="btn">Send test</button></div></fieldset></form>
<p class="muted" style="font-size:11.5px">An email goes automatically when a bill or claim is saved with <b>Amount Paid to Contractor</b> and a <b>Payment date</b> (on/after the date above) — once per payment. Importing Excel never sends emails.</p>
<?php render_page('Payment Emails', ob_get_clean(), 'Automatic emails to contractors / suppliers / staff when a payment is recorded');
