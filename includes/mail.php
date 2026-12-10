<?php
/**
 * E-mail delivery: a queue table plus a small SMTP client (no dependencies).
 *
 * Nothing sends inline. notify() and the template helpers add rows to
 * `mail_queue`; mail_flush_queue() sends a few per page load (cheap when the
 * SMTP server is local, e.g. Laragon's Mailpit on port 1025) and
 * cron/send-mail.php sends the rest from Task Scheduler. A failing server
 * never blocks a page: sends are retried up to MAIL_MAX_ATTEMPTS and then
 * marked failed with the error, and after a failure the page-load flush
 * backs off for a few minutes.
 */
declare(strict_types=1);

const MAIL_MAX_ATTEMPTS    = 3;
const MAIL_FLUSH_PER_PAGE  = 5;
const MAIL_BACKOFF_SECONDS = 300;
const MAIL_SOCKET_TIMEOUT  = 5;

function mail_config(): array
{
    global $CONFIG;
    return ($CONFIG['mail'] ?? []) + [
        'enabled' => false, 'host' => '127.0.0.1', 'port' => 1025, 'username' => '', 'password' => '',
        'encryption' => '', 'from_email' => 'eticket@example.gov.my', 'from_name' => 'eTiket', 'app_url' => '',
    ];
}

function mail_available(): bool
{
    $m = mail_config();
    return !empty($m['enabled']) && $m['host'] !== '' && filter_var($m['from_email'], FILTER_VALIDATE_EMAIL);
}

/** Status line for the settings screen and the dashboard. */
function mail_status_text(): string
{
    $m = mail_config();
    if (empty($m['enabled'])) {
        return t('E-mail delivery is switched off in config/config.php.');
    }
    if (!filter_var($m['from_email'], FILTER_VALIDATE_EMAIL)) {
        return t('The from address in config/config.php is not a valid e-mail address.');
    }
    return t('Sending through :host (port :port) as :from.', ['host' => $m['host'], 'port' => $m['port'], 'from' => $m['from_email']]);
}

