<?php
/** Sign in (with lockout after 5 wrong passwords for 15 minutes). */
if (user()) redirect('dashboard');
$error = '';
if (is_post()) {
    csrf_check();
    $email = strtolower(trim((string)post('email')));
    $u = row('SELECT * FROM users WHERE email = ? OR (username IS NOT NULL AND LOWER(username) = ?) LIMIT 1', [$email, $email]);
    if ($u && $u['locked_until'] && strtotime($u['locked_until']) > time()) {
        $error = 'Too many wrong attempts. Try again after ' . date('H:i', strtotime($u['locked_until'])) . '.';
    } elseif ($u && (int)$u['is_active'] === 1 && password_verify((string)post('password'), $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        q('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$u['id']]);
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string)post('password'), PASSWORD_DEFAULT), $u['id']]);
        audit('user', (int)$u['id'], 'login');
        redirect('dashboard');
    } else {
        if ($u) {
            $fails = (int)$u['failed_logins'] + 1;
            q('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$fails >= 5 ? 0 : $fails, $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $u['id']]);
        }
        usleep(400000);
        $error = 'Email or password is incorrect.';
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in — TCF Cost &amp; Accounts Control</title><link rel="stylesheet" href="assets/fonts/fonts.css?v=<?= APP_VERSION ?>"><link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>"><link rel="icon" type="image/png" href="assets/favicon.png?v=<?= APP_VERSION ?>"><meta name="theme-color" content="#1D6D52"></head>
<body><div class="login-wrap"><form class="login-card" method="post" autocomplete="on">
<img src="assets/tcf-logo.png?v=<?= APP_VERSION ?>" alt="The Citizens Foundation" style="width:230px;max-width:100%;display:block;margin:0 auto 14px">
<h1 style="font-size:19px;margin:8px 0 2px;color:var(--tcf-deep);text-align:center">Cost &amp; Accounts Control</h1>
<div class="pagesub" style="margin-bottom:18px;text-align:center"><?= h(setting('company_name', 'Engineering Department')) ?></div>
<?php foreach (take_flash() as [$t, $m]): ?><div class="flash <?= h($t) ?>"><?= h($m) ?></div><?php endforeach; ?>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
<?= csrf_field() ?>
<div class="fld"><label for="email">Email or username</label><input id="email" name="email" type="text" autocapitalize="off" required value="<?= h(post('email', '')) ?>" style="width:100%"></div>
<div class="fld"><label for="pw">Password</label><input id="pw" name="password" type="password" required style="width:100%"></div>
<button class="btn" style="width:100%;padding:9px">Sign in</button>
<div style="text-align:center;margin-top:10px;font-size:12.5px"><a href="<?= h(url('forgot')) ?>">Forgot password?</a></div>
<div class="login-credit">Developed by Muhammad Yahya<br>Cost &amp; Control · TCF Engineering Department</div>
</form></div></body></html>
