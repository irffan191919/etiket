<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$login = '';
if (is_post()) {
    csrf_check();
    $login    = post('login');
    $password = (string) ($_POST['password'] ?? '');
    $u = $login !== '' ? attempt_login($login, $password) : null;
    if ($u) {
        $after = $_SESSION['after_login'] ?? null;
        unset($_SESSION['after_login']);
        complete_login($u);
        audit('Signed in' . (!empty($GLOBALS['auth_via']) ? ' via ' . $GLOBALS['auth_via'] : ''), '—', (int) $u['department_id'], $u);
        $_SESSION['auth_via'] = $GLOBALS['auth_via'] ?? ($u['role'] === 'vendor' || setting('auth_source', 'local') === 'local' ? t('eTiket password') : setting('auth_source'));
        if (!empty($GLOBALS['auth_via']) && (int) $u['must_change_password'] === 1) {
            // Verified by REST API MBAS: the eTiket temporary password is irrelevant, so never ask to change it.
            db()->prepare('UPDATE users SET must_change_password = 0 WHERE id = ?')->execute([$u['id']]);
            $u['must_change_password'] = 0;
        }
        if ((int) $u['must_change_password'] === 1) {
            flash('info', t('You are using a temporary password. Please set a new one before continuing.'));
            redirect('profile.php', ['change' => 1]);
        }
        if ($after && str_starts_with($after, app_base() . '/') && !str_contains($after, 'login.php')) {
            redirect($after);
        }
        redirect('dashboard.php');
    }
    $error = t('Incorrect staff ID or password. Please try again.');
}

$pageTitle = t('Sign in');
require __DIR__ . '/includes/layout/head.php';
?>
<body>
<?php if (!empty($CONFIG['app']['show_demo_note'])): ?>
<div class="demo-strip">
  <strong><?= e(t('Demo accounts')) ?></strong> — <?= e(t('this strip is not part of the product. Sign in as')) ?>
  <code>user</code>, <code>admin</code>, <code>ketuaunit</code>, <code>pic</code>, <code>vendor</code> <?= e(t('or')) ?> <code>superadmin</code> <?= e(t('with the password')) ?> <code>password</code>
  (<?= e(t('or with a staff ID such as')) ?> <code>10234</code>)
  <?= e(t("to see that role's version of eTiket. Turn this off in")) ?> <em>config/config.php</em>.
</div>
<?php endif; ?>

<div id="login-screen">
  <div class="login-card">
    <div class="login-lang"><?= render_lang_switch() ?></div>
    <div class="brandmark">
      <div class="mark">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 21V10L12 4L20 10V21" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 21V14H15V21" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/></svg>
      </div>
      <div>
        <div class="name"><?= e($appName) ?></div>
        <div class="sub"><?= e(t('Local Government IT Service Management')) ?></div>
      </div>
    </div>
    <h1><?= e(t('Sign in to your account')) ?></h1>
    <p class="lede"><?= e(t('Sign in with your MBAS staff ID and password.')) ?></p>

    <?php foreach (take_flashes() as $f): ?>
      <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>

    <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="login-user"><?= e(t('Staff ID')) ?></label>
        <input id="login-user" name="login" type="text" value="<?= e($login) ?>" placeholder="<?= e(t('e.g. 10234')) ?>" autocomplete="username" required autofocus>
        <div class="helptext"><?= e(t('Vendors sign in with the username given by the IT team.')) ?></div>
      </div>
      <div class="field">
        <label for="login-pass"><?= e(t('Password')) ?></label>
        <input id="login-pass" name="password" type="password" placeholder="••••••••" autocomplete="current-password" required>
      </div>
      <div class="row-between">
        <span></span>
        <a class="link-teal" href="<?= e(url('forgot-password.php')) ?>"><?= e(t('Forgot password?')) ?></a>
      </div>
      <?php if ($error): ?><div class="flash flash-error" style="margin-bottom:14px;"><?= e($error) ?></div><?php endif; ?>
      <button type="submit" class="btn btn-primary btn-block"><?= e(t('Sign in')) ?></button>
    </form>
    <div class="login-foot">
      <?= e(t("This system is for authorised government personnel only. Unauthorised access is logged and may be subject to disciplinary or legal action. For access issues, contact your department's IT administrator.")) ?>
    </div>
  </div>
  <div class="login-org">Majlis Bandaraya Alor Setar &middot; Bahagian Teknologi Maklumat</div>
</div>
</body>
</html>
