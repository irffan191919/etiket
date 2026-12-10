<?php
/**
 * Shared account management screen for Manage Users (role "user") and
 * Manage Admins (role "admin"). The including page sets:
 *   $user         – the signed-in user (already role-checked)
 *   $accountRole  – 'user', 'admin', 'pic' or 'vendor'
 */
declare(strict_types=1);

$isSuper     = is_super($user);
$isRealSuper = $user['role'] === 'superadmin';   // only the real Ketua Bahagian appoints an acting one
$isOps       = $isSuper || $user['role'] === 'ketua_unit';   // a Ketua Unit with delegated access (PIC and vendor pages only)
$opsRoles    = ['user', 'pic'];                                 // the only roles a delegated Ketua Unit may move people between
$isAdminPage = $accountRole === 'admin';
$isPicPage   = $accountRole === 'pic';
$isUnitHeadPage = $accountRole === 'ketua_unit';
$hasSystems  = $isPicPage || $isUnitHeadPage;   // PICs and Ketua Unit both tick the systems they look after
$isVendorPage = $accountRole === 'vendor';
$deptLocked  = !$isSuper && !($accountRole === 'user' && is_central_helpdesk());   // Admins manage only their own department, unless one IT team serves everyone
$scopeDept   = $deptLocked ? (int) $user['department_id'] : null;
$selfPage    = ['admin' => 'manage-admins.php', 'pic' => 'manage-pics.php', 'ketua_unit' => 'manage-unit-heads.php', 'vendor' => 'manage-vendor-users.php'][$accountRole] ?? 'manage-users.php';
$noun        = $accountRole;
$nounLabel   = t($accountRole);
$vendorList  = $isVendorPage ? vendors() : [];
$systemList  = $hasSystems ? systems() : [];


// The admins page manages both Admin and Super Admin accounts.
$managedRoles = $isAdminPage ? ['admin', 'superadmin'] : [$accountRole];
$rolePh       = implode(',', array_fill(0, count($managedRoles), '?'));

