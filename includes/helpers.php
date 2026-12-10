<?php
/**
 * Small, dependency-free helpers used across every page.
 */
declare(strict_types=1);

/** HTML-escape a value for output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Web path to the application root, without a trailing slash ('' or '/eticket'). */
function app_base(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    global $CONFIG;
    if (!empty($CONFIG['app']['base_path'])) {
        return $base = rtrim($CONFIG['app']['base_path'], '/');
    }
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(__DIR__ . '/..');
    if ($docRoot && $appRoot && str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
        $rel  = substr($appRoot, strlen($docRoot));
        $base = rtrim(str_replace('\\', '/', $rel), '/');
        return $base;
    }
    // Fallback: derive from the script path (works for pages in the root and in /api).
    $dir  = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir  = preg_replace('#/api$#', '', $dir);
    $base = rtrim($dir, '/');
    return $base;
}

/** Build a URL to a page inside the app. */
function url(string $path = '', array $params = []): string
{
    $u = app_base() . '/' . ltrim($path, '/');
    if ($params) {
        $u .= (str_contains($u, '?') ? '&' : '?') . http_build_query($params);
    }
    return $u;
}

function redirect(string $path, array $params = []): never
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path, $params)));
    exit;
}

/** Flash messages survive exactly one redirect. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(20));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/** Abort the request if the POSTed token does not match. */
function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $sent = $_POST['_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Invalid or expired form token. Go back, refresh the page and try again.');
    }
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function get(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

// ---------------------------------------------------------------
// Settings (cached per request)
// ---------------------------------------------------------------
function settings_all(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    return settings_all()[$key] ?? $default;
}

function setting_save(string $key, string $value): void
{
    db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
        ->execute([$key, $value]);
}

// ---------------------------------------------------------------
// Reference data
// ---------------------------------------------------------------
/**
 * All departments, each top-level row followed by its Bahagian / Unit. Every row also
 * carries root_id, root_code and root_name (the top-level department that issues the
 * ticket code) and a label such as "Jabatan Kewangan · Bahagian Hasil".
 */
function departments(): array
{
    static $cache = null;
    if ($cache === null) {
        $rows = db()->query('SELECT id, name, code, parent_id FROM departments ORDER BY COALESCE(parent_id, id), (parent_id IS NOT NULL), id')->fetchAll();
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) $r['id']] = $r;
        }
        $cache = [];
        foreach ($rows as $r) {
            $rootId = $r['parent_id'] ? (int) $r['parent_id'] : (int) $r['id'];
            $rootRow = $byId[$rootId] ?? $r;
            $r['root_id']   = $rootId;
            $r['root_code'] = (string) ($rootRow['code'] ?? '');
            $r['root_name'] = $rootRow['name'];
            $r['full_code'] = $r['parent_id'] ? $r['root_code'] . '-' . $r['code'] : (string) $r['code'];   // KHP-IT
            $r['label']     = $r['parent_id'] ? $rootRow['name'] . ' · ' . $r['name'] : $r['name'];
            $cache[] = $r;
        }
    }
    return $cache;
}

function department_row(int $id): ?array
{
    foreach (departments() as $d) {
        if ((int) $d['id'] === $id) {
            return $d;
        }
    }
    return null;
}

/** The top-level department (issues the ticket code) for any department id. */
function department_root_id(int $id): int
{
    $d = department_row($id);
    return $d ? (int) $d['root_id'] : $id;
}

/** The top-level department plus every Bahagian / Unit under it (used for per-department scoping). */
function department_family_ids(int $id): array
{
    $rootId = department_root_id($id);
    $ids = [];
    foreach (departments() as $d) {
        if ((int) $d['root_id'] === $rootId) {
            $ids[] = (int) $d['id'];
        }
    }
    return $ids ?: [$id];
}

/** SQL fragment "col IN (1,2,3)" for a department and everything under its Jabatan. */
function department_family_sql(string $column, int $id): string
{
    return $column . ' IN (' . implode(',', department_family_ids($id)) . ')';
}

/** "Jabatan Kewangan · Bahagian Hasil" (or just the name for a top-level department). */
function department_label(int $id): string
{
    $d = department_row($id);
    return $d ? $d['label'] : '';
}

/**
 * Senarai staf (HR). The uploaded file gives, per staff number, the Bahagian (and optionally the
 * Jabatan) the person works in. It wins over the MySTAFF profile for User accounts.
 */
function staff_directory_lookup(string $staffId): ?array
{
    $st = db()->prepare('SELECT * FROM staff_directory WHERE staff_id = ?');
    $st->execute([strtoupper(trim($staffId))]);
    return $st->fetch() ?: null;
}

