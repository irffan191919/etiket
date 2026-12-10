<?php
/**
 * Stored, per-person notifications with read state.
 *
 * Each row holds a message *type* plus JSON parameters, and the text is built
 * with t() at display time, so every recipient reads it in their own language.
 * Event notifications are written by the code that performs the action
 * (submit, assign, set priority, change status, reopen, bulk actions, new
 * account). Time-based ones (overdue / escalated) are synced on page load for
 * admins, de-duplicated with a key so a ticket only notifies once per person.
 */
declare(strict_types=1);

const NOTIF_TEMPLATES = [
    'ticket_submitted'    => ':ticket submitted by :name (:module), auto-triaged :priority — refer it to a Ketua Unit',
    'ticket_referred_you' => 'You have been referred :ticket (:module) — assign a PIC or pass it to a vendor',
    'ticket_referred'     => ':ticket referred to unit head :name',
    'ticket_needs_verification' => ':ticket (:priority) marked resolved by :name — please check the fix',
    'ticket_verified'     => ':ticket checked by :name — finish it and inform the submitter',
    'ticket_finalised'    => ':ticket checked and finished by :name; the submitter has been told',
    'ticket_assigned_you' => 'You have been assigned :ticket (:module)',
    'ticket_assigned'     => ':ticket assigned to :name',
    'ticket_unassigned'   => ':ticket is no longer assigned to anyone',
    'priority_set'        => ':ticket priority set to :priority',
    'status_changed'      => ':ticket status changed to :status',
    'resolution_updated'  => ':ticket resolution notes updated',
    'ticket_reopened'     => ':ticket reopened by :name: :reason',
    'ticket_overdue'      => ':ticket (:priority) is past its SLA resolution target by :span',
    'ticket_escalated'    => ':ticket (:priority) has been escalated for your review — :span past its SLA target',
    'ticket_on_hold'      => ':ticket is on hold: :reason',
    'ticket_off_hold'     => ':ticket is being worked on again',
    'ticket_merged'       => ':ticket was merged into :target — you will now receive updates from :target',
    'ticket_needs_confirmation' => ':ticket (:priority) marked resolved by :name — waiting for a Ketua Unit to check it',
    'ticket_confirmed'    => ':ticket — the fix has been checked and the ticket is finished',
    'ticket_closure_confirmed' => ':ticket closure confirmed by :name',
    'ticket_sent_back'    => ':ticket sent back by :name: :reason',
    'ticket_returned_unit' => ':ticket returned to you by :name, who could not fix it: :reason',
    'ticket_auto_closed'  => ':ticket closed automatically after :n days without confirmation',
    'role_changed'        => 'Your role in eTiket is now :role. Your menu has changed to match.',
    'welcome'             => 'Welcome to eTiket, :name. Please change your temporary password in your profile.',
    'password_reset_requested' => ':name asked for a password reset — issue a temporary password from Manage users',
    'ticket_with_vendor'  => ':ticket has been passed to :vendor (ref :ref); expected back :expected',
    'vendor_new_ticket'   => 'New ticket for you: :ticket (:module), ref :ref — expected back :expected',
    'ticket_vendor_returned' => ':vendor sent :ticket back: :note',
    'ticket_back_from_vendor' => ':ticket is back from :vendor and being worked on again',
    'ticket_comment'      => ':name commented on :ticket: :excerpt',
    'ticket_internal_note' => ':name added an internal note to :ticket: :excerpt',
    'mail_test'           => 'Test e-mail sent to :email',
    'system_backup'       => 'Automatic database backup completed',
];

const NOTIF_SYNC_MINUTES   = 10;   // how often the overdue / escalated sync may run per session
const NOTIF_RETENTION_DAYS = 90;   // read notifications older than this are deleted

/**
 * Create a notification for one or more recipients.
 *
 * @param int|int[] $recipients user id(s)
 * @param string    $dedupe     optional key; the same key never creates a second row for the same person
 * @param int|null  $actorId    the person doing the action, who is skipped (nobody needs "you did X")
 * @return int rows created
 */
function notify(int|array $recipients, string $type, array $params = [], ?string $link = null, ?int $ticketId = null, ?string $dedupe = null, ?int $actorId = null): int
{
    $actorId = $actorId ?? (current_user()['id'] ?? null);
    $ids = array_unique(array_filter(array_map('intval', (array) $recipients)));
    $created = 0;
    $st = db()->prepare('INSERT IGNORE INTO notifications (user_id, type, params, link, ticket_id, dedupe_key) VALUES (?, ?, ?, ?, ?, ?)');
    $who = db()->prepare('SELECT id, name, username, email, language, status FROM users WHERE id = ?');
    foreach ($ids as $uid) {
        if ($actorId !== null && $uid === (int) $actorId) {
            continue;
        }
        $st->execute([$uid, $type, json_encode($params, JSON_UNESCAPED_UNICODE), $link, $ticketId, $dedupe !== null ? $dedupe . ':' . $uid : null]);
        if ($st->rowCount() > 0) {
            $created++;
            $notificationId = (int) db()->lastInsertId();
            // E-mail counterpart, in the recipient's language. Queued only; never blocks.
            $who->execute([$uid]);
            if ($recipient = $who->fetch()) {
                try {
                    mail_for_notification($notificationId, $recipient, $type, $params, $link, $ticketId);
                } catch (Throwable $ex) {
                    error_log('eTiket mail enqueue failed: ' . $ex->getMessage());
                }
            }
        }
    }
    return $created;
}