// "Add" on the IT-role pages picks a person from Bahagian Teknologi Maklumat who already has an eTiket account
// (they signed in through MySTAFF, or were added by hand): the account keeps its staff ID, e-mail and password and
// only the role changes. Admins (the Unit Pentadbiran desk) are not IT officers, so they are never listed.
// Typing a brand-new person stays possible behind a link. Null = this page adds by typing only.
$pickable = null;
if ($isOps && !$isVendorPage && $accountRole !== 'user' && ($itDeptId = it_department_id())) {
    $st = db()->prepare("SELECT u.id, u.name, u.staff_id, u.email, u.phone, u.role, d.name AS department_name
                         FROM users u JOIN departments d ON d.id = u.department_id
                         WHERE u.status = 'active' AND u.department_id = ? AND u.role NOT IN ('vendor', 'admin') " . ($isSuper ? '' : "AND u.role = 'user' ") . "AND u.role NOT IN ($rolePh)
                         ORDER BY FIELD(u.role, 'pic', 'ketua_unit', 'superadmin', 'user'), u.name");
    $st->execute(array_merge([$itDeptId], $managedRoles));
    $pickable = $st->fetchAll();
}

/** Number of active Super Admins; the last one can never be demoted or deactivated. */
$activeSuperAdmins = fn(): int => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND status = 'active'")->fetchColumn();

/** Load one account of the managed role(s) inside the caller's scope. */
$loadAccount = function (int $id) use ($managedRoles, $rolePh, $scopeDept): ?array {
    $sql = 'SELECT u.*, d.name AS department_name FROM users u JOIN departments d ON d.id = u.department_id WHERE u.id = ? AND u.role IN (' . $rolePh . ')';
    $params = array_merge([$id], $managedRoles);
    if ($scopeDept !== null) {
        $sql .= ' AND ' . department_family_sql('u.department_id', $scopeDept);
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetch() ?: null;
};

if (is_post()) {
    csrf_check();
    $action = post('action');
    $pdo = db();

    if ($action === 'create' && $pickable !== null && (int) post('pick_user', '0') > 0) {
        // An existing account was chosen from the list: same person, same sign-in, new role.
        $st = $pdo->prepare("SELECT u.* FROM users u WHERE u.id = ? AND u.status = 'active' AND u.department_id = ? AND u.role NOT IN ('vendor', 'admin') " . ($isSuper ? '' : "AND u.role = 'user' ") . "AND u.role NOT IN ($rolePh)");
        $st->execute(array_merge([(int) post('pick_user'), (int) it_department_id()], $managedRoles));
        $rec = $st->fetch();
        $newRole = $isAdminPage ? post('role', 'admin') : $accountRole;
        if (!$rec || !in_array($newRole, $managedRoles, true)) {
            flash('error', t('That person could not be found or already has this role.'));
            redirect($selfPage);
        }
        if ((int) $rec['id'] === (int) $user['id']) {
            flash('error', t('You cannot change your own role.'));
            redirect($selfPage);
        }
        if ($rec['role'] === 'superadmin' && $activeSuperAdmins() <= 1) {
            flash('error', t('This is the last active Super Admin. Create another one before changing this role.'));
            redirect($selfPage);
        }
        // IT roles belong to Bahagian Teknologi Maklumat, so the account moves there.
        $deptId = (int) $rec['department_id'];
        $moved  = false;
        if (($itDept = it_department_id()) && $itDept !== $deptId) {
            $deptId = $itDept;
            $moved  = true;
        }
        $pdo->prepare('UPDATE users SET role = ?, department_id = ? WHERE id = ?')->execute([$newRole, $deptId, $rec['id']]);
        if ($hasSystems) {
            set_user_systems((int) $rec['id'], array_map('intval', (array) ($_POST['systems'] ?? [])));
        }
        $en = ['user' => 'User', 'pic' => 'PIC', 'ketua_unit' => 'Ketua Unit', 'admin' => 'Admin', 'superadmin' => 'Ketua Bahagian'];
        audit('Changed role of ' . $rec['name'] . ' from ' . $en[$rec['role']] . ' to ' . $en[$newRole], $rec['name'], $deptId);
        notify((int) $rec['id'], 'role_changed', ['role' => $newRole], 'dashboard.php');
        flash('success', t(':name is now :role.', ['name' => $rec['name'], 'role' => role_label($newRole)])
            . ($moved ? ' ' . t('The account was moved to :dept.', ['dept' => department_name($deptId)]) : ''));
        redirect($selfPage);
    }

    if ($action === 'create' || $action === 'update') {
        $name  = post('name');
        $staffId = $isVendorPage ? '' : mb_strtoupper(trim(post('staff_id')));
        $email = mb_strtolower(post('email'));
        $phone = post('phone');
        $dept  = $deptLocked ? $scopeDept : (int) post('department_id', '0');
        $role  = $isAdminPage ? post('role', 'admin') : $accountRole;
        $vendorId = $isVendorPage ? (int) post('vendor_id', '0') : null;
        $systemIds = $hasSystems ? array_map('intval', (array) ($_POST['systems'] ?? [])) : [];
        $errors = [];
        if ($isVendorPage && !in_array($vendorId, array_map(fn($v) => (int) $v['id'], $vendorList), true)) {
            $errors[] = t('Please choose the vendor company this account belongs to.');
        }
        if (!in_array($role, $managedRoles, true)) {
            $errors[] = t('Please choose a valid role.');
        }
        if ($name === '' || mb_strlen($name) > 120) {
            $errors[] = t("Please enter the person's full name.");
        }
        if (!department_name($dept)) {
            $errors[] = t('Please choose a department.');
        }
        if (!$isVendorPage) {
            if (!preg_match('/^[A-Z0-9][A-Z0-9\/-]{2,19}$/', $staffId)) {
                $errors[] = t('Please enter the staff ID (3 to 20 letters or digits).');
            } else {
                $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE staff_id = ? AND id <> ?');
                $st->execute([$staffId, $action === 'update' ? (int) post('id', '0') : 0]);
                if ((int) $st->fetchColumn() > 0) {
                    $errors[] = t('Another account already has that staff ID.');
                }
            }
        }
        if ($action === 'create') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = t('Please enter a valid e-mail address.');
            } else {
                $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
                $st->execute([$email]);
                if ((int) $st->fetchColumn() > 0) {
                    $errors[] = t('An account with that e-mail already exists.');
                }
            }
        }
        if ($errors) {
            foreach ($errors as $err) {
                flash('error', $err);
            }
            redirect($selfPage);
        }

        if ($action === 'create') {
            $temp = generate_temp_password();
            $pdo->prepare('INSERT INTO users (name, username, staff_id, email, phone, password_hash, role, department_id, vendor_id, status, must_change_password, language)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "active", 1, ?)')
                ->execute([$name, unique_username($email), $staffId !== '' ? $staffId : null, $email, $phone !== '' ? $phone : null,
                           password_hash($temp, PASSWORD_DEFAULT), $role, $dept, $vendorId, current_lang()]);
            $newId = (int) $pdo->lastInsertId();
            if ($hasSystems) {
                set_user_systems($newId, $systemIds);
            }
            notify($newId, 'welcome', ['name' => $name], 'profile.php');
            audit('Added ' . ($role === 'superadmin' ? 'super admin' : $noun) . ' account', $name, $dept);
            flash('success', t(':role account created for :name.', ['role' => role_label($role), 'name' => $name]));
            flash('gold', t('Temporary password (shown once): :password — they will be asked to change it at first sign-in.', ['password' => $temp]));
        } else {
            $rec = $loadAccount((int) post('id', '0'));
            if (!$rec) {
                flash('error', t('That account could not be found in your scope.'));
                redirect($selfPage);
            }
            if ($isAdminPage && $role !== $rec['role']) {
                if ((int) $rec['id'] === (int) $user['id']) {
                    flash('error', t('You cannot change your own role.'));
                    redirect($selfPage);
                }
                if ($rec['role'] === 'superadmin' && $rec['status'] === 'active' && $activeSuperAdmins() <= 1) {
                    flash('error', t('This is the last active Super Admin. Create another one before changing this role.'));
                    redirect($selfPage);
                }
            }
            $pdo->prepare('UPDATE users SET name = ?, staff_id = ?, phone = ?, department_id = ?, role = ?, vendor_id = ? WHERE id = ?')
                ->execute([$name, $isVendorPage ? $rec['staff_id'] : $staffId, $phone !== '' ? $phone : null, $dept, $isAdminPage ? $role : $rec['role'], $isVendorPage ? $vendorId : $rec['vendor_id'], $rec['id']]);
            if ($hasSystems) {
                set_user_systems((int) $rec['id'], $systemIds);
            }
            audit('Updated ' . $noun . ' account' . ($isAdminPage && $role !== $rec['role'] ? ' (role now ' . role_label($role) . ')' : ''), $name, $dept);
            flash('success', t('Changes to :name saved.', ['name' => $name]));
        }
        redirect($selfPage);
    }

    if ($action === 'change_role') {
        // Only the Ketua Bahagian moves people between roles; vendor logins are not staff and stay vendors.
        $pages = ['user' => 'manage-users.php', 'pic' => 'manage-pics.php', 'ketua_unit' => 'manage-unit-heads.php', 'admin' => 'manage-admins.php', 'superadmin' => 'manage-admins.php'];
        $newRole = post('new_role');
        $rec = $loadAccount((int) post('id', '0'));
        if (!$isOps || $isVendorPage || !$rec || !isset($pages[$newRole])
            || (!$isSuper && (!in_array($newRole, $opsRoles, true) || !in_array($rec['role'], $opsRoles, true)))) {   // a Ketua Unit only moves people between User and PIC
            flash('error', t('Please choose a valid role.'));
            redirect($selfPage);
        }
        if ((int) $rec['id'] === (int) $user['id']) {
            flash('error', t('You cannot change your own role.'));
            redirect($selfPage);
        }
        if ($newRole === $rec['role']) {
            flash('info', t('No changes were made.'));
            redirect($selfPage);
        }
        if ($rec['role'] === 'superadmin' && $rec['status'] === 'active' && $activeSuperAdmins() <= 1) {
            flash('error', t('This is the last active Super Admin. Create another one before changing this role.'));
            redirect($selfPage);
        }
        // Admin, Ketua Unit, PIC and Ketua Bahagian are IT staff: the account moves to Bahagian Teknologi Maklumat.
        $deptId = (int) $rec['department_id'];
        $moved  = false;
        if ($newRole !== 'user' && ($itDept = it_department_id()) && $itDept !== $deptId) {
            $deptId = $itDept;
            $moved  = true;
        }
        $pdo->prepare('UPDATE users SET role = ?, department_id = ? WHERE id = ?')->execute([$newRole, $deptId, $rec['id']]);
        // Audit entries are kept in English as the system record, whatever language the Ketua Bahagian is using.
        $en = ['user' => 'User', 'pic' => 'PIC', 'ketua_unit' => 'Ketua Unit', 'admin' => 'Admin', 'superadmin' => 'Ketua Bahagian'];
        audit('Changed role of ' . $rec['name'] . ' from ' . $en[$rec['role']] . ' to ' . $en[$newRole], $rec['name'], $deptId);
        notify((int) $rec['id'], 'role_changed', ['role' => $newRole], 'dashboard.php');
        flash('success', t(':name is now :role.', ['name' => $rec['name'], 'role' => role_label($newRole)])
            . ($moved ? ' ' . t('The account was moved to :dept.', ['dept' => department_name($deptId)]) : '')
            . (in_array($newRole, ['pic', 'ketua_unit'], true) ? ' ' . t('Tick the systems they look after by editing the account here.') : ''));
        redirect($pages[$newRole]);
    }

    if ($action === 'toggle_acting') {
        $rec = $loadAccount((int) post('id', '0'));
        if (!$isRealSuper || !$isUnitHeadPage || !$rec || $rec['role'] !== 'ketua_unit') {
            flash('error', t('Unknown action.'));
            redirect($selfPage);
        }
        $on = empty($rec['acting_head']);
        $pdo->prepare('UPDATE users SET acting_head = ? WHERE id = ?')->execute([$on ? 1 : 0, $rec['id']]);
        audit(($on ? 'Appointed acting Ketua Bahagian: ' : 'Removed acting Ketua Bahagian: ') . $rec['name'], $rec['name'], (int) $rec['department_id']);
        notify((int) $rec['id'], 'role_changed', ['role' => $on ? 'superadmin' : 'ketua_unit'], 'dashboard.php');
        flash('success', $on ? t(':name is now acting Ketua Bahagian: every Ketua Bahagian power, while staying Ketua Unit of their own unit.', ['name' => $rec['name']])
                            : t('Acting Ketua Bahagian powers removed from :name.', ['name' => $rec['name']]));
        redirect($selfPage);
    }

    if ($action === 'deactivate' || $action === 'activate') {
        $rec = $loadAccount((int) post('id', '0'));
        if (!$rec) {
            flash('error', t('That account could not be found in your scope.'));
            redirect($selfPage);
        }
        if ((int) $rec['id'] === (int) $user['id']) {
            flash('error', t('You cannot deactivate your own account.'));
            redirect($selfPage);
        }
        if ($action === 'deactivate' && $rec['role'] === 'superadmin' && $activeSuperAdmins() <= 1) {
            flash('error', t('This is the last active Super Admin. Create another one before deactivating this account.'));
            redirect($selfPage);
        }
        $newStatus = $action === 'deactivate' ? 'inactive' : 'active';
        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $rec['id']]);
        audit(($action === 'deactivate' ? 'Deactivated ' : 'Reactivated ') . $noun . ' account', $rec['name'], (int) $rec['department_id']);
        flash('success', $action === 'deactivate' ? t(':name has been deactivated.', ['name' => $rec['name']]) : t(':name has been reactivated.', ['name' => $rec['name']]));
        redirect($selfPage);
    }

    flash('error', t('Unknown action.'));
    redirect($selfPage);
}