/** Move a User account to the department the HR list says (IT roles are never moved). Returns true if moved. */
function staff_directory_apply(array $u): bool
{
    if ($u['role'] !== 'user' || empty($u['staff_id'])) {
        return false;
    }
    $row = staff_directory_lookup((string) $u['staff_id']);
    if (!$row || (int) $row['department_id'] === (int) $u['department_id']) {
        return false;
    }
    db()->prepare('UPDATE users SET department_id = ? WHERE id = ?')->execute([(int) $row['department_id'], $u['id']]);
    audit('Placed by Senarai staf (HR)', $u['name'] . ' (' . $u['staff_id'] . ') -> ' . department_label((int) $row['department_id']), (int) $row['department_id'], ['id' => null, 'name' => 'System']);
    return true;
}

/**
 * Read the first sheet of an uploaded .xlsx or a .csv into rows of strings. XLSX is a zip of XML:
 * only the shared-strings table and the first worksheet are needed, so no library is required.
 */
function read_table_upload(string $path, string $name): array
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('xlsx needs the PHP zip extension (extension=zip in php.ini); upload a CSV instead');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('bad xlsx');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sx = simplexml_load_string($xml);
            foreach ($sx->si as $si) {
                $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn($r) => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) {
            throw new RuntimeException('no sheet');
        }
        $sx = simplexml_load_string($sheet);
        $rows = [];
        foreach ($sx->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $col = 0;
                foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) {
                    $col = $col * 26 + (ord($ch) - 64);
                }
                $v = isset($c->v) ? (string) $c->v : (isset($c->is->t) ? (string) $c->is->t : '');
                if ((string) $c['t'] === 's') {
                    $v = $shared[(int) $v] ?? '';
                }
                $cells[$col - 1] = trim($v);
            }
            if ($cells) {
                $max = max(array_keys($cells));
                $rows[] = array_map(fn($i) => $cells[$i] ?? '', range(0, $max));
            }
        }
        return $rows;
    }
    // CSV (Excel "Save as CSV"): detect the delimiter, strip a BOM.
    $text = file_get_contents($path);
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
    $first = strtok($text, "\n");
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
    $rows = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $rows[] = array_map('trim', str_getcsv($line, $delim));
    }
    return $rows;
}

/**
 * Import the HR staff list. Columns are found by their headings (any order, Malay or English):
 * staff number ("no staf", "staff no", "staff_number", "id"), name ("nama"), Bahagian ("bahagian",
 * "unit", "division") and optionally Jabatan ("jabatan", "department"). Returns a summary.
 */
