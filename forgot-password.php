<?php
require __DIR__ . '/includes/bootstrap.php';

$done = false;
if (is_post()) {
    csrf_check();
    $login = post('login');
    // Never reveal whether the account exists. If it does, record the request in the audit log
    // so the department admin can follow up (there is no outbound mail server in this build).
    $st = db()->prepare('SELECT * FROM users WHERE UPPER(staff_id) = ? OR LOWER(username) = ? OR LOWER(email) = ? LIMIT 1');
    $st->execute([mb_strtoupper(post('login')), mb_strtolower($login), mb_strtolower($login)]);
    if ($u = $st->fetch()) {
        audit('Requested a password reset', $u['name'], (int) $u['department_id'], ['id' => null, 'name' => 'System']);
        // Template 4 goes to the account holder; their department admins are told to issue a temporary password.
        if ($u['status'] === 'active') {
            mail_send_template(4, $u, ['name' => $u['name'], 'username' => $u['username']]);
            notify(department_admin_ids((int) $u['department_id']), 'password_reset_requested', ['name' => $u['name']], 'manage-users.php', null, null, 0);
        }
    }
    $done = true;
}

$pageTitle = t('Forgot password');
require __DIR__ . '/includes/layout/head.php';
?>
<body>
<div id="login-screen">
  <div class="login-card">
    <div class="login-lang"><?= render_lang_switch() ?></div>
    <div class="brandmark">
      <div class="mark"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 21V10L12 4L20 10V21" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 21V14H15V21" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/></svg></div>
      <div><div class="name"><?= e($appName) ?></div><div class="sub"><?= e(t('Local Government IT Service Management')) ?></div></div>
    </div>
    <h1><?= e(t('Reset your password')) ?></h1>
    <?php if ($done): ?>
      <p class="lede"><?= e(t("If that account exists, your department's IT administrator has been notified and will issue you a temporary password.")) ?></p>
      <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>"><?= e(t('Back to sign in')) ?></a>
    <?php else: ?>
      <p class="lede"><?= e(t("Enter your username or e-mail and we'll notify your department's IT administrator.")) ?></p>
      <form method="post" action="<?= e(url('forgot-password.php')) ?>">
        <?= csrf_field() ?>
        <div class="field">
          <label for="login"><?= e(t('Username or email')) ?></label>
          <input id="login" name="login" type="text" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary btn-block"><?= e(t('Request reset')) ?></button>
      </form>
      <div class="row-between" style="margin-top:16px;"><span></span><a class="link-teal" href="<?= e(url('login.php')) ?>"><?= e(t('Back to sign in')) ?></a></div>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
