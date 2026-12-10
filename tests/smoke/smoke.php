<?php
/**
 * eTiket smoke test: drives the real application over HTTP and checks the database after each step.
 *
 *   php tests/smoke/smoke.php              (the site must be running, default http://localhost)
 *   ETIKET_BASE_URL=http://eticket.test php tests/smoke/smoke.php
 *
 * It snapshots the database first (mysqldump), runs every flow, then restores the snapshot and deletes the
 * files it uploaded, so the data you had before is exactly what you have after. Exit code 0 = all passed.
 */
declare(strict_types=1);

$ROOT   = dirname(__DIR__, 2);
$CONFIG = require $ROOT . '/config/config.php';
$BASE   = rtrim(getenv('ETIKET_BASE_URL') ?: 'http://localhost', '/');
$PASS   = 'password';                               // the test accounts' password on a development install

// ---------------------------------------------------------------- helpers
$results = [];
function check(string $name, bool $ok, string $detail = ''): bool
{
    global $results;
    $results[] = [$name, $ok, $detail];
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($detail !== '' && !$ok ? "\n          " . $detail : '') . "\n";
    return $ok;
}
function section(string $t): void { echo "\n" . $t . "\n" . str_repeat('-', strlen($t)) . "\n"; }

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $c = $CONFIG['db'];
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}", $c['user'], $c['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
    return $pdo;
}
function q(string $sql, array $p = []): array { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(); }
function one(string $sql, array $p = []) { $st = db()->prepare($sql); $st->execute($p); return $st->fetchColumn(); }

function mysqlBin(string $exe): string
{
    $env = getenv('ETIKET_MYSQL_BIN');
    foreach (array_filter([$env, 'C:/laragon/bin/mysql']) as $dir) {
        foreach (glob(rtrim($dir, '/\\') . '/*/bin/' . $exe . '.exe') ?: [] as $f) { return $f; }
        if (is_file($dir . '/' . $exe . '.exe')) { return $dir . '/' . $exe . '.exe'; }
        if (is_file($dir . '/' . $exe)) { return $dir . '/' . $exe; }
    }
    return $exe;   // hope it is on PATH
}
function dbArgs(): string
{
    global $CONFIG;
    $c = $CONFIG['db'];
    return '-h' . escapeshellarg($c['host']) . ' -P' . (int) $c['port'] . ' -u' . escapeshellarg($c['user']) . ($c['pass'] !== '' ? ' -p' . escapeshellarg($c['pass']) : '') . ' ' . escapeshellarg($c['name']);
}

