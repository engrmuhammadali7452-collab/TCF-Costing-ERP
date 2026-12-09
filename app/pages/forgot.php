<?php
/**
 * Forgot password (v2.65.6).
 * Step 1 (index.php?p=forgot): the user types the email or username; a link is emailed to the address registered on the Users page.
 * Step 2 (index.php?p=forgot&t=...): the link opens a form to set a new password.
 * No database change: the link is signed with the app key and the user's current password, so it works once and for 1 hour only.
 */
if (user()) redirect('dashboard');
const PWR_TTL = 3600;   // the link works for 1 hour
const PWR_GAP = 300;    // one email per user every 5 minutes

function pwr_key(): string
{
    global $CONFIG; $k = (string)($CONFIG['app_key'] ?? '');
    return $k !== '' ? $k : hash('sha256', (string)($CONFIG['db_pass'] ?? '') . '|' . (string)($CONFIG['db_name'] ?? '') . '|' . APP_ROOT);
}
function pwr_sig(array $u, int $exp): string { return hash_hmac('sha256', $u['id'] . '|' . $exp . '|' . $u['email'] . '|' . $u['password_hash'], pwr_key()); }
function pwr_token(array $u): string { $exp = time() + PWR_TTL; return $u['id'] . '.' . $exp . '.' . pwr_sig($u, $exp); }
/** The user of a reset link, or null when the link is wrong, expired or already used (the password changed since). */
function pwr_user(string $t): ?array
{
    if (!preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{64})$/', $t, $m)) return null;
    $exp = (int)$m[2]; if ($exp < time() || $exp > time() + PWR_TTL + 60) return null;
    $u = row('SELECT * FROM users WHERE id = ? AND is_active = 1', [(int)$m[1]]);
    return $u && hash_equals(pwr_sig($u, $exp), $m[3]) ? $u : null;
}
/** Web address of the ERP for the link: "ERP web address" on the Payment Emails page, else the address this page was opened on. */
function pwr_base(): string
{
    $b = rtrim(trim((string)setting('app_url', '')), '/');
    if ($b !== '') return preg_replace('~/index\.php$~i', '', $b);
    global $https;
    $s = !empty($https) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || setting('force_https', '0') === '1';
    return ($s ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
}
function pwr_mail(string $name, string $body): string
{
    return '<div style="font-family:Arial,sans-serif;font-size:14px;color:#26302B">'
        . '<div style="border-bottom:3px solid #088C45;padding-bottom:6px;margin-bottom:14px;color:#1D6D52;font-weight:bold">The Citizens Foundation — Engineering Department</div>'
        . '<p>Dear ' . h($name) . ',</p>' . $body
        . '<p style="margin-top:16px">Regards,<br>Engineering Department<br>The Citizens Foundation</p>'
        . '<p style="font-size:11px;color:#8B92A0">This is an automatic message from TCF Cost &amp; Accounts Control.</p></div>';
}

$token = (string)(post('t') ?? get('t', ''));
$mode = $token !== '' ? 'reset' : 'ask';
$error = '';

if (is_post() && $mode === 'ask') {
    $who = strtolower(trim((string)post('email')));
    if ($who !== '') {
        $u = row('SELECT * FROM users WHERE (LOWER(email) = ? OR (username IS NOT NULL AND LOWER(username) = ?)) AND is_active = 1 LIMIT 1', [$who, $who]);
        if ($u && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            $f = STORAGE_DIR . '/tmp/pwreset_' . (int)$u['id'];
            if (!is_file($f) || filemtime($f) < time() - PWR_GAP) {
                @touch($f);
                $link = pwr_base() . '/index.php?p=forgot&t=' . rawurlencode(pwr_token($u));
                $html = pwr_mail((string)$u['full_name'], '<p>We received a request to reset your password for <b>TCF Cost &amp; Accounts Control</b>.</p>'
                    . '<p style="margin:18px 0"><a href="' . h($link) . '" style="background:#1D6D52;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;font-weight:bold">Set a new password</a></p>'
                    . '<p style="font-size:12px;color:#5B6472">Or copy this link into your browser:<br>' . h($link) . '</p>'
                    . '<p>This link works <b>once</b> and expires in <b>1 hour</b>. If you did not ask for this, ignore this email — your password stays the same.</p>');
                $err = null; $ok = smtp_send((string)$u['email'], [], 'TCF ERP — reset your password', $html, $err);
                if (!$ok) { @unlink($f); error_log('[TCF-ERP] password reset email failed for user ' . $u['id'] . ': ' . $err); }
                audit('user', (int)$u['id'], 'update', 'password_reset_request', null, $ok ? 'link emailed to ' . $u['email'] : 'email failed: ' . mb_substr((string)$err, 0, 200));
            }
        }
    }
    usleep(400000);
    flash('If this email or username is registered, a link to set a new password has been sent to its email. The link works for 1 hour. No email after a few minutes? Check spam, or ask the Admin.');
    redirect('login');
}

$U = $mode === 'reset' ? pwr_user($token) : null;
if (is_post() && $mode === 'reset') {
    $p1 = (string)post('password'); $p2 = (string)post('password2');
    if (!$U) $error = 'This link is not valid any more (used already or older than 1 hour). Ask for a new one.';
    elseif (strlen($p1) < 8) $error = 'The new password must be 8 or more characters.';
    elseif ($p1 !== $p2) $error = 'The two passwords are not the same.';
    else {
        q('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), $U['id']]);
        audit('user', (int)$U['id'], 'update', 'password', null, '(reset by email link)');
        $e_ = null; smtp_send((string)$U['email'], [], 'TCF ERP — your password was changed', pwr_mail((string)$U['full_name'], '<p>The password of your TCF Cost &amp; Accounts Control account was changed on <b>' . date('d-M-Y H:i') . '</b>.</p><p>If you did not do this, tell the Admin at once.</p>'), $e_);
        flash('Your password has been changed. Sign in with the new password.');
        redirect('login');
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><meta name="robots" content="noindex">
<title><?= $mode === 'reset' ? 'Set a new password' : 'Forgot password' ?> — TCF Cost &amp; Accounts Control</title><link rel="stylesheet" href="assets/fonts/fonts.css?v=<?= APP_VERSION ?>"><link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>"><link rel="icon" type="image/png" href="assets/favicon.png?v=<?= APP_VERSION ?>"><meta name="theme-color" content="#1D6D52"></head>
<body><div class="login-wrap"><form class="login-card" method="post" action="<?= h(url('forgot')) ?>" autocomplete="off">
<img src="assets/tcf-logo.png?v=<?= APP_VERSION ?>" alt="The Citizens Foundation" style="width:230px;max-width:100%;display:block;margin:0 auto 14px">
<h1 style="font-size:19px;margin:8px 0 2px;color:var(--tcf-deep);text-align:center"><?= $mode === 'reset' ? 'Set a new password' : 'Forgot password' ?></h1>
<?php foreach (take_flash() as [$t, $m]): ?><div class="flash <?= h($t) ?>"><?= h($m) ?></div><?php endforeach; ?>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
<?= csrf_field() ?>
<?php if ($mode === 'ask'): ?>
<div class="pagesub" style="margin:4px 0 16px;text-align:center">Type your email or username. A link to set a new password will be sent to the email registered in the ERP.</div>
<div class="fld"><label for="email">Email or username</label><input id="email" name="email" type="text" autocapitalize="off" required autofocus style="width:100%"></div>
<button class="btn" style="width:100%;padding:9px">Send reset link</button>
<?php elseif ($U): ?>
<div class="pagesub" style="margin:4px 0 16px;text-align:center">For <b><?= h($U['email']) ?></b></div>
<input type="hidden" name="t" value="<?= h($token) ?>">
<div class="fld"><label for="pw">New password (8+ characters)</label><input id="pw" name="password" type="password" minlength="8" required autofocus autocomplete="new-password" style="width:100%"></div>
<div class="fld"><label for="pw2">Type it again</label><input id="pw2" name="password2" type="password" minlength="8" required autocomplete="new-password" style="width:100%"></div>
<button class="btn" style="width:100%;padding:9px">Save new password</button>
<?php else: ?>
<div class="flash err">This link is not valid any more (used already or older than 1 hour).</div>
<a class="btn" style="display:block;text-align:center;padding:9px" href="<?= h(url('forgot')) ?>">Ask for a new link</a>
<?php endif; ?>
<div style="text-align:center;margin-top:12px;font-size:12.5px"><a href="<?= h(url('login')) ?>">← Back to sign in</a></div>
<div class="login-credit">Developed by Muhammad Yahya<br>Cost &amp; Control · TCF Engineering Department</div>
</form></div></body></html>
