<?php
/**
 * Authentication and role guards.
 */
declare(strict_types=1);

/** The signed-in user row (with department_name), or null. Cached per request. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id'])) {
        $st = db()->prepare('SELECT u.*, d.name AS department_name, v.name AS vendor_name
                             FROM users u JOIN departments d ON d.id = u.department_id
                             LEFT JOIN vendors v ON v.id = u.vendor_id
                             WHERE u.id = ?');
        $st->execute([(int) $_SESSION['user_id']]);
        $row = $st->fetch();
        if ($row && $row['status'] === 'active') {
            $user = $row;
        } else {
            unset($_SESSION['user_id']);
        }
    }
    return $user;
}

function is_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
        flash('error', 'Please sign in to continue.');
        redirect('login.php');
    }
    return $u;
}

/** Require one of the given roles; anything else is bounced to the dashboard. */
/** Ketua Bahagian powers: the superadmin role, or a Ketua Unit appointed acting Ketua Bahagian (users.acting_head). */
function is_super(array $u): bool
{
    return ($u['role'] ?? '') === 'superadmin' || (($u['role'] ?? '') === 'ketua_unit' && !empty($u['acting_head']));
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true) && !(in_array('superadmin', $roles, true) && is_super($u))) {
        flash('error', 'You do not have access to that page.');
        redirect('dashboard.php');
    }
    return $u;
}

/** The Ketua Bahagian may delegate the operational settings and the PIC / vendor account pages to every Ketua Unit. */
function unit_head_ops_enabled(): bool
{
    return setting('unit_head_ops', '0') === '1';
}

/** Pages a Ketua Unit may open when that delegation is on; the Ketua Bahagian always may. */
function require_ops_access(): array
{
    $u = require_login();
    if (is_super($u) || ($u['role'] === 'ketua_unit' && unit_head_ops_enabled())) {
        return $u;
    }
    flash('error', $u['role'] === 'ketua_unit' ? t('Operational settings are not delegated to Ketua Unit. Ask the Ketua Bahagian.') : 'You do not have access to that page.');
    redirect('dashboard.php');
}

/**
 * Check a username / e-mail and password. Returns the user row or null.
 * Does NOT start the session: the caller decides whether a second factor is
 * needed first, then calls complete_login().
 */
function attempt_login(string $login, string $password): ?array
{
    // Staff sign in with their staff ID; the username or e-mail still works (and is what vendor logins use).
    $st = db()->prepare('SELECT * FROM users WHERE (UPPER(staff_id) = ? OR LOWER(username) = ? OR LOWER(email) = ?) LIMIT 1');
    $st->execute([mb_strtoupper($login), mb_strtolower($login), mb_strtolower($login)]);
    $u = $st->fetch();
    global $CONFIG;
    if (!$u && setting('auth_source', 'local') === 'api' && !empty($CONFIG['auth']['api']['auto_create'])
        && $password !== '' && preg_match('/^[A-Za-z0-9][A-Za-z0-9.@\/-]{2,60}$/', $login)) {
        // No eTiket account yet: if MySTAFF verifies the person, create the account from the profile it returns.
        [$code, $json] = mystaff_verify($login, $password);
        if (mbas_verify_ok($code, $json) && is_array($json['staff'] ?? null)) {
            $u = mystaff_provision($login, $json['staff']);
            $GLOBALS['auth_via'] = 'REST API MBAS (' . (string) ($json['source'] ?? 'epbt') . ')';
        }
        return $u;
    }
    if (!$u || $u['status'] !== 'active' || !auth_password_ok($u, $password)) {
        return null;
    }
    if (staff_directory_apply($u)) {
        $u['department_id'] = staff_directory_lookup((string) $u['staff_id'])['department_id'];
    }
    staff_directory_fill_phone($u);
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    return $u;
}

/** Start the signed-in session for a verified account. */
function complete_login(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']       = (int) $u['id'];
    $_SESSION['last_activity'] = time();
    $_SESSION['lang']          = $u['language'] ?? 'ms';
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$u['id']]);
}

/** "n***@mbas.gov.my" for the verify page, so the address is recognisable but not printed in full. */
function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, 1) . str_repeat('*', max(2, mb_strlen($local) - 1)) . '@' . $domain;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Random, readable temporary password for new accounts. */
function generate_temp_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < 8; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'Tmp-' . $out;
}

