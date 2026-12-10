<?php
/**
 * Database snapshot / restore for the UI tests, so a test run leaves the data exactly as it found it.
 *   php tests/ui/db.php snapshot     -> tests/ui/.snapshot.sql
 *   php tests/ui/db.php restore      -> reloads it and deletes upload files created since the snapshot
 */
declare(strict_types=1);
$ROOT   = dirname(__DIR__, 2);
$CONFIG = require $ROOT . '/config/config.php';
$snap   = __DIR__ . '/.snapshot.sql';
$marker = __DIR__ . '/.uploads-before.json';
$uploadDir = rtrim($CONFIG['app']['upload_dir'], '/\\');

function bin(string $exe): string
{
    foreach (array_filter([getenv('ETIKET_MYSQL_BIN') ?: null, 'C:/laragon/bin/mysql']) as $dir) {
        foreach (glob(rtrim($dir, '/\\') . '/*/bin/' . $exe . '.exe') ?: [] as $f) { return $f; }
        if (is_file($dir . '/' . $exe . '.exe')) { return $dir . '/' . $exe . '.exe'; }
    }
    return $exe;
}
$c = $CONFIG['db'];
$args = '-h' . escapeshellarg($c['host']) . ' -P' . (int) $c['port'] . ' -u' . escapeshellarg($c['user']) . ($c['pass'] !== '' ? ' -p' . escapeshellarg($c['pass']) : '') . ' ' . escapeshellarg($c['name']);

$cmd = $argv[1] ?? '';
if ($cmd === 'snapshot') {
    exec(escapeshellarg(bin('mysqldump')) . " $args > " . escapeshellarg($snap) . ' 2>&1', $o, $rc);
    if ($rc !== 0 || filesize($snap) < 10000) { fwrite(STDERR, "snapshot failed: " . implode("\n", $o) . "\n"); exit(1); }
    file_put_contents($marker, json_encode(scandir($uploadDir) ?: []));
    // Test accounts sign in with their eTiket password; the restore puts the real sign-in source (REST API MBAS) back.
    exec(escapeshellarg(bin('mysql')) . " $args -e " . escapeshellarg("UPDATE settings SET setting_value = 'local' WHERE setting_key = 'auth_source'") . ' 2>&1', $o2, $rc2);
    if ($rc2 !== 0) { fwrite(STDERR, "could not set the sign-in source for the test run: " . implode("
", $o2) . "
"); exit(1); }
    echo "snapshot ok\n";
} elseif ($cmd === 'restore') {
    if (!is_file($snap)) { fwrite(STDERR, "no snapshot to restore\n"); exit(1); }
    exec(escapeshellarg(bin('mysql')) . " $args < " . escapeshellarg($snap) . ' 2>&1', $o, $rc);
    if ($rc !== 0) { fwrite(STDERR, "restore failed: " . implode("\n", $o) . "\n"); exit(1); }
    $before = array_flip(json_decode((string) @file_get_contents($marker), true) ?: []);
    $n = 0;
    foreach (scandir($uploadDir) ?: [] as $f) {
        if (!isset($before[$f]) && is_file($uploadDir . '/' . $f)) { @unlink($uploadDir . '/' . $f); $n++; }
    }
    @unlink($snap); @unlink($marker);
    echo "restore ok, $n upload file(s) removed\n";
} else {
    fwrite(STDERR, "usage: php db.php snapshot|restore\n"); exit(2);
}
