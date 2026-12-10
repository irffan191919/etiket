<?php
/**
 * Ticket queries, business rules (overdue / escalated / reopen), auto-assignment,
 * timeline, notifications and the shared ticket table.
 */
declare(strict_types=1);

const TICKET_STATUSES   = ['Open', 'With Unit Head', 'In Progress', 'On Hold', 'With Vendor', 'Reopened', 'Resolved', 'Verified', 'Closed'];
// Open: waiting for the Admin. With Unit Head: referred to a Ketua Unit. Resolved: waiting for the Ketua Unit to check. Verified: waiting for the Ketua Bahagian to finish.
const TICKET_PRIORITIES = ['High', 'Medium', 'Low'];
const REOPEN_WINDOW_DAYS = 30;   // submitters may reopen a resolved/closed ticket within this many days

const TICKET_SELECT = 'SELECT t.*,
        u.name AS submitted_by_name, u.email AS submitted_by_email, u.phone AS submitted_by_phone,
        d.name AS department_name,
        a.name AS assigned_to_name,
        rb.name AS resolved_by_name, rb.role AS resolved_by_role,
        cb.name AS closed_by_name,
        uh.name AS unit_head_name,
        vb.name AS verified_by_name,
        v.name AS vendor_name, v.contact_name AS vendor_contact, v.email AS vendor_email, v.phone AS vendor_phone,
        DATEDIFF(CURDATE(), DATE(t.created_at)) AS age_days,
        DATEDIFF(CURDATE(), DATE(t.updated_at)) AS idle_days
    FROM tickets t
    JOIN users u ON u.id = t.submitted_by
    JOIN departments d ON d.id = t.department_id
    LEFT JOIN users a ON a.id = t.assigned_to
    LEFT JOIN users rb ON rb.id = t.resolved_by
    LEFT JOIN users cb ON cb.id = t.closed_by
    LEFT JOIN users uh ON uh.id = t.unit_head_id
    LEFT JOIN users vb ON vb.id = t.verified_by
    LEFT JOIN vendors v ON v.id = t.vendor_id';

/** Being worked: the SLA clock is running. On Hold and With Vendor are unfinished but paused, so they are not "open" here. */
function is_open_status(string $status): bool
{
    return $status === 'Open' || $status === 'With Unit Head' || $status === 'In Progress' || $status === 'Reopened';
}

/** Not finished: everything except Resolved and Closed (includes On Hold). */
function is_active_status(string $status): bool
{
    return !in_array($status, ['Resolved', 'Closed'], true);
}

/** Past its SLA resolution target (any priority), clock running. */
function is_overdue(array $t): bool
{
    return is_open_status($t['status']) && sla_resolve_overrun($t) > 0;
}

/** Past the resolution target by more than the escalation grace period. */
function is_escalated(array $t): bool
{
    return is_open_status($t['status']) && sla_resolve_overrun($t) > sla_escalate_after_hours() * 3600;
}

/** May the given user reopen this ticket from the ticket page? */
function can_reopen(array $t, array $user): bool
{
    return in_array($user['role'], ['user', 'pic'], true)
        && (int) $t['submitted_by'] === (int) $user['id']
        && in_array($t['status'], ['Resolved', 'Closed'], true)
        && (int) $t['idle_days'] <= REOPEN_WINDOW_DAYS;
}

function overdue_tag(array $t): string
{
    if (is_escalated($t)) {
        return ' <span class="badge badge-escalated">' . e(t('Escalated')) . '</span>';
    }
    if (is_overdue($t)) {
        return ' <span class="badge badge-high">' . e(t('Overdue')) . '</span>';
    }
    return '';
}

/**
 * WHERE fragment + params limiting tickets to what a role may see.
 * User: own tickets. Admin: own department. Super Admin: everything.
 */
