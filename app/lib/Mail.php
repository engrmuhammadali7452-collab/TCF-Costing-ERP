<?php
/** Payment emails: one email per payment (Amount Paid + Payment date), CC to TCF, logged with resend. */
declare(strict_types=1);

function smtp_send(string $to, array $cc, string $subject, string $html, ?string &$err = null, array $to2 = []): bool
{
    // $to2 (v2.65.9): more 'To' addresses (Finance alert email). Payment emails do not use it.
    $toAll = array_values(array_unique(array_merge([$to], $to2)));
    $from = (string)setting('email_from', ''); $fromName = (string)setting('email_from_name', 'TCF Engineering');
    if ($from === '') { $err = 'Sending address not set (Email Settings).'; return false; }
    $encSub = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = ['From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>', 'Reply-To: ' . $from, 'MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
    if ($cc) $headers[] = 'Cc: ' . implode(', ', $cc);
    $body = chunk_split(base64_encode($html));
    $host = trim((string)setting('smtp_host', ''));
    if ($host === '') {
        $ok = @mail(implode(', ', $toAll), $encSub, $body, implode("\r\n", $headers), '-f' . $from);
        if (!$ok) $err = 'The server mail() function refused the message. Fill the SMTP settings.';
        return $ok;
    }
    $port = (int)setting('smtp_port', 465); $sec = (string)setting('smtp_secure', 'ssl');
    $fp = @stream_socket_client(($sec === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $en, $es, 20);
    if (!$fp) { $err = "Cannot connect to $host:$port ($es)"; return false; }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp) { $d = ''; while (($l = fgets($fp, 515)) !== false) { $d .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $d; };
    $cmd = function ($c, $ok) use ($fp, $read, &$err) { if ($c !== null) fwrite($fp, $c . "\r\n"); $r = $read(); if (!in_array((int)substr($r, 0, 3), (array)$ok, true)) { $err = trim($r) ?: 'No reply from server'; return false; } return true; };
    $me = gethostname() ?: 'localhost';
    if (!$cmd(null, 220) || !$cmd('EHLO ' . $me, 250)) { fclose($fp); return false; }
    if ($sec === 'tls') {
        if (!$cmd('STARTTLS', 220) || !stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) || !$cmd('EHLO ' . $me, 250)) { $err = $err ?: 'TLS failed'; fclose($fp); return false; }
    }
    $u = (string)setting('smtp_user', '');
    if ($u !== '' && (!$cmd('AUTH LOGIN', 334) || !$cmd(base64_encode($u), 334) || !$cmd(base64_encode((string)setting('smtp_pass', '')), 235))) { fclose($fp); return false; }
    if (!$cmd('MAIL FROM:<' . $from . '>', 250)) { fclose($fp); return false; }
    foreach (array_merge($toAll, $cc) as $r) if (!$cmd('RCPT TO:<' . $r . '>', [250, 251])) { fclose($fp); return false; }
    if (!$cmd('DATA', 354)) { fclose($fp); return false; }
    $msg = implode("\r\n", array_merge(['To: ' . implode(', ', $toAll), 'Subject: ' . $encSub, 'Date: ' . date('r')], $headers)) . "\r\n\r\n" . $body;
    $msg = preg_replace('/^\./m', '..', $msg);
    if (!$cmd($msg . "\r\n.", 250)) { fclose($fp); return false; }
    $cmd('QUIT', 221); fclose($fp); return true;
}

/** A name typed in any contractor / supplier / consultant box is added to the Contractor List, so it can be picked next time. */
function contractor_remember($name, string $ctype = 'Contractor'): void
{
    $name = function_exists('party_clean') ? party_clean($name) : trim((string)$name);
    if (isset(PARTY_FIX[$name])) $name = PARTY_FIX[$name];
    if ($name === '' || strlen($name) > 160) return;
    if (!val('SELECT 1 FROM contractors WHERE LOWER(TRIM(name)) = LOWER(?) LIMIT 1', [$name])) q('INSERT IGNORE INTO contractors (name, ctype) VALUES (?, ?)', [$name, $ctype]);
}

function contractor_email(?string $name): ?string
{
    $name = trim((string)$name);
    if ($name === '') return null;
    $e = val("SELECT email FROM contractors WHERE is_active = 1 AND LOWER(TRIM(name)) = LOWER(?) AND email <> '' LIMIT 1", [$name]);
    return $e ?: null;
}

/** Bill type as written in the email — no bill numbers (e.g. "Running Bill", not "RB 02"). */
function bill_word(string $type): string
{
    return ['running' => 'Running Bill', 'escalation' => 'Escalation Bill', 'final' => 'Final Bill', 'material' => 'Material Bill', 'ofm' => 'OFM Bill', 'consultancy' => 'Consultancy Bill',
            'retention' => 'Retention Bill', 'solar' => 'Solar Bill', 'solar_final' => 'Solar Final Bill', 'solar_maint' => 'Solar Maintenance Bill'][$type] ?? 'Bill';
}

/** Work out who gets paid and what the email says. */
function payment_info(string $entity, int $id): ?array
{
    if ($entity === 'bill') {
        $b = row('SELECT b.*, p.name AS pname, p.contractor_name, p.supplier_name AS p_supplier FROM bills b JOIN projects p ON p.id = b.project_id WHERE b.id = ?', [$id]);
        if (!$b) return null;
        $to = party_for((string)$b['bill_type'], proj_parties('np', (int)$b['project_id']), $b['supplier_name'])[1] ?: $b['contractor_name'];
        return ['to' => $to, 'email' => contractor_email($to), 'what' => bill_word((string)$b['bill_type']), 'where' => $b['pname'], 'ref' => $b['invoice_ref'], 'erp' => $b['erp_no'], 'date' => $b['payment_date'], 'amount' => $b['amount_paid']];
    }
    if ($entity === 'maint_bill') {
        $b = row('SELECT b.*, p.campus, p.contractor_name, p.supplier_name AS p_supplier FROM maint_bills b JOIN maint_projects p ON p.id = b.maint_project_id WHERE b.id = ?', [$id]);
        if (!$b) return null;
        $to = party_for((string)$b['bill_type'], proj_parties('rm', (int)$b['maint_project_id']), $b['supplier_name'])[1] ?: $b['contractor_name'];
        return ['to' => $to, 'email' => contractor_email($to), 'what' => bill_word((string)$b['bill_type']), 'where' => $b['campus'], 'ref' => $b['invoice_ref'], 'erp' => $b['erp_no'] ?? null, 'date' => $b['payment_date'], 'amount' => $b['amount_paid']];
    }
    if ($entity === 'solar_bill') {
        $b = row("SELECT b.*, p.name AS pname, COALESCE(NULLIF(TRIM(b.supplier_name),''), p.contractor_name) AS contractor_name FROM solar_project_bills b JOIN solar_projects p ON p.id = b.solar_project_id WHERE b.id = ?", [$id]);
        if (!$b) return null;
        return ['to' => $b['contractor_name'], 'email' => contractor_email($b['contractor_name']), 'what' => bill_word((string)$b['bill_type']), 'where' => $b['pname'], 'ref' => $b['invoice_ref'], 'erp' => $b['erp_no'] ?? null, 'date' => $b['payment_date'], 'amount' => $b['amount_paid']];
    }
    if ($entity === 'opex_claim') {
        $c = row('SELECT c.*, s.email AS semail FROM opex_claims c LEFT JOIN opex_staff s ON s.name = c.staff_name WHERE c.id = ?', [$id]);
        if (!$c) return null;
        return ['to' => $c['staff_name'], 'email' => $c['semail'] ?: null, 'what' => $c['head_name'] . ' claim — ' . date('F Y', strtotime($c['period_month'])) . ((($c['claim_type'] ?? '') === 'settle' && !empty($c['advance_id'])) ? ' (settlement of advance ' . ((string)val('SELECT adv_code FROM opex_advances WHERE id = ?', [(int)$c['advance_id']]) ?: '#' . (int)$c['advance_id']) . ')' : ''), 'where' => 'Departmental Opex', 'ref' => null, 'erp' => $c['erp_no'] ?? null, 'date' => $c['payment_date'], 'amount' => $c['amount_paid']];
    }
    return null;
}

/** Called after a bill / claim is saved. Sends once per payment; $force = resend. */
function payment_notify(string $entity, int $id, bool $force = false): ?string
{
    if (!$force && (string)setting('email_enabled', '1') !== '1') return null;
    $i = payment_info($entity, $id);
    if (!$i || $i['amount'] === null || $i['amount'] === '' || !$i['date']) return null;
    if (!$force && $i['date'] < (string)setting('email_start_date', '2026-10-01')) return null;
    $key = $entity . ':' . $id . ':' . $i['date'] . ':' . number_format((float)$i['amount'], 2, '.', '');
    if (!$force && val("SELECT 1 FROM email_log WHERE pay_key = ? AND status = 'sent'", [$key])) return null;
    $subject = 'Payment released — ' . $i['what'] . ' — ' . $i['where'];
    $amt = 'Rs ' . number_format((float)$i['amount']);
    $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#26302B">'
        . '<div style="border-bottom:3px solid #088C45;padding-bottom:6px;margin-bottom:14px;color:#1D6D52;font-weight:bold">The Citizens Foundation — Engineering Department</div>'
        . '<p>Dear ' . h($i['to']) . ',</p><p>This is to inform you that TCF has transferred <b>' . $amt . '</b> on <b>' . h(dmy($i['date'])) . '</b> against the following:</p>'
        . '<table style="border-collapse:collapse;font-size:13px">'
        . '<tr><td style="padding:4px 12px 4px 0;color:#5B6472">Project / Campus</td><td><b>' . h($i['where']) . '</b></td></tr>'
        . '<tr><td style="padding:4px 12px 4px 0;color:#5B6472">Bill</td><td><b>' . h($i['what']) . '</b></td></tr>'
        . ($i['ref'] ? '<tr><td style="padding:4px 12px 4px 0;color:#5B6472">Invoice Ref</td><td>' . h($i['ref']) . '</td></tr>' : '')
        . (!empty($i['erp']) ? '<tr><td style="padding:4px 12px 4px 0;color:#5B6472">Engineering Ref Code</td><td>' . h($i['erp']) . '</td></tr>' : '')
        . '<tr><td style="padding:4px 12px 4px 0;color:#5B6472">Payment date</td><td>' . h(dmy($i['date'])) . '</td></tr>'
        . '<tr><td style="padding:4px 12px 4px 0;color:#5B6472">Amount paid</td><td><b>' . $amt . '</b></td></tr></table>'
        . '<p style="margin-top:14px"><b>Please acknowledge receipt of this payment by replying to this email.</b></p>'
        . '<p style="margin-top:16px">Regards,<br>Engineering Department<br>The Citizens Foundation</p>'
        . '<p style="font-size:11px;color:#8B92A0">This is an automatic message from TCF Cost &amp; Accounts Control.</p></div>';
    $cc = array_values(array_filter(array_map('trim', explode(',', (string)setting('email_cc', '')))));
    if (!$i['email']) {
        q('INSERT INTO email_log (entity, entity_id, pay_key, to_name, to_email, cc, subject, body, status, error, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$entity, $id, $key, $i['to'], null, implode(', ', $cc), $subject, $html, 'no_email', 'No email saved for "' . ($i['to'] ?: '(no name)') . '" — add it in Contractor List' . ($entity === 'opex_claim' ? ' / Staff List' : ''), uid()]);
        return 'No email address for ' . ($i['to'] ?: 'this payee') . ' — the email was not sent (see Email Log).';
    }
    $err = null; $ok = smtp_send($i['email'], $cc, $subject, $html, $err);
    q('INSERT INTO email_log (entity, entity_id, pay_key, to_name, to_email, cc, subject, body, status, error, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$entity, $id, $key, $i['to'], $i['email'], implode(', ', $cc), $subject, $html, $ok ? 'sent' : 'failed', $ok ? null : mb_substr((string)$err, 0, 500), uid()]);
    return $ok ? 'Payment email sent to ' . $i['email'] . '.' : 'Payment email failed: ' . $err;
}