// ---------------------------------------------------------------
// List
// ---------------------------------------------------------------
$sql = 'SELECT u.*, d.name AS department_name, v.name AS vendor_name,
               (SELECT GROUP_CONCAT(s.name ORDER BY s.sort_order SEPARATOR ", ") FROM user_systems us JOIN systems s ON s.id = us.system_id WHERE us.user_id = u.id) AS systems_list,
               (SELECT GROUP_CONCAT(us.system_id) FROM user_systems us WHERE us.user_id = u.id) AS system_ids,
               (SELECT COUNT(*) FROM tickets t WHERE t.assigned_to = u.id AND t.status NOT IN ("Resolved","Closed")) AS open_count
        FROM users u JOIN departments d ON d.id = u.department_id LEFT JOIN vendors v ON v.id = u.vendor_id WHERE u.role IN (' . $rolePh . ')';
$params = $managedRoles;
if ($scopeDept !== null) {
    $sql .= ' AND ' . department_family_sql('u.department_id', $scopeDept);
}
$sql .= $isAdminPage ? " ORDER BY u.role = 'superadmin' DESC, d.id, u.name" : ' ORDER BY d.id, u.name';
$st = db()->prepare($sql);
$st->execute($params);
$accounts = $st->fetchAll();

$pageTitle = ['admin' => t('Manage admins'), 'pic' => t('Manage PICs'), 'vendor' => t('Vendor accounts')][$accountRole] ?? t('Manage users');
$activeNav = ['admin' => 'manage-admins', 'pic' => 'manage-pics', 'vendor' => 'manage-vendor-users'][$accountRole] ?? 'manage-users';
$addLabel  = ['admin' => t('Add admin'), 'pic' => t('Add PIC'), 'ketua_unit' => t('Add Ketua Unit'), 'vendor' => t('Add vendor account')][$accountRole] ?? t('Add user');
$editLabel = ['admin' => t('Edit admin'), 'pic' => t('Edit PIC'), 'ketua_unit' => t('Edit Ketua Unit'), 'vendor' => t('Edit vendor account')][$accountRole] ?? t('Edit user');
$goldPage  = $isAdminPage || $hasSystems || $isVendorPage;
require __DIR__ . '/layout/header.php';
?>
<div class="content-head">
  <h1><?= e($pageTitle) ?><?= $goldPage ? '<span class="badge-gold-header">' . e(t('System-wide')) . '</span>' : '' ?></h1>
  <p><?= e($isAdminPage ? t('Admin accounts across every department.') : ($hasSystems ? ($isUnitHeadPage ? t('The unit heads an Admin refers tickets to. Tick the systems each unit looks after so Admins see the right Ketua Unit first.') : t('The IT technicians tickets are assigned to. Tick the systems each one handles so Admins see the right PIC first.')) : ($isVendorPage ? t('Sign-in accounts for outside vendors. Each sees only the tickets passed to their company.') : (!$deptLocked ? t('User accounts across every department.') : t('User accounts within :dept.', ['dept' => $user['department_name']]))))) ?></p>
