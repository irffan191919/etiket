<?php
/**
 * Ticket comments: the conversation on the ticket page between the submitter
 * (and followers), the IT team (Admins, Super Admins and the assigned PIC)
 * and, when the ticket is with a vendor, the vendor's own account.
 *
 * Each comment has an audience:
 *   all     everyone who can open the ticket
 *   it      IT only (internal note): Admins, Super Admins, the PIC
 *   vendor  IT and the vendor's account, hidden from the submitter
 * Vendor accounts always post with audience "vendor".
 */
declare(strict_types=1);

const COMMENT_MAX_LENGTH = 4000;
const COMMENT_AUDIENCES  = ['all', 'it', 'vendor'];

function is_it_role(string $role): bool
{
    return in_array($role, ['admin', 'superadmin', 'pic'], true);
}

/** Comments the given viewer may see, oldest first. */
function ticket_comments(int $ticketId, string $viewerRole): array
{
    $filter = match (true) {
        is_it_role($viewerRole)  => '',
        $viewerRole === 'vendor' => " AND c.audience IN ('all','vendor')",
        default                  => " AND c.audience = 'all'",
    };
    $st = db()->prepare('SELECT c.*, u.name AS author_name, u.role AS author_role
                         FROM ticket_comments c JOIN users u ON u.id = c.user_id
                         WHERE c.ticket_id = ?' . $filter . ' ORDER BY c.created_at, c.id');
    $st->execute([$ticketId]);
    return $st->fetchAll();
}

/**
 * Store a comment and tell the people it concerns. Returns the new comment id.
 *   submitter  -> the PIC (or the IT admins if unassigned) + followers
 *   IT, all    -> submitter, followers, PIC
 *   IT, it     -> the PIC (internal note)
 *   IT, vendor -> the vendor's accounts + the PIC
 *   vendor     -> the PIC (or the IT admins if unassigned)
 */
function add_ticket_comment(array $ticket, array $author, string $body, string $audience = 'all', bool $notifyPeople = true): int
{
    $role = $author['role'];
    if ($role === 'vendor') {
        $audience = 'vendor';
    } elseif (!is_it_role($role) || !in_array($audience, COMMENT_AUDIENCES, true)) {
        $audience = 'all';
    }
    if ($audience === 'vendor' && empty($ticket['vendor_id'])) {
        $audience = 'it';
    }
    $pdo = db();
    $pdo->prepare('INSERT INTO ticket_comments (ticket_id, user_id, body, audience) VALUES (?, ?, ?, ?)')
        ->execute([$ticket['id'], $author['id'], $body, $audience]);
    $commentId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE tickets SET updated_at = NOW() WHERE id = ?')->execute([$ticket['id']]);
    $what = match ($audience) { 'it' => 'Added internal note to ticket', 'vendor' => 'Commented on ticket (vendor channel)', default => 'Commented on ticket' };
    audit($what, ticket_no($ticket), (int) $ticket['department_id'], $author);

    $assignee = (int) ($ticket['assigned_to'] ?? 0);
    $itFallback = $assignee ? [$assignee] : department_admin_ids((int) $ticket['department_id']);
    if ($role === 'vendor') {
        $recipients = $itFallback;
    } elseif ($audience === 'it') {
        $recipients = $assignee ? [$assignee] : [];
    } elseif ($audience === 'vendor') {
        $recipients = array_merge(vendor_user_ids((int) $ticket['vendor_id']), $assignee ? [$assignee] : []);
    } elseif (is_it_role($role)) {
        $recipients = array_merge(ticket_audience($ticket), $assignee ? [$assignee] : []);
    } else {
        $recipients = array_merge($itFallback, array_diff(ticket_audience($ticket), [(int) $author['id']]));
    }
    $excerpt = mb_strimwidth(preg_replace('/\s+/', ' ', $body), 0, 90, '…');
    $type = $audience === 'it' ? 'ticket_internal_note' : 'ticket_comment';
    if ($notifyPeople) {   // false when the caller sends its own, more specific message about the same event
        notify($recipients, $type, ['ticket' => ticket_no($ticket), 'name' => $author['name'], 'excerpt' => $excerpt],
               'ticket.php?id=' . (int) $ticket['id'] . '#comments', (int) $ticket['id']);
    }
    return $commentId;
}