/** A browser-like HTTP session: cookies, CSRF token, redirects left to the caller. */
final class Session
{
    public string $jar;
    public function __construct(public string $who) { $this->jar = tempnam(sys_get_temp_dir(), 'etk_' . $who . '_'); }
    public function get(string $path, bool $follow = true): array
    {
        return $this->req('GET', $path, null, $follow);
    }
    public function post(string $path, array $fields, bool $multipart = false): array
    {
        $html = $this->get($path)['body'];
        if (!preg_match('/name="_token" value="([^"]+)"/', $html, $m)) { return ['code' => 0, 'body' => '', 'url' => $path, 'error' => 'no CSRF token on ' . $path]; }
        $fields['_token'] = $m[1];
        return $this->req('POST', $path, $multipart ? $fields : http_build_query($fields), false);
    }
    private function req(string $method, string $path, $body, bool $follow): array
    {
        global $BASE;
        $ch = curl_init($BASE . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_HEADER => false, CURLOPT_TIMEOUT => 30]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $out = curl_exec($ch);
        $r = ['code' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => (string) $out, 'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
              'redirect' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL), 'error' => curl_error($ch)];
        curl_close($ch);
        return $r;
    }
    public function login(string $login, string $password): bool
    {
        $r = $this->post('login.php', ['login' => $login, 'password' => $password]);
        return $r['code'] === 302 && str_contains($r['redirect'], 'dashboard.php');
    }
}
function clean(string $html): bool { return !preg_match('/Fatal error|<b>Warning<\/b>|<b>Notice<\/b>|Uncaught/i', $html); }
function tinyPng(string $path): void
{
    $raw = '';
    for ($y = 0; $y < 4; $y++) { $raw .= "\x00" . str_repeat("\xff\x00\x00", 4); }
    $chunk = fn(string $t, string $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    file_put_contents($path, "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 4, 4, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress($raw)) . $chunk('IEND', ''));
}
function lastTicketId(): int { return (int) one('SELECT MAX(id) FROM tickets'); }
function ticket(int $id): array { return q('SELECT * FROM tickets WHERE id = ?', [$id])[0] ?? []; }
function mailsTo(string $email, int $sinceId): int { return (int) one('SELECT COUNT(*) FROM mail_queue WHERE to_email = ? AND id > ?', [$email, $sinceId]); }
function notifs(int $userId, int $ticketId, int $sinceId): array { return array_column(q('SELECT type FROM notifications WHERE user_id = ? AND ticket_id = ? AND id > ? ORDER BY id', [$userId, $ticketId, $sinceId]), 'type'); }
function userId(string $username): int { return (int) one('SELECT id FROM users WHERE username = ?', [$username]); }
function userEmail(string $username): string { return (string) one('SELECT email FROM users WHERE username = ?', [$username]); }

// ---------------------------------------------------------------- preconditions
section('Preconditions');
$probe = (new Session('probe'))->get('login.php');
if (!check('Site answers at ' . $BASE, $probe['code'] === 200, 'HTTP ' . $probe['code'] . ' ' . $probe['error'])) { exit(2); }
try { db(); check('Database reachable', true); } catch (Throwable $e) { check('Database reachable', false, $e->getMessage()); exit(2); }

// ---------------------------------------------------------------- snapshot
$snapshot = __DIR__ . '/.snapshot.sql';
$dump = mysqlBin('mysqldump');
exec(escapeshellarg($dump) . ' ' . dbArgs() . ' > ' . escapeshellarg($snapshot) . ' 2>&1', $o, $rc);
if (!check('Database snapshot taken', $rc === 0 && filesize($snapshot) > 10000, implode("\n", $o))) { exit(2); }
// The installed default sign-in source is REST API MBAS; the test accounts have eTiket passwords, so use those for the run.
// The snapshot restore at the end puts the real setting back.
db()->exec("UPDATE settings SET setting_value = 'local' WHERE setting_key = 'auth_source'");
$uploadDir = rtrim($CONFIG['app']['upload_dir'], '/\\');
$uploadsBefore = array_flip(scandir($uploadDir) ?: []);
$tmpPng = tempnam(sys_get_temp_dir(), 'etk_') . '.png'; tinyPng($tmpPng);
$tmpTxt = tempnam(sys_get_temp_dir(), 'etk_') . '.txt'; file_put_contents($tmpTxt, "langkah ujian\n");

try {
    // ------------------------------------------------------------ sign-in
    section('Sign-in');
    $s = [];
    foreach (['user', 'admin', 'ketuaunit', 'pic', 'vendor', 'superadmin'] as $who) {
        $s[$who] = new Session($who);
        check("$who signs in", $s[$who]->login($who, $PASS));
    }
    $bad = new Session('bad');
    $r = $bad->post('login.php', ['login' => 'user', 'password' => 'wrong-password']);
    check('Wrong password is refused', $r['code'] === 200 && str_contains($r['body'], 'flash-error'));
    $staffNo = (string) one("SELECT staff_id FROM users WHERE username = 'pic'");
    $byId = new Session('byid');
    check('Staff number signs in (' . $staffNo . ')', $staffNo !== '' && $byId->login($staffNo, $PASS));
    $anon = (new Session('anon'))->get('dashboard.php', false);
    check('Anonymous visitor is sent to login', $anon['code'] === 302 && str_contains($anon['redirect'], 'login.php'));

    // ------------------------------------------------------------ pages render
    section('Pages render without PHP errors');
    $pages = ['user' => ['dashboard.php', 'submit-ticket.php', 'my-tickets.php', 'profile.php', 'notifications.php'],
              'admin' => ['dashboard.php', 'manage-tickets.php', 'manage-users.php'],
              'ketuaunit' => ['dashboard.php', 'unit-queue.php', 'reports.php'],
              'pic' => ['dashboard.php', 'my-queue.php'],
              'vendor' => ['vendor-tickets.php', 'reports-vendor.php'],
              'superadmin' => ['dashboard.php', 'reports.php', 'reports-vendor.php', 'settings.php', 'manage-pics.php', 'manage-unit-heads.php', 'manage-admins.php', 'manage-vendor-users.php', 'audit-log.php']];
    foreach ($pages as $who => $list) {
        foreach ($list as $p) {
            $r = $s[$who]->get($p . '?lang=ms');
            check("$who: $p", $r['code'] === 200 && clean($r['body']), 'HTTP ' . $r['code']);
        }
    }
    $r = $s['user']->get('settings.php', false);
    check('user cannot open settings', $r['code'] === 302 || $r['code'] === 403, 'HTTP ' . $r['code']);

    // ------------------------------------------------------------ delegated operational settings
    section('Delegation to Ketua Unit (switch off, then on)');
    $kuPic = userId('pic');
    db()->exec("UPDATE users SET acting_head = 0 WHERE role = 'ketua_unit'");   // a Ketua Unit left as acting Ketua Bahagian would pass every gate below
    db()->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('unit_head_ops', '0') ON DUPLICATE KEY UPDATE setting_value = '0'");
    $r = $s['ketuaunit']->get('settings.php', false);
    check('Switch off: Ketua Unit is sent away from settings', $r['code'] === 302, 'HTTP ' . $r['code']);
    $r = $s['ketuaunit']->get('manage-pics.php', false);
    check('Switch off: Ketua Unit is sent away from Manage PICs', $r['code'] === 302, 'HTTP ' . $r['code']);
    db()->exec("UPDATE settings SET setting_value = '1' WHERE setting_key = 'unit_head_ops'");
    $r = $s['ketuaunit']->get('settings.php?lang=ms');
    check('Switch on: Ketua Unit opens Operational settings', $r['code'] === 200 && clean($r['body']) && str_contains($r['body'], 'Tetapan operasi'), 'HTTP ' . $r['code']);
    check('Switch on: security policy, departments and MySTAFF codes are hidden', !str_contains($r['body'], 'name="auth_source"') && !str_contains($r['body'], 'id="departments"') && !str_contains($r['body'], 'id="mystaff-codes"'));
    check('Switch on: SLA, keywords, vendors and staff list are shown', str_contains($r['body'], 'id="sla"') && str_contains($r['body'], 'id="priority-keywords"') && str_contains($r['body'], 'id="vendors"') && str_contains($r['body'], 'id="staff"'));
    $r = $s['ketuaunit']->get('dashboard.php?lang=ms');
    check('Switch on: the Ketua Unit menu shows Tetapan operasi', str_contains($r['body'], 'manage-pics.php') && str_contains($r['body'], 'manage-vendor-users.php'));
    foreach (['manage-pics.php', 'manage-vendor-users.php'] as $p) {
        $r = $s['ketuaunit']->get($p . '?lang=ms');
        check("Switch on: Ketua Unit opens $p", $r['code'] === 200 && clean($r['body']), 'HTTP ' . $r['code']);
    }
    foreach (['manage-admins.php', 'manage-unit-heads.php', 'audit-log.php'] as $p) {
        $r = $s['ketuaunit']->get($p, false);
        check("Switch on: $p stays with the Ketua Bahagian", $r['code'] === 302, 'HTTP ' . $r['code']);
    }
    $authBefore = (string) one("SELECT setting_value FROM settings WHERE setting_key = 'auth_source'");
    // Post the systems form the way the browser does (every enabled system, kind and vendor), plus security fields that must be ignored
    $sysForm = ['systems' => [], 'kind_for' => [], 'vendor_for' => [], 'note_for' => []];
    foreach (q('SELECT id, is_enabled, kind, vendor_id, note FROM systems') as $sy) {
        if ((int) $sy['is_enabled']) { $sysForm['systems'][] = (int) $sy['id']; }
        $sysForm['kind_for'][$sy['id']] = $sy['kind']; $sysForm['vendor_for'][$sy['id']] = (int) $sy['vendor_id']; $sysForm['note_for'][$sy['id']] = (string) $sy['note'];
    }
    $r = $s['ketuaunit']->post('settings.php', $sysForm + ['action' => 'save_policy', 'auth_source' => 'ldap', 'support_model' => 'departmental', 'unit_head_ops' => '0']);
    check('Ketua Unit saving the systems form cannot touch the security policy', $r['code'] === 302 && (string) one("SELECT setting_value FROM settings WHERE setting_key = 'auth_source'") === $authBefore
        && (string) one("SELECT setting_value FROM settings WHERE setting_key = 'unit_head_ops'") === '1');
    $r = $s['ketuaunit']->post('settings.php', ['action' => 'add_department', 'name' => 'Bahagian Ujian', 'code' => 'UJI']);
    check('Ketua Unit cannot add a department', $r['code'] === 302 && (int) one("SELECT COUNT(*) FROM departments WHERE name = 'Bahagian Ujian'") === 0);
    $r = $s['ketuaunit']->post('manage-pics.php', ['action' => 'change_role', 'id' => $kuPic, 'new_role' => 'superadmin']);
    check('Ketua Unit cannot promote a PIC to Ketua Bahagian', (string) one('SELECT role FROM users WHERE id = ?', [$kuPic]) === 'pic');
    $r = $s['ketuaunit']->post('manage-pics.php', ['action' => 'change_role', 'id' => $kuPic, 'new_role' => 'user']);
    check('Ketua Unit can move a PIC back to User', (string) one('SELECT role FROM users WHERE id = ?', [$kuPic]) === 'user');
    db()->prepare("UPDATE users SET role = 'pic' WHERE id = ?")->execute([$kuPic]);
    db()->exec("UPDATE settings SET setting_value = '0' WHERE setting_key = 'unit_head_ops'");

    // ------------------------------------------------------------ acting Ketua Bahagian
    section('Acting Ketua Bahagian (a Ketua Unit with full powers)');
    $kuId0 = userId('ketuaunit');
    $r = $s['superadmin']->post('manage-unit-heads.php', ['action' => 'toggle_acting', 'id' => $kuId0]);
    check('Ketua Bahagian appoints the Ketua Unit as acting', $r['code'] === 302 && (int) one('SELECT acting_head FROM users WHERE id = ?', [$kuId0]) === 1);
    $acting = new Session('acting'); check('Acting Ketua Unit signs in', $acting->login('ketuaunit', $PASS));
    foreach (['manage-admins.php', 'manage-unit-heads.php', 'audit-log.php', 'settings.php'] as $p) {
        $r = $acting->get($p . '?lang=ms');
        check("Acting: opens $p", $r['code'] === 200 && clean($r['body']), 'HTTP ' . $r['code']);
    }
    $r = $acting->get('settings.php?lang=ms');
    check('Acting: sees the security policy panel', str_contains($r['body'], 'name="auth_source"'));
    $r = $acting->get('dashboard.php?lang=ms');
    check('Acting: still has the Ketua Unit menu and the admin menu', str_contains($r['body'], 'unit-queue.php') && str_contains($r['body'], 'manage-admins.php') && str_contains($r['body'], 'Pemangku Ketua Bahagian'));
    $r = $acting->post('manage-unit-heads.php', ['action' => 'toggle_acting', 'id' => userId('norzawani.jusoh')]);
    check('Acting Ketua Unit cannot appoint another acting Ketua Bahagian', (int) one("SELECT acting_head FROM users WHERE username = 'norzawani.jusoh'") === 0);
    $r = $s['superadmin']->post('manage-unit-heads.php', ['action' => 'toggle_acting', 'id' => $kuId0]);
    check('Ketua Bahagian removes the acting powers', (int) one('SELECT acting_head FROM users WHERE id = ?', [$kuId0]) === 0);
    $r = $acting->get('manage-admins.php', false);
    check('Without the flag the Ketua Unit is sent away again', $r['code'] === 302, 'HTTP ' . $r['code']);

    // ------------------------------------------------------------ validation
    section('Submit form validation');
    $r = $s['user']->post('submit-ticket.php', ['system' => '', 'module' => '', 'description' => 'ujian']);
    check('Missing system is rejected', $r['code'] === 200 && str_contains($r['body'], 'flash-error'));
    $r = $s['user']->post('submit-ticket.php', ['system' => 'IHADIR', 'module' => '', 'description' => 'ujian']);
    check('Missing module is rejected', $r['code'] === 200 && str_contains($r['body'], 'flash-error'));
    $r = $s['user']->post('submit-ticket.php', ['system' => 'IHADIR', 'module' => 'Bukan Modul', 'description' => 'ujian']);
    check('Module not in the system list is rejected', $r['code'] === 200 && str_contains($r['body'], 'flash-error'));
    $before = lastTicketId();
    check('No ticket was created by the invalid posts', lastTicketId() === $before);

    // ------------------------------------------------------------ flow 1: PIC path
    section('Flow 1: user -> Admin -> Ketua Unit -> PIC -> Ketua Unit finishes');
    $uid = userId('user'); $kuId = userId('ketuaunit'); $picId = userId('pic'); $adminId = userId('admin'); $saId = userId('superadmin');
    $mail0 = (int) one('SELECT IFNULL(MAX(id),0) FROM mail_queue'); $n0 = (int) one('SELECT IFNULL(MAX(id),0) FROM notifications');
    $r = $s['user']->post('submit-ticket.php', ['system' => 'IHADIR', 'module' => 'Kehadiran', 'description' => 'Rekod kehadiran tidak muncul walaupun sudah thumbprint. (ujian smoke)',
        'confirm_duplicate' => '1', 'screenshot' => new CURLFile($tmpPng, 'image/png', 'shot.png'), 'attachment' => new CURLFile($tmpTxt, 'text/plain', 'langkah.txt')], true);
    $id = lastTicketId(); $t = ticket($id);
    check('Ticket created and Open', $r['code'] === 302 && $id > $before && $t['status'] === 'Open', 'HTTP ' . $r['code']);
    check('Priority set automatically', in_array($t['priority'], ['High', 'Medium', 'Low'], true), (string) $t['priority']);
    check('Screenshot and attachment stored', !empty($t['screenshot_path']) && is_file($uploadDir . '/' . basename($t['screenshot_path'])) && $t['attachment_name'] === 'langkah.txt');
    check('Reference follows the department pattern', (bool) preg_match('/^[A-Z]+-[A-Z]+-\d{4}$/', (string) $t['reference']), (string) $t['reference']);
    $activeAdmins = (int) one("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'");
    check('Every active Admin notified of the new ticket (' . $activeAdmins . ')', $activeAdmins > 0 && (int) one("SELECT COUNT(DISTINCT user_id) FROM notifications WHERE ticket_id = ? AND type = 'ticket_submitted'", [$id]) === $activeAdmins);
    check('Submitter got exactly one e-mail (received)', mailsTo(userEmail('user'), $mail0) === 1);

    $r = $s['admin']->post("ticket.php?id=$id", ['action' => 'refer', 'unit_head_id' => $kuId]);
    $t = ticket($id);
    check('Admin referred to Ketua Unit', $r['code'] === 302 && $t['status'] === 'With Unit Head' && (int) $t['unit_head_id'] === $kuId);
    check('Ketua Unit notified of the referral', in_array('ticket_referred_you', notifs($kuId, $id, $n0), true));

    $nA = (int) one('SELECT MAX(id) FROM notifications');
    $r = $s['ketuaunit']->post("ticket.php?id=$id", ['action' => 'manage', 'status' => 'With Unit Head', 'priority' => $t['priority'], 'assign_kind' => 'pic', 'assign_pic' => $picId, 'resolution' => 'Sila semak sinkronisasi iHadir.']);
    $t = ticket($id);
    check('Ketua Unit assigned the PIC (In Progress)', $r['code'] === 302 && $t['status'] === 'In Progress' && (int) $t['assigned_to'] === $picId);
    check('PIC notified of the assignment', in_array('ticket_assigned_you', notifs($picId, $id, $nA), true));
    $sub = notifs($uid, $id, $nA);
    check('Submitter got one message for the whole action', count($sub) === 1 && $sub[0] === 'ticket_assigned', implode(',', $sub));

    $r = $s['pic']->post("ticket.php?id=$id", ['action' => 'finalise']);
    check('PIC cannot finish a ticket', ticket($id)['status'] === 'In Progress');

    $nB = (int) one('SELECT MAX(id) FROM notifications');
    $r = $s['pic']->post("ticket.php?id=$id", ['action' => 'manage', 'status' => 'Resolved', 'priority' => $t['priority'], 'resolution' => 'Sinkronisasi dijalankan semula; rekod sudah muncul.',
        'fix_screenshot' => new CURLFile($tmpPng, 'image/png', 'bukti.png')], true);
    $t = ticket($id);
    check('PIC resolved with a proof screenshot', $r['code'] === 302 && $t['status'] === 'Resolved' && !empty($t['fix_screenshot_path']) && !empty($t['resolved_at']));
    $ku = notifs($kuId, $id, $nB);
    check('Ketua Unit asked to check, once', $ku === ['ticket_needs_verification'], implode(',', $ku));
    $sub = notifs($uid, $id, $nB);
    check('Submitter told it is resolved, once', count($sub) === 1 && $sub[0] === 'status_changed', implode(',', $sub));

    $nC = (int) one('SELECT MAX(id) FROM notifications');
    $r = $s['ketuaunit']->post("ticket.php?id=$id", ['action' => 'finalise']);
    $t = ticket($id);
    check('Ketua Unit checked and finished (Closed)', $r['code'] === 302 && $t['status'] === 'Closed' && (int) $t['closed_by'] === $kuId && (int) $t['verified_by'] === $kuId);
    check('Submitter told the ticket is finished', in_array('ticket_confirmed', notifs($uid, $id, $nC), true));
    check('PIC told the closure is confirmed', in_array('ticket_closure_confirmed', notifs($picId, $id, $nC), true));
    check('Ketua Bahagian told for monitoring', in_array('ticket_finalised', notifs($saId, $id, $nC), true));
    check('Submitter received 5 e-mails in total for this ticket', mailsTo(userEmail('user'), $mail0) === 5, (string) mailsTo(userEmail('user'), $mail0));
    check('History recorded every step', (int) one('SELECT COUNT(*) FROM ticket_history WHERE ticket_id = ?', [$id]) >= 10);
    $r = $s['vendor']->get("ticket.php?id=$id", false);
    check('Vendor cannot open an internal ticket', $r['code'] !== 200 || !str_contains($r['body'], (string) $t['reference']));
    $other = new Session('other'); $other->login('kumaresan.v', $PASS);
    $r = $other->get("ticket.php?id=$id", false);
    check('Another user cannot open this ticket', $r['code'] !== 200 || !str_contains($r['body'], (string) $t['reference']));

    // ------------------------------------------------------------ flow 2: vendor path
    section('Flow 2: user -> Admin -> Ketua Unit -> vendor -> Ketua Unit finishes');
    $u2 = new Session('zul'); check('zulkifli.omar signs in', $u2->login('zulkifli.omar', $PASS));
    $zid = userId('zulkifli.omar'); $vendorUser = userId('vendor'); $vendorId = (int) one('SELECT vendor_id FROM users WHERE id = ?', [$vendorUser]);
    $mail1 = (int) one('SELECT IFNULL(MAX(id),0) FROM mail_queue');
    $r = $u2->post('submit-ticket.php', ['system' => 'SISTEM EPBT', 'module' => 'Sub-Sistem Hasil', 'description' => 'Senarai lesen tidak dapat dieksport. (ujian smoke)', 'confirm_duplicate' => '1']);
    $id2 = lastTicketId();
    check('Ticket 2 created', $r['code'] === 302 && $id2 > $id);
    $s['admin']->post("ticket.php?id=$id2", ['action' => 'refer', 'unit_head_id' => $kuId]);
    $nD = (int) one('SELECT MAX(id) FROM notifications');
    $r = $s['ketuaunit']->post("ticket.php?id=$id2", ['action' => 'manage', 'status' => 'With Unit Head', 'priority' => ticket($id2)['priority'], 'assign_kind' => 'vendor', 'assign_vendor' => $vendorId, 'vendor_ref' => 'SMK-1', 'vendor_expected' => date('Y-m-d', strtotime('+7 days')), 'resolution' => '']);
    $t = ticket($id2);
    check('Passed to the vendor (With Vendor)', $r['code'] === 302 && $t['status'] === 'With Vendor' && (int) $t['vendor_id'] === $vendorId && !empty($t['vendor_since']));
    check('Priority raised to High when sent to a vendor', $t['priority'] === 'High', (string) $t['priority']);
    check('Vendor account notified', in_array('vendor_new_ticket', notifs($vendorUser, $id2, $nD), true));
    $sub = notifs($zid, $id2, $nD);
    check('Submitter got one message (with vendor)', $sub === ['ticket_with_vendor'], implode(',', $sub));
    $r = $s['vendor']->get("ticket.php?id=$id2");
    check('Vendor can open its ticket and sees the return form', $r['code'] === 200 && str_contains($r['body'], 'vendor_return'));
    check('Vendor does not see the submitter e-mail', !str_contains($r['body'], userEmail('zulkifli.omar')));
    $nE = (int) one('SELECT MAX(id) FROM notifications');
    $r = $s['vendor']->post("ticket.php?id=$id2", ['action' => 'vendor_return', 'note' => 'Patch dipasang, eksport berfungsi.']);
    $t = ticket($id2);
    check('Vendor sent it back (Resolved, vendor time banked)', $r['code'] === 302 && $t['status'] === 'Resolved' && (int) $t['vendor_seconds'] >= 0 && $t['vendor_since'] === null);
    check('Admins told the vendor returned it, once each', (int) one("SELECT COUNT(*) FROM notifications WHERE ticket_id = ? AND user_id = ? AND id > ?", [$id2, $adminId, $nE]) === 1);
    $r = $s['ketuaunit']->post("ticket.php?id=$id2", ['action' => 'finalise']);
    check('Ketua Unit finished the vendor ticket', ticket($id2)['status'] === 'Closed');
    check('Submitter received 5 e-mails for the vendor ticket', mailsTo(userEmail('zulkifli.omar'), $mail1) === 5, (string) mailsTo(userEmail('zulkifli.omar'), $mail1));

    // ------------------------------------------------------------ reports and export
    section('Reports');
    $r = $s['superadmin']->get('reports.php?from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . date('Y-m-d') . '&lang=ms');
    check('Report shows the new tickets', $r['code'] === 200 && clean($r['body']) && str_contains($r['body'], 'IHADIR'));
    $r = $s['superadmin']->get('reports.php?from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . date('Y-m-d') . '&export=1');
    check('CSV export has a header and the tickets', $r['code'] === 200 && str_contains($r['body'], ticket($id)['reference']) && substr_count($r['body'], "\n") >= 2);
    $r = $s['vendor']->get('reports-vendor.php?from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . date('Y-m-d') . '&lang=ms');
    check('Vendor opens the vendor report, its own tickets only', $r['code'] === 200 && clean($r['body']) && str_contains($r['body'], 'Laporan pembekal') && !str_contains($r['body'], 'Mengikut pembekal'));
    $r = $s['ketuaunit']->get('reports-vendor.php?lang=ms', false);
    check('Ketua Unit cannot open the vendor report', $r['code'] === 302);
    $r = $s['admin']->get('reports-vendor.php?lang=ms');
    check('Admin opens the vendor report', $r['code'] === 200 && clean($r['body']) && str_contains($r['body'], 'Laporan pembekal'));
    foreach (['reports.php' => 'ticket report', 'reports-vendor.php' => 'vendor report'] as $page => $label) {
        $r = $s['superadmin']->get($page . '?from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . date('Y-m-d') . '&export=xlsx');
        check('Excel download of the ' . $label, $r['code'] === 200 && str_starts_with($r['body'], 'PK') && strlen($r['body']) > 2000);
        $r = $s['superadmin']->get($page . '?from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . date('Y-m-d') . '&export=pdf');
        check('PDF download of the ' . $label, $r['code'] === 200 && str_starts_with($r['body'], '%PDF') && str_contains($r['body'], '%%EOF'));
    }
} catch (Throwable $e) {
    check('Unexpected error', false, $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
}

// ---------------------------------------------------------------- restore
section('Restore');
$mysql = mysqlBin('mysql');
exec(escapeshellarg($mysql) . ' ' . dbArgs() . ' < ' . escapeshellarg($snapshot) . ' 2>&1', $o2, $rc2);
check('Database restored from snapshot', $rc2 === 0, implode("\n", $o2));
$removed = 0;
foreach (scandir($uploadDir) ?: [] as $f) {
    if (!isset($uploadsBefore[$f]) && is_file($uploadDir . '/' . $f)) { @unlink($uploadDir . '/' . $f); $removed++; }
}
check("Uploaded test files removed ($removed)", true);
@unlink($snapshot); @unlink($tmpPng); @unlink($tmpTxt);
foreach (glob(sys_get_temp_dir() . '/etk_*') ?: [] as $f) { @unlink($f); }

$failed = array_filter($results, fn($r) => !$r[1]);
echo "\n" . count($results) . ' checks, ' . count($failed) . " failed.\n";
exit($failed ? 1 : 0);
