<?php
/**
 * Sends everything waiting in the e-mail queue. Run it from Windows Task
 * Scheduler every few minutes, for example:
 *
 *   C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe C:\laragon\www\eticket\cron\send-mail.php
 *
 * The web app already flushes a few mails per page load, so this script is
 * about reliability: it clears backlogs and retries after outages even when
 * nobody is using the site.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line.');
}

$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__);
$_SERVER['SCRIPT_NAME']   = $_SERVER['SCRIPT_NAME'] ?? '/cron/send-mail.php';
require dirname(__DIR__) . '/includes/bootstrap.php';

// Housekeeping that must not depend on someone loading a page.
$autoClosed = auto_close_resolved();
if ($autoClosed > 0) {
    echo date('Y-m-d H:i:s') . "  auto-closed $autoClosed resolved ticket(s)\n";
}

if (!mail_available()) {
    echo "E-mail delivery is off (config/config.php).\n";
    exit(0);
}

$totalSent = 0; $totalFailed = 0;
for ($i = 0; $i < 10; $i++) {
    [$sent, $failed] = mail_flush_queue(20, true);
    $totalSent += $sent; $totalFailed += $failed;
    if ($sent === 0 || $failed > 0) {
        break;
    }
}
$counts = mail_queue_counts();
printf("%s  sent=%d failed=%d  (queue: pending=%d, sent=%d, failed=%d)\n",
    date('Y-m-d H:i:s'), $totalSent, $totalFailed, $counts['pending'], $counts['sent'], $counts['failed']);
