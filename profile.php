<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'update_profile') {
        $name  = post('name');
        $phone = post('phone');
        $lang  = post('language', 'en');
        if ($name === '' || mb_strlen($name) > 120) {
            flash('error', t('Please enter your full name.'));
            redirect('profile.php');
        }
        if (!isset(APP_LANGS[$lang])) {
            $lang = 'en';
        }
        db()->prepare('UPDATE users SET name = ?, phone = ?, language = ? WHERE id = ?')
            ->execute([$name, $phone !== '' ? $phone : null, $lang, $user['id']]);
        set_lang($lang);
        audit('Updated own profile', $name);
        flash('success', t('Profile updated.'));
        redirect('profile.php');
    }

    if ($action === 'change_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $min     = (int) setting('password_min_length', '8');
        if (!password_verify($current, $user['password_hash'])) {
            flash('error', t('Your current password is incorrect.'));
        } elseif (strlen($new) < $min) {
            flash('error', t('The new password must be at least :n characters long.', ['n' => $min]));
        } elseif ($new !== $confirm) {
            flash('error', t('The new passwords do not match.'));
        } elseif ($new === $current) {
            flash('error', t('Choose a password you have not used before.'));
        } else {
            db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            audit('Changed own password', $user['name']);
            flash('success', t('Password updated.'));
        }
        redirect('profile.php');
    }
    flash('error', t('Unknown action.'));
    redirect('profile.php');
}

$mustChange = (int) $user['must_change_password'] === 1 || get('change') === '1';
$minLen = (int) setting('password_min_length', '8');
$pageTitle = t('Profile');
$activeNav = 'profile';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('Profile')) ?></h1><p><?= e(t('View and update your account details.')) ?></p></div>

<?php if ((int) $user['must_change_password'] === 1): ?>
  <div class="flash flash-info"><?= e(t('You are signed in with a temporary password. Please set a new one below.')) ?></div>
<?php endif; ?>

<div class="panel"><div class="panel-body pad">
  <form method="post" action="<?= e(url('profile.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_profile">
    <div class="form-grid">
      <div class="field"><label for="pf-name"><?= e(t('Full name')) ?></label><input id="pf-name" name="name" type="text" value="<?= e($user['name']) ?>" required maxlength="120"></div>
      <div class="field"><label for="pf-phone"><?= e(t('Phone number')) ?></label><input id="pf-phone" name="phone" type="tel" value="<?= e($user['phone']) ?>" maxlength="40"></div>
      <div class="field"><label><?= e(t('Email')) ?></label><input type="email" value="<?= e($user['email']) ?>" disabled></div>
      <?php if (!empty($_SESSION['auth_via'])): ?><div class="field"><label><?= e(t('Sign-in verified by')) ?></label><input type="text" value="<?= e($_SESSION['auth_via']) ?>" disabled></div><?php endif; ?>
      <?php if (!empty($user['staff_id'])): ?><div class="field"><label><?= e(t('Staff ID')) ?></label><input type="text" value="<?= e($user['staff_id']) ?>" disabled></div><?php endif; ?>
      <div class="field"><label><?= e(t('Username')) ?></label><input type="text" value="<?= e($user['username']) ?>" disabled></div>
      <div class="field"><label><?= e(t('Role')) ?></label><input type="text" value="<?= e(role_label($user['role'])) ?>" disabled></div>
      <div class="field"><label><?= e(t('Department')) ?></label><input type="text" value="<?= e($user['department_name']) ?>" disabled></div>
      <div class="field">
        <label for="pf-lang"><?= e(t('Language')) ?></label>
        <select id="pf-lang" name="language">
          <?php foreach (APP_LANGS as $code => $label): ?><option value="<?= e($code) ?>" <?= current_lang() === $code ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary"><?= e(t('Save changes')) ?></button></div>
  </form>
</div></div>

<div class="panel">
  <div class="panel-head"><h3><?= e(t('Change password')) ?></h3></div>
  <div class="panel-body pad">
    <form method="post" action="<?= e(url('profile.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="form-grid">
        <div class="field span2"><label for="cp-current"><?= e(t('Current password')) ?></label><input id="cp-current" name="current_password" type="password" autocomplete="current-password" required <?= $mustChange ? 'autofocus' : '' ?>></div>
        <div class="field"><label for="cp-new"><?= e(t('New password')) ?></label><input id="cp-new" name="new_password" type="password" autocomplete="new-password" minlength="<?= $minLen ?>" required>
          <div class="helptext"><?= e(t('At least :n characters.', ['n' => $minLen])) ?></div></div>
        <div class="field"><label for="cp-confirm"><?= e(t('Confirm new password')) ?></label><input id="cp-confirm" name="confirm_password" type="password" autocomplete="new-password" required></div>
      </div>
      <div class="form-actions"><button type="submit" class="btn btn-secondary"><?= e(t('Update password')) ?></button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/layout/footer.php';