/** Derive a unique username from an e-mail address. */
/**
 * Check the password according to System settings > Sign-in source:
 *   local  eTiket's own password hash (default, used by the demo)
 *   ldap   bind to Active Directory / LDAP as the staff ID (config auth.ldap)
 *   api    ask the ePBT login service (config auth.api)
 * Vendor accounts and staff without a staff ID always use the eTiket password.
 * If the external server is not configured or unreachable, sign-in fails closed.
 */
function auth_password_ok(array $u, string $password): bool
{
    $source = setting('auth_source', 'local');
    if ($source === 'local' || $u['role'] === 'vendor' || empty($u['staff_id']) || $password === '') {
        return password_verify($password, $u['password_hash']);
    }
    global $CONFIG;
    if ($source === 'ldap') {
        $c = $CONFIG['auth']['ldap'] ?? [];
        if (empty($c['host']) || !function_exists('ldap_connect')) {
            return false;
        }
        $conn = @ldap_connect($c['host'], (int) ($c['port'] ?? 389));
        if (!$conn) {
            return false;
        }
        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        $dn = str_replace('{staff_id}', $u['staff_id'], (string) ($c['bind_dn'] ?? '{staff_id}'));
        $ok = @ldap_bind($conn, $dn, $password);
        ldap_unbind($conn);
        return (bool) $ok;
    }
    if ($source === 'api') {
        // REST API MBAS > MyStaff (rest.mbas.gov.my): POST /api/v1/mystaff/verify checks the staff username and
        // password against ePBT (SPBT.STD_USER) or Active Directory. The endpoint is protected, so eTiket first
        // authenticates itself with a service token (config auth.api.token) or a service account (auth.api.service_*).
        $c = $CONFIG['auth']['api'] ?? [];
        $username = (string) (($c['send'] ?? 'staff_id') === 'email' ? $u['email'] : $u['staff_id']);
        [$code, $json] = mystaff_verify($username, $password);
        if (mbas_verify_ok($code, $json)) {
            mystaff_sync($u, is_array($json['staff'] ?? null) ? $json['staff'] : []);
            $GLOBALS['auth_via'] = 'REST API MBAS (' . (string) ($json['source'] ?? 'epbt') . ')';   // shown in the audit log and on the profile
            return true;
        }
        if (is_super($u)) {
            // The Ketua Bahagian (or an acting one) can always fall back to the eTiket password: when REST API MBAS is
            // unreachable, rejects eTiket's token, or does not know this account (e.g. the seeded demo
            // account), so the helpdesk can never be locked out of System settings.
            return password_verify($password, $u['password_hash']);
        }
        return false;
    }
    return false;
}

/**
 * MySTAFF > Verify: POST {username, password, source}. Returns [http code, decoded body]; a
 * cached service token that has expired (401) is renewed once. Records the last failure for
 * the settings page. Never throws.
 */
function mystaff_verify(string $username, string $password): array
{
    global $CONFIG;
    $c = $CONFIG['auth']['api'] ?? [];
    $base = rtrim((string) ($c['url'] ?? ''), '/');
    if ($base === '') {
        return [0, null];
    }
    $payload = [(string) ($c['username_field'] ?? 'username') => $username, 'password' => $password, 'source' => (string) ($c['source'] ?? 'auto')];
    $url = $base . (string) ($c['verify_path'] ?? '/api/mystaff/verify');
    [$code, $json] = mbas_api_call($url, $payload, mbas_api_token());
    if ($code === 401 && empty($c['token'])) {
        mbas_api_token(true);
        [$code, $json] = mbas_api_call($url, $payload, mbas_api_token());
    }
    if ($code !== 200) {
        setting_save('mbas_api_last_error', date('Y-m-d H:i') . ' HTTP ' . $code . ' ' . (string) ($json['message'] ?? ''));
    }
    return [$code, $json];
}

/** MySTAFF > Status: which sources (ePBT, Active Directory) can answer right now, or null if the API cannot be reached. */
function mbas_api_status(): ?array
{
    global $CONFIG;
    $c = $CONFIG['auth']['api'] ?? [];
    $base = rtrim((string) ($c['url'] ?? ''), '/');
    if ($base === '') {
        return null;
    }
    [$code, $json] = mbas_api_call($base . (string) ($c['status_path'] ?? '/api/mystaff/status'), [], mbas_api_token(), 'GET');
    return $code === 200 && is_array($json) ? $json : ['http' => $code, 'message' => (string) ($json['message'] ?? '')];
}