function ticket_scope(array $user): array
{
    return match ($user['role']) {
        // Own tickets, plus originals they follow because their duplicate was merged into them.
        'user'  => ['(t.submitted_by = ? OR t.id IN (SELECT ticket_id FROM ticket_followers WHERE user_id = ?))', [(int) $user['id'], (int) $user['id']]],
        'pic'    => ['(t.assigned_to = ? OR t.submitted_by = ? OR t.id IN (SELECT ticket_id FROM ticket_followers WHERE user_id = ?))', [(int) $user['id'], (int) $user['id'], (int) $user['id']]],   // their queue, plus tickets they reported themselves
        'ketua_unit' => ['(t.unit_head_id = ? OR t.assigned_to = ?)', [(int) $user['id'], (int) $user['id']]],   // their unit's tickets, plus any handed to them personally
        'vendor' => ['t.vendor_id = ?', [(int) ($user['vendor_id'] ?? 0)]],
        'admin' => is_central_helpdesk() ? ['1 = 1', []] : [department_family_sql('t.department_id', (int) $user['department_id']), []],
        default => ['1 = 1', []],
    };
}

/** Fetch a list of tickets. $where is an SQL fragment (already scoped). */
function fetch_tickets(string $where = '1 = 1', array $params = [], string $order = 't.created_at DESC', int $limit = 0): array
{
    $sql = TICKET_SELECT . ' WHERE ' . $where . ' ORDER BY ' . $order . ($limit > 0 ? ' LIMIT ' . $limit : '');
    $st  = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Fetch a single ticket the given user is allowed to see, or null. */
function fetch_ticket_for(int $id, array $user): ?array
{
    [$scope, $params] = ticket_scope($user);
    $rows = fetch_tickets('t.id = ? AND ' . $scope, array_merge([$id], $params));
    return $rows[0] ?? null;
}

function ticket_history(int $ticketId): array
{
    $st = db()->prepare('SELECT * FROM ticket_history WHERE ticket_id = ? ORDER BY created_at DESC, id DESC');
    $st->execute([$ticketId]);
    return $st->fetchAll();
}

/** Timeline notes are stored in English as the system record; see history_note() for display. */
function ticket_history_add(int $ticketId, string $note, ?array $actor = null): void
{
    $actor = $actor ?? current_user();
    db()->prepare('INSERT INTO ticket_history (ticket_id, actor_user_id, actor_name, note) VALUES (?, ?, ?, ?)')
        ->execute([$ticketId, $actor['id'] ?? null, $actor['name'] ?? 'System', $note]);
}

/** Translate the standard timeline phrases for display; free text (e.g. reopen reasons) is kept as written. */
function history_note(string $note): string
{
    if ($note === 'Ticket submitted.' || $note === 'Unassigned.' || $note === 'Resolution notes updated.' || $note === 'Screenshot of the fix attached.') {
        return t($note);
    }
    if (preg_match('/^Status changed to (.+)\.$/', $note, $m)) {
        return t('Status changed to :status.', ['status' => t($m[1])]);
    }
    if (preg_match('/^Referred to unit head (.+)\.$/', $note, $m)) {
        return t('Referred to unit head :name.', ['name' => $m[1]]);
    }
    if (preg_match('/^Verified by (.+)\.$/', $note, $m)) {
        return t('Verified by :name.', ['name' => $m[1]]);
    }
    if (preg_match('/^Assigned to (.+)\.$/', $note, $m)) {
        return t('Assigned to :name.', ['name' => $m[1]]);
    }
    if (preg_match('/^Auto-assigned to (.+) \(rule: (.+)\)\.$/', $note, $m)) {
        return t('Auto-assigned to :name (rule: :rule).', ['name' => $m[1], 'rule' => $m[2]]);
    }
    if ($note === 'Returned from vendor.' || $note === 'Vendor details updated.') {
        return t($note);
    }
    if (preg_match('/^Returned from vendor: (.+)$/s', $note, $m)) {
        return t('Returned from vendor: :note', ['note' => $m[1]]);
    }
    if (preg_match('/^Sent to vendor: (.+)$/s', $note, $m)) {
        return t('Sent to vendor: :details', ['details' => $m[1]]);
    }
    if (preg_match('/^Ticket reopened: (.+)$/s', $note, $m)) {
        return t('Ticket reopened: :reason', ['reason' => $m[1]]);
    }
    if (preg_match('/^Keyword rules suggested priority (High|Medium|Low): (.+)$/s', $note, $m)) {
        return t('Keyword rules suggested priority :priority: :reason', ['priority' => t($m[1]), 'reason' => rule_reason_text($m[2])]);
    }
    if (preg_match('/^Priority set to (High|Medium|Low)\. \(passed to vendor\)$/', $note, $m)) {
        return t('Priority set to :priority.', ['priority' => t($m[1])]) . ' ' . t('(passed to vendor)');
    }
    if (preg_match('/^Priority set to (High|Medium|Low)\.$/', $note, $m)) {
        return t('Priority set to :priority.', ['priority' => t($m[1])]);
    }
    if (preg_match('/^Priority set automatically to (High|Medium|Low) \((.+)\)$/s', $note, $m)) {
        return t('Priority set automatically to :priority (:reason)', ['priority' => t($m[1]), 'reason' => rule_reason_text($m[2])]);
    }
    if ($note === 'Priority cleared (back to triage).') {
        return t($note);
    }
    if (preg_match('/^Put on hold: (.+)$/s', $note, $m)) {
        return t('Put on hold: :reason', ['reason' => $m[1]]);
    }
    if ($note === 'Taken off hold.') {
        return t($note);
    }
    if (preg_match('/^Checked and finished by (.+)\.$/', $note, $m)) {
        return t('Checked and finished by :name.', ['name' => $m[1]]);
    }
    if (preg_match('/^Closure confirmed by (.+)\.$/', $note, $m)) {
        return t('Closure confirmed by :name.', ['name' => $m[1]]);
    }
    if (preg_match('/^Returned to unit head by (.+?): (.+)$/s', $note, $m)) {
        return t('Returned to the Ketua Unit by :name: :reason', ['name' => $m[1], 'reason' => $m[2]]);
    }
    if (preg_match('/^Sent back by (.+?): (.+)$/s', $note, $m)) {
        return t('Sent back by :name: :reason', ['name' => $m[1], 'reason' => $m[2]]);
    }
    if (preg_match('/^Closed automatically after (\d+) days without confirmation\.$/', $note, $m)) {
        return t('Closed automatically after :n days without confirmation.', ['n' => $m[1]]);
    }
    if (preg_match('/^Merged into (.+)\.$/', $note, $m)) {
        return t('Merged into :target.', ['target' => $m[1]]);
    }
    if (preg_match('/^(.+) merged into this ticket \(submitted by (.+)\)\.$/', $note, $m)) {
        return t(':ticket merged into this ticket (submitted by :name).', ['ticket' => $m[1], 'name' => $m[2]]);
    }
    return $note;
}

/** Search + status filter on top of the role scope, used by list screens and CSV export. */
function filtered_manage_tickets(array $user, string $q, string $status, string $view = ''): array
{
    [$scope, $params] = ticket_scope($user);
    $where = $scope;
    if ($view === 'assigned') {
        $where .= ' AND t.assigned_to = ?';
        $params[] = (int) $user['id'];
    } elseif ($view === 'submitted') {
        $where .= ' AND t.submitted_by = ?';
        $params[] = (int) $user['id'];
    }
    if ($view === 'unassigned') {
        $where .= ' AND t.unit_head_id IS NULL AND t.assigned_to IS NULL AND t.status NOT IN (\'Resolved\',\'Verified\',\'Closed\')';
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where .= ' AND (t.reference LIKE ? OR t.module LIKE ? OR t.submodule LIKE ? OR u.name LIKE ? OR t.description LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($status === 'triage') {
        $where .= ' AND t.priority IS NULL AND t.status <> "Closed"';
    } elseif ($status === 'confirm') {
        $where .= ' AND t.status = "Verified" AND t.merged_into IS NULL';
    } elseif ($status !== '' && in_array($status, TICKET_STATUSES, true)) {
        $where .= ' AND t.status = ?';
        $params[] = $status;
    }
    return fetch_tickets($where, $params);
}

// ---------------------------------------------------------------
// Trend chart
// ---------------------------------------------------------------

/**
 * Daily ticket counts for the last N days (ending today), with spike detection
 * and a one-line insight tying the spike to the department/module that drove it.
 */
function ticket_trend(int $days = 14): array
{
    $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $st = db()->prepare('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM tickets
                         WHERE created_at >= ? GROUP BY DATE(created_at)');
    $st->execute([$start . ' 00:00:00']);
    $counts = [];
    foreach ($st as $r) {
        $counts[$r['d']] = (int) $r['n'];
    }
    $series = [];
    $total  = 0;
    for ($i = 0; $i < $days; $i++) {
        $d = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
        $v = $counts[$d] ?? 0;
        $series[] = ['date' => $d, 'value' => $v, 'spike' => false];
        $total += $v;
    }
    $avg = $days > 0 ? $total / $days : 0;
    $spikeDates = [];
    foreach ($series as &$p) {
        if ($p['value'] >= 2 && $p['value'] > $avg * 1.5) {
            $p['spike'] = true;
            $spikeDates[] = $p['date'];
        }
    }
    unset($p);

    $insight = null;
    if ($spikeDates) {
        $ph = implode(',', array_fill(0, count($spikeDates), '?'));
        $st = db()->prepare("SELECT d.name AS dept, t.`system` AS module, COUNT(*) AS n, MIN(t.reference) AS first_ref
                             FROM tickets t JOIN departments d ON d.id = t.department_id
                             WHERE DATE(t.created_at) IN ($ph)
                             GROUP BY d.name, t.`system` ORDER BY n DESC LIMIT 1");
        $st->execute($spikeDates);
        $top = $st->fetch();
        $spikeTotal = 0;
        foreach ($series as $p) {
            if ($p['spike']) {
                $spikeTotal += $p['value'];
            }
        }
        $first = fmt_short_date($spikeDates[0]);
        $last  = fmt_short_date(end($spikeDates));
        $range = $first === $last ? $first : $first . '–' . $last;
        if ($top && (int) $top['n'] >= 2) {
            $insight = t('Volume spiked on :range, largely from :dept :module tickets (:n of :total opened :when; see :ticket).', [
                'range' => $range, 'dept' => $top['dept'], 'module' => $top['module'], 'n' => (int) $top['n'],
                'total' => $spikeTotal, 'when' => count($spikeDates) > 1 ? t('on those days') : t('that day'),
                'ticket' => $top['first_ref'],
            ]);
        } else {
            $insight = t('Volume spiked on :range with no single module dominating.', ['range' => $range]);
        }
    }
    return ['series' => $series, 'insight' => $insight, 'average' => $avg];
}

/** Inline SVG bar chart (mirrors the prototype). */
function render_trend_chart(array $series, bool $weekly = false): string
{
    $w = 640; $h = 170; $padL = 8; $padR = 8; $padT = 10; $padB = 26;
    $n = max(1, count($series));
    $gap = $n > 40 ? 2 : ($n > 20 ? 4 : 6);
    $max = max(1, max(array_column($series, 'value')));
    $chartW = $w - $padL - $padR;
    $chartH = $h - $padT - $padB;
    $barW = ($chartW - $gap * ($n - 1)) / $n;
    $baseY = $padT + $chartH;
    $bars = ''; $labels = '';
    foreach ($series as $i => $p) {
        $barH = ($p['value'] / $max) * $chartH;
        $x = $padL + $i * ($barW + $gap);
        $y = $baseY - $barH;
        $fill = $p['spike'] ? 'var(--red-600)' : 'var(--teal-600)';
        $title = ($weekly ? t('Week of :date', ['date' => fmt_short_date($p['date'])]) : fmt_short_date($p['date'])) . ': ' . tn($p['value'], ':n ticket opened', ':n tickets opened');
        $bars .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="2" style="fill:%s"><title>%s</title></rect>',
            $x, $y, $barW, max($barH, 2), $fill, e($title));
        $every = max(1, (int) ceil($n / 14));
        if ($i % $every === 0) {
            $labels .= sprintf('<text x="%.1f" y="%d" font-size="9.5" text-anchor="middle" class="chart-label">%s</text>',
                $x + $barW / 2, $h - 8, e(fmt_short_date($p['date'])));
        }
    }
    return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="trend-chart" role="img" aria-label="' . e(t('Ticket volume — last 14 days')) . '">'
         . '<line x1="' . $padL . '" y1="' . $baseY . '" x2="' . ($w - $padR) . '" y2="' . $baseY . '" class="chart-baseline"/>'
         . $bars . $labels . '</svg>';
}

// ---------------------------------------------------------------
// Notifications + shared table
// ---------------------------------------------------------------

/** "29 Sep, 10:15" for the journey under a ticket row. */
function fmt_when(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    return date('j', $ts) . ' ' . t(date('M', $ts)) . (date('Y', $ts) !== date('Y') ? ' ' . date('Y', $ts) : '') . ', ' . date('H:i', $ts);
}

/**
 * When each ticket in a list was first given to a PIC and first passed to a vendor. Those two moments
 * are only in the timeline, so they are read for the whole list in one query.
 * Returns [ticket id => ['assigned' => datetime|null, 'vendor' => datetime|null]].
 */
function ticket_journey_times(array $ids): array
{
    $out = [];
    if (!$ids) {
        return $out;
    }
    $in = implode(',', array_map('intval', $ids));
    $rows = db()->query("SELECT ticket_id,
            MIN(CASE WHEN note LIKE 'Assigned to %' OR note LIKE 'Auto-assigned to %' THEN created_at END) AS assigned,
            MIN(CASE WHEN note LIKE 'Sent to vendor%' THEN created_at END) AS vendor
        FROM ticket_history WHERE ticket_id IN ($in) GROUP BY ticket_id")->fetchAll();
    foreach ($rows as $r) {
        $out[(int) $r['ticket_id']] = ['assigned' => $r['assigned'], 'vendor' => $r['vendor']];
    }
    return $out;
}

/**
 * The journey of one ticket as a row of steps: sent to the Admin, Ketua Unit, PIC and / or vendor,
 * fixed, checked, finished. Each step shows who and when; the step the ticket is waiting at is marked.
 * Vendors see the times but not the names of council staff.
 */
function render_ticket_journey(array $t, array $times = []): string
{
    $viewer = current_user();
    $names  = ($viewer['role'] ?? '') !== 'vendor';
    $rank = ['Open' => 1, 'With Unit Head' => 2, 'In Progress' => 3, 'On Hold' => 3, 'With Vendor' => 3, 'Reopened' => 3,
             'Resolved' => 4, 'Verified' => 5, 'Closed' => 6][$t['status']] ?? 1;
    $merged = !empty($t['merged_into']);

    $steps = [];
    $steps[] = ['label' => t('Sent to Admin'), 'who' => $t['submitted_by_name'] ?? '', 'at' => $t['created_at'], 'done' => true];
    $steps[] = ['label' => t('Ketua Unit'), 'who' => $t['unit_head_name'] ?? '', 'at' => $t['unit_referred_at'] ?? null, 'done' => !empty($t['unit_referred_at'])];
    $hasPic    = !empty($t['assigned_to']);
    $hasVendor = !empty($t['vendor_id']) || !empty($times['vendor']);
    if ($hasPic || !$hasVendor) {
        $steps[] = ['label' => t('Officer'), 'who' => $t['assigned_to_name'] ?? '', 'at' => $times['assigned'] ?? ($hasPic ? ($t['responded_at'] ?? null) : null), 'done' => $hasPic];
    }
    if ($hasVendor) {
        $steps[] = ['label' => t('Vendor'), 'who' => $t['vendor_name'] ?? '', 'at' => $times['vendor'] ?? ($t['vendor_since'] ?? null), 'done' => true, 'always' => true];
    }
    $steps[] = ['label' => t('Fixed'), 'who' => $t['resolved_by_name'] ?? '', 'at' => $t['resolved_at'] ?? null, 'done' => $rank >= 4 && !$merged && !empty($t['resolved_at'])];
    $steps[] = ['label' => t('Checked'), 'who' => $t['verified_by_name'] ?? '', 'at' => $t['verified_at'] ?? null, 'done' => $rank >= 5 && !$merged && !empty($t['verified_at'])];
    $steps[] = ['label' => $merged ? t('Merged') : t('Finished'), 'who' => $t['closed_by_name'] ?? '', 'at' => $t['closed_at'] ?? null, 'done' => $rank >= 6];

    $currentSet = false;
    $h = '<ol class="trk" aria-label="' . e(t('Journey of :ticket', ['ticket' => ticket_no($t)])) . '">';
    foreach ($steps as $i => $st) {
        $state = $st['done'] ? 'done' : 'todo';
        if (!$st['done'] && !$currentSet && !$merged) {
            $state = 'now';
            $currentSet = true;
        }
        if ($merged && !$st['done']) {
            $state = 'skip';
        }
        $detail = '';
        if ($st['done']) {
            $detail = ($st['at'] ? '<span class="trk-when">' . e(fmt_when($st['at'])) . '</span>' : '')
                    . ($names && $st['who'] !== '' && $i > 0 ? '<span class="trk-who">' . e($st['who']) . '</span>' : '');
        } elseif ($state === 'now') {
            $detail = '<span class="trk-when">' . e(t('Next step')) . '</span>';
        }
        $h .= '<li class="trk-step ' . $state . '"><span class="trk-dot" aria-hidden="true"></span><span class="trk-label">' . e($st['label']) . '</span>' . $detail . '</li>';
    }
    $h .= '</ol>';
    if ($t['status'] === 'Reopened') {
        $h .= '<div class="trk-note">' . e(t('Reopened by the submitter, so it is being fixed again.')) . '</div>';
    } elseif ($t['status'] === 'On Hold') {
        $h .= '<div class="trk-note">' . e(t('On hold')) . (!empty($t['hold_reason']) ? ': ' . e($t['hold_reason']) : '') . '</div>';
    }
    return $h;
}

/** Shared ticket table used on dashboards and list screens. The journey is shown on the ticket page, after the ticket is opened. */
function render_ticket_table(array $list, array $opts = []): string
{
    $opts += ['showSubmitter' => false, 'showDept' => false, 'showAssignee' => false, 'bulk' => false, 'journey' => false,
              'action' => t('View'), 'empty' => t('Nothing here right now — check back later.')];
    if (!$list) {
        return '<div class="empty"><strong>' . e(t('No tickets to show')) . '</strong>' . e($opts['empty']) . '</div>';
    }
    $times = $opts['journey'] ? ticket_journey_times(array_column($list, 'id')) : [];
    $who   = $opts['showSubmitter'] || $opts['showDept'];
    $cols  = 6 + ($opts['bulk'] ? 1 : 0) + ($who ? 1 : 0) + ($opts['showAssignee'] ? 1 : 0);
    $h  = '<table class="dtable tickets grid' . ($opts['journey'] ? ' with-journey' : '') . '"><thead><tr>';
    if ($opts['bulk']) {
        $h .= '<th class="col-check"><input type="checkbox" id="select-all-tickets" aria-label="' . e(t('Select all')) . '"></th>';
    }
    $h .= '<th class="c-ticket">' . e(t('Ticket')) . '</th><th class="c-module">' . e(t('Module')) . '</th><th class="c-priority">' . e(t('Priority')) . '</th><th class="c-status">' . e(t('Status')) . '</th>';
    if ($who) {
        $h .= '<th class="c-who">' . e($opts['showSubmitter'] ? t('Submitted by') : t('Department')) . '</th>';
    }
    if ($opts['showAssignee']) {
        $h .= '<th class="c-who">' . e(t('Assigned to')) . '</th>';
    }
    $h .= '<th class="c-date">' . e(t('Date')) . '</th><th class="c-action"></th></tr></thead>';
    foreach ($list as $t) {
        $h .= '<tbody class="ticket-block"><tr class="ticket-main st-' . strtolower(str_replace(' ', '-', $t['status'])) . '">';
        if ($opts['bulk']) {
            $h .= '<td' . ($opts['journey'] ? ' rowspan="2"' : '') . ' class="col-check"><input type="checkbox" class="ticket-select" name="ids[]" value="' . (int) $t['id'] . '" data-dept="' . (int) $t['department_id'] . '" aria-label="' . e(t('Select :ticket', ['ticket' => ticket_no($t)])) . '"></td>';
        }
        $h .= '<td class="tid">' . e(ticket_no($t)) . '</td><td>' . e(ticket_module_label($t)) . (($t['system'] ?? '') !== '' ? '<div class="cell-sub">' . e($t['system']) . '</div>' : '') . '</td>'
            . '<td>' . priority_badge($t['priority']) . '</td><td class="status-cell">' . status_badge($t['status']) . overdue_tag($t)
            . (!empty($t['merged_into']) ? ' <span class="badge badge-closed" title="' . e(t('Merged into :target', ['target' => ticket_no((int) $t['merged_into'])])) . '">' . e(t('Merged')) . '</span>' : '') . '</td>';
        if ($opts['showSubmitter']) {
            $h .= '<td>' . e($t['submitted_by_name']) . ($opts['showDept'] ? '<div class="cell-sub">' . e($t['department_name']) . '</div>' : '') . '</td>';
        } elseif ($opts['showDept']) {
            $h .= '<td>' . e($t['department_name']) . '</td>';
        }
        if ($opts['showAssignee']) {
            // A ticket the vendor has, or has fixed, is shown under the vendor; the PIC who handed it back is underneath.
            $byVendor = !empty($t['vendor_name']) && ($t['status'] === 'With Vendor' || (($t['resolved_by_role'] ?? '') === 'vendor' && in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true)));
            $holder = $byVendor ? $t['vendor_name'] : (string) ($t['assigned_to_name'] ?? '');
            $h .= '<td>' . ($holder !== '' ? e($holder) : '<span class="muted">' . e(t('Not yet assigned')) . '</span>')
                . ($byVendor ? '<div class="cell-sub">' . e(t('Vendor')) . ($t['assigned_to_name'] ? ' · ' . e(t('after :name', ['name' => $t['assigned_to_name']])) : '') . '</div>' : '') . '</td>';
        }
        $h .= '<td class="tnum">' . e(fmt_when($t['created_at'])) . '</td>'
            . '<td class="ta-right"><a class="btn-text" href="' . e(url('ticket.php', ['id' => $t['id']])) . '">' . e($opts['action']) . '</a></td></tr>';
        if ($opts['journey']) {
            $h .= '<tr class="ticket-journey"><td colspan="' . ($cols - ($opts['bulk'] ? 1 : 0)) . '">' . render_ticket_journey($t, $times[(int) $t['id']] ?? []) . '</td></tr>';
        }
        $h .= '</tbody>';
    }
    return $h . '</table>';
}