</div>

<div class="toolbar">
  <input type="search" placeholder="<?= e(t('Search by name or email')) ?>" aria-label="<?= e(t('Search accounts')) ?>" data-filter-table="accounts-table">
  <button type="button" class="btn <?= $goldPage ? 'btn-gold' : 'btn-primary' ?> btn-sm push"
          data-modal-open="account-modal" data-mode="create"
          data-title-create="<?= e($addLabel) ?>" data-title-edit="<?= e($editLabel) ?>"
          data-submit-create="<?= e(t('Add account')) ?>" data-submit-edit="<?= e(t('Save changes')) ?>"
          <?= $scopeDept !== null ? 'data-field-department-id="' . $scopeDept . '"' : '' ?>><?= e($addLabel) ?></button>
</div>

<div class="panel <?= $goldPage ? 'gold-edge' : '' ?>"><div class="panel-body">
  <?php if (!$accounts): ?>
    <div class="empty"><strong><?= e(t('No accounts found')) ?></strong><?= e(t('Add one using the button above.')) ?></div>
  <?php else: ?>
  <table class="dtable" id="accounts-table">
    <thead><tr><th><?= e(t('Name')) ?></th><?= !$isVendorPage ? '<th>' . e(t('Staff ID')) . '</th>' : '' ?><?= $isAdminPage ? '<th>' . e(t('Role')) . '</th>' : '' ?><?= $hasSystems ? '<th>' . e(t('Handles')) . '</th><th>' . e(t('Open')) . '</th>' : '' ?><?= $isVendorPage ? '<th>' . e(t('Vendor')) . '</th>' : '' ?><th><?= e(t('Email')) ?></th><?= !$deptLocked && !$isVendorPage ? '<th>' . e(t('Department')) . '</th>' : '' ?><th><?= e(t('Phone')) ?></th><th><?= e(t('Status')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($accounts as $a): ?>
      <tr data-search="<?= e(mb_strtolower($a['name'] . ' ' . ($a['staff_id'] ?? '') . ' ' . $a['email'] . ' ' . $a['department_name'] . ' ' . role_label($a['role']))) ?>">
        <td><?= e($a['name']) ?><?= (int) $a['id'] === (int) $user['id'] ? ' <span class="muted">(' . e(t('you')) . ')</span>' : '' ?><?= $isUnitHeadPage && !empty($a['acting_head']) ? ' <span class="badge-gold-header">' . e(t('Acting Ketua Bahagian')) . '</span>' : '' ?></td>
        <?php if (!$isVendorPage): ?><td class="tnum"><?= e($a['staff_id'] ?: '—') ?></td><?php endif; ?>
        <?php if ($isAdminPage): ?><td><?= $a['role'] === 'superadmin' ? '<span class="badge-gold-header">' . e(t('Ketua Bahagian')) . '</span>' : e(t('Admin')) ?></td><?php endif; ?>
        <?php if ($hasSystems): ?><td><?= $a['systems_list'] ? e($a['systems_list']) : '<span class="muted">' . e(t('Any system')) . '</span>' ?></td><td class="tnum"><?= (int) $a['open_count'] ?></td><?php endif; ?>
        <?php if ($isVendorPage): ?><td><?= e($a['vendor_name'] ?: '—') ?></td><?php endif; ?>
        <td><?= e($a['email']) ?></td>
        <?php if (!$deptLocked && !$isVendorPage): ?><td><?= e($a['department_name']) ?></td><?php endif; ?>
        <td class="tnum"><?= e($a['phone'] ?: '—') ?></td>
        <td><?= active_badge($a['status']) ?></td>
        <td class="ta-right">
          <button type="button" class="btn-text" data-modal-open="account-modal" data-mode="edit"
                  data-title-create="<?= e($addLabel) ?>" data-title-edit="<?= e($editLabel) ?>"
                  data-submit-create="<?= e(t('Add account')) ?>" data-submit-edit="<?= e(t('Save changes')) ?>"
                  data-field-id="<?= (int) $a['id'] ?>" data-field-name="<?= e($a['name']) ?>" data-field-staff-id="<?= e($a['staff_id'] ?? '') ?>" data-field-email="<?= e($a['email']) ?>"
                  data-field-phone="<?= e($a['phone']) ?>" data-field-department-id="<?= (int) $a['department_id'] ?>" data-field-role="<?= e($a['role']) ?>" data-field-vendor-id="<?= (int) ($a['vendor_id'] ?? 0) ?>" data-systems="<?= e((string) ($a['system_ids'] ?? '')) ?>"><?= e(t('Edit')) ?></button>
          <?php if ($isOps && !$isVendorPage && (int) $a['id'] !== (int) $user['id']): ?>
            <form class="inline-form" method="post" action="<?= e(url($selfPage)) ?>"
                  data-confirm="<?= e(t("Change :name's role? Admin, Ketua Unit, PIC and Ketua Bahagian accounts are moved to Bahagian Teknologi Maklumat.", ['name' => $a['name']])) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="change_role"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
              <select name="new_role" aria-label="<?= e(t('Role')) ?>" class="role-select">
                <?php foreach ($isSuper ? ['user', 'pic', 'ketua_unit', 'admin', 'superadmin'] : $opsRoles as $r): ?>
                  <option value="<?= $r ?>" <?= $a['role'] === $r ? 'selected' : '' ?>><?= e(role_label($r)) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn-text"><?= e(t('Change role')) ?></button>
            </form>
          <?php endif; ?>
          <?php if ($isUnitHeadPage && $isRealSuper && (int) $a['id'] !== (int) $user['id']): ?>
            <form class="inline-form" method="post" action="<?= e(url($selfPage)) ?>"
                  data-confirm="<?= e(empty($a['acting_head']) ? t('Make :name acting Ketua Bahagian? They keep their unit and gain every Ketua Bahagian power until you remove it.', ['name' => $a['name']]) : t('Remove the acting Ketua Bahagian powers from :name?', ['name' => $a['name']])) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle_acting"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
              <button type="submit" class="btn-text"><?= e(empty($a['acting_head']) ? t('Make acting Ketua Bahagian') : t('Remove acting Ketua Bahagian')) ?></button>
            </form>
          <?php endif; ?>
          <?php if ((int) $a['id'] !== (int) $user['id']): ?>
            <?php if ($a['status'] === 'active'): ?>
              <form class="inline-form" method="post" action="<?= e(url($selfPage)) ?>"
                    data-confirm="<?= e($isAdminPage
                        ? t("Deactivate :name's admin account? They won't be able to sign in or manage tickets until reactivated.", ['name' => $a['name']])
                        : t("Deactivate :name's account? They won't be able to sign in until reactivated.", ['name' => $a['name']])) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                <button type="submit" class="btn-text danger"><?= e(t('Deactivate')) ?></button>
              </form>
            <?php else: ?>
              <form class="inline-form" method="post" action="<?= e(url($selfPage)) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                <button type="submit" class="btn-text"><?= e(t('Activate')) ?></button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <tr data-filter-empty hidden><td colspan="6"><div class="empty"><strong><?= e(t('No accounts found')) ?></strong><?= e(t('Try a different search.')) ?></div></td></tr>
    </tbody>
  </table>
  <?php endif; ?>