/** Admins who support a department: every active Admin in central mode, the department's own otherwise. */
function department_admin_ids(int $deptId): array
{
    if (is_central_helpdesk()) {
        return array_map('intval', db()->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN));
    }
    return array_map('intval', db()->query("SELECT id FROM users WHERE role = 'admin' AND " . department_family_sql('department_id', $deptId) . " AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN));
}

/** Active sign-in accounts of a vendor company. */
function vendor_user_ids(int $vendorId): array
{
    if ($vendorId <= 0) {
        return [];
    }
    $st = db()->prepare("SELECT id FROM users WHERE role = 'vendor' AND vendor_id = ? AND status = 'active'");
    $st->execute([$vendorId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Active super admins. */
function superadmin_ids(): array
{
    return array_map('intval', db()->query("SELECT id FROM users WHERE (role = 'superadmin' OR (role = 'ketua_unit' AND acting_head = 1)) AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN));
}

/** Human text for a stored notification, in the current language. */
function notification_text(array $n): string
{
    $params = json_decode((string) $n['params'], true) ?: [];
    unset($params['resolution']); // carried for the e-mail template only, never shown in the bell
    foreach (['priority', 'status'] as $k) {
        if (isset($params[$k])) {
            $params[$k] = t((string) $params[$k]);
        }
    }
    if (isset($params['role'])) {
        $params['role'] = role_label((string) $params['role']);   // stored as the role key, shown in the reader's language
    }
    return t(NOTIF_TEMPLATES[$n['type']] ?? $n['type'], $params);
}

function unread_notification_count(int $userId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

/** Latest notifications for the bell panel (unread first, then newest). */
function recent_notifications(int $userId, int $limit = 8): array
{
    $st = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY (read_at IS NULL) DESC, created_at DESC, id DESC LIMIT ' . (int) $limit);
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** Mark one (or all) of a person's notifications as read. */
function mark_notifications_read(int $userId, ?int $id = null): void
{
    if ($id === null) {
        db()->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL')->execute([$userId]);
    } else {
        db()->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND id = ? AND read_at IS NULL')->execute([$userId, $id]);
    }
}

/**
 * Overdue / escalated notifications are driven by time, not by an action, so
 * they are generated here. Cheap (one query) and throttled per session.
 */
function sync_time_based_notifications(array $user): void
{
    if (!in_array($user['role'], ['admin', 'superadmin'], true)) {
        return;
    }
    $last = (int) ($_SESSION['notif_sync_at'] ?? 0);
    if (time() - $last < NOTIF_SYNC_MINUTES * 60) {
        return;
    }
    $_SESSION['notif_sync_at'] = time();

    auto_close_resolved();

    $tickets = array_filter(
        fetch_tickets("t.priority IS NOT NULL AND t.status IN ('Open','In Progress','Reopened')"),
        'is_overdue'
    );
    $system  = 0; // actor id 0 = nobody is skipped
    foreach ($tickets as $t) {
        $link = 'ticket.php?id=' . (int) $t['id'];
        $params = ['ticket' => ticket_no($t), 'priority' => $t['priority'], 'span' => sla_span(sla_resolve_overrun($t))];
        notify(department_admin_ids((int) $t['department_id']), 'ticket_overdue', $params, $link, (int) $t['id'], 'overdue:' . $t['id'], $system);
        if (is_escalated($t)) {
            notify(superadmin_ids(), 'ticket_escalated', $params, $link, (int) $t['id'], 'escalated:' . $t['id'], $system);
        }
    }
    db()->prepare('DELETE FROM notifications WHERE read_at IS NOT NULL AND read_at < DATE_SUB(NOW(), INTERVAL ? DAY)')->execute([NOTIF_RETENTION_DAYS]);
}

/** Relative "when" label used in the bell and inbox. */
function notification_when(string $createdAt): string
{
    $diff = time() - strtotime($createdAt);
    if ($diff < 60) {
        return t('Just now');
    }
    if ($diff < 3600) {
        return tn(intdiv($diff, 60), ':n minute ago', ':n minutes ago');
    }
    if ($diff < 86400) {
        return tn(intdiv($diff, 3600), ':n hour ago', ':n hours ago');
    }
    if ($diff < 7 * 86400) {
        return tn(intdiv($diff, 86400), ':n day ago', ':n days ago');
    }
    return fmt_datetime($createdAt);
}
