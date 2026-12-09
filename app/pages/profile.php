<?php
/** Change own password. */
$u = user();
if (is_post()) {
    $cur = (string)post('current'); $new = (string)post('new'); $rep = (string)post('repeat');
    if (!password_verify($cur, $u['password_hash'])) flash('Current password is incorrect.', 'err');
    elseif (strlen($new) < 8) flash('New password must be at least 8 characters.', 'err');
    elseif ($new !== $rep) flash('The two new passwords do not match.', 'err');
    else {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        audit('user', (int)$u['id'], 'update', 'password', null, '(changed)');
        flash('Password changed.');
    }
    redirect('profile');
}
ob_start(); ?>
<div class="panel pad" style="max-width:520px">
  <p style="margin-top:0"><b><?= h($u['full_name']) ?></b> · <?= h($u['email']) ?> · <?= h(ROLE_LABELS[$u['role']]) ?></p>
  <form method="post"><?= csrf_field() ?>
    <div class="form-grid g2" style="grid-template-columns:1fr">
      <div class="fld"><label>Current password</label><input type="password" name="current" required></div>
      <div class="fld"><label>New password (8+ characters)</label><input type="password" name="new" required minlength="8"></div>
      <div class="fld"><label>Repeat new password</label><input type="password" name="repeat" required minlength="8"></div>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn">Change password</button></div>
  </form>
</div>
<?php render_page('My account', ob_get_clean());