</div></div>

<div class="modal-overlay" id="account-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true">
    <form method="post" action="<?= e(url($selfPage)) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="id" value="">
      <div class="modal-head"><h3 data-modal-title><?= e($addLabel) ?></h3><button type="button" class="modal-close" data-modal-close aria-label="<?= e(t('Close')) ?>">&times;</button></div>
      <div class="modal-body">
        <?php if ($pickable !== null): ?>
        <div class="field" data-only-create data-staff-pick data-l10n-staff="<?= e(t('Staff ID')) ?>" data-l10n-now="<?= e(t('Currently')) ?>" data-l10n-choose="<?= e(t('Please choose a person from the list.')) ?>">
          <label for="am-pick"><?= e(t('Full name')) ?></label>
          <select name="pick_user" id="am-pick" class="pick-native" aria-hidden="true" tabindex="-1">
            <option value="0" selected></option>
            <?php foreach ($pickable as $p): ?><option value="<?= (int) $p['id'] ?>" data-staff-id="<?= e((string) ($p['staff_id'] ?? '')) ?>" data-email="<?= e($p['email']) ?>" data-dept="<?= e($p['department_name']) ?>" data-role="<?= e(role_label($p['role'])) ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
          <div class="pick" data-for="am-pick">
            <button type="button" class="pick-btn" aria-haspopup="listbox" aria-expanded="false">
              <span class="pick-label placeholder"><?= e(t('Choose a person...')) ?></span>
              <svg class="pick-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div class="pick-menu" role="listbox" hidden>
              <input type="search" class="pick-search" placeholder="<?= e(t('Search by name or staff ID')) ?>" aria-label="<?= e(t('Search by name or staff ID')) ?>" autocomplete="off">
              <?php foreach ($pickable as $p): ?>
              <button type="button" class="pick-opt" data-value="<?= (int) $p['id'] ?>" data-label="<?= e($p['name']) ?>" data-sub="" data-search="<?= e(mb_strtolower($p['name'] . ' ' . ($p['staff_id'] ?? '') . ' ' . $p['email'] . ' ' . role_label($p['role']))) ?>" role="option">
                <span class="po-avatar"><?= e(initials($p['name'])) ?></span><span class="po-main"><span class="po-name"><?= e($p['name']) ?></span><span class="po-sub"><?= e($p['email']) ?><?= $p['staff_id'] ? ' · ' . e($p['staff_id']) : '' ?></span></span>
              </button>
              <?php endforeach; ?>
              <div class="pick-empty" hidden><?= e(t('No one matches.')) ?></div>
            </div>
          </div>
          <div class="pick-picked" id="am-picked" hidden></div>
          <div class="field-error" data-pick-error hidden></div>
          <div class="helptext"><?= e(t('Staff of Bahagian Teknologi Maklumat who already have an eTiket account. The person keeps their staff ID, e-mail and password; only the role changes.')) ?> <button type="button" class="btn-text" data-staff-manual><?= e(t('Not in the list? Type the name')) ?></button></div>
        </div>
        <?php endif; ?>
        <div class="field" data-staff-manual-field><label for="am-name"><?= e(t('Full name')) ?></label><input id="am-name" name="name" type="text" required maxlength="120"><?php if ($pickable !== null): ?><div class="helptext" data-only-create><button type="button" class="btn-text" data-staff-pick-back><?= e(t('Choose from the list instead')) ?></button></div><?php endif; ?></div>
        <?php if (!$isVendorPage): ?><div class="field" data-staff-manual-field><label for="am-staff"><?= e(t('Staff ID')) ?></label><input id="am-staff" name="staff_id" type="text" required maxlength="20" placeholder="<?= e(t('e.g. 10234')) ?>"><div class="helptext"><?= e(t('The ID this person uses to sign in. Must match the MBAS staff record.')) ?></div></div><?php endif; ?>
        <div class="field" data-staff-manual-field><label for="am-email"><?= e(t('Email')) ?></label><input id="am-email" name="email" type="email" required maxlength="190"><div class="helptext" data-only-create><?= e(t('The username is derived from the e-mail address.')) ?></div></div>
        <div class="field" data-staff-manual-field><label for="am-phone"><?= e(t('Phone number')) ?></label><input id="am-phone" name="phone" type="tel" maxlength="40"></div>
        <?php if ($isAdminPage): ?>
        <div class="field">
          <label for="am-role"><?= e(t('Role')) ?></label>
          <select id="am-role" name="role">
            <option value="admin"><?= e(t('Admin')) ?> — <?= e(t('helpdesk coordinator: refers tickets to a Ketua Unit, merges duplicates, manages user accounts')) ?></option>
            <option value="superadmin"><?= e(t('Ketua Bahagian')) ?> — <?= e(t('finishes checked tickets and informs the submitter, system settings, all accounts')) ?></option>
          </select>
          <div class="helptext"><?= e(t('You cannot change your own role, and the last active Super Admin cannot be demoted or deactivated.')) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($isVendorPage): ?>
        <div class="field">
          <label for="am-vendor"><?= e(t('Vendor')) ?></label>
          <select id="am-vendor" name="vendor_id" required>
            <option value="0"><?= e(t('Choose the vendor...')) ?></option>
            <?php foreach ($vendorList as $v): ?><option value="<?= (int) $v['id'] ?>"><?= e($v['name']) ?><?= (int) $v['is_active'] ? '' : ' (' . e(t('Inactive')) . ')' ?></option><?php endforeach; ?>
          </select>
          <div class="helptext"><?= e(t('The account sees only tickets passed to this company. Vendors are added under System settings.')) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($hasSystems): ?>
        <div class="field">
          <label><?= e($isUnitHeadPage ? t('Systems this unit looks after') : t('Systems this PIC handles')) ?></label>
          <div class="check-grid">
            <?php foreach ($systemList as $sys): ?>
              <label class="check-row" style="margin:0;"><input type="checkbox" name="systems[]" value="<?= (int) $sys['id'] ?>"> <span><?= e($sys['name']) ?></span></label>
            <?php endforeach; ?>
          </div>
          <div class="helptext"><?= e(t('Optional. PICs who handle the ticket\'s system are listed first when an Admin assigns it.')) ?></div>
        </div>
        <?php endif; ?>
        <div class="field" data-staff-manual-field <?= $isVendorPage ? 'hidden' : '' ?>>
          <label for="am-dept"><?= e(t('Department')) ?></label>
          <?php $defaultDept = $scopeDept ?? ((($hasSystems || $isAdminPage) ? it_department_id() : null) ?? (int) $user['department_id']); ?>
          <select id="am-dept" name="department_id" <?= $deptLocked ? 'disabled data-keep-disabled' : '' ?>>
            <?php $groups = []; foreach (departments() as $d) { $groups[$d['root_id']][] = $d; } ?>
            <?php foreach ($groups as $g): ?>
              <?php if (count($g) === 1): ?>
              <option value="<?= (int) $g[0]['id'] ?>" <?= $defaultDept === (int) $g[0]['id'] ? 'selected' : '' ?>><?= e($g[0]['name']) ?></option>
              <?php else: ?>
              <optgroup label="<?= e($g[0]['name']) ?>">
                <?php foreach ($g as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= $defaultDept === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['parent_id'] ? $d['name'] : $d['name'] . ' — ' . t('the Jabatan itself')) ?></option>
                <?php endforeach; ?>
              </optgroup>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
          <?php if ($deptLocked): ?><div class="helptext"><?= e(t('Locked to your own department.')) ?></div>
          <?php elseif ($hasSystems || $isAdminPage): ?><div class="helptext"><?= e(t('Admins, Ketua Unit and PICs are IT staff, so the IT department is selected for you.')) ?></div><?php endif; ?>
        </div>
        <?php if (setting('auth_source', 'local') === 'api' && !$isVendorPage): ?>
        <div class="helptext" data-only-create data-staff-manual-field><?= e(t('Sign-in goes through REST API MBAS: this person will use their ePBT password, so the staff ID must match ePBT exactly. The temporary password shown after saving is only a fallback.')) ?></div>
        <?php else: ?>
        <div class="helptext" data-only-create data-staff-manual-field><?= e(t('A temporary password is generated and shown once after the account is created. The account holder will be asked to change it at first sign-in.')) ?></div>
        <?php endif; ?>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-secondary" data-modal-close><?= e(t('Cancel')) ?></button>
        <button type="submit" class="btn <?= $goldPage ? 'btn-gold' : 'btn-primary' ?>" data-modal-submit><?= e(t('Add account')) ?></button>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/layout/footer.php';