function staff_directory_import(array $rows): array
{
    if (!$rows) {
        return ['imported' => 0, 'unmatched' => [], 'skipped' => 0, 'error' => 'empty'];
    }
    $head = array_map(fn($h) => mb_strtolower(trim((string) $h)), $rows[0]);
    $find = function (array $needles) use ($head): ?int {
        foreach ($head as $i => $h) {
            foreach ($needles as $n) {
                if ($h !== '' && (str_contains($h, $n))) { return $i; }
            }
        }
        return null;
    };
    $cId   = $find(['no. staf', 'no staf', 'nombor staf', 'staff no', 'staff_no', 'staff number', 'staff_number', 'staffid', 'staff id', 'id staf', 'id pekerja', 'no pekerja', 'no. pekerja', 'nombor pekerja']);
    $cName = $find(['nama', 'name']);
    $cDiv  = $find(['bahagian', 'unit', 'division', 'seksyen', 'cawangan']);
    $cDept = $find(['jabatan', 'department']);
    $cMail = $find(['emel', 'e-mel', 'email', 'e-mail']);
    $cTel  = $find(['no. tel', 'no tel', 'telefon', 'phone', 'hp', 'h/p']);
    if ($cId === null || ($cDiv === null && $cDept === null)) {
        return ['imported' => 0, 'unmatched' => [], 'skipped' => 0, 'error' => 'columns'];
    }
    $pdo = db();
    $ins = $pdo->prepare('INSERT INTO staff_directory (staff_id, name, email, phone, department_id, source_text) VALUES (?, ?, ?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE name = VALUES(name), email = VALUES(email), phone = VALUES(phone), department_id = VALUES(department_id), source_text = VALUES(source_text)');
    $imported = 0; $skipped = 0; $unmatched = [];
    foreach (array_slice($rows, 1) as $r) {
        $id = strtoupper(preg_replace('/[^A-Za-z0-9\/-]/', '', (string) ($r[$cId] ?? '')));
        if ($id === '' || !preg_match('/^[A-Z0-9][A-Z0-9\/-]{1,19}$/', $id)) {
            $skipped++;
            continue;
        }
        $div  = $cDiv  !== null ? (string) ($r[$cDiv] ?? '') : '';
        $dept = $cDept !== null ? (string) ($r[$cDept] ?? '') : '';
        [$deptId, $how] = mystaff_department_match(['department' => $dept, 'division' => $div]);
        if ($how === 'default') {
            $unmatched[] = $id . ': ' . trim($dept . ' / ' . $div, ' /');
            continue;
        }
        $mail = $cMail !== null ? mb_strtolower(trim((string) ($r[$cMail] ?? ''))) : '';
        $tel  = $cTel  !== null ? preg_replace('/[^0-9+ -]/', '', (string) ($r[$cTel] ?? '')) : '';
        $ins->execute([$id, $cName !== null ? mb_substr((string) ($r[$cName] ?? ''), 0, 120) : null,
                       filter_var($mail, FILTER_VALIDATE_EMAIL) ? mb_substr($mail, 0, 190) : null, $tel !== '' ? mb_substr(trim($tel), 0, 40) : null,
                       $deptId, mb_substr(trim($dept . ' / ' . $div, ' /'), 0, 190)]);
        $imported++;
    }
    // Phone numbers from the list fill in accounts that have none yet (every role: the IT staff are on the list too).
    $phones = $pdo->exec("UPDATE users u JOIN staff_directory d ON d.staff_id = u.staff_id SET u.phone = d.phone
                          WHERE d.phone IS NOT NULL AND d.phone <> '' AND (u.phone IS NULL OR u.phone = '')");
    // Existing User accounts follow the list straight away.
    $moved = 0;
    foreach ($pdo->query("SELECT u.* FROM users u JOIN staff_directory d ON d.staff_id = u.staff_id WHERE u.role = 'user' AND u.department_id <> d.department_id")->fetchAll() as $u) {
        $moved += staff_directory_apply($u) ? 1 : 0;
    }
    return ['imported' => $imported, 'unmatched' => $unmatched, 'skipped' => $skipped, 'moved' => $moved, 'phones' => (int) $phones, 'error' => null];
}

/** An account without a phone number takes the one on the HR list, so the "call the submitter" button works. */
function staff_directory_fill_phone(array $u): void
{
    if (!empty($u['phone']) || empty($u['staff_id'])) {
        return;
    }
    $row = staff_directory_lookup((string) $u['staff_id']);
    if ($row && !empty($row['phone'])) {
        db()->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$row['phone'], $u['id']]);
    }
}

/** The IT department (KHP-IT, Bahagian Teknologi Maklumat): where every Admin, Ketua Unit, PIC and Super Admin account belongs. */
function it_department_id(): ?int
{
    foreach (departments() as $d) {
        if (in_array($d['full_code'], ['KHP-IT', 'ICT', 'IT'], true)) {
            return (int) $d['id'];
        }
    }
    return null;
}

/** "KHP-IT" for a Bahagian, "KHP" for a top-level department. */
function department_full_code(int $id): string
{
    $d = department_row($id);
    return $d ? $d['full_code'] : '';
}

function department_name(int $id): string
{
    foreach (departments() as $d) {
        if ((int) $d['id'] === $id) {
            return $d['name'];
        }
    }
    return '';
}