/** Absolute URL for a link stored as an in-app path. */
function mail_absolute_url(string $path): string
{
    $m = mail_config();
    if (!empty($m['app_url'])) {
        return rtrim($m['app_url'], '/') . '/' . ltrim($path, '/');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . app_base() . '/' . ltrim($path, '/');
}

/** Queue one e-mail. Returns the queue id, or null when delivery is off or the address is unusable. */
function mail_enqueue(string $toEmail, string $toName, string $subject, string $text, ?string $html = null, ?int $notificationId = null): ?int
{
    if (!mail_available() || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $html = $html ?? mail_html_wrap($text);
    db()->prepare('INSERT INTO mail_queue (to_email, to_name, subject, body_text, body_html, notification_id) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$toEmail, $toName, mb_substr($subject, 0, 190), $text, $html, $notificationId]);
    return (int) db()->lastInsertId();
}

/** Plain text -> simple HTML e-mail with the eTiket look. */
function mail_html_wrap(string $text): string
{
    $paras = preg_split('/\n{2,}/', trim($text)) ?: [];
    $body  = '';
    foreach ($paras as $p) {
        $p = e($p);
        // Turn bare URLs into links.
        $p = preg_replace('#(https?://[^\s<]+)#', '<a href="$1" style="color:#0E7C86">$1</a>', $p);
        $body .= '<p style="margin:0 0 14px;line-height:1.55">' . nl2br($p) . '</p>';
    }
    return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#F5F8F9;font-family:\'Public Sans\',system-ui,-apple-system,sans-serif;color:#2B3A45;font-size:14px">'
         . '<div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #DCE5E9;border-radius:8px;overflow:hidden">'
         . '<div style="background:#0A2540;color:#fff;padding:14px 20px;font-weight:700;font-size:15px">eTiket</div>'
         . '<div style="padding:20px">' . $body . '</div>'
         . '<div style="padding:12px 20px;border-top:1px solid #DCE5E9;color:#6B7C87;font-size:12px">' . e(t('This message was sent automatically by eTiket. Please do not reply to it.')) . '</div>'
         . '</div></body></html>';
}

/**
 * Fill a notification template (System settings) and queue it for a user.
 * $vars keys: name, username, ticket_id, module, department, resolution.
 */
function mail_send_template(int $templateId, array $recipient, array $vars, ?string $link = null): ?int
{
    if (!mail_available()) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM notification_templates WHERE id = ?');
    $st->execute([$templateId]);
    $tpl = $st->fetch();
    if (!$tpl) {
        return null;
    }
    $vars += ['name' => $recipient['name'] ?? '', 'username' => $recipient['username'] ?? '', 'ticket_id' => '', 'module' => '', 'department' => '', 'resolution' => ''];
    $swap = [];
    foreach ($vars as $k => $v) {
        $swap['{' . $k . '}'] = (string) $v;
    }
    $subject = strtr($tpl['subject'], $swap);
    $text    = strtr($tpl['body'], $swap);
    if ($link) {
        $text .= "\n\n" . mail_absolute_url($link);
    }
    return mail_enqueue($recipient['email'], $recipient['name'], $subject, $text);
}

/**
 * Send the e-mail counterpart of a stored notification, in the recipient's language.
 * Called by notify() right after the row is created.
 */
function mail_for_notification(int $notificationId, array $recipient, string $type, array $params, ?string $link, ?int $ticketId): ?int
{
    if (!mail_available() || ($recipient['status'] ?? 'active') !== 'active') {
        return null;
    }
    // Two events use the editable templates so their wording stays in the admin's hands.
    if ($type === 'welcome') {
        return mail_send_template(3, $recipient, ['name' => $recipient['name'], 'username' => $recipient['username'] ?? ''], 'login.php');
    }
    if ($type === 'status_changed' && ($params['status'] ?? '') === 'Resolved' && $ticketId) {
        $st = db()->prepare('SELECT t.reference, t.`system`, t.module, t.submodule, t.resolution, d.name AS department FROM tickets t JOIN departments d ON d.id = t.department_id WHERE t.id = ?');
        $st->execute([$ticketId]);
        if ($tk = $st->fetch()) {
            return mail_send_template(2, $recipient, [
                'ticket_id' => $tk['reference'], 'module' => ticket_subject($tk), 'department' => $tk['department'],
                'resolution' => ($params['resolution'] ?? '') !== '' ? $params['resolution'] : ($tk['resolution'] ?: '—'),
            ], $link);
        }
    }
    return with_lang($recipient['language'] ?? 'en', function () use ($notificationId, $recipient, $type, $params, $link) {
        $line    = notification_text(['type' => $type, 'params' => json_encode($params, JSON_UNESCAPED_UNICODE)]);
        $subject = '[eTiket] ' . $line;
        $text    = t('Hello :name,', ['name' => $recipient['name']]) . "\n\n" . $line;
        if ($link) {
            $text .= "\n\n" . t('Open it here:') . ' ' . mail_absolute_url($link);
        }
        $text .= "\n\n" . t('You can change your language and details in your eTiket profile.');
        return mail_enqueue($recipient['email'], $recipient['name'], $subject, $text, null, $notificationId);
    });
}

/**
 * Send up to $limit pending e-mails. Safe to call on every page load: it
 * returns immediately when the queue is empty or the server is backing off.
 * Returns [sent, failed].
 */
function mail_flush_queue(int $limit = MAIL_FLUSH_PER_PAGE, bool $ignoreBackoff = false): array
{
    if (!mail_available()) {
        return [0, 0];
    }
    if (!$ignoreBackoff && (int) setting('mail_backoff_until', '0') > time()) {
        return [0, 0];
    }
    $st = db()->prepare("SELECT * FROM mail_queue WHERE status = 'pending' AND attempts < ? ORDER BY id LIMIT " . (int) $limit);
    $st->execute([MAIL_MAX_ATTEMPTS]);
    $rows = $st->fetchAll();
    if (!$rows) {
        return [0, 0];
    }
    $sent = 0; $failed = 0;
    $m = mail_config();
    foreach ($rows as $row) {
        try {
            smtp_send($m, $row['to_email'], $row['to_name'], $row['subject'], $row['body_text'], $row['body_html']);
            db()->prepare("UPDATE mail_queue SET status = 'sent', attempts = attempts + 1, sent_at = NOW(), last_error = NULL WHERE id = ?")->execute([$row['id']]);
            $sent++;
        } catch (Throwable $ex) {
            $attempts = (int) $row['attempts'] + 1;
            $status   = $attempts >= MAIL_MAX_ATTEMPTS ? 'failed' : 'pending';
            db()->prepare('UPDATE mail_queue SET status = ?, attempts = ?, last_error = ? WHERE id = ?')
                ->execute([$status, $attempts, mb_substr($ex->getMessage(), 0, 255), $row['id']]);
            error_log('eTiket mail: ' . $ex->getMessage());
            $failed++;
            setting_save('mail_backoff_until', (string) (time() + MAIL_BACKOFF_SECONDS));
            break; // the server is unhappy; do not keep the page waiting
        }
    }
    return [$sent, $failed];
}

function mail_queue_counts(): array
{
    $out = ['pending' => 0, 'sent' => 0, 'failed' => 0];
    foreach (db()->query('SELECT status, COUNT(*) AS n FROM mail_queue GROUP BY status') as $r) {
        $out[$r['status']] = (int) $r['n'];
    }
    return $out;
}

// ---------------------------------------------------------------
// Minimal SMTP client: EHLO, optional STARTTLS, optional AUTH LOGIN, one message.
// ---------------------------------------------------------------
function smtp_send(array $m, string $to, string $toName, string $subject, string $text, string $html): void
{
    $enc  = strtolower((string) $m['encryption']);
    $host = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $m['host'] . ':' . (int) $m['port'];
    $ctx  = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $sock = @stream_socket_client($host, $errno, $errstr, MAIL_SOCKET_TIMEOUT, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) {
        throw new RuntimeException('Cannot connect to ' . $m['host'] . ':' . $m['port'] . ' (' . $errstr . ')');
    }
    stream_set_timeout($sock, MAIL_SOCKET_TIMEOUT);

    $read = function () use ($sock): array {
        $code = 0; $lines = [];
        while (($line = fgets($sock, 1024)) !== false) {
            $lines[] = rtrim($line);
            $code = (int) substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ($code === 0) {
            throw new RuntimeException('No response from SMTP server');
        }
        return [$code, implode("\n", $lines)];
    };
    $cmd = function (string $line, array $ok) use ($sock, $read): string {
        fwrite($sock, $line . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $ok, true)) {
            throw new RuntimeException(trim(explode(' ', $line)[0]) . ' failed: ' . $msg);
        }
        return $msg;
    };

    try {
        [$code] = $read();
        if ($code !== 220) {
            throw new RuntimeException('Unexpected greeting ' . $code);
        }
        $me = $_SERVER['SERVER_NAME'] ?? gethostname() ?: 'localhost';
        $cmd('EHLO ' . $me, [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS negotiation failed');
            }
            $cmd('EHLO ' . $me, [250]);
        }
        if ($m['username'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($m['username']), [334]);
            $cmd(base64_encode($m['password']), [235]);
        }
        $cmd('MAIL FROM:<' . $m['from_email'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);

        $boundary = 'b' . bin2hex(random_bytes(12));
        $headers  = [
            'Date: ' . date('r'),
            'From: ' . mb_encode_mimeheader($m['from_name'], 'UTF-8') . ' <' . $m['from_email'] . '>',
            'To: ' . mb_encode_mimeheader($toName, 'UTF-8') . ' <' . $to . '>',
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8'),
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . preg_replace('/[^a-z0-9.-]/i', '', $me) . '>',
            'MIME-Version: 1.0',
            'X-Mailer: eTiket',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $part = fn(string $type, string $body) => '--' . $boundary . "\r\n"
            . 'Content-Type: ' . $type . '; charset=UTF-8' . "\r\n"
            . 'Content-Transfer-Encoding: base64' . "\r\n\r\n"
            . chunk_split(base64_encode($body), 76, "\r\n");
        $data = implode("\r\n", $headers) . "\r\n\r\n"
              . $part('text/plain', $text) . $part('text/html', $html) . '--' . $boundary . "--\r\n";
        // Dot-stuffing per RFC 5321.
        $data = preg_replace('/^\./m', '..', $data);
        fwrite($sock, $data . "\r\n.\r\n");
        [$code, $msg] = $read();
        if ($code !== 250) {
            throw new RuntimeException('Message rejected: ' . $msg);
        }
        fwrite($sock, "QUIT\r\n");
    } finally {
        fclose($sock);
    }
}
