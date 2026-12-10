<?php
/**
 * Keyword-rule triage: suggests a priority for a new ticket from a small table
 * of keywords (System settings > Priority keywords). Deterministic, offline,
 * no API. No match means no suggestion.
 *
 * The suggestion is advisory: an Admin confirms or overrides it
 * on the ticket page, and only then do the overdue / escalation clocks start.
 */
declare(strict_types=1);

const PRIORITY_RANK = ['High' => 3, 'Medium' => 2, 'Low' => 1];

/** All keyword rules, highest priority first. */
function priority_rules(bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM priority_rules' . ($activeOnly ? ' WHERE is_active = 1' : '')
         . " ORDER BY FIELD(priority, 'High', 'Medium', 'Low'), keyword";
    return db()->query($sql)->fetchAll();
}

/**
 * Work out a suggestion for a ticket.
 *
 * @param array $ticket keys: system, module, description
 * @return array{priority:string,reason:string,matched:array}|null  null when no keyword matched
 */
function rule_suggest_priority(array $ticket): ?array
{
    // Only what the person wrote is scanned. System and module names are deliberately left out:
    // otherwise a keyword such as "lesen" would make every ePBT Lesen ticket High.
    $hay = (string) ($ticket['description'] ?? '');
    $matched = [];   // priority => [keywords]
    foreach (priority_rules(true) as $r) {
        // Whole-word, case-insensitive, Unicode-aware, so "down" does not match "download".
        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($r['keyword'], '/') . '(?![\p{L}\p{N}])/iu';
        if (preg_match($pattern, $hay)) {
            $matched[$r['priority']][] = $r['keyword'];
        }
    }
    if ($matched) {
        uksort($matched, fn($a, $b) => PRIORITY_RANK[$b] <=> PRIORITY_RANK[$a]);
        $priority = array_key_first($matched);
        $words    = array_slice($matched[$priority], 0, 3);
        $reason   = 'Matched: ' . implode(', ', array_map(fn($w) => '"' . $w . '"', $words));
        return ['priority' => $priority, 'reason' => $reason, 'matched' => $matched];
    }
    // Nothing matched: no suggestion; the admin decides from the description.
    return null;
}

/** Translate a stored rule reason for display. */
function rule_reason_text(?string $reason): string
{
    if ($reason === null || $reason === '') {
        return '';
    }
    if (str_starts_with($reason, 'Matched: ')) {
        return t('Matched: :list', ['list' => substr($reason, strlen('Matched: '))]);
    }
    return t($reason);
}

const AUTO_TRIAGE_DEFAULT = 'Medium';

/**
 * Auto-triage a freshly submitted ticket: run the keyword rules and SET the
 * priority (the rule's priority, or Medium when nothing matches). The SLA
 * clock starts here. The PIC or an Admin can change it later after reading
 * the problem; the rule result stays on the ticket for reference.
 */
function rule_triage_ticket(int $ticketId): array
{
    $st = db()->prepare('SELECT * FROM tickets WHERE id = ?');
    $st->execute([$ticketId]);
    $t = $st->fetch();
    if (!$t) {
        return ['priority' => AUTO_TRIAGE_DEFAULT, 'reason' => '', 'matched' => []];
    }
    $s = rule_suggest_priority($t) ?? ['priority' => AUTO_TRIAGE_DEFAULT, 'reason' => 'No keyword matched', 'matched' => []];
    db()->prepare('UPDATE tickets SET rule_priority = ?, rule_reason = ?, priority = ?, priority_set_by = NULL, priority_set_at = NOW() WHERE id = ?')
        ->execute([$s['matched'] ? $s['priority'] : null, mb_substr($s['reason'], 0, 255), $s['priority'], $ticketId]);
    ticket_history_add($ticketId, 'Priority set automatically to ' . $s['priority'] . ' (' . $s['reason'] . ')', ['id' => null, 'name' => 'System']);
    return $s;
}