/** Departments with their ticket code, counter and admin count (for System settings). */
function departments_detailed(): array
{
    return db()->query("SELECT d.id, d.name, d.code, d.parent_id, d.ticket_seq, d.created_at, p.code AS root_code, p.name AS parent_name,
                               (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.role = 'admin' AND u.status = 'active') AS admin_count,
                               (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.role = 'user') AS user_count
                        FROM departments d LEFT JOIN departments p ON p.id = d.parent_id
                        ORDER BY COALESCE(d.parent_id, d.id), (d.parent_id IS NOT NULL), d.id")->fetchAll();
}

/** Ticket codes look like LIC or PWD: 2 to 5 upper-case letters or digits, starting with a letter. */
function valid_department_code(string $code): bool
{
    return (bool) preg_match('/^[A-Z][A-Z0-9]{1,4}$/', $code);
}

/**
 * Propose a short code for a department name: initials of the meaningful words
 * ("Public Works Department" -> PWD), or the first three letters of a single word
 * ("Licensing" -> LIC). Filler words in English and Malay are skipped. If the result
 * is already taken, letters are added or a digit appended until it is unique.
 * The JS in assets/js/app.js mirrors this so the form can show it live.
 */
function propose_department_code(string $name, array $taken): string
{
    $taken = array_map('strtoupper', $taken);
    $skip = ['department', 'division', 'unit', 'section', 'office', 'of', 'the', 'and', 'for',
             'jabatan', 'bahagian', 'unit', 'seksyen', 'pejabat', 'dan', 'untuk', 'bagi', 'di', 'majlis'];
    $ascii = strtoupper(preg_replace('/[^A-Za-z0-9 ]+/', ' ', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name));
    $all = array_values(array_filter(preg_split('/\s+/', trim($ascii)), fn($w) => $w !== '' && ctype_alnum($w)));
    $words = array_values(array_filter($all, fn($w) => !in_array(strtolower($w), $skip, true))) ?: $all;
    if (!$words) {
        $base = 'DEP';
    } elseif (count($words) === 1) {
        $base = substr($words[0], 0, 3);                                   // Licensing -> LIC
    } else {
        $base = implode('', array_map(fn($w) => $w[0], array_slice($all, 0, 4)));   // Public Works Department -> PWD
    }
    $base = preg_replace('/^[^A-Z]+/', '', $base) ?: 'DEP';
    $base = strlen($base) < 2 ? str_pad($base, 2, 'X') : substr($base, 0, 5);
    if (!in_array($base, $taken, true)) {
        return $base;
    }
    $stem = substr($base, 0, 4);
    for ($i = 2; $i <= 9; $i++) {
        if (!in_array($stem . $i, $taken, true)) {
            return $stem . $i;
        }
    }
    return $stem . '9';
}

/** Systems staff can raise tickets about. */
function systems(bool $enabledOnly = false): array
{
    $sql = 'SELECT id, name, is_enabled, sort_order, vendor_id, kind, note FROM systems' . ($enabledOnly ? ' WHERE is_enabled = 1' : '') . ' ORDER BY sort_order, name';
    return db()->query($sql)->fetchAll();
}

/** One system's row by name (null if the ticket names a system that no longer exists). */
function system_by_name(string $name): ?array
{
    foreach (systems() as $sys) {
        if (mb_strtolower($sys['name']) === mb_strtolower($name)) {
            return $sys;
        }
    }
    return null;
}

const SYSTEM_KINDS = ['internal', 'vendor', 'external'];

function system_kind_label(string $kind): string
{
    return t(['internal' => 'Internal', 'vendor' => 'Vendor system', 'external' => 'External agency'][$kind] ?? 'Internal');
}

/** Small coloured tag for a system's kind. */
function system_kind_tag(?string $kind): string
{
    $kind = in_array($kind, SYSTEM_KINDS, true) ? $kind : 'internal';
    return '<span class="sys-tag ' . $kind . '">' . e(system_kind_label($kind)) . '</span>';
}

/** The note box for a system, when it has one: tells people who really looks after it. */
function system_note_box(?array $sys): string
{
    if (!$sys || trim((string) ($sys['note'] ?? '')) === '') {
        return '';
    }
    $kind = in_array($sys['kind'] ?? '', SYSTEM_KINDS, true) ? $sys['kind'] : 'internal';
    return '<div class="sys-note ' . $kind . '">' . system_kind_tag($kind) . '<span>' . e($sys['note']) . '</span></div>';
}

/**
 * Support model: 'central' = one IT team (all Admins) supports every department;
 * 'departmental' = each department's Admins support their own staff.
 */
function is_central_helpdesk(): bool
{
    return setting('support_model', 'central') !== 'departmental';
}

/** Outside vendors a ticket can be passed to. */
function vendors(bool $activeOnly = false): array
{
    return db()->query('SELECT * FROM vendors' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name')->fetchAll();
}

function vendor_name(?int $id): string
{
    foreach (vendors() as $v) {
        if ((int) $v['id'] === (int) $id) {
            return $v['name'];
        }
    }
    return '';
}

/** Modules with their system (system_id, system_name), ordered by system then module. */
function modules(bool $enabledOnly = false): array
{
    $sql = 'SELECT m.id, m.system_id, m.name, m.sort_order, s.name AS system_name, s.is_enabled
            FROM modules m JOIN systems s ON s.id = m.system_id' . ($enabledOnly ? ' WHERE s.is_enabled = 1' : '')
         . ' ORDER BY s.sort_order, s.name, m.sort_order, m.name';
    return db()->query($sql)->fetchAll();
}

/** Modules grouped by system name: ['SISTEM EPBT' => [[id, name...], ...], ...]. */
function modules_by_system(bool $enabledOnly = false): array
{
    $out = [];
    foreach (modules($enabledOnly) as $m) {
        $out[$m['system_name']][] = $m;
    }
    return $out;
}

/** Sub-modules grouped by module id: [module_id => [[id, module_id, name, sort_order], ...]]. */
function submodules_by_module(): array
{
    $out = [];
    foreach (db()->query('SELECT id, module_id, name, sort_order FROM submodules ORDER BY sort_order, name') as $s) {
        $out[(int) $s['module_id']][] = $s;
    }
    return $out;
}

/** How many tickets use a sub-module. */
function submodule_usage_count(string $system, string $module, string $submodule): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM tickets WHERE LOWER(`system`) = LOWER(?) AND LOWER(module) = LOWER(?) AND LOWER(submodule) = LOWER(?)');
    $st->execute([$system, $module, $submodule]);
    return (int) $st->fetchColumn();
}

/** "Sub-Sistem Hasil · Modul Penilaian" (module plus sub-module, when there is one). */
function ticket_module_label(array $t): string
{
    $sub = (string) ($t['submodule'] ?? '');
    return (string) ($t['module'] ?? '') . ($sub !== '' ? ' · ' . $sub : '');
}

/**
 * Validate and store one uploaded file under uploads/. Returns [path, originalName] or null; problems are
 * appended to $errors. The type is decided by the file's real content, never by its name.
 */
function store_upload(string $field, int $maxBytes, array $allowed, string $what, array &$errors): ?array
{
    global $CONFIG;
    if (empty($_FILES[$field]['name'])) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || ($f['error'] === UPLOAD_ERR_OK && $f['size'] > $maxBytes)) {
        $errors[] = t(':what must be :n MB or smaller.', ['what' => $what, 'n' => round($maxBytes / 1048576)]);
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $errors[] = t(':what could not be uploaded. Please try again.', ['what' => $what]);
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    $ext  = $allowed[$mime] ?? null;
    if (!$ext) {
        $errors[] = t(':what is not an allowed file type (:types).', ['what' => $what, 'types' => strtoupper(implode(', ', array_unique(array_values($allowed))))]);
        return null;
    }
    $dir = rtrim($CONFIG['app']['upload_dir'], '/\\');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        $errors[] = t(':what could not be saved on the server.', ['what' => $what]);
        return null;
    }
    return ['uploads/' . $name, mb_substr(basename((string) $f['name']), 0, 190)];
}

