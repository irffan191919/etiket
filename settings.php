<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_ops_access();
$opsOnly = !is_super($user);   // a Ketua Unit with delegated access sees the operational panels only; an acting Ketua Bahagian sees everything

if (is_post()) {
    csrf_check();
    $action = post('action');
    $pdo = db();

    if ($opsOnly && in_array($action, ['add_department', 'edit_department', 'save_mystaff_codes', 'forget_mystaff_code'], true)) {
        flash('error', t('This action is reserved for the Ketua Bahagian.'));
        redirect('settings.php');
    }

    if ($action === 'save_policy') {
        $enabled = array_map('intval', (array) ($_POST['systems'] ?? []));
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('UPDATE systems SET is_enabled = ?, vendor_id = ?, kind = ?, note = ? WHERE id = ?');
            $vendorFor = (array) ($_POST['vendor_for'] ?? []);
            $kindFor   = (array) ($_POST['kind_for'] ?? []);
            $noteFor   = (array) ($_POST['note_for'] ?? []);
            $vendorIds = array_map(fn($v) => (int) $v['id'], vendors());
            foreach (systems() as $m) {
                $vid = (int) ($vendorFor[$m['id']] ?? 0);
                $kind = (string) ($kindFor[$m['id']] ?? 'internal');
                $note = trim((string) ($noteFor[$m['id']] ?? ''));
                $upd->execute([in_array((int) $m['id'], $enabled, true) ? 1 : 0, in_array($vid, $vendorIds, true) ? $vid : null,
                               in_array($kind, SYSTEM_KINDS, true) ? $kind : 'internal', $note !== '' ? mb_substr($note, 0, 255) : null, $m['id']]);
            }
            if (!$opsOnly) {
                // Security policy is fixed by the council: 12-character passwords, 15-minute sessions, no auto-close.
                setting_save('password_min_length', '12');
                setting_save('session_timeout_minutes', '15');
                setting_save('auto_close_days', '0');
                $sm = post('support_model', 'central');
                setting_save('support_model', $sm === 'departmental' ? 'departmental' : 'central');
                $as = post('auth_source', 'local');
                setting_save('auth_source', in_array($as, ['local', 'ldap', 'api'], true) ? $as : 'local');
                setting_save('unit_head_ops', post('unit_head_ops') === '1' ? '1' : '0');
            }
            audit('Updated system settings', $opsOnly ? 'Systems and modules' : 'Modules and security policy');
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        flash('success', t('Settings saved.'));
        redirect('settings.php');
    }

    if ($action === 'save_sla') {
        $clamp = fn(string $v, int $min, int $max, int $def): int => max($min, min($max, (int) ($v !== '' ? $v : $def)));
        foreach (['high', 'medium', 'low'] as $k) {
            $def = SLA_DEFAULTS[ucfirst($k)];
            setting_save('sla_response_hours_' . $k, (string) $clamp(post('response_' . $k), 1, 720, $def['response']));
            setting_save('sla_resolve_hours_' . $k, (string) $clamp(post('resolve_' . $k), 1, 2000, $def['resolve']));
        }
        setting_save('sla_escalate_after_hours', (string) $clamp(post('escalate_after'), 0, 720, SLA_ESCALATE_DEFAULT_HOURS));
        audit('Updated service-level targets', 'SLA settings');
        flash('success', t('Service-level targets saved.'));
        redirect('settings.php#sla');
    }

    if ($action === 'save_template') {
        $id = (int) post('id', '0');
        $subject = post('subject');
        $body = post('body');
        if ($subject === '' || $body === '') {
            flash('error', t('Subject and body are both required.'));
            redirect('settings.php');
        }
        $st = $pdo->prepare('UPDATE notification_templates SET subject = ?, body = ? WHERE id = ?');
        $st->execute([$subject, $body, $id]);
        $name = $pdo->prepare('SELECT name FROM notification_templates WHERE id = ?');
        $name->execute([$id]);
        audit('Edited notification template', (string) $name->fetchColumn());
        flash('success', t('Template saved.'));
        redirect('settings.php');
    }
    if ($action === 'add_priority_rule') {
        $keyword  = mb_strtolower(trim(preg_replace('/\s+/', ' ', post('keyword'))));
        $priority = post('priority');
        if (mb_strlen($keyword) < 2 || mb_strlen($keyword) > 80) {
            flash('error', t('Please enter a keyword of 2 to 80 characters.'));
            redirect('settings.php#priority-keywords');
        }
        if (!in_array($priority, TICKET_PRIORITIES, true)) {
            flash('error', t('Please choose a valid priority.'));
            redirect('settings.php#priority-keywords');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM priority_rules WHERE keyword = ?');
        $dup->execute([$keyword]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('error', t('That keyword already exists.'));
            redirect('settings.php#priority-keywords');
        }
        $pdo->prepare('INSERT INTO priority_rules (keyword, priority, is_active, created_by) VALUES (?, ?, 1, ?)')
            ->execute([$keyword, $priority, $user['id']]);
        audit('Added priority keyword', $keyword . ' → ' . $priority);
        flash('success', t('Keyword added.'));
        redirect('settings.php#priority-keywords');
    }

    if ($action === 'toggle_priority_rule' || $action === 'delete_priority_rule') {
        $st = $pdo->prepare('SELECT * FROM priority_rules WHERE id = ?');
        $st->execute([(int) post('id', '0')]);
        $rule = $st->fetch();
        if (!$rule) {
            flash('error', t('Unknown action.'));
            redirect('settings.php#priority-keywords');
        }
        if ($action === 'delete_priority_rule') {
            $pdo->prepare('DELETE FROM priority_rules WHERE id = ?')->execute([$rule['id']]);
            audit('Deleted priority keyword', $rule['keyword'] . ' → ' . $rule['priority']);
            flash('success', t('Keyword removed.'));
        } else {
            $new = (int) $rule['is_active'] ? 0 : 1;
            $pdo->prepare('UPDATE priority_rules SET is_active = ? WHERE id = ?')->execute([$new, $rule['id']]);
            audit(($new ? 'Enabled' : 'Disabled') . ' priority keyword', $rule['keyword'] . ' → ' . $rule['priority']);
            flash('success', $new ? t('Keyword enabled.') : t('Keyword disabled.'));
        }
        redirect('settings.php#priority-keywords');
    }

    if ($action === 'add_department' || $action === 'edit_department') {
        $name = preg_replace('/\s+/', ' ', post('name'));
        $code = strtoupper(post('code'));
        $id   = (int) post('id', '0');
        $parent = (int) post('parent_id', '0');   // 0 = top level (issues its own ticket code)
        $existing = null;
        if ($action === 'edit_department') {
            $st = $pdo->prepare('SELECT * FROM departments WHERE id = ?');
            $st->execute([$id]);
            $existing = $st->fetch();
            if (!$existing) {
                flash('error', t('Unknown action.'));
                redirect('settings.php#departments');
            }
        }
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            flash('error', t('Please enter a department name of 3 to 120 characters.'));
            redirect('settings.php#departments');
        }
        if ($existing) {
            $parent = (int) ($existing['parent_id'] ?? 0);   // where a department sits is not changed from the edit box
        }
        $parentRow = null;
        if ($parent > 0) {
            $parentRow = department_row($parent);
            if (!$parentRow || $parentRow['parent_id']) {
                flash('error', t('Please choose a valid Jabatan.'));
                redirect('settings.php#departments');
            }
        }
        // A code only has to be unique among siblings: top-level codes among top-level departments,
        // a Bahagian's suffix among the Bahagian of the same Jabatan (shown as KHP-IT).
        $sib = $pdo->prepare('SELECT code FROM departments WHERE COALESCE(parent_id, 0) = ? AND id <> ?');
        $sib->execute([$parent, $existing ? (int) $existing['id'] : 0]);
        $taken = array_values(array_filter($sib->fetchAll(PDO::FETCH_COLUMN)));
        $locked = $existing && (int) $existing['ticket_seq'] > 0;
        if ($locked) {
            $code = $existing['code'];                       // tickets already carry this code: never change it
        } elseif ($code === '') {
            $code = propose_department_code($name, $taken);   // nothing typed: use the system's proposal
        }
        if (!valid_department_code((string) $code)) {
            flash('error', t('The ticket code must be 2 to 5 letters or digits, starting with a letter (e.g. PWD).'));
            redirect('settings.php#departments');
        }
        if (in_array($code, $taken, true)) {
            flash('error', $parentRow ? t('The code :code is already used under :parent.', ['code' => $parentRow['code'] . '-' . $code, 'parent' => $parentRow['name']])
                                      : t('The code :code is already used by another department.', ['code' => $code]));
            redirect('settings.php#departments');
        }
        $fullCode = $parentRow ? $parentRow['code'] . '-' . $code : $code;
        $dupName = $pdo->prepare('SELECT COUNT(*) FROM departments WHERE name = ? AND id <> ?');
        $dupName->execute([$name, $existing ? $existing['id'] : 0]);
        if ((int) $dupName->fetchColumn() > 0) {
            flash('error', t('A department with that name already exists.'));
            redirect('settings.php#departments');
        }
        if ($existing) {
            $pdo->prepare('UPDATE departments SET name = ?, code = ? WHERE id = ?')->execute([$name, $code, $existing['id']]);
            $changes = [];
            if ($existing['name'] !== $name) { $changes[] = $existing['name'] . ' → ' . $name; }
            if ($existing['code'] !== $code) { $changes[] = 'code ' . $existing['code'] . ' → ' . $code; }
            audit('Edited department', $changes ? implode('; ', $changes) : $name, (int) $existing['id']);
            flash('success', t('Department saved.'));
        } else {
            $pdo->prepare('INSERT INTO departments (name, code, parent_id) VALUES (?, ?, ?)')->execute([$name, $code, $parent ?: null]);
            $newId = (int) $pdo->lastInsertId();
            audit('Added department', $name . ' (' . $fullCode . ')' . ($parentRow ? ' under ' . $parentRow['name'] : ''), $newId);
            flash('success', $parentRow ? t('":name" added under :parent. Its tickets will be numbered :code-0001 onwards.', ['name' => $name, 'parent' => $parentRow['name'], 'code' => $fullCode])
                                        : t('":name" added. Its tickets will be numbered :code-0001 onwards.', ['name' => $name, 'code' => $code]));
        }
        redirect('settings.php#departments');
    }

    if ($action === 'add_system') {
        $name = preg_replace('/\s+/', ' ', post('name'));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', t('Please enter a system name of 2 to 120 characters.'));
            redirect('settings.php#modules');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM systems WHERE LOWER(name) = LOWER(?)');
        $dup->execute([$name]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('error', t('A system with that name already exists.'));
            redirect('settings.php#modules');
        }
        $next = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM systems')->fetchColumn();
        $pdo->prepare('INSERT INTO systems (name, is_enabled, sort_order) VALUES (?, 1, ?)')->execute([$name, $next]);
        $sysId = (int) $pdo->lastInsertId();
        // Every system starts with a General module so tickets can be raised at once.
        $pdo->prepare('INSERT INTO modules (system_id, name, sort_order) VALUES (?, ?, 1)')->execute([$sysId, 'Umum']);
        audit('Added system', $name);
        flash('success', t('System :name added with an "Umum" module. Add its other modules below.', ['name' => $name]));
        redirect('settings.php#modules');
    }

    if ($action === 'delete_system') {
        $st = $pdo->prepare('SELECT * FROM systems WHERE id = ?');
        $st->execute([(int) post('id', '0')]);
        $sys = $st->fetch();
        if (!$sys) {
            flash('error', t('Unknown action.'));
            redirect('settings.php#modules');
        }
        if (system_usage_count($sys['name']) > 0) {
            flash('error', t('":name" is used by existing tickets. Disable it instead of removing it.', ['name' => $sys['name']]));
            redirect('settings.php#modules');
        }
        $pdo->prepare('DELETE FROM systems WHERE id = ?')->execute([$sys['id']]);   // its modules go with it
        audit('Deleted system', $sys['name']);
        flash('success', t('System removed.'));
        redirect('settings.php#modules');
    }

    if ($action === 'add_module') {
        $name  = preg_replace('/\s+/', ' ', post('name'));
        $sysId = (int) post('system_id', '0');
        $st = $pdo->prepare('SELECT * FROM systems WHERE id = ?');
        $st->execute([$sysId]);
        $sys = $st->fetch();
        if (!$sys) {
            flash('error', t('Please choose a valid system or module.'));
            redirect('settings.php#modules');
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', t('Please enter a module name of 2 to 120 characters.'));
            redirect('settings.php#modules');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM modules WHERE system_id = ? AND LOWER(name) = LOWER(?)');
        $dup->execute([$sysId, $name]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('error', t('A module with that name already exists.'));
            redirect('settings.php#modules');
        }
        $next = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM modules WHERE system_id = ' . $sysId)->fetchColumn();
        $pdo->prepare('INSERT INTO modules (system_id, name, sort_order) VALUES (?, ?, ?)')->execute([$sysId, $name, $next]);
        audit('Added module', $sys['name'] . ' · ' . $name);
        flash('success', t('Module :name added to :system.', ['name' => $name, 'system' => $sys['name']]));
        redirect('settings.php#modules');
    }

    if ($action === 'delete_module') {
        $st = $pdo->prepare('SELECT m.*, s.name AS system_name FROM modules m JOIN systems s ON s.id = m.system_id WHERE m.id = ?');
        $st->execute([(int) post('id', '0')]);
        $module = $st->fetch();
        if (!$module) {
            flash('error', t('Unknown action.'));
            redirect('settings.php#modules');
        }
        if (module_usage_count($module['system_name'], $module['name']) > 0) {
            flash('error', t('":name" is used by existing tickets and cannot be removed.', ['name' => $module['system_name'] . ' · ' . $module['name']]));
            redirect('settings.php#modules');
        }
        $pdo->prepare('DELETE FROM modules WHERE id = ?')->execute([$module['id']]);
        audit('Deleted module', $module['system_name'] . ' · ' . $module['name']);
        flash('success', t('Module removed.'));
        redirect('settings.php#modules');
    }

    if ($action === 'add_submodule') {
        $name = preg_replace('/\s+/', ' ', trim(post('name')));
        $st = $pdo->prepare('SELECT m.*, s.name AS system_name FROM modules m JOIN systems s ON s.id = m.system_id WHERE m.id = ?');
        $st->execute([(int) post('module_id', '0')]);
        $module = $st->fetch();
        if (!$module) {
            flash('error', t('Please choose a valid system or module.'));
            redirect('settings.php#modules');
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', t('Please enter a sub-module name of 2 to 120 characters.'));
            redirect('settings.php#modules');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM submodules WHERE module_id = ? AND LOWER(name) = LOWER(?)');
        $dup->execute([$module['id'], $name]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('error', t('A sub-module with that name already exists.'));
            redirect('settings.php#modules');
        }
        $next = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM submodules WHERE module_id = ?');
        $next->execute([$module['id']]);
        $pdo->prepare('INSERT INTO submodules (module_id, name, sort_order) VALUES (?, ?, ?)')->execute([$module['id'], $name, (int) $next->fetchColumn()]);
        audit('Added sub-module', $module['system_name'] . ' · ' . $module['name'] . ' · ' . $name);
        flash('success', t('Sub-module :name added to :module.', ['name' => $name, 'module' => $module['system_name'] . ' · ' . $module['name']]));
        redirect('settings.php#modules');
    }

    if ($action === 'delete_submodule') {
        $st = $pdo->prepare('SELECT sm.*, m.name AS module_name, s.name AS system_name FROM submodules sm JOIN modules m ON m.id = sm.module_id JOIN systems s ON s.id = m.system_id WHERE sm.id = ?');
        $st->execute([(int) post('id', '0')]);
        $sub = $st->fetch();
        if (!$sub) {
            flash('error', t('Unknown action.'));
            redirect('settings.php#modules');
        }
        $label = $sub['system_name'] . ' · ' . $sub['module_name'] . ' · ' . $sub['name'];
        if (submodule_usage_count($sub['system_name'], $sub['module_name'], $sub['name']) > 0) {
            flash('error', t('":name" is used by existing tickets and cannot be removed.', ['name' => $label]));
            redirect('settings.php#modules');
        }
        $pdo->prepare('DELETE FROM submodules WHERE id = ?')->execute([$sub['id']]);
        audit('Deleted sub-module', $label);
        flash('success', t('Sub-module removed.'));
        redirect('settings.php#modules');
    }

    if ($action === 'add_vendor' || $action === 'update_vendor') {
        $name    = preg_replace('/\s+/', ' ', post('name'));
        $contact = post('contact_name');
        $email   = mb_strtolower(post('email'));
        $phone   = post('phone');
        $vid     = (int) post('id', '0');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', t('Please enter a vendor name of 2 to 120 characters.'));
            redirect('settings.php#vendors');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', t('Please enter a valid e-mail address.'));
            redirect('settings.php#vendors');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM vendors WHERE LOWER(name) = LOWER(?) AND id <> ?');
        $dup->execute([$name, $vid]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('error', t('A vendor with that name already exists.'));
            redirect('settings.php#vendors');
        }
        if ($action === 'add_vendor') {
            $pdo->prepare('INSERT INTO vendors (name, contact_name, email, phone) VALUES (?, ?, ?, ?)')
                ->execute([$name, $contact !== '' ? $contact : null, $email !== '' ? $email : null, $phone !== '' ? $phone : null]);
            audit('Added vendor', $name);
            flash('success', t('Vendor :name added.', ['name' => $name]));
        } else {
            $pdo->prepare('UPDATE vendors SET name = ?, contact_name = ?, email = ?, phone = ? WHERE id = ?')
                ->execute([$name, $contact !== '' ? $contact : null, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $vid]);
            audit('Updated vendor', $name);
            flash('success', t('Vendor saved.'));
        }
        redirect('settings.php#vendors');
    }

    if ($action === 'toggle_vendor') {
        $st = $pdo->prepare('SELECT * FROM vendors WHERE id = ?');
        $st->execute([(int) post('id', '0')]);
        $v = $st->fetch();
        if (!$v) {
            flash('error', t('Unknown action.'));
            redirect('settings.php#vendors');
        }
        $new = (int) $v['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE vendors SET is_active = ? WHERE id = ?')->execute([$new, $v['id']]);
        audit(($new ? 'Activated' : 'Deactivated') . ' vendor', $v['name']);
        flash('success', $new ? t('Vendor activated.') : t('Vendor deactivated. Tickets already with them keep their record.'));
        redirect('settings.php#vendors');
    }

    if ($action === 'mail_test') {
        if (!mail_available()) {
            flash('error', mail_status_text());
            redirect('settings.php#email');
        }
        $id = mail_enqueue($user['email'], $user['name'], '[eTiket] ' . t('Test e-mail'),
            t('Hello :name,', ['name' => $user['name']]) . "\n\n" . t('This is a test message from eTiket. If you can read it, e-mail delivery is working.') . "\n\n" . mail_absolute_url('dashboard.php'));
        setting_save('mail_backoff_until', '0');
        [$sent, $failed] = mail_flush_queue(MAIL_FLUSH_PER_PAGE, true);
        if ($sent > 0 && $failed === 0) {
            audit('Sent test e-mail', $user['email']);
            flash('success', t('Test e-mail sent to :email. Check the inbox (or Mailpit at http://localhost:8025).', ['email' => $user['email']]));
        } else {
            $st = $pdo->prepare('SELECT last_error FROM mail_queue WHERE id = ?');
            $st->execute([$id]);
            flash('error', t('The test e-mail could not be sent: :error', ['error' => (string) $st->fetchColumn()]));
        }
        redirect('settings.php#email');
    }

    if ($action === 'mail_compose') {
        $target = post('mail_compose_target', 'default');
        setting_save('mail_compose_target', in_array($target, ['default', 'gmail', 'outlook'], true) ? $target : 'default');
        audit('Updated e-mail compose target', $target);
        flash('success', t('Settings saved.'));
        redirect('settings.php#email');
    }

    if ($action === 'import_staff') {
        $f = $_FILES['staff_file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) {
            flash('error', t('Please choose a CSV or Excel (.xlsx) file of up to 5 MB.'));
            redirect('settings.php#staff');
        }
        try {
            $rows = read_table_upload($f['tmp_name'], (string) $f['name']);
            $r = staff_directory_import($rows);
        } catch (Throwable $ex) {
            flash('error', t('The file could not be read. Save it as CSV from Excel and try again.'));
            redirect('settings.php#staff');
        }
        if ($r['error'] === 'columns') {
            flash('error', t('Column headings not recognised. The first row must name the staff number and the Bahagian (and optionally the Jabatan), for example: No. Staf, Nama, Jabatan, Bahagian.'));
            redirect('settings.php#staff');
        }
        audit('Imported Senarai staf (HR)', $r['imported'] . ' rows, ' . count($r['unmatched']) . ' unmatched');
        flash('success', t(':n staff imported; :moved existing accounts moved to their Bahagian.', ['n' => $r['imported'], 'moved' => (int) ($r['moved'] ?? 0)])
            . ((int) ($r['phones'] ?? 0) > 0 ? ' ' . t(':n phone numbers filled in from the list.', ['n' => (int) $r['phones']]) : ''));
        if ($r['unmatched']) {
            flash('error', t('Not imported (Bahagian not found in eTiket): :list', ['list' => implode(' · ', array_slice($r['unmatched'], 0, 15)) . (count($r['unmatched']) > 15 ? ' …' : '')]));
        }
        redirect('settings.php#staff');
    }

    if ($action === 'save_mystaff_codes') {
        $changed = 0;
        foreach ((array) ($_POST['dept'] ?? []) as $rowId => $deptId) {
            $deptId = (int) $deptId;
            if ($deptId && !department_row($deptId)) {
                continue;
            }
            $st = $pdo->prepare('SELECT * FROM mystaff_codes WHERE id = ?');
            $st->execute([(int) $rowId]);
            $row = $st->fetch();
            if (!$row || (int) $row['department_id'] === $deptId) {
                continue;
            }
            $pdo->prepare("UPDATE mystaff_codes SET department_id = ?, source = 'manual' WHERE id = ?")->execute([$deptId ?: null, $row['id']]);
            audit('Set MySTAFF code', trim($row['department_code'] . ' / ' . $row['division_code'], ' /') . ' -> ' . ($deptId ? department_label($deptId) : 'not set'), $deptId ?: null);
            $changed++;
        }
        flash('success', t(':n code(s) updated. Staff are placed by the new setting at their next sign-in.', ['n' => $changed]));
        redirect('settings.php#mystaff-codes');
    }

    if ($action === 'forget_mystaff_code') {
        $pdo->prepare('DELETE FROM mystaff_codes WHERE id = ?')->execute([(int) post('id')]);
        audit('Removed MySTAFF code');
        flash('success', t('Code removed. It is learned again at the next sign-in that carries it.'));
        redirect('settings.php#mystaff-codes');
    }

    if ($action === 'clear_staff') {
        $pdo->exec('DELETE FROM staff_directory');
        audit('Cleared Senarai staf (HR)');
        flash('success', t('Staff list cleared.'));
        redirect('settings.php#staff');
    }

    if ($action === 'mail_retry') {
        $pdo->exec("UPDATE mail_queue SET status = 'pending', attempts = 0 WHERE status = 'failed'");
        setting_save('mail_backoff_until', '0');
        [$sent, $failed] = mail_flush_queue(20, true);
        flash($failed ? 'error' : 'success', t(':sent sent, :failed failed.', ['sent' => $sent, 'failed' => $failed]));
        redirect('settings.php#email');
    }

    flash('error', t('Unknown action.'));
    redirect('settings.php');
}

$templates = db()->query('SELECT * FROM notification_templates ORDER BY id')->fetchAll();
$priorityRules = priority_rules();
$departmentsFull = departments_detailed();
$modulesBySystem = modules_by_system();
$subsByModule = submodules_by_module();
$vendorList = vendors();
$staffDir = db()->query('SELECT COUNT(*) AS n, MAX(updated_at) AS at FROM staff_directory')->fetch();
$staffUnplaced = (int) db()->query("SELECT COUNT(*) FROM users u JOIN departments d ON d.id = u.department_id WHERE u.role = 'user' AND d.parent_id IS NULL AND u.staff_id IS NOT NULL AND u.staff_id NOT IN (SELECT staff_id FROM staff_directory)")->fetchColumn();
try {
    $mystaffCodes = db()->query('SELECT * FROM mystaff_codes ORDER BY (department_id IS NOT NULL), department_code, division_code')->fetchAll();
} catch (Throwable $e) {
    $mystaffCodes = [];
}
$mailCounts = mail_queue_counts();
$recentMail = db()->query('SELECT id, to_email, subject, status, attempts, last_error, created_at, sent_at FROM mail_queue ORDER BY id DESC LIMIT 10')->fetchAll();
$pageTitle = $opsOnly ? t('Operational settings') : t('System settings');
$activeNav = 'settings';
require __DIR__ . '/includes/layout/header.php';
?>
<?php if ($opsOnly): ?>
<div class="content-head"><h1><?= e(t('Operational settings')) ?><span class="badge-gold-header"><?= e(t('Delegated')) ?></span></h1><p><?= e(t('Delegated by the Ketua Bahagian. Security policy, departments, MySTAFF codes and the Admin or Ketua Unit accounts stay with the Ketua Bahagian; every change here is recorded under your name.')) ?></p></div>
<?php else: ?>
<div class="content-head"><h1><?= e(t('System settings')) ?><span class="badge-gold-header"><?= e(t('System-wide')) ?></span></h1><p><?= e(t('Changes here apply to every department on :app.', ['app' => $appName])) ?></p></div>
<?php endif; ?>
<?php $jump = [['modules', t('Systems and modules')]];
      if (!$opsOnly) { $jump[] = ['security', t('Security policy')]; }
      $jump[] = ['vendors', t('Vendors')];
      if (!$opsOnly) { $jump[] = ['departments', t('Departments and ticket codes')]; }
      $jump[] = ['staff', t('Staff list (HR)')];
      if (!$opsOnly) { $jump[] = ['mystaff-codes', t('Bahagian codes (MySTAFF)')]; }
      foreach ([['sla', t('Service-level targets')], ['priority-keywords', t('Priority keywords')], ['email', t('E-mail delivery')], ['templates', t('Notification templates')]] as $j) { $jump[] = $j; } ?>
<nav class="set-nav" aria-label="<?= e(t('Jump to')) ?>"><span class="set-nav-label"><?= e(t('Jump to')) ?>:</span><?php foreach ($jump as [$id, $label]): ?><a href="#<?= $id ?>"><?= e($label) ?></a><?php endforeach; ?></nav>

<form method="post" action="<?= e(url('settings.php')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_policy">

  <div class="panel gold-edge" id="modules">
    <div class="panel-head"><h3><?= e(t('Systems and modules')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
    <?php $allSystems = systems(); $byKind = ['internal' => [], 'vendor' => [], 'external' => []];
          foreach ($allSystems as $sys) { $byKind[in_array($sys['kind'] ?? 'internal', SYSTEM_KINDS, true) ? $sys['kind'] : 'internal'][] = $sys; } ?>
    <div class="sys-tools">
      <input type="search" id="sys-filter" placeholder="<?= e(t('Search systems…')) ?>" aria-label="<?= e(t('Search systems…')) ?>" autocomplete="off">
      <span class="sys-count"><?= e(tn(count($allSystems), ':n system', ':n systems')) ?> · <?= e(count($byKind['internal']) . ' ' . t('Internal')) ?> · <?= e(count($byKind['vendor']) . ' ' . t('Vendor system')) ?> · <?= e(count($byKind['external']) . ' ' . t('External agency')) ?></span>
      <span class="sys-tools-actions"><button type="button" class="btn-text" data-sys-open><?= e(t('Expand all')) ?></button><button type="button" class="btn-text" data-sys-close><?= e(t('Collapse all')) ?></button></span>
    </div>
    <div class="panel-body" id="sys-list">
      <?php foreach ($byKind as $kindKey => $list): if (!$list) { continue; } ?>
      <div class="sys-group"><?= e(system_kind_label($kindKey)) ?> <span class="muted">(<?= count($list) ?>)</span></div>
      <?php foreach ($list as $sys): $sysUsed = system_usage_count($sys['name']); $mods = $modulesBySystem[$sys['name']] ?? []; ?>
        <details class="sys-acc" data-name="<?= e(mb_strtolower($sys['name'] . ' ' . implode(' ', array_column($mods, 'name')))) ?>">
          <summary>
            <span class="chev" aria-hidden="true">&#9656;</span>
            <span class="sys-title"><span class="st-name"><?= e($sys['name']) ?> <?= system_kind_tag($sys['kind'] ?? 'internal') ?></span>
              <span class="st-desc"><?= e(tn(count($mods), ':n module', ':n modules')) ?> · <?= $sysUsed ? e(tn($sysUsed, ':n ticket or rule refers to this system.', ':n tickets or rules refer to this system.')) : e(t('Not used by any ticket yet.')) ?><?php if (!empty($sys['vendor_id'])): foreach ($vendorList as $v): if ((int) $v['id'] === (int) $sys['vendor_id']): ?> · <?= e($v['name']) ?><?php endif; endforeach; endif; ?></span></span>
            <label class="toggle" title="<?= e(t('Enable :name', ['name' => $sys['name']])) ?>"><input type="checkbox" name="systems[]" value="<?= (int) $sys['id'] ?>" <?= (int) $sys['is_enabled'] ? 'checked' : '' ?> aria-label="<?= e(t('Enable :name', ['name' => $sys['name']])) ?>"><span class="track"></span></label>
          </summary>
          <div class="sys-body">
            <div class="sys-body-main">
              <div class="module-chips">
                <?php foreach ($mods as $m): $used = module_usage_count($sys['name'], $m['name']); ?>
                  <span class="chip" title="<?= e($used ? tn($used, ':n ticket or rule', ':n tickets or rules') : t('Not used by any ticket yet.')) ?>"><?= e($m['name']) ?><?php if (!$used): ?><button type="submit" form="module-remove" name="id" value="<?= (int) $m['id'] ?>" class="chip-x" aria-label="<?= e(t('Remove module ":name"?', ['name' => $m['name']])) ?>" data-confirm-text="<?= e(t('Remove module ":name"?', ['name' => $m['name']])) ?>">&times;</button><?php endif; ?></span>
                <?php endforeach; ?>
                <span class="chip chip-add">
                  <input type="text" form="module-add-<?= (int) $sys['id'] ?>" name="name" minlength="2" maxlength="120" placeholder="<?= e(t('Add module…')) ?>" aria-label="<?= e(t('New module for :system', ['system' => $sys['name']])) ?>">
                  <button type="submit" form="module-add-<?= (int) $sys['id'] ?>" class="btn-text" style="padding:0;"><?= e(t('Add')) ?></button>
                </span>
              </div>
              <?php if ($mods): $subTotal = 0; foreach ($mods as $m) { $subTotal += count($subsByModule[(int) $m['id']] ?? []); } ?>
              <details class="submod-box" <?= $subTotal ? 'open' : '' ?>>
                <summary><?= e(t('Sub-modules')) ?> (<?= (int) $subTotal ?>) <span class="muted">· <?= e(t('optional third level: the submit form asks for one when a module has sub-modules')) ?></span></summary>
                <?php foreach ($mods as $m): $subs = $subsByModule[(int) $m['id']] ?? []; ?>
                  <div class="submod-row">
                    <span class="submod-label"><?= e($m['name']) ?> &rsaquo;</span>
                    <div class="module-chips">
                      <?php foreach ($subs as $sm): $smUsed = submodule_usage_count($sys['name'], $m['name'], $sm['name']); ?>
                        <span class="chip" title="<?= e($smUsed ? tn($smUsed, ':n ticket or rule', ':n tickets or rules') : t('Not used by any ticket yet.')) ?>"><?= e($sm['name']) ?><?php if (!$smUsed): ?><button type="submit" form="submodule-remove" name="id" value="<?= (int) $sm['id'] ?>" class="chip-x" aria-label="<?= e(t('Remove sub-module ":name"?', ['name' => $sm['name']])) ?>" data-confirm-text="<?= e(t('Remove sub-module ":name"?', ['name' => $sm['name']])) ?>">&times;</button><?php endif; ?></span>
                      <?php endforeach; ?>
                      <span class="chip chip-add">
                        <input type="text" form="submodule-add-<?= (int) $m['id'] ?>" name="name" minlength="2" maxlength="120" placeholder="<?= e(t('Add sub-module…')) ?>" aria-label="<?= e(t('New sub-module for :module', ['module' => $m['name']])) ?>">
                        <button type="submit" form="submodule-add-<?= (int) $m['id'] ?>" class="btn-text" style="padding:0;"><?= e(t('Add')) ?></button>
                      </span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </details>
              <?php endif; ?>
              <?php if (!$sysUsed): ?><div class="st-desc" style="margin-top:8px;"><button type="submit" form="system-remove" name="id" value="<?= (int) $sys['id'] ?>" class="btn-text danger" style="font-size:12.5px;padding:0;" data-confirm-text="<?= e(t('Remove system ":name" and its modules?', ['name' => $sys['name']])) ?>"><?= e(t('Remove')) ?></button> · <?= e(t('Not used by any ticket yet.')) ?></div><?php endif; ?>
            </div>
            <div class="sys-body-side">
              <select name="kind_for[<?= (int) $sys['id'] ?>]" aria-label="<?= e(t('Kind of system for :name', ['name' => $sys['name']])) ?>" title="<?= e(t('Who owns this system')) ?>">
                <?php foreach (SYSTEM_KINDS as $k): ?><option value="<?= $k ?>" <?= ($sys['kind'] ?? 'internal') === $k ? 'selected' : '' ?>><?= e(system_kind_label($k)) ?></option><?php endforeach; ?>
              </select>
              <select name="vendor_for[<?= (int) $sys['id'] ?>]" aria-label="<?= e(t('Default vendor for :name', ['name' => $sys['name']])) ?>" title="<?= e(t('Default vendor')) ?>">
                <option value="0"><?= e(t('No default vendor')) ?></option>
                <?php foreach ($vendorList as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) ($sys['vendor_id'] ?? 0) === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['name']) ?></option><?php endforeach; ?>
              </select>
              <input type="text" name="note_for[<?= (int) $sys['id'] ?>]" value="<?= e((string) ($sys['note'] ?? '')) ?>" maxlength="255" placeholder="<?= e(t('Note shown to staff, e.g. who really runs it')) ?>" aria-label="<?= e(t('Note for :name', ['name' => $sys['name']])) ?>">
            </div>
          </div>
        </details>
      <?php endforeach; endforeach; ?>
      <div class="sys-none empty" hidden><strong><?= e(t('No system matches')) ?></strong></div>
    </div>
    <div class="panel-body pad" style="border-top:1px solid var(--line);">
      <div class="toolbar" style="margin-bottom:0;">
        <input type="search" form="system-add" name="name" required minlength="2" maxlength="120" placeholder="<?= e(t('New system name, e.g. Parking Payment Portal')) ?>" aria-label="<?= e(t('New system name')) ?>">
        <button type="submit" form="system-add" class="btn btn-gold btn-sm"><?= e(t('Add system')) ?></button>
      </div>
      <div class="helptext"><?= e(t('Mark who really owns each system: Internal (BTM), Vendor system (an outside company maintains it) or External agency (JPA, KPKT, MAMPU...). The note is shown to the submitter and the IT team.')) ?> <?= e(t('Staff pick a system, then one of its modules, when they submit a ticket. Switch a system off to hide it from the form; remove a system or module only while nothing refers to it. Ticket numbers come from the department, not from here.')) ?></div>
    </div>
  </div>

  <?php if ($opsOnly): ?>
  <div class="form-actions" style="margin:-4px 0 18px;"><button type="submit" class="btn btn-gold"><?= e(t('Save changes')) ?></button></div>
  <?php else: ?>
  <div class="panel gold-edge" id="security">
    <div class="panel-head"><h3><?= e(t('Security policy')) ?></h3></div>
    <div class="panel-body pad">
      <div class="form-grid">
        <div class="field span2">
          <label><?= e(t('Fixed policy')) ?></label>
          <div class="kv-row"><span class="k"><?= e(t('Minimum password length')) ?></span><span class="v"><?= e(t(':n characters', ['n' => 12])) ?></span></div>
          <div class="kv-row"><span class="k"><?= e(t('Session timeout')) ?></span><span class="v"><?= e(t(':n minutes', ['n' => 15])) ?></span></div>
          <div class="kv-row"><span class="k"><?= e(t('Auto-close resolved tickets')) ?></span><span class="v"><?= e(t('Never — the Ketua Unit checks and finishes each ticket')) ?></span></div>
          <div class="helptext"><?= e(t('These values are set by council policy and are not changed from this screen. Every resolved ticket waits for the Ketua Unit to check and finish it.')) ?></div>
        </div>
        <div class="field span2">
          <label><?= e(t('Sign-in source')) ?></label>
          <div class="radio-stack">
            <?php foreach (auth_sources() as $key => [$label, $desc]): ?>
            <label class="radio-row"><input type="radio" name="auth_source" value="<?= $key ?>" <?= setting('auth_source', 'local') === $key ? 'checked' : '' ?>>
              <span><strong><?= e($label) ?></strong><br><span class="muted"><?= e($desc) ?></span></span></label>
            <?php endforeach; ?>
          </div>
          <div class="helptext"><?= e(t('Staff always sign in with their staff ID. This only decides where the password is checked; roles and departments stay in eTiket. Vendor logins always use the eTiket password.')) ?>
            <?php $src = setting('auth_source', 'local'); if ($src === 'ldap' && empty($CONFIG['auth']['ldap']['host'])): ?><br><strong><?= e(t('The LDAP server is not set in config/config.php yet, so staff cannot sign in until it is.')) ?></strong>
            <?php elseif ($src === 'api' && empty($CONFIG['auth']['api']['url'])): ?><br><strong><?= e(t('The login service address is not set in config/config.php yet, so staff cannot sign in until it is.')) ?></strong>
            <?php elseif ($src === 'api'): $ms = mbas_api_status(); ?><br>
              <?php if ($ms === null || isset($ms['http'])): ?><strong><?= e(t('REST API MBAS could not be reached or rejected eTiket\'s token (:detail). Staff cannot sign in until this is fixed; the Ketua Bahagian can still use the eTiket password.', ['detail' => $ms ? 'HTTP ' . $ms['http'] . ' ' . $ms['message'] : t('no answer')])) ?></strong>
              <?php else: $ep = $ms['sources']['epbt'] ?? []; $ad = $ms['sources']['ad'] ?? []; ?><?= e(t('MySTAFF is answering. ePBT: :epbt. Active Directory: :ad.', ['epbt' => !empty($ep['available']) ? t('available') : t('not available') . ($ep['reason'] ?? '' ? ' (' . $ep['reason'] . ')' : ''), 'ad' => !empty($ad['available']) ? t('available') : t('not available') . ($ad['reason'] ?? '' ? ' (' . $ad['reason'] . ')' : '')])) ?>
              <?php endif; ?><br><?= e(t('Accounts are created automatically on first sign-in from the MySTAFF profile (name, e-mail, phone, department).')) ?>
              <?php if (setting('mbas_api_last_error', '') !== ''): ?><br><span class="muted"><?= e(t('Last error: :detail', ['detail' => setting('mbas_api_last_error')])) ?></span><?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="field span2">
          <label><?= e(t('Delegation to Ketua Unit')) ?></label>
          <div class="radio-stack">
            <label class="radio-row"><input type="checkbox" name="unit_head_ops" value="1" <?= setting('unit_head_ops', '0') === '1' ? 'checked' : '' ?>>
              <span><strong><?= e(t('Ketua Unit may manage operational settings and accounts')) ?></strong><br><span class="muted"><?= e(t('Gives every Ketua Unit an Operational settings menu: systems and modules, vendors, staff list, service-level targets, priority keywords, e-mail delivery and templates, plus Manage PICs and Vendor accounts. Security policy, departments, MySTAFF codes and the Admin or Ketua Unit accounts stay with the Ketua Bahagian. Every change is recorded in the audit log under the name of who made it.')) ?></span></span></label>
          </div>
        </div>
        <div class="field span2">
          <label><?= e(t('Support model')) ?></label>
          <div class="radio-stack">
            <label class="radio-row"><input type="radio" name="support_model" value="central" <?= setting('support_model', 'central') !== 'departmental' ? 'checked' : '' ?>>
              <span><strong><?= e(t('Central IT helpdesk')) ?></strong><br><span class="muted"><?= e(t('One IT team (every Admin) sees and handles tickets from all departments, can be assigned any ticket, and manages user accounts for everyone.')) ?></span></span></label>
            <label class="radio-row"><input type="radio" name="support_model" value="departmental" <?= setting('support_model', 'central') === 'departmental' ? 'checked' : '' ?>>
              <span><strong><?= e(t('Per-department IT teams')) ?></strong><br><span class="muted"><?= e(t("Each department's Admins see only their own department's tickets and users. Super Admins see everything either way.")) ?></span></span></label>
          </div>
          <div class="helptext"><?= e(t('Ticket numbers keep the submitter\'s department code in both models.')) ?></div>
        </div>
      </div>
      <div class="form-actions"><button type="submit" class="btn btn-gold"><?= e(t('Save changes')) ?></button></div>
    </div>
  </div>
  <?php endif; ?>
</form>

<form method="post" action="<?= e(url('settings.php')) ?>" id="system-add"><?= csrf_field() ?><input type="hidden" name="action" value="add_system"></form>
<form method="post" action="<?= e(url('settings.php')) ?>" id="system-remove" data-confirm=""><?= csrf_field() ?><input type="hidden" name="action" value="delete_system"></form>
<form method="post" action="<?= e(url('settings.php')) ?>" id="module-remove" data-confirm=""><?= csrf_field() ?><input type="hidden" name="action" value="delete_module"></form>
<form method="post" action="<?= e(url('settings.php')) ?>" id="submodule-remove" data-confirm=""><?= csrf_field() ?><input type="hidden" name="action" value="delete_submodule"></form>
<?php foreach (modules() as $m): ?>
<form method="post" action="<?= e(url('settings.php')) ?>" id="submodule-add-<?= (int) $m['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="add_submodule"><input type="hidden" name="module_id" value="<?= (int) $m['id'] ?>"></form>
<?php endforeach; ?>
<?php foreach (systems() as $sys): ?>
<form method="post" action="<?= e(url('settings.php')) ?>" id="module-add-<?= (int) $sys['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="add_module"><input type="hidden" name="system_id" value="<?= (int) $sys['id'] ?>"></form>
<?php endforeach; ?>

<div class="panel gold-edge" id="vendors">
  <div class="panel-head"><h3><?= e(t('Vendors')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:14px;"><?= e(t('Outside companies a ticket can be passed to when IT cannot fix it. An admin sets the status to "With Vendor", picks the vendor and records their reference number; the SLA clock pauses until the ticket comes back. Each system can name its default vendor above.')) ?></p>
    <div class="form-actions" style="margin:0; padding:0; border:0;">
      <button type="button" class="btn btn-gold btn-sm" data-modal-open="vendor-modal" data-mode="create" data-title-create="<?= e(t('Add vendor')) ?>" data-submit-create="<?= e(t('Add vendor')) ?>" data-field-action="add_vendor"><?= e(t('Add vendor')) ?></button>
    </div>
  </div>
  <div class="panel-body flush" style="border-top:1px solid var(--line);">
    <?php if (!$vendorList): ?>
      <div class="empty"><strong><?= e(t('No vendors yet')) ?></strong></div>
    <?php else: ?>
    <table class="dtable">
      <thead><tr><th><?= e(t('Vendor')) ?></th><th><?= e(t('Contact')) ?></th><th><?= e(t('Email')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Status')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($vendorList as $v): ?>
        <tr>
          <td><?= e($v['name']) ?></td>
          <td><?= e($v['contact_name'] ?: '—') ?></td>
          <td><?= $v['email'] ? '<a class="link-teal" href="mailto:' . e($v['email']) . '">' . e($v['email']) . '</a>' : '—' ?></td>
          <td class="tnum"><?= e($v['phone'] ?: '—') ?></td>
          <td><?= active_badge((int) $v['is_active'] ? 'active' : 'inactive') ?></td>
          <td class="ta-right" style="white-space:nowrap;">
            <button type="button" class="btn-text" data-modal-open="vendor-modal" data-mode="edit" data-title-edit="<?= e(t('Edit vendor')) ?>" data-submit-edit="<?= e(t('Save vendor')) ?>"
                    data-field-action="update_vendor" data-field-id="<?= (int) $v['id'] ?>" data-field-name="<?= e($v['name']) ?>" data-field-contact-name="<?= e((string) $v['contact_name']) ?>" data-field-email="<?= e((string) $v['email']) ?>" data-field-phone="<?= e((string) $v['phone']) ?>"><?= e(t('Edit')) ?></button>
            <form class="inline-form" method="post" action="<?= e(url('settings.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle_vendor"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
              <button type="submit" class="btn-text <?= (int) $v['is_active'] ? 'danger' : '' ?>"><?= e((int) $v['is_active'] ? t('Deactivate') : t('Activate')) ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<?php if (!$opsOnly): ?>
<div class="panel gold-edge" id="departments">
  <div class="panel-head"><h3><?= e(t('Departments and ticket codes')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:14px;"><?= e(t("Every ticket is numbered with its department's code and a running number, e.g. PWD-0035. The system proposes a code from the name; you can change it until the department's first ticket is issued, after which it is locked so existing references stay valid.")) ?></p>
    <p class="static" style="margin-top:-8px;margin-bottom:14px;"><?= e(t('A Bahagian or Unit under a Jabatan gets a short code of its own after the Jabatan\'s, e.g. KHP-IT, and numbers its tickets KHP-IT-0001 onwards.')) ?></p>
    <form method="post" action="<?= e(url('settings.php')) ?>" class="toolbar dept-add" style="margin-bottom:0;" data-taken-codes="<?= e(implode(',', array_filter(array_column($departmentsFull, 'code')))) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_department">
      <input type="search" name="name" required minlength="3" maxlength="120" placeholder="<?= e(t('Department name, e.g. Jabatan Perancangan Bandar')) ?>" aria-label="<?= e(t('Department name')) ?>" data-dept-name>
      <select name="parent_id" aria-label="<?= e(t('Under')) ?>" style="max-width:280px;">
        <option value="0"><?= e(t('Top level — own ticket code')) ?></option>
        <?php foreach ($departmentsFull as $d): if ($d['parent_id']) continue; ?><option value="<?= (int) $d['id'] ?>" data-code="<?= e($d['code']) ?>"><?= e(t('Under')) ?> <?= e($d['name']) ?> (<?= e($d['code']) ?>-…)</option><?php endforeach; ?>
      </select>
      <input type="text" name="code" maxlength="5" pattern="[A-Za-z][A-Za-z0-9]{1,4}" placeholder="<?= e(t('Code')) ?>" aria-label="<?= e(t('Ticket code')) ?>" class="dept-code" data-dept-code autocomplete="off" spellcheck="false">
      <button type="submit" class="btn btn-gold btn-sm"><?= e(t('Add department')) ?></button>
    </form>
    <div class="helptext" data-dept-preview hidden><?= e(t('Tickets will be numbered')) ?> <strong class="mono" data-dept-example></strong> <span data-dept-taken hidden class="text-danger"><?= e(t('(that code is already taken)')) ?></span></div>
  </div>
  <div class="panel-body flush" style="border-top:1px solid var(--line);">
    <table class="dtable">
      <thead><tr><th><?= e(t('Code')) ?></th><th><?= e(t('Department')) ?></th><th><?= e(t('Tickets issued')) ?></th><th><?= e(t('Admins')) ?></th><th><?= e(t('Users')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($departmentsFull as $d): $isChild = (bool) $d['parent_id']; $locked = (int) $d['ticket_seq'] > 0; $full = $isChild ? $d['root_code'] . '-' . $d['code'] : $d['code']; ?>
        <tr>
          <td><span class="mono" style="font-weight:700;"><?php if ($isChild): ?><span class="muted"><?= e($d['root_code']) ?>-</span><?php endif; ?><?= e($d['code']) ?></span><?php if ($locked): ?> <span class="badge badge-inactive" title="<?= e(t('The code is locked because tickets already carry it.')) ?>"><?= e(t('Locked')) ?></span><?php endif; ?></td>
          <td><?= $isChild ? '<span class="muted">└&nbsp;</span>' . e($d['name']) : '<strong>' . e($d['name']) . '</strong>' ?></td>
          <td class="tnum"><?= $locked ? e($full . '-0001 → ' . $full . '-' . str_pad((string) $d['ticket_seq'], 4, '0', STR_PAD_LEFT)) : e(t('None yet')) ?></td>
          <td class="tnum"><?= (int) $d['admin_count'] ?></td>
          <td class="tnum"><?= (int) $d['user_count'] ?></td>
          <td class="ta-right">
            <button type="button" class="btn-text" data-modal-open="dept-modal" data-mode="edit"
                    data-title-edit="<?= e(t('Edit department')) ?> — <?= e($d['name']) ?>" data-submit-edit="<?= e(t('Save department')) ?>"
                    data-field-action="edit_department" data-field-id="<?= (int) $d['id'] ?>" data-field-name="<?= e($d['name']) ?>" data-field-code="<?= e($d['code']) ?>"
                    data-code-prefix="<?= e($isChild ? $d['root_code'] . '-' : '') ?>" data-code-locked="<?= $locked ? '1' : '0' ?>"><?= e(t('Edit')) ?></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php endif; ?>
<div class="panel gold-edge" id="staff">
  <div class="panel-head"><h3><?= e(t('Staff list (HR)')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:10px;"><?= e(t('Upload the staff list from Bahagian Sumber Manusia to place every staff member in the right Bahagian by staff number. It is used at every sign-in and wins over the profile returned by REST API MBAS. Upload it again whenever staff move; rows already there are updated.')) ?></p>
    <div class="kv-row"><span class="k"><?= e(t('Staff in the list')) ?></span><span class="v"><?= (int) $staffDir['n'] ?><?= $staffDir['at'] ? ' · ' . e(t('updated :when', ['when' => fmt_datetime($staffDir['at'])])) : '' ?></span></div>
    <div class="kv-row"><span class="k"><?= e(t('User accounts still on a whole Jabatan')) ?></span><span class="v"><?= $staffUnplaced ?></span></div>
    <form method="post" action="<?= e(url('settings.php')) ?>" enctype="multipart/form-data" class="toolbar" style="margin:12px 0 0;">
      <?= csrf_field() ?><input type="hidden" name="action" value="import_staff">
      <input type="file" name="staff_file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
      <button type="submit" class="btn btn-gold btn-sm"><?= e(t('Import staff list')) ?></button>
      <?php if ((int) $staffDir['n'] > 0): ?>
      <button type="submit" class="btn-text danger" form="clear-staff-form"><?= e(t('Clear list')) ?></button>
      <?php endif; ?>
    </form>
    <form id="clear-staff-form" method="post" action="<?= e(url('settings.php')) ?>" hidden data-confirm="<?= e(t('Remove the whole staff list? Accounts keep their current Bahagian.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="clear_staff"></form>
    <div class="helptext" style="margin-top:8px;"><?= e(t('E-mail and phone columns (Emel, No. Tel) are also read: a phone number on the list fills in any account that has none, so the "call the submitter" button works.')) ?> <?= e(t('CSV or Excel (.xlsx). The first row must be headings; columns are found by name in any order: No. Staf, Nama, Jabatan, Bahagian. Bahagian names are matched to the organisation chart the same way as the REST API MBAS profile.')) ?></div>
  </div>
</div>

<?php if (!$opsOnly): ?>
<div class="panel gold-edge" id="mystaff-codes">
  <div class="panel-head"><h3><?= e(t('Bahagian codes (MySTAFF)')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:10px;"><?= e(t('REST API MBAS sends a Jabatan code and a Bahagian code with every staff profile. eTiket remembers which Bahagian each code belongs to, so staff land in their Bahagian as soon as they sign in. Codes appear here by themselves after the first sign-in that carries them; set the ones marked Not set.')) ?></p>
    <?php if (!$mystaffCodes): ?>
    <div class="helptext"><?= e(t('No codes yet. They appear after the first staff sign-in through REST API MBAS.')) ?></div>
    <?php else: ?>
    <form method="post" action="<?= e(url('settings.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_mystaff_codes">
      <div class="tblwrap"><table class="dtable">
        <thead><tr><th><?= e(t('Code')) ?></th><th><?= e(t('Name sent by MySTAFF')) ?></th><th><?= e(t('Bahagian in eTiket')) ?></th><th><?= e(t('Set by')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($mystaffCodes as $mc): ?>
          <tr>
            <td><strong><?= e(trim($mc['department_code'] . ' / ' . $mc['division_code'], ' /')) ?></strong></td>
            <td><?= e(trim(($mc['department_name'] ?? '') . ' · ' . ($mc['division_name'] ?? ''), ' ·')) ?></td>
            <td><select name="dept[<?= (int) $mc['id'] ?>]" aria-label="<?= e(t('Bahagian in eTiket')) ?>">
              <option value=""><?= e(t('Not set')) ?></option>
              <?php foreach (departments() as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $mc['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['label']) ?></option><?php endforeach; ?>
            </select></td>
            <td><?= e($mc['department_id'] ? t($mc['source'] === 'manual' ? 'Set by hand' : 'Learned at sign-in') : t('Not set')) ?></td>
            <td><button type="submit" class="btn-text danger" form="forget-code-<?= (int) $mc['id'] ?>"><?= e(t('Remove')) ?></button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <div style="margin-top:12px;"><button type="submit" class="btn btn-gold btn-sm"><?= e(t('Save codes')) ?></button></div>
    </form>
    <?php foreach ($mystaffCodes as $mc): ?>
    <form id="forget-code-<?= (int) $mc['id'] ?>" method="post" action="<?= e(url('settings.php')) ?>" hidden><?= csrf_field() ?><input type="hidden" name="action" value="forget_mystaff_code"><input type="hidden" name="id" value="<?= (int) $mc['id'] ?>"></form>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<?php endif; ?>
<div class="panel gold-edge" id="sla">
  <div class="panel-head"><h3><?= e(t('Service-level targets')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:14px;"><?= e(t('Hours from the moment an admin sets the priority. Response is when work starts (In Progress); Resolution is when the ticket is marked Resolved. Time spent On Hold does not count. A ticket past its resolution target is Overdue; past it by the grace period below, it is Escalated to the Super Admins.')) ?></p>
    <form method="post" action="<?= e(url('settings.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_sla">
      <?php $slaT = sla_targets(); ?>
      <div class="tblwrap"><table class="dtable sla-table">
        <thead><tr><th><?= e(t('Priority')) ?></th><th><?= e(t('Response target (hours)')) ?></th><th><?= e(t('Resolution target (hours)')) ?></th></tr></thead>
        <tbody>
        <?php foreach (TICKET_PRIORITIES as $p): $k = strtolower($p); ?>
          <tr>
            <td><?= priority_badge($p) ?></td>
            <td><input type="number" name="response_<?= $k ?>" min="1" max="720" value="<?= (int) $slaT[$p]['response'] ?>" aria-label="<?= e(t(':priority response hours', ['priority' => t($p)])) ?>"></td>
            <td><input type="number" name="resolve_<?= $k ?>" min="1" max="2000" value="<?= (int) $slaT[$p]['resolve'] ?>" aria-label="<?= e(t(':priority resolution hours', ['priority' => t($p)])) ?>"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <div class="form-grid" style="margin-top:14px;">
        <div class="field">
          <label for="escalate-after"><?= e(t('Escalate to Super Admins after (hours past target)')) ?></label>
          <input id="escalate-after" name="escalate_after" type="number" min="0" max="720" value="<?= sla_escalate_after_hours() ?>">
          <div class="helptext"><?= e(t('0 escalates the moment the resolution target passes.')) ?></div>
        </div>
      </div>
      <div class="form-actions"><button type="submit" class="btn btn-gold"><?= e(t('Save targets')) ?></button></div>
    </form>
  </div>
</div>

<div class="panel gold-edge" id="priority-keywords">
  <div class="panel-head"><h3><?= e(t('Priority keywords')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:14px;"><?= e(t("When a new ticket's description contains one of these words, the ticket is given that priority automatically at submission. The highest matching priority wins; if nothing matches, the ticket is set to Medium. Whole words only, any case, English or Bahasa Melayu.")) ?></p>
    <form method="post" action="<?= e(url('settings.php')) ?>" class="toolbar" style="margin-bottom:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_priority_rule">
      <input type="search" name="keyword" required minlength="2" maxlength="80" placeholder="<?= e(t('Keyword or phrase')) ?>" aria-label="<?= e(t('Keyword or phrase')) ?>">
      <select name="priority" aria-label="<?= e(t('Priority')) ?>">
        <?php foreach (TICKET_PRIORITIES as $p): ?><option value="<?= e($p) ?>"><?= e(t($p)) ?></option><?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-gold btn-sm"><?= e(t('Add keyword')) ?></button>
    </form>
  </div>
  <div class="panel-body flush" style="border-top:1px solid var(--line);">
    <?php if (!$priorityRules): ?>
      <div class="empty"><strong><?= e(t('No keywords yet')) ?></strong><?= e(t('Every new ticket will be set to Medium until keywords are added.')) ?></div>
    <?php else: ?>
    <table class="dtable">
      <thead><tr><th><?= e(t('Keyword or phrase')) ?></th><th><?= e(t('Priority')) ?></th><th><?= e(t('Status')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($priorityRules as $r): ?>
        <tr>
          <td><?= e($r['keyword']) ?></td>
          <td><?= priority_badge($r['priority']) ?></td>
          <td><?= (int) $r['is_active'] ? '<span class="badge badge-active"><span class="dot"></span>' . e(t('Enabled')) . '</span>' : '<span class="badge badge-inactive"><span class="dot"></span>' . e(t('Disabled')) . '</span>' ?></td>
          <td class="ta-right">
            <form class="inline-form" method="post" action="<?= e(url('settings.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle_priority_rule"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="btn-text"><?= e((int) $r['is_active'] ? t('Disable') : t('Enable')) ?></button>
            </form>
            <form class="inline-form" method="post" action="<?= e(url('settings.php')) ?>" data-confirm="<?= e(t('Delete keyword ":keyword"?', ['keyword' => $r['keyword']])) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_priority_rule"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="btn-text danger"><?= e(t('Delete')) ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<div class="panel gold-edge" id="email">
  <div class="panel-head"><h3><?= e(t('E-mail delivery')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
  <div class="panel-body pad">
    <div class="kv-row"><span class="k"><?= e(t('Status')) ?></span><span class="v <?= mail_available() ? 'ok' : '' ?>"><?= e(mail_status_text()) ?></span></div>
    <div class="kv-row"><span class="k"><?= e(t('Queue')) ?></span><span class="v"><?= e(t(':pending pending, :sent sent, :failed failed', $mailCounts)) ?></span></div>
    <p class="helptext" style="margin:12px 0 14px;"><?= e(t('Every notification is also e-mailed to its recipient in their language. A few messages are sent on each page load; for reliability, schedule cron/send-mail.php in Task Scheduler. Settings are in config/config.php.')) ?></p>
    <form method="post" action="<?= e(url('settings.php')) ?>" class="form-grid" style="margin-bottom:14px;">
      <?= csrf_field() ?><input type="hidden" name="action" value="mail_compose">
      <div class="field" style="margin-bottom:0;">
        <label for="mail-compose"><?= e(t('Compose e-mails in')) ?></label>
        <div style="display:flex; gap:8px; align-items:center;">
          <select id="mail-compose" name="mail_compose_target">
            <?php foreach (['default' => t("The PC's default mail app (Outlook, Mail…)"), 'gmail' => t('Gmail on the web'), 'outlook' => t('Outlook on the web (Microsoft 365)')] as $v => $label): ?>
              <option value="<?= $v ?>" <?= setting('mail_compose_target', 'default') === $v ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Save')) ?></button>
        </div>
        <div class="helptext"><?= e(t('What happens when an admin clicks a submitter\'s e-mail address on the dashboard or a ticket. Gmail and Outlook open a new browser tab with the address, subject and message already filled in; the admin must be signed in there.')) ?></div>
      </div>
    </form>
    <div class="form-actions" style="margin-top:0;">
      <form method="post" action="<?= e(url('settings.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mail_test"><button type="submit" class="btn btn-gold btn-sm" <?= mail_available() ? '' : 'disabled' ?>><?= e(t('Send test e-mail to me')) ?></button></form>
      <?php if ($mailCounts['failed']): ?>
        <form method="post" action="<?= e(url('settings.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mail_retry"><button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Retry failed')) ?></button></form>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($recentMail): ?>
  <div class="panel-body flush" style="border-top:1px solid var(--line);">
    <table class="dtable">
      <thead><tr><th><?= e(t('Sent')) ?></th><th><?= e(t('To')) ?></th><th><?= e(t('Subject')) ?></th><th><?= e(t('Status')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($recentMail as $mrow): ?>
        <tr>
          <td class="tnum"><?= e(fmt_datetime($mrow['sent_at'] ?: $mrow['created_at'])) ?></td>
          <td><?= e($mrow['to_email']) ?></td>
          <td><?= e(mb_strimwidth($mrow['subject'], 0, 70, '…')) ?></td>
          <td>
            <?php if ($mrow['status'] === 'sent'): ?><span class="badge badge-active"><span class="dot"></span><?= e(t('Sent')) ?></span>
            <?php elseif ($mrow['status'] === 'failed'): ?><span class="badge badge-high" title="<?= e($mrow['last_error']) ?>"><span class="dot"></span><?= e(t('Failed')) ?></span>
            <?php else: ?><span class="badge badge-progress"><span class="dot"></span><?= e(t('Pending')) ?></span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="panel gold-edge" id="templates">
  <div class="panel-head"><h3><?= e(t('Notification templates')) ?></h3></div>
  <div class="panel-body">
    <?php foreach ($templates as $t): ?>
      <div class="setting-row">
        <div><div class="st-name"><?= e(t($t['name'])) ?></div><div class="st-desc"><?= e(t('Subject')) ?>: <?= e($t['subject']) ?> · <?= e(t('Last edited')) ?> <?= e(fmt_datetime($t['updated_at'])) ?></div></div>
        <button type="button" class="btn-text" data-modal-open="template-modal" data-mode="edit"
                data-title-edit="<?= e(t('Edit template')) ?> — <?= e(t($t['name'])) ?>" data-submit-edit="<?= e(t('Save template')) ?>"
                data-field-action="save_template" data-field-id="<?= (int) $t['id'] ?>"
                data-field-subject="<?= e($t['subject']) ?>" data-field-body="<?= e($t['body']) ?>"><?= e(t('Edit')) ?></button>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="modal-overlay" id="vendor-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true">
    <form method="post" action="<?= e(url('settings.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_vendor">
      <input type="hidden" name="id" value="">
      <div class="modal-head"><h3 data-modal-title><?= e(t('Add vendor')) ?></h3><button type="button" class="modal-close" data-modal-close aria-label="<?= e(t('Close')) ?>">&times;</button></div>
      <div class="modal-body">
        <div class="field"><label for="vm-name"><?= e(t('Vendor')) ?></label><input id="vm-name" name="name" type="text" required minlength="2" maxlength="120"></div>
        <div class="field"><label for="vm-contact"><?= e(t('Contact')) ?></label><input id="vm-contact" name="contact_name" type="text" maxlength="120"></div>
        <div class="field"><label for="vm-email"><?= e(t('Email')) ?></label><input id="vm-email" name="email" type="email" maxlength="190"></div>
        <div class="field"><label for="vm-phone"><?= e(t('Phone')) ?></label><input id="vm-phone" name="phone" type="tel" maxlength="40"></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-secondary" data-modal-close><?= e(t('Cancel')) ?></button>
        <button type="submit" class="btn btn-gold" data-modal-submit><?= e(t('Add vendor')) ?></button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="dept-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true">
    <form method="post" action="<?= e(url('settings.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_department">
      <input type="hidden" name="id" value="">
      <div class="modal-head"><h3 data-modal-title><?= e(t('Edit department')) ?></h3><button type="button" class="modal-close" data-modal-close aria-label="<?= e(t('Close')) ?>">&times;</button></div>
      <div class="modal-body">
        <div class="field"><label for="dm-name"><?= e(t('Department name')) ?></label><input id="dm-name" name="name" type="text" required minlength="3" maxlength="120"></div>
        <div class="field"><label for="dm-code"><?= e(t('Ticket code')) ?></label><input id="dm-code" name="code" type="text" maxlength="5" pattern="[A-Za-z][A-Za-z0-9]{1,4}" class="dept-code" autocomplete="off" spellcheck="false">
          <div class="helptext" data-code-help-open><?= e(t('2 to 5 letters or digits, starting with a letter. No tickets carry this code yet, so it can still be changed.')) ?></div>
          <div class="helptext" data-code-help-locked hidden><?= e(t('Locked: tickets already carry this code, so it cannot be changed.')) ?></div></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-secondary" data-modal-close><?= e(t('Cancel')) ?></button>
        <button type="submit" class="btn btn-gold" data-modal-submit><?= e(t('Save department')) ?></button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="template-modal" hidden>
  <div class="modal wide" role="dialog" aria-modal="true">
    <form method="post" action="<?= e(url('settings.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_template">
      <input type="hidden" name="id" value="">
      <div class="modal-head"><h3 data-modal-title><?= e(t('Edit template')) ?></h3><button type="button" class="modal-close" data-modal-close aria-label="<?= e(t('Close')) ?>">&times;</button></div>
      <div class="modal-body">
        <div class="field"><label for="tm-subject"><?= e(t('Subject')) ?></label><input id="tm-subject" name="subject" type="text" required maxlength="190"></div>
        <div class="field"><label for="tm-body"><?= e(t('Body')) ?></label><textarea id="tm-body" name="body" rows="9" required></textarea>
          <div class="helptext"><?= e(t('Placeholders')) ?>: {name}, {username}, {ticket_id}, {module}, {department}, {resolution}.</div></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-secondary" data-modal-close><?= e(t('Cancel')) ?></button>
        <button type="submit" class="btn btn-gold" data-modal-submit><?= e(t('Save template')) ?></button>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
