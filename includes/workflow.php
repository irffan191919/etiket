<?php
/**
 * Resolution workflow.
 *
 *   User submits -> Admin refers the ticket to a Ketua Unit -> the Ketua Unit assigns a PIC
 *   (internal problem) or passes it to a Vendor -> a PIC who cannot fix it returns it to the
 *   Ketua Unit, who passes it to the Vendor (or another PIC) -> whoever fixes it marks it
 *   Resolved -> the Ketua Unit checks the fix and finishes the ticket in one step (Closed),
 *   then tells the submitter by e-mail or phone. The Ketua Bahagian (superadmin) can check and
 *   finish too, but mostly follows the process and the reports.
 *
 * Older tickets may still sit at Verified (checked, not finished); either role finishes those.
 * Send back returns a Resolved / Verified ticket to In Progress with a note. Anything left
 * unfinished closes itself after System settings > auto_close_days (0 = never).
 */
declare(strict_types=1);

/** Tickets checked by a Ketua Unit and waiting for the Ketua Bahagian to finish, within the viewer's scope. */
function awaiting_confirmation(array $user): array
{
    [$scope, $params] = ticket_scope($user);
    return fetch_tickets("t.status = 'Verified' AND t.merged_into IS NULL AND " . $scope, $params, 't.verified_at ASC, t.updated_at ASC');
}

/** Resolved tickets waiting for this Ketua Unit to check the fix. */
function awaiting_verification(array $user): array
{
    [$scope, $params] = ticket_scope($user);
    return fetch_tickets("t.status = 'Resolved' AND t.merged_into IS NULL AND " . $scope, $params, 't.resolved_at ASC, t.updated_at ASC');
}

/** Record who marked a ticket Resolved and when; called whenever status becomes Resolved. */
function mark_resolved(int $ticketId, ?int $byUserId): void
{
    db()->prepare('UPDATE tickets SET resolved_by = ?, resolved_at = NOW() WHERE id = ?')->execute([$byUserId, $ticketId]);
}