/** tel: link for a Malaysian phone number as people write it (012-345 6789, 04-7xx xxxx, +6012...). */
function tel_link(string $phone): string
{
    $digits = preg_replace('/[^0-9+]/', '', $phone);
    if ($digits === '') {
        return '';
    }
    if ($digits[0] === '0') {
        $digits = '+6' . $digits;          // 012-345 6789 -> +60123456789
    } elseif ($digits[0] !== '+') {
        $digits = '+' . $digits;
    }
    return 'tel:' . $digits;
}

/** A clickable phone number, or a quiet dash when none is on record. */
function phone_link(?string $phone, string $class = 'contact-mail'): string
{
    $phone = trim((string) $phone);
    if ($phone === '') {
        return '<span class="muted">—</span>';
    }
    return '<a class="' . e($class) . '" href="' . e(tel_link($phone)) . '">&#9742; ' . e($phone) . '</a>';
}

/** mailto: link to a ticket's submitter with the ticket number and subject pre-filled. */
function mailto_submitter(array $t): string
{
    $subject = '[eTiket] ' . ticket_no($t) . ' — ' . ticket_subject($t);
    $body    = t('Hello :name,', ['name' => $t['submitted_by_name']]) . "\n\n";
    if ($t['status'] === 'Closed') {
        // Finished (verified by a Super Admin): the message is ready to send as-is.
        $body .= t('Your ticket :ticket (:subject) has been resolved and verified by the IT team on :when.', [
                    'ticket' => ticket_no($t), 'subject' => ticket_subject($t),
                    'when'   => fmt_date($t['closed_at'] ?: ($t['resolved_at'] ?: $t['updated_at']))]) . "\n\n"
               . ($t['resolution'] ? t('What was done:') . "\n" . $t['resolution'] . "\n\n" : '')
               . t('If the problem comes back, you can reopen the ticket from eTiket within :n days.', ['n' => REOPEN_WINDOW_DAYS]) . "\n\n"
               . t('Thank you,') . "\n" . t('IT Helpdesk');
    } else {
        $body .= t('Regarding your ticket :ticket (:subject):', ['ticket' => ticket_no($t), 'subject' => ticket_subject($t)]) . "\n\n";
    }
    return compose_mail_link($t['submitted_by_email'], $subject, $body);
}

/**
 * Build the link that opens a new e-mail, according to System settings > E-mail delivery >
 * "Compose e-mails in": the PC's default mail app (mailto:), Gmail on the web, or Outlook on the web.
 */
function compose_mail_link(string $to, string $subject, string $body): string
{
    return match (setting('mail_compose_target', 'default')) {
        'gmail'   => 'https://mail.google.com/mail/?view=cm&fs=1&to=' . rawurlencode($to) . '&su=' . rawurlencode($subject) . '&body=' . rawurlencode($body),
        'outlook' => 'https://outlook.office.com/mail/deeplink/compose?to=' . rawurlencode($to) . '&subject=' . rawurlencode($subject) . '&body=' . rawurlencode($body),
        default   => 'mailto:' . $to . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($body),
    };
}