/**
 * First sign-in through MySTAFF: create the eTiket account from the staff profile (role User).
 * If an account with the same e-mail already exists without a staff ID, it is linked instead.
 */
function mystaff_provision(string $login, array $staff): ?array
{
    global $CONFIG;
    $staffId = strtoupper(trim((string) ($staff['staff_number'] ?? $login)));
    $name    = trim((string) ($staff['name'] ?? ''));
    $name    = $name !== '' ? mb_convert_case(mb_strtolower($name), MB_CASE_TITLE) : $staffId;
    $name    = preg_replace_callback('/\b(Bin|Binti|Bt|A\/l|A\/p)\b/u', fn($m) => strtolower($m[1]), $name);
    $email   = mb_strtolower(trim((string) ($staff['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = strtolower($staffId) . '@mbas.gov.my';
    }
    $phone = trim((string) ($staff['phone'] ?? '')) ?: null;
    // The HR list fills in what the profile lacks: an e-mail (instead of the made-up one) and the phone number.
    if ($dirRow = staff_directory_lookup($staffId)) {
        if (!filter_var((string) ($staff['email'] ?? ''), FILTER_VALIDATE_EMAIL) && !empty($dirRow['email'])) { $email = $dirRow['email']; }
        if ($phone === null && !empty($dirRow['phone'])) { $phone = $dirRow['phone']; }
    }
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1');
    $st->execute([$email]);
    if ($existing = $st->fetch()) {
        if (empty($existing['staff_id'])) {
            $pdo->prepare('UPDATE users SET staff_id = ? WHERE id = ?')->execute([$staffId, $existing['id']]);
            audit('Linked staff ID from MySTAFF', $existing['name'] . ' (' . $staffId . ')', (int) $existing['department_id'], ['id' => null, 'name' => 'System']);
            $existing['staff_id'] = $staffId;
        }
        return $existing['status'] === 'active' ? $existing : null;
    }
    [$deptId, $how] = mystaff_department_match($staff);
    mystaff_codes_learn($staff, $deptId, $how);
    if ($dir = staff_directory_lookup($staffId)) {
        [$deptId, $how] = [(int) $dir['department_id'], 'senarai staf'];   // the HR list wins over the profile
    }
    // An IT officer whose account was prepared in advance (Ketua Unit, PIC, Admin, Ketua Bahagian) but without a staff
    // ID: match them by name inside Bahagian Teknologi Maklumat and link that account, keeping its role.
    if ($linked = mystaff_link_it_account_by_name($name, $deptId, $staffId, $email, $phone)) {
        return $linked['status'] === 'active' ? $linked : null;
    }
    $pdo->prepare('INSERT INTO users (name, username, staff_id, email, phone, password_hash, role, department_id, status, must_change_password, language)
                   VALUES (?, ?, ?, ?, ?, ?, "user", ?, "active", 0, ?)')
        ->execute([$name, unique_username($email), $staffId, $email, $phone, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $deptId, current_lang()]);
    $id = (int) $pdo->lastInsertId();
    audit('Account created automatically from MySTAFF', $name . ' (' . $staffId . ')', $deptId, ['id' => null, 'name' => 'System']);
    audit(mb_substr(mystaff_placement_note($staff, $deptId, $how), 0, 250), $name . ' (' . $staffId . ')', $deptId, ['id' => null, 'name' => 'System']);
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * A name as MySTAFF or the org chart may write it, reduced to something comparable:
 * lower case, no punctuation, "bin/binti/bt/b." dropped, Muhammad/Mohammad/Muhd/Mohd made the same.
 */
function name_key(string $name): string
{
    $n = mb_strtolower(trim($name));
    $n = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $n);
    $words = [];
    foreach (preg_split('/\s+/u', $n) ?: [] as $w) {
        if ($w === '' || in_array($w, ['bin', 'binti', 'bt', 'b', 'a/l', 'a/p', 'al', 'ap', 'encik', 'puan', 'cik', 'en', 'pn'], true)) {
            continue;
        }
        if (in_array($w, ['muhammad', 'mohammad', 'muhamad', 'mohamad', 'muhd', 'mohd', 'md'], true)) {
            $w = 'mohd';
        }
        $words[] = $w;
    }
    return implode(' ', $words);
}

/**
 * Link a sign-in to a pre-made IT account by name. Only inside Bahagian Teknologi Maklumat, only when the
 * API also places the person there, and only to an account that has no staff ID yet. Returns the account
 * (with the staff ID, real e-mail and phone now filled in) or null when there is no safe match.
 */
function mystaff_link_it_account_by_name(string $name, int $deptId, string $staffId, string $email, ?string $phone): ?array
{
    $itDept = it_department_id();
    if (!$itDept || $deptId !== $itDept || trim($name) === '') {
        return null;
    }
    $pdo = db();
    $st = $pdo->prepare("SELECT * FROM users WHERE department_id = ? AND (staff_id IS NULL OR staff_id = '') AND role <> 'vendor'");
    $st->execute([$itDept]);
    $key = name_key($name);
    $hits = [];
    foreach ($st->fetchAll() as $u) {
        if (name_key((string) $u['name']) === $key) {
            $hits[] = $u;
        }
    }
    if (count($hits) !== 1) {
        return null;   // no match, or an ambiguous one: let the normal path create an ordinary account
    }
    $u = $hits[0];
    // The real e-mail replaces the placeholder unless another account already uses it.
    $taken = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = ? AND id <> ?');
    $taken->execute([$email, $u['id']]);
    $newEmail = (int) $taken->fetchColumn() === 0 ? $email : $u['email'];
    $pdo->prepare('UPDATE users SET staff_id = ?, email = ?, phone = COALESCE(?, phone) WHERE id = ?')->execute([$staffId, $newEmail, $phone, $u['id']]);
    audit('Linked MySTAFF sign-in to the prepared IT account by name', $u['name'] . ' (' . $staffId . ')', $itDept, ['id' => null, 'name' => 'System']);
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    return $st->fetch() ?: null;
}

/** Fill in e-mail / phone from the MySTAFF profile when eTiket has none. */
function mystaff_sync(array $u, array $staff): void
{
    $email = mb_strtolower(trim((string) ($staff['email'] ?? '')));
    $phone = trim((string) ($staff['phone'] ?? ''));
    $sets = []; $vals = [];
    if ($phone !== '' && empty($u['phone'])) { $sets[] = 'phone = ?'; $vals[] = $phone; }
    // Ordinary users who are still sitting on a whole Jabatan (or on the fallback) are placed again on
    // every sign-in, so a better match, or a corrected staff record, moves them to their Bahagian.
    // IT roles are never moved (they belong to Bahagian Teknologi Maklumat), and neither is anyone the
    // helpdesk has already put in a Bahagian by hand.
    $current = department_row((int) $u['department_id']);
    if ($staff && $u['role'] === 'user' && $current && !$current['parent_id']) {
        [$deptId, $how] = mystaff_department_match($staff);
        mystaff_codes_learn($staff, $deptId, $how);
        if ($how !== 'default' && $deptId !== (int) $u['department_id']) {
            $sets[] = 'department_id = ?'; $vals[] = $deptId;
            audit(mb_substr(mystaff_placement_note($staff, $deptId, $how), 0, 250), $u['name'] . ' (' . ($u['staff_id'] ?? '') . ')', $deptId, ['id' => null, 'name' => 'System']);
        }
    }
    if ($sets) {
        $vals[] = $u['id'];
        db()->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    }
}

/**
 * Which eTiket department a MySTAFF profile belongs to. The profile's Jabatan and Bahagian are
 * matched by name against the organisation chart, tolerantly: case, punctuation, "&" vs "dan",
 * abbreviations (BHG, JAB, SEK, CAW) and the leading word (Jabatan / Bahagian / Unit / Seksyen /
 * Cawangan) are ignored, and a name that merely contains the other still matches. Order:
 *   0. department_code + division_code already known (table mystaff_codes)
 *   1. auth.api.department_map (exact overrides for names ePBT spells its own way)
 *   2. Bahagian under the matched Jabatan      3. Bahagian anywhere (incl. Pejabat Datuk Bandar)
 *   4. the Jabatan itself                      5. auth.api.default_department_id, then the first Jabatan
 * Returns [department id, how it was matched] so the result can be audited.
 */
function mystaff_department_match(array $staff): array
{
    global $CONFIG;
    $c = $CONFIG['auth']['api'] ?? [];
    $norm = function (string $s): string {
        $s = mb_strtoupper($s);
        $s = str_replace('&', ' DAN ', $s);
        $s = preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $s);
        $s = preg_replace('/\b(BHG|BAH|BHGN)\b/u', 'BAHAGIAN', $s);
        $s = preg_replace('/\b(JAB|JBT)\b/u', 'JABATAN', $s);
        $s = preg_replace('/\b(SEK|SEKS)\b/u', 'SEKSYEN', $s);
        $s = preg_replace('/\b(CAW)\b/u', 'CAWANGAN', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    };
    // "BAHAGIAN TEKNOLOGI MAKLUMAT" and "UNIT TEKNOLOGI MAKLUMAT (ICT)" share the core "TEKNOLOGI MAKLUMAT".
    $core = fn(string $s): string => trim(preg_replace('/^(JABATAN|BAHAGIAN|UNIT|SEKSYEN|CAWANGAN|PEJABAT) /u', '', preg_replace('/ (MBAS|ICT|IT)$/u', '', $norm($s))));
    // Two strengths of match. "exact" = same name once case, punctuation, abbreviations and the leading word
    // are ignored. "loose" = one name contains the other ("Sukan, Komuniti dan LA21 (Local Agenda 21)").
    // Every exact candidate is tried before any loose one, otherwise "Bahagian Penguatkuasaan" would land
    // in "Bahagian GIS dan Penguatkuasaan".
    $exact = function (string $a, string $b) use ($norm, $core): bool {
        return $a !== '' && $b !== '' && ($norm($a) === $norm($b) || $core($a) === $core($b));
    };
    $loose = function (string $a, string $b) use ($core): bool {
        $x = $core($a); $y = $core($b);
        return mb_strlen($x) >= 6 && mb_strlen($y) >= 6 && (str_contains($x, $y) || str_contains($y, $x));
    };
    $same = fn(string $a, string $b): bool => $exact($a, $b) || $loose($a, $b);
    $pick = function (array $keys) use ($staff): string {
        foreach ($keys as $k) {
            if (!empty($staff[$k]) && is_string($staff[$k])) { return trim($staff[$k]); }
        }
        return '';
    };
    $deptName = $pick(['department', 'department_name', 'jabatan', 'dept_name']);
    $divName  = $pick(['division', 'division_name', 'bahagian', 'unit', 'unit_name', 'section', 'section_name', 'seksyen']);
    $all = departments();

    // 0. The codes MySTAFF sends. A code pair eTiket has seen before (or that was set in Tetapan sistem)
    //    decides straight away; names are only needed the first time a code turns up.
    [$deptCode, $divCode] = mystaff_codes_of($staff);
    if ($divCode !== '' && ($id = mystaff_code_lookup($deptCode, $divCode))) {
        return [$id, 'kod'];
    }

    // 1. Explicit overrides. Both sides are compared exactly (after normalising), never loosely: an override
    //    such as "UNIT PENTADBIRAN JKP" must not catch "BHG PENTADBIRAN", and its target "Unit Pentadbiran
    //    (Khidmat Pengurusan)" must not land on "Bahagian Pentadbiran".
    foreach ((array) ($c['department_map'] ?? []) as $from => $to) {
        if ($exact((string) $from, $divName) || $exact((string) $from, $deptName)) {
            foreach ($all as $d) {
                if ($exact((string) $to, $d['name']) || strtoupper((string) $to) === strtoupper((string) ($d['full_code'] ?? ''))) {
                    return [(int) $d['id'], 'map'];
                }
            }
        }
    }
    $rootId = 0;
    foreach ([$exact, $loose] as $match) {
        foreach ($all as $d) {
            if (!$rootId && !$d['parent_id'] && $match($deptName, $d['name'])) { $rootId = (int) $d['id']; }
        }
    }
    if ($divName !== '') {
        // 2. Inside the person's own Jabatan first, exact then loose: every Jabatan has a "Unit Pentadbiran",
        //    so the Jabatan decides which one is meant.
        if ($rootId) {
            foreach ([$exact, $loose] as $match) {
                foreach ($all as $d) {
                    if ((int) $d['parent_id'] === $rootId && $match($divName, $d['name'])) { return [(int) $d['id'], 'bahagian']; }
                }
            }
        }
        // 3. Then anywhere (the Bahagian under Pejabat Datuk Bandar are top level), again exact before loose.
        foreach ([$exact, $loose] as $match) {
            foreach ($all as $d) {
                if ($match($divName, $d['name']) && (int) $d['id'] !== $rootId) { return [(int) $d['id'], 'bahagian']; }
            }
        }
    }
    if (!$rootId && $deptName !== '') {                                         // the "department" may itself be a Bahagian under Pejabat Datuk Bandar
        foreach ([$exact, $loose] as $match) {
            foreach ($all as $d) {
                if ($match($deptName, $d['name'])) { return [(int) $d['id'], $d['parent_id'] ? 'bahagian' : 'jabatan']; }
            }
        }
    }
    if ($rootId) {
        return [$rootId, 'jabatan'];                                            // 4.
    }
    if ($deptCode !== '' && ($id = mystaff_code_lookup($deptCode, ''))) {       // the Jabatan, by its code
        return [$id, 'kod'];
    }
    $default = (int) ($c['default_department_id'] ?? 0);                        // 5.
    if ($default && department_row($default)) {
        return [$default, 'default'];
    }
    foreach ($all as $d) {
        if (!$d['parent_id']) { return [(int) $d['id'], 'default']; }
    }
    return [1, 'default'];
}

/** [department_code, division_code] of a MySTAFF profile, upper-cased; '' when not sent. */
function mystaff_codes_of(array $staff): array
{
    $pick = function (array $keys) use ($staff): string {
        foreach ($keys as $k) {
            if (isset($staff[$k]) && is_scalar($staff[$k]) && trim((string) $staff[$k]) !== '') {
                return mb_substr(strtoupper(trim((string) $staff[$k])), 0, 20);
            }
        }
        return '';
    };
    return [$pick(['department_code', 'dept_code', 'jabatan_code']), $pick(['division_code', 'bahagian_code', 'unit_code', 'section_code'])];
}

/** The eTiket department for a code pair, or 0 when the pair is unknown or not decided yet. */
function mystaff_code_lookup(string $deptCode, string $divCode): int
{
    try {
        $st = db()->prepare('SELECT department_id FROM mystaff_codes WHERE department_code = ? AND division_code = ? AND department_id IS NOT NULL');
        $st->execute([$deptCode, $divCode]);
        $id = (int) $st->fetchColumn();
        return $id && department_row($id) ? $id : 0;
    } catch (Throwable $e) {
        return 0;   // table not there yet (database older than this feature)
    }
}

/**
 * Remember what a sign-in taught us about the codes. A Bahagian found by name is stored against its code
 * pair, so the next person with the same codes is placed without any name matching. A code pair whose
 * Bahagian could not be found is stored undecided, for the Ketua Bahagian to set in Tetapan sistem.
 * Rows set by hand are never overwritten.
 */
function mystaff_codes_learn(array $staff, int $deptId, string $how): void
{
    [$deptCode, $divCode] = mystaff_codes_of($staff);
    if (($deptCode === '' && $divCode === '') || $how === 'kod' || $how === 'senarai staf') {
        return;
    }
    $name = fn(string $k): ?string => !empty($staff[$k]) && is_scalar($staff[$k]) ? mb_substr(trim((string) $staff[$k]), 0, 160) : null;
    $known = null;
    if ($divCode !== '') {
        $known = in_array($how, ['bahagian', 'map'], true) ? $deptId : null;
    } elseif ($how === 'jabatan') {
        $known = $deptId;
    } else {
        return;
    }
    try {
        db()->prepare("INSERT INTO mystaff_codes (department_code, division_code, department_name, division_name, department_id, source)
                       VALUES (?, ?, ?, ?, ?, 'learned')
                       ON DUPLICATE KEY UPDATE
                         department_name = VALUES(department_name), division_name = VALUES(division_name),
                         department_id = IF(source = 'manual' OR VALUES(department_id) IS NULL, department_id, VALUES(department_id))")
            ->execute([$deptCode, $divCode, $name('department'), $name('division'), $known]);
    } catch (Throwable $e) {
        // never block a sign-in over bookkeeping
    }
}

function mystaff_department_id(array $staff): int
{
    return mystaff_department_match($staff)[0];
}

/** One line for the audit log: what MySTAFF said about where this person works, and where eTiket put them. */
function mystaff_placement_note(array $staff, int $deptId, string $how): string
{
    $bits = [];
    foreach (['department_code', 'department', 'division_code', 'division', 'unit', 'section', 'position'] as $k) {
        if (!empty($staff[$k]) && is_scalar($staff[$k])) { $bits[] = $k . '=' . mb_substr((string) $staff[$k], 0, 60); }
    }
    return 'MySTAFF: ' . ($bits ? implode('; ', $bits) : 'no department fields') . ' -> ' . department_label($deptId) . ' (' . $how . ')';
}

/**
 * Read the MyStaff verify answer. Accepts {"success": true} as long as no field inside says the
 * credentials were rejected (verified / valid / authenticated / ok = false). Everything else is a refusal.
 */
function mbas_verify_ok(int $code, ?array $json): bool
{
    if ($code !== 200 || !is_array($json) || empty($json['success'])) {
        return false;
    }
    $data = is_array($json['data'] ?? null) ? $json['data'] : $json;
    foreach (['verified', 'valid', 'authenticated', 'ok', 'matched'] as $k) {
        if (array_key_exists($k, $data)) {
            return (bool) $data[$k];
        }
    }
    return true;
}

/**
 * The token eTiket uses to call the protected MyStaff endpoints: the static one from config, or a
 * Sanctum token obtained by logging the service account in through /api/v1/login (kept in the
 * settings table so every sign-in does not cost an extra API call). $refresh forces a new login.
 */
function mbas_api_token(bool $refresh = false): ?string
{
    global $CONFIG;
    $c = $CONFIG['auth']['api'] ?? [];
    if (!empty($c['token'])) {
        return (string) $c['token'];
    }
    if (!$refresh) {
        $cached = setting('mbas_api_token', '');
        if ($cached !== '') {
            return $cached;
        }
    }
    if (empty($c['service_email']) || empty($c['service_password'])) {
        return null;
    }
    [$code, $json] = mbas_api_call(rtrim((string) $c['url'], '/') . (string) ($c['login_path'] ?? '/api/v1/login'), ['email' => $c['service_email'], 'password' => $c['service_password']]);
    $token = $code === 200 && is_array($json) ? ($json['data']['token'] ?? $json['token'] ?? $json['data']['access_token'] ?? $json['access_token'] ?? null) : null;
    if (!is_string($token) || $token === '') {
        return null;
    }
    setting_save('mbas_api_token', $token);
    return $token;
}

/** One JSON POST to the MBAS REST API: [http code, decoded body]. Never throws; a network problem is [0, null]. */
function mbas_api_call(string $url, array $payload, ?string $bearer = null, string $method = 'POST'): array
{
    global $CONFIG;
    $ch = curl_init($url);
    $caFile = (string) ($CONFIG['auth']['api']['ca_file'] ?? '');
    if ($caFile !== '' && is_file($caFile)) {
        curl_setopt($ch, CURLOPT_CAINFO, $caFile);   // rest.mbas.gov.my does not send its intermediate certificate, so the bundle carries it
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => array_filter(['Accept: application/json', 'Content-Type: application/json', $bearer ? 'Authorization: Bearer ' . $bearer : null]),
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false) {
        return [0, null];
    }
    $json = json_decode($body, true);
    return [$code, is_array($json) ? $json : null];
}

/** Labels for the Sign-in source setting. */
function auth_sources(): array
{
    return [
        'local' => [t('eTiket password'), t('The password is kept in eTiket. New accounts get a temporary password that must be changed at first sign-in. Used for the demo and when no shared directory exists.')],
        'ldap'  => [t('Active Directory / LDAP'), t('The staff ID and password are checked against the council Windows domain. eTiket stores no passwords. Server details go in config/config.php.')],
        'api'   => [t('REST API MBAS — MySTAFF (rest.mbas.gov.my)'), t('The staff ID and password are sent to MBAS\'s own REST API, MySTAFF > Verify, which checks them against ePBT or Active Directory. eTiket stores no passwords, and an account is created automatically on first sign-in from the staff profile the API returns. eTiket\'s API token goes in config/config.php.')],
    ];
}

function unique_username(string $email): string
{
    $base = strtolower(preg_replace('/[^a-z0-9._-]/i', '', explode('@', $email)[0] ?? 'user')) ?: 'user';
    $candidate = $base;
    $n = 1;
    $st = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    while (true) {
        $st->execute([$candidate]);
        if ((int) $st->fetchColumn() === 0) {
            return $candidate;
        }
        $candidate = $base . (++$n);
    }
}
