<?php
/**
 * Application bootstrap: config, database, session, language, auth guards.
 * Every page starts with: require __DIR__ . '/includes/bootstrap.php';
 */
declare(strict_types=1);

$CONFIG = require __DIR__ . '/../config/config.php';

date_default_timezone_set($CONFIG['app']['timezone'] ?? 'UTC');
if (!empty($CONFIG['app']['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/i18n.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/triage.php';
require __DIR__ . '/notifications.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/similar.php';
require __DIR__ . '/workflow.php';
require __DIR__ . '/sla.php';
require __DIR__ . '/comments.php';

// ---------------------------------------------------------------
// Session
// ---------------------------------------------------------------
session_name('eticket_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => app_base() === '' ? '/' : app_base() . '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

// ---------------------------------------------------------------
// Database (PDO singleton)
// ---------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        global $CONFIG;
        $c   = $CONFIG['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], $c['port'], $c['name'], $c['charset']);
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<!DOCTYPE html><meta charset="utf-8"><body style="font-family:system-ui;padding:40px;color:#2B3A45">'
               . '<h2 style="color:#B3261E">eTiket cannot connect to MySQL</h2>'
               . '<p>Check <code>config/config.php</code> and make sure the <code>eticket</code> database exists '
               . '(import <code>schema.sql</code> through phpMyAdmin).</p>'
               . '<pre style="background:#F5F8F9;padding:12px;border-radius:6px">' . e($e->getMessage()) . '</pre></body>';
            exit;
        }
    }
    return $pdo;
}

// ---------------------------------------------------------------
// Session timeout (driven by the System Settings screen)
// ---------------------------------------------------------------
if (!empty($_SESSION['user_id'])) {
    $timeout = (int) setting('session_timeout_minutes', '30');
    $last    = (int) ($_SESSION['last_activity'] ?? time());
    if ($timeout > 0 && (time() - $last) > $timeout * 60) {
        session_unset();
        session_destroy();
        session_start();
        flash('error', t('Your session expired after :n minutes of inactivity. Please sign in again.', ['n' => $timeout]));
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();
}

// ---------------------------------------------------------------
// Language: ?lang=en|ms switches and is remembered on the account
// ---------------------------------------------------------------
if (isset($_GET['lang']) && is_string($_GET['lang']) && isset(APP_LANGS[$_GET['lang']])) {
    set_lang($_GET['lang']);
    if ($u = current_user()) {
        db()->prepare('UPDATE users SET language = ? WHERE id = ?')->execute([$_GET['lang'], $u['id']]);
    }
    $parts = parse_url($_SERVER['REQUEST_URI'] ?? '/');
    parse_str($parts['query'] ?? '', $qs);
    unset($qs['lang']);
    $target = ($parts['path'] ?? '/') . ($qs ? '?' . http_build_query($qs) : '');
    header('Location: ' . $target);
    exit;
}
if (empty($_SESSION['lang']) && ($u = current_user())) {
    set_lang($u['language'] ?? 'en');
}