/** Attributes for a compose link: web mail opens in a new tab, mailto: stays in place. */
function compose_mail_attrs(): string
{
    return setting('mail_compose_target', 'default') === 'default' ? '' : ' target="_blank" rel="noopener"';
}

/**
 * Dashboard panel: who submitted the recent tickets, split into not finished
 * and finished, with a mailto link so the admin can write to them directly.
 */
function render_submitter_contacts(array $tickets, int $limit = 8): string
{
    // "Finished" means verified and closed by a Super Admin; Resolved tickets are still waiting for that.
    $open = array_values(array_filter($tickets, fn($t) => $t['status'] !== 'Closed'));
    $done = array_values(array_filter($tickets, fn($t) => $t['status'] === 'Closed'));
    usort($done, fn($a, $b) => strcmp((string) $b['updated_at'], (string) $a['updated_at']));
    $col = function (string $title, array $list, string $empty) use ($limit): string {
        $h = '<div class="contact-col"><div class="contact-title">' . e($title) . ' <span class="muted">(' . count($list) . ')</span></div>';
        if (!$list) {
            return $h . '<div class="muted" style="font-size:13px; padding:6px 0;">' . e($empty) . '</div></div>';
        }
        $h .= '<div class="tblwrap"><table class="dtable grid contacts"><thead><tr><th class="c-ticket">' . e(t('Ticket')) . '</th><th>' . e(t('Submitted by')) . '</th>'
            . '<th class="c-status">' . e(t('Status')) . '</th><th class="c-mail">' . e(t('E-mail')) . '</th><th class="c-phone">' . e(t('Phone')) . '</th></tr></thead><tbody>';
        foreach (array_slice($list, 0, $limit) as $t) {
            $h .= '<tr><td class="tid"><a class="link-teal" href="' . e(url('ticket.php', ['id' => $t['id']])) . '">' . e(ticket_no($t)) . '</a></td>'
                . '<td>' . e($t['submitted_by_name']) . '<div class="cell-sub">' . e($t['department_name']) . '</div></td>'
                . '<td class="status-cell">' . status_badge($t['status']) . '</td>'
                . '<td><a class="contact-mail" href="' . e(mailto_submitter($t)) . '"' . compose_mail_attrs() . ' title="' . e($t['status'] === 'Closed' ? t('E-mail :name that :ticket is resolved', ['name' => $t['submitted_by_name'], 'ticket' => ticket_no($t)]) : t('E-mail :name about :ticket', ['name' => $t['submitted_by_name'], 'ticket' => ticket_no($t)])) . '">' . e($t['submitted_by_email']) . '</a></td>'
                . '<td>' . phone_link($t['submitted_by_phone'] ?? null) . '</td></tr>';
        }
        $h .= '</tbody></table></div>';
        if (count($list) > $limit) {
            $h .= '<div class="muted" style="font-size:12.5px; padding:8px 0 0;">' . e(t('and :n more', ['n' => count($list) - $limit])) . '</div>';
        }
        return $h . '</div>';
    };
    return '<div class="contact-grid">'
        . $col(t('Not finished'), $open, t('No open tickets.'))
        . $col(t('Finished'), $done, t('Nothing verified and finished recently.'))
        . '</div>';
}

/** "SISTEM EPBT · Lesen" for a ticket row. */
function ticket_subject(array $t): string
{
    return ($t['system'] ?? '') !== '' ? $t['system'] . ' · ' . ticket_module_label($t) : ticket_module_label($t);
}

/** How many tickets name each system / module, keyed "system|module" and "system|" (lower-cased). */
function module_usage_counts(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query("SELECT LOWER(`system`) AS s, LOWER(module) AS m, COUNT(*) AS n FROM tickets GROUP BY LOWER(`system`), LOWER(module)") as $row) {
            $cache[$row['s'] . '|' . $row['m']] = ($cache[$row['s'] . '|' . $row['m']] ?? 0) + (int) $row['n'];
            $cache[$row['s'] . '|'] = ($cache[$row['s'] . '|'] ?? 0) + (int) $row['n'];
        }
    }
    return $cache;
}

function module_usage_count(string $system, string $module): int
{
    return module_usage_counts()[mb_strtolower($system) . '|' . mb_strtolower($module)] ?? 0;
}

function system_usage_count(string $system): int
{
    return module_usage_counts()[mb_strtolower($system) . '|'] ?? 0;
}

/**
 * Active PICs who can be assigned tickets. In central mode that is every
 * active PIC (one IT team); otherwise the department's own PICs.
 */
