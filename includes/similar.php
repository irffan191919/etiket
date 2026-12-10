<?php
/**
 * Duplicate detection and ticket merging.
 *
 * similar_tickets() scores open tickets in the same department by shared
 * words (English or Malay, stop words removed) plus a bonus for the same
 * module. It powers the live warning on the submit form, the final check on
 * submit, and the "Possible duplicates" panel admins see on a ticket.
 *
 * merge_ticket() closes a duplicate, links it to the original, and makes the
 * duplicate's submitter a follower of the original so they keep receiving
 * its updates.
 */
declare(strict_types=1);

const SIMILAR_DAYS = 60;

/** Words too common to mean anything, in both languages. */
const SIMILAR_STOPWORDS = [
    'the','and','for','with','that','this','from','are','was','were','not','can','cannot','but','have','has','had','when','into','our','your',
    'you','they','their','there','here','been','will','would','should','could','since','after','before','morning','today','yesterday','still',
    'please','also','very','just','only','than','then','them','she','his','her','him','its','all','any','some','more','most','does','did','get',
    'got','see','error','ralat','issue','problem','masalah','system','sistem','tidak','boleh','dapat','yang','dan','untuk','dengan','dari',
    'pada','ini','itu','saya','kami','kita','anda','dia','mereka','ada','sudah','telah','belum','sejak','pagi','hari','semalam','tadi','lagi',
    'juga','sahaja','atau','kerana','apabila','bila','sila','tolong','masih','sangat','semua','setiap','oleh','ke','di','ada','akan','buat',
];

/** Tokenise text into meaningful lowercase words. */
function similar_tokens(string $text): array
{
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];
    $out = [];
    foreach ($words as $w) {
        if (mb_strlen($w) >= 3 && !in_array($w, SIMILAR_STOPWORDS, true)) {
            $out[$w] = true;
        }
    }
    return array_keys($out);
}

/**
 * Open tickets in a department that look like the given one.
 * @return array rows with an added 'score' and 'shared' (matched words)
 */
function similar_tickets(int $deptId, string $subject, string $text, ?int $excludeId = null, int $limit = 3): array
{
    // $subject is "System / Module"; the same pair on another ticket earns the bonus.
    $tokens = similar_tokens($text);
    $moduleKey = mb_strtolower(trim($subject));
    if (!$tokens && $moduleKey === '') {
        return [];
    }
    // One IT team sees the same outage reported from several departments, so central mode compares council-wide.
    $where  = (is_central_helpdesk() ? "1 = 1" : "t.department_id = ?") . " AND t.status IN ('Open','In Progress','On Hold','With Vendor','Reopened') AND t.merged_into IS NULL
               AND t.created_at >= DATE_SUB(NOW(), INTERVAL " . SIMILAR_DAYS . " DAY)";
    $params = is_central_helpdesk() ? [] : [$deptId];
    if ($excludeId) {
        $where .= ' AND t.id <> ?';
        $params[] = $excludeId;
    }
    $found = [];
    foreach (fetch_tickets($where, $params) as $t) {
        $theirs  = similar_tokens($t['system'] . ' ' . $t['module'] . ' ' . $t['description']);
        $shared  = array_values(array_intersect($tokens, $theirs));
        $sameMod = $moduleKey !== '' && mb_strtolower($t['system'] . ' / ' . $t['module']) === $moduleKey;
        $score   = count($shared) + ($sameMod ? 2 : 0);
        // Needs real overlap: same module plus a shared word, or three shared words on their own.
        if (($sameMod && count($shared) >= 1) || count($shared) >= 3) {
            $t['score']  = $score;
            $t['shared'] = array_slice($shared, 0, 4);
            $found[] = $t;
        }
    }
    usort($found, fn($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($b['created_at'], $a['created_at']));
    return array_slice($found, 0, $limit);
}

/** Placeholder like "LIC-0012" for the merge box, using the ticket's own department code. */
function department_code_example(array $ticket): string
{
    return preg_replace('/\d+$/', '0012', ticket_no($ticket));
}

/** People following a ticket (submitters of tickets merged into it). */
function ticket_follower_ids(int $ticketId): array
{
    $st = db()->prepare('SELECT user_id FROM ticket_followers WHERE ticket_id = ?');
    $st->execute([$ticketId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Submitter plus followers: everyone who should hear about a ticket's progress. */
function ticket_audience(array $ticket): array
{
    return array_values(array_unique(array_merge([(int) $ticket['submitted_by']], ticket_follower_ids((int) $ticket['id']))));
}

/** Tickets that were merged into this one. */
function merged_children(int $ticketId): array
{
    return fetch_tickets('t.merged_into = ?', [$ticketId], 't.created_at DESC');
}

/**
 * Merge $dup into $target. Both rows must already be loaded and in the actor's scope.
 * Runs inside its own transaction. Throws RuntimeException with a translated message on a bad pair.
 */
function merge_ticket(array $dup, array $target, array $actor): void
{
    if ((int) $dup['id'] === (int) $target['id']) {
        throw new RuntimeException(t('A ticket cannot be merged into itself.'));
    }
    if ($dup['merged_into'] !== null) {
        throw new RuntimeException(t(':ticket has already been merged.', ['ticket' => ticket_no($dup)]));
    }
    if ($target['merged_into'] !== null) {
        throw new RuntimeException(t(':ticket was itself merged into another ticket; merge into that one instead.', ['ticket' => ticket_no($target)]));
    }
    if (!is_central_helpdesk() && (int) $dup['department_id'] !== (int) $target['department_id']) {
        throw new RuntimeException(t('Tickets from different departments cannot be merged.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tickets SET status = 'Closed', merged_into = ? WHERE id = ?")->execute([$target['id'], $dup['id']]);
        // The duplicate's submitter (and anyone already following it) now follows the original.
        $ins = $pdo->prepare('INSERT IGNORE INTO ticket_followers (ticket_id, user_id) VALUES (?, ?)');
        foreach (ticket_audience($dup) as $uid) {
            if ($uid !== (int) $target['submitted_by']) {
                $ins->execute([$target['id'], $uid]);
            }
        }
        ticket_history_add((int) $dup['id'], 'Merged into ' . ticket_no($target) . '.', $actor);
        ticket_history_add((int) $target['id'], ticket_no($dup) . ' merged into this ticket (submitted by ' . $dup['submitted_by_name'] . ').', $actor);
        audit('Merged ' . ticket_no($dup) . ' into ' . ticket_no($target), ticket_no($dup), (int) $dup['department_id'], $actor);
        notify(ticket_audience($dup), 'ticket_merged', ['ticket' => ticket_no($dup), 'target' => ticket_no($target)],
               'ticket.php?id=' . (int) $target['id'], (int) $target['id'], null, (int) $actor['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