/** Admin refers a ticket to a Ketua Unit, who will assign a PIC or pass it to a vendor. */
function refer_ticket(array $ticket, array $unitHead, array $actor): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $status = in_array($ticket['status'], ['Open', 'Reopened', 'With Unit Head'], true) ? 'With Unit Head' : $ticket['status'];
        $pdo->prepare('UPDATE tickets SET unit_head_id = ?, unit_referred_at = NOW(), status = ? WHERE id = ?')->execute([$unitHead['id'], $status, $ticket['id']]);
        ticket_history_add((int) $ticket['id'], 'Referred to unit head ' . $unitHead['name'] . '.', $actor);
        if ($status !== $ticket['status']) {
            ticket_history_add((int) $ticket['id'], 'Status changed to ' . $status . '.', $actor);
        }
        audit('Referred ticket to unit head ' . $unitHead['name'], ticket_no($ticket), (int) $ticket['department_id'], $actor);
        $link = 'ticket.php?id=' . (int) $ticket['id'];
        notify((int) $unitHead['id'], 'ticket_referred_you', ['ticket' => ticket_no($ticket), 'module' => ticket_subject($ticket)], $link, (int) $ticket['id'], null, (int) $actor['id']);
        notify(ticket_audience($ticket), 'ticket_referred', ['ticket' => ticket_no($ticket), 'name' => $unitHead['name']], $link, (int) $ticket['id'], null, (int) $actor['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * A ticket was marked Resolved: tell its Ketua Unit to check the fix. If no Ketua Unit
 * was ever referred (ticket handled directly by an Admin), the Ketua Bahagian is told instead.
 */
function notify_needs_confirmation(array $ticket, array $actor): void
{
    $params = ['ticket' => ticket_no($ticket), 'name' => $actor['name'], 'priority' => (string) ($ticket['priority'] ?? 'Medium')];
    $link   = 'ticket.php?id=' . (int) $ticket['id'];
    if (!empty($ticket['unit_head_id'])) {
        notify((int) $ticket['unit_head_id'], 'ticket_needs_verification', $params, $link, (int) $ticket['id'], null, (int) ($actor['id'] ?? 0));
    } else {
        notify(superadmin_ids(), 'ticket_needs_confirmation', $params, $link, (int) $ticket['id'], null, (int) ($actor['id'] ?? 0));
    }
}

/** The PIC cannot fix it: the ticket goes back to its Ketua Unit, who decides on a vendor or another PIC. */
function return_to_unit_head(array $ticket, string $reason, array $actor): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($ticket['status'] === 'On Hold') {
            $pdo->prepare('UPDATE tickets SET hold_seconds = hold_seconds + GREATEST(0, TIMESTAMPDIFF(SECOND, on_hold_since, NOW())), on_hold_since = NULL WHERE id = ?')->execute([$ticket['id']]);
        }
        $pdo->prepare("UPDATE tickets SET status = 'With Unit Head' WHERE id = ?")->execute([$ticket['id']]);
        ticket_history_add((int) $ticket['id'], 'Returned to unit head by ' . $actor['name'] . ': ' . mb_substr($reason, 0, 170), $actor);
        ticket_history_add((int) $ticket['id'], 'Status changed to With Unit Head.', $actor);
        audit('Returned ticket to the Ketua Unit (could not fix)', ticket_no($ticket), (int) $ticket['department_id'], $actor);
        $link = 'ticket.php?id=' . (int) $ticket['id'];
        if (!empty($ticket['unit_head_id'])) {
            notify((int) $ticket['unit_head_id'], 'ticket_returned_unit', ['ticket' => ticket_no($ticket), 'name' => $actor['name'], 'reason' => mb_substr($reason, 0, 80)], $link, (int) $ticket['id'], null, (int) $actor['id']);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** The Ketua Unit has checked the fix: the ticket goes to the Ketua Bahagian to finish. */
function verify_ticket(array $ticket, array $actor): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tickets SET status = 'Verified', verified_by = ?, verified_at = NOW() WHERE id = ?")->execute([$actor['id'], $ticket['id']]);
        ticket_history_add((int) $ticket['id'], 'Verified by ' . $actor['name'] . '.', $actor);
        ticket_history_add((int) $ticket['id'], 'Status changed to Verified.', $actor);
        audit('Checked the fix (verified)', ticket_no($ticket), (int) $ticket['department_id'], $actor);
        $link = 'ticket.php?id=' . (int) $ticket['id'];
        notify(superadmin_ids(), 'ticket_verified', ['ticket' => ticket_no($ticket), 'name' => $actor['name']], $link, (int) $ticket['id'], null, (int) $actor['id']);
        notify(array_merge(ticket_audience($ticket), $ticket['assigned_to'] ? [(int) $ticket['assigned_to']] : []), 'status_changed', ['ticket' => ticket_no($ticket), 'status' => 'Verified'], $link, (int) $ticket['id'], null, (int) $actor['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** The Ketua Unit (or Ketua Bahagian) checks the fix and finishes the ticket in one step; the submitter is told. */
function finalise_ticket(array $ticket, array $actor): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tickets SET status = 'Closed', verified_by = ?, verified_at = NOW(), closed_by = ?, closed_at = NOW() WHERE id = ?")
            ->execute([$actor['id'], $actor['id'], $ticket['id']]);
        ticket_history_add((int) $ticket['id'], 'Checked and finished by ' . $actor['name'] . '.', $actor);
        ticket_history_add((int) $ticket['id'], 'Status changed to Closed.', $actor);
        audit('Checked the fix and finished the ticket', ticket_no($ticket), (int) $ticket['department_id'], $actor);
        $link = 'ticket.php?id=' . (int) $ticket['id'];
        notify(ticket_audience($ticket), 'ticket_confirmed', ['ticket' => ticket_no($ticket)], $link, (int) $ticket['id'], null, (int) $actor['id']);
        $itPeople = array_values(array_filter([(int) ($ticket['assigned_to'] ?? 0), (int) ($ticket['unit_head_id'] ?? 0)], fn($id) => $id && $id !== (int) $actor['id']));
        if ($itPeople) {
            notify($itPeople, 'ticket_closure_confirmed', ['ticket' => ticket_no($ticket), 'name' => $actor['name']], $link, (int) $ticket['id'], null, (int) $actor['id']);
        }
        if (!is_super($actor)) {
            notify(superadmin_ids(), 'ticket_finalised', ['ticket' => ticket_no($ticket), 'name' => $actor['name']], $link, (int) $ticket['id'], null, (int) $actor['id']);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** A ticket already checked (Verified) is finished by the Ketua Unit or the Ketua Bahagian; the submitter is told. */
function confirm_close_ticket(array $ticket, array $actor): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tickets SET status = 'Closed', closed_by = ?, closed_at = NOW() WHERE id = ?")->execute([$actor['id'], $ticket['id']]);
        ticket_history_add((int) $ticket['id'], 'Closure confirmed by ' . $actor['name'] . '.', $actor);
        audit('Finished ticket', ticket_no($ticket), (int) $ticket['department_id'], $actor);
        $link = 'ticket.php?id=' . (int) $ticket['id'];
        notify(ticket_audience($ticket), 'ticket_confirmed', ['ticket' => ticket_no($ticket)], $link, (int) $ticket['id'], null, (int) $actor['id']);
        $itPeople = array_filter([(int) ($ticket['assigned_to'] ?? 0), (int) ($ticket['unit_head_id'] ?? 0)]);
        if ($itPeople) {
            notify(array_values($itPeople), 'ticket_closure_confirmed', ['ticket' => ticket_no($ticket), 'name' => $actor['name']], $link, (int) $ticket['id'], null, (int) $actor['id']);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Ketua Unit or Ketua Bahagian is not satisfied: back to In Progress with a note for the PIC. */
function send_back_ticket(array $ticket, string $note, array $actor): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tickets SET status = 'In Progress', resolved_by = NULL, resolved_at = NULL, verified_by = NULL, verified_at = NULL WHERE id = ?")->execute([$ticket['id']]);
        ticket_history_add((int) $ticket['id'], 'Sent back by ' . $actor['name'] . ': ' . mb_substr($note, 0, 180), $actor);
        audit('Sent ticket back for more work', ticket_no($ticket), (int) $ticket['department_id'], $actor);
        $recipients = department_admin_ids((int) $ticket['department_id']);
        foreach (['assigned_to', 'unit_head_id'] as $col) {
            if (!empty($ticket[$col]) && (int) $ticket[$col] !== (int) $actor['id']) {
                $recipients[] = (int) $ticket[$col];
            }
        }
        notify($recipients, 'ticket_sent_back', ['ticket' => ticket_no($ticket), 'name' => $actor['name'], 'reason' => mb_substr($note, 0, 80)],
               'ticket.php?id=' . (int) $ticket['id'], (int) $ticket['id'], null, (int) $actor['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * Close Resolved / Verified tickets nobody finished within the configured number of days.
 * Runs from the admin page-load sync and from cron/send-mail.php.
 */
function auto_close_resolved(): int
{
    $days = (int) setting('auto_close_days', '5');
    if ($days <= 0) {
        return 0;
    }
    $rows = fetch_tickets("t.status IN ('Resolved','Verified') AND t.merged_into IS NULL
                           AND COALESCE(t.resolved_at, t.updated_at) < DATE_SUB(NOW(), INTERVAL " . $days . " DAY)");
    $system = ['id' => null, 'name' => 'System'];
    $closed = 0;
    foreach ($rows as $t) {
        db()->prepare("UPDATE tickets SET status = 'Closed', closed_by = NULL, closed_at = NOW() WHERE id = ? AND status IN ('Resolved','Verified')")->execute([$t['id']]);
        ticket_history_add((int) $t['id'], 'Closed automatically after ' . $days . ' days without confirmation.', $system);
        audit('Auto-closed ticket after ' . $days . ' days without confirmation', ticket_no($t), (int) $t['department_id'], $system);
        notify(ticket_audience($t), 'ticket_auto_closed', ['ticket' => ticket_no($t), 'n' => $days], 'ticket.php?id=' . (int) $t['id'], (int) $t['id'], 'autoclose:' . $t['id'], 0);
        $closed++;
    }
    return $closed;
}