function staff_for_department(int $deptId): array
{
    // Anyone in IT except the Admins: the PICs, both Ketua Unit and the Ketua Bahagian can take a ticket.
    if (is_central_helpdesk()) {
        return db()->query("SELECT id, name, role FROM users WHERE status = 'active' AND role IN ('pic','ketua_unit','superadmin') ORDER BY name")->fetchAll();
    }
    return db()->query("SELECT id, name, role FROM users
                         WHERE " . department_family_sql('department_id', $deptId) . " AND status = 'active' AND role IN ('pic','ketua_unit','superadmin')
                         ORDER BY name")->fetchAll();
}

/**
 * PICs for the assignee list of one ticket: those who handle the ticket's
 * system come first, then by fewest open tickets, so the Admin can pick an
 * available PIC for that system at a glance.
 */
/**
 * Ketua Unit list for the Admin's "Refer to" box: those whose unit looks after the
 * ticket's system come first, then by fewest tickets currently referred to them.
 */
function unit_heads_for_ticket(array $ticket): array
{
    $heads = db()->query("SELECT id, name, role FROM users WHERE role = 'ketua_unit' AND status = 'active' ORDER BY name")->fetchAll();
    if (!$heads) {
        return [];
    }
    $ids = array_map(fn($h) => (int) $h['id'], $heads);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $handles = [];
    $st = db()->prepare("SELECT us.user_id FROM user_systems us JOIN systems s ON s.id = us.system_id WHERE s.name = ? AND us.user_id IN ($ph)");
    $st->execute(array_merge([(string) ($ticket['system'] ?? '')], $ids));
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        $handles[(int) $uid] = true;
    }
    $open = [];
    $st = db()->prepare("SELECT unit_head_id, COUNT(*) AS n FROM tickets WHERE unit_head_id IN ($ph) AND status NOT IN ('Verified','Closed') GROUP BY unit_head_id");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $open[(int) $row['unit_head_id']] = (int) $row['n'];
    }
    foreach ($heads as &$h) {
        $h['handles']    = isset($handles[(int) $h['id']]);
        $h['open_count'] = $open[(int) $h['id']] ?? 0;
    }
    unset($h);
    usort($heads, fn($a, $b) => [$b['handles'], $a['open_count'], $a['name']] <=> [$a['handles'], $b['open_count'], $b['name']]);
    return $heads;
}

function pics_for_ticket(array $ticket): array
{
    $pics = staff_for_department((int) $ticket['department_id']);
    if (!$pics) {
        return [];
    }
    $ids = array_map(fn($p) => (int) $p['id'], $pics);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $handles = [];
    $st = db()->prepare("SELECT us.user_id FROM user_systems us JOIN systems s ON s.id = us.system_id WHERE s.name = ? AND us.user_id IN ($ph)");
    $st->execute(array_merge([(string) ($ticket['system'] ?? '')], $ids));
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        $handles[(int) $uid] = true;
    }
    $open = [];
    $st = db()->prepare("SELECT assigned_to, COUNT(*) AS n FROM tickets WHERE assigned_to IN ($ph) AND status NOT IN ('Resolved','Closed') GROUP BY assigned_to");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $open[(int) $row['assigned_to']] = (int) $row['n'];
    }
    foreach ($pics as &$p) {
        $p['handles']    = isset($handles[(int) $p['id']]);
        $p['open_count'] = $open[(int) $p['id']] ?? 0;
    }
    unset($p);
    // PICs first (any PIC may take any internal or vendor system), ordered by who is freest; a PIC ticked for the
    // system still edges ahead of equally busy ones. The Ketua Unit and the Ketua Bahagian follow, as a last resort.
    $rank = ['pic' => 0, 'ketua_unit' => 1, 'superadmin' => 2];
    usort($pics, fn($a, $b) => [$rank[$a['role']] ?? 3, $a['open_count'], $b['handles'], $a['name']] <=> [$rank[$b['role']] ?? 3, $b['open_count'], $a['handles'], $b['name']]);
    return $pics;
}

/** Systems a PIC handles (ids). */
function user_system_ids(int $userId): array
{
    $st = db()->prepare('SELECT system_id FROM user_systems WHERE user_id = ?');
    $st->execute([$userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

function set_user_systems(int $userId, array $systemIds): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM user_systems WHERE user_id = ?')->execute([$userId]);
    $valid = array_map(fn($s) => (int) $s['id'], systems());
    $ins = $pdo->prepare('INSERT IGNORE INTO user_systems (user_id, system_id) VALUES (?, ?)');
    foreach (array_unique(array_map('intval', $systemIds)) as $sid) {
        if (in_array($sid, $valid, true)) {
            $ins->execute([$userId, $sid]);
        }
    }
}

// ---------------------------------------------------------------
// Audit log
// ---------------------------------------------------------------
function audit(string $action, string $target = '', ?int $deptId = null, ?array $actor = null): void
{
    $actor = $actor ?? current_user();
    $deptId = $deptId ?? ($actor['department_id'] ?? null);
    db()->prepare('INSERT INTO audit_log (user_id, user_name, action, target, department_id, department_name, ip_address)
                   VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            $actor['id'] ?? null,
            $actor['name'] ?? 'System',
            $action,
            $target,
            $deptId,
            $deptId ? department_name((int) $deptId) : '',
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
}

// ---------------------------------------------------------------
// Presentation helpers
// ---------------------------------------------------------------
/**
 * The ticket reference people see and quote (e.g. LIC-0035).
 * Pass a ticket row (uses its `reference` column) or an internal id (looked up, cached per request).
 */
function ticket_no(int|string|array $ticket): string
{
    static $cache = [];
    if (is_array($ticket)) {
        if (!empty($ticket['reference'])) {
            return $ticket['reference'];
        }
        $ticket = $ticket['id'] ?? 0;
    }
    $id = (int) $ticket;
    if (!isset($cache[$id])) {
        $st = db()->prepare('SELECT reference FROM tickets WHERE id = ?');
        $st->execute([$id]);
        $cache[$id] = (string) ($st->fetchColumn() ?: 'T-' . $id);
    }
    return $cache[$id];
}

/**
 * Issue the next reference for a department: <code>-<running number>, e.g. LIC-0035.
 * Must be called inside the same transaction as the ticket INSERT; the row lock
 * (FOR UPDATE) guarantees two simultaneous submissions never get the same number.
 */
function next_ticket_reference(int $deptId): string
{
    // Each department counts its own tickets; a Bahagian's code is shown after its Jabatan's (KHP-IT-0001).
    $st = db()->prepare('SELECT d.code, d.ticket_seq, p.code AS parent_code FROM departments d LEFT JOIN departments p ON p.id = d.parent_id WHERE d.id = ? FOR UPDATE');
    $st->execute([$deptId]);
    $row = $st->fetch();
    if (!$row) {
        throw new RuntimeException('Unknown department ' . $deptId);
    }
    $next = (int) $row['ticket_seq'] + 1;
    db()->prepare('UPDATE departments SET ticket_seq = ? WHERE id = ?')->execute([$next, $deptId]);
    $code = ($row['parent_code'] ? $row['parent_code'] . '-' : '') . ($row['code'] !== '' ? $row['code'] : 'D' . $deptId);
    return $code . '-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out   = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out ?: '?';
}

function role_label(string $role): string
{
    return t(['user' => 'User', 'pic' => 'PIC', 'ketua_unit' => 'Ketua Unit', 'vendor' => 'Vendor', 'admin' => 'Admin', 'superadmin' => 'Ketua Bahagian'][$role] ?? $role);
}

function priority_badge(?string $p): string
{
    if ($p === null || $p === '') {
        return '<span class="badge badge-triage"><span class="dot"></span>' . e(t('Needs triage')) . '</span>';
    }
    return '<span class="badge badge-' . strtolower($p) . '"><span class="dot"></span>' . e(t($p)) . '</span>';
}

function status_badge(string $s): string
{
    $map = ['Open' => 'badge-open', 'With Unit Head' => 'badge-unit', 'In Progress' => 'badge-progress', 'On Hold' => 'badge-hold', 'With Vendor' => 'badge-vendor', 'Reopened' => 'badge-reopened',
            'Resolved' => 'badge-resolved', 'Verified' => 'badge-verified', 'Closed' => 'badge-closed'];
    return '<span class="badge ' . ($map[$s] ?? 'badge-closed') . '"><span class="dot"></span>' . e(t($s)) . '</span>';
}

function active_badge(string $status): string
{
    return $status === 'active'
        ? '<span class="badge badge-active"><span class="dot"></span>' . e(t('Active')) . '</span>'
        : '<span class="badge badge-inactive"><span class="dot"></span>' . e(t('Inactive')) . '</span>';
}

function fmt_date(?string $dt): string
{
    return $dt ? date('Y-m-d', strtotime($dt)) : '';
}

function fmt_datetime(?string $dt): string
{
    return $dt ? date('Y-m-d H:i', strtotime($dt)) : '';
}

function fmt_short_date(string $ymd): string
{
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . t(date('M', $ts));
}

function plural(int $n, string $word): string
{
    return $n . ' ' . $word . ($n === 1 ? '' : 's');
}

/** Stream an array of rows as a CSV download and exit. */
function send_csv(string $filename, array $columns, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly
    fputcsv($out, array_keys($columns));
    foreach ($rows as $r) {
        $line = [];
        foreach ($columns as $fn) {
            $line[] = $fn($r);
        }
        fputcsv($out, $line);
    }
    fclose($out);
    exit;
}
