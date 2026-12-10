<?php
/**
 * Service-level targets per priority.
 *
 * Two targets per priority, in hours, set in System settings:
 *   response   – time from triage (priority set) until someone starts work
 *                (first move to In Progress, or straight to Resolved)
 *   resolution – time from triage until the ticket is marked Resolved
 *
 * The clock starts at priority_set_at, so a slow triage counts against the
 * department. While a ticket is On Hold the clock pauses: seconds already spent
 * on hold accumulate in tickets.hold_seconds, and a hold in progress is
 * measured from on_hold_since. Overdue = past the resolution target;
 * Escalated = past it by more than the grace period (sla_escalate_after_hours).
 */
declare(strict_types=1);

const SLA_DEFAULTS = [
    'High'   => ['response' => 4,  'resolve' => 24],
    'Medium' => ['response' => 8,  'resolve' => 72],
    'Low'    => ['response' => 24, 'resolve' => 120],
];
const SLA_ESCALATE_DEFAULT_HOURS = 24;   // a full day past the resolution target before the Ketua Bahagian is alerted

/** Targets in hours for every priority, from settings with defaults. */
function sla_targets(): array
{
    $out = [];
    foreach (SLA_DEFAULTS as $p => $d) {
        $k = strtolower($p);
        $out[$p] = [
            'response' => max(1, (int) setting('sla_response_hours_' . $k, (string) $d['response'])),
            'resolve'  => max(1, (int) setting('sla_resolve_hours_' . $k, (string) $d['resolve'])),
        ];
    }
    return $out;
}

function sla_escalate_after_hours(): int
{
    return max(0, (int) setting('sla_escalate_after_hours', (string) SLA_ESCALATE_DEFAULT_HOURS));
}

/** Seconds a ticket has spent with vendors so far, including a vendor stage still running. */
function sla_vendor_seconds(array $t, ?int $asOf = null): int
{
    $asOf = $asOf ?? time();
    $secs = (int) ($t['vendor_seconds'] ?? 0);
    if (!empty($t['vendor_since'])) {
        $secs += max(0, $asOf - strtotime($t['vendor_since']));
    }
    return $secs;
}

/** Seconds the SLA clock has been paused: On Hold time plus With Vendor time, including a pause still running. */
function sla_hold_seconds(array $t, ?int $asOf = null): int
{
    $asOf = $asOf ?? time();
    $held = (int) ($t['hold_seconds'] ?? 0);
    if (!empty($t['on_hold_since'])) {
        $held += max(0, $asOf - strtotime($t['on_hold_since']));
    }
    return $held + sla_vendor_seconds($t, $asOf);
}

/**
 * SLA position of a ticket, or null when it has no priority yet (no clock).
 *
 * @return array{
 *   priority:string, paused:bool, response_due:int, resolve_due:int,
 *   response_state:string, resolve_state:string,          // met | late | pending | paused | n/a
 *   response_remaining:int, resolve_remaining:int         // seconds; negative = late
 * }|null
 */
function sla_for(array $t): ?array
{
    if (empty($t['priority']) || empty($t['priority_set_at'])) {
        return null;
    }
    $targets = sla_targets()[$t['priority']] ?? SLA_DEFAULTS['Medium'];
    $now   = time();
    $base  = strtotime($t['priority_set_at']);
    $held  = sla_hold_seconds($t, $now);
    $paused = in_array($t['status'], ['On Hold', 'With Vendor'], true);
    $finished = in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true);

    $responseDue = $base + $targets['response'] * 3600 + $held;
    $resolveDue  = $base + $targets['resolve'] * 3600 + $held;

    // Response
    if (!empty($t['responded_at'])) {
        $respAt = strtotime($t['responded_at']);
        $responseState = $respAt <= $responseDue ? 'met' : 'late';
        $responseRemaining = $responseDue - $respAt;
    } elseif ($finished) {
        $responseState = 'n/a';
        $responseRemaining = 0;
    } else {
        $responseState = $paused ? 'paused' : ($now > $responseDue ? 'late' : 'pending');
        $responseRemaining = $responseDue - $now;
    }

    // Resolution
    if ($finished && !empty($t['resolved_at'])) {
        $resAt = strtotime($t['resolved_at']);
        $resolveState = $resAt <= $resolveDue ? 'met' : 'late';
        $resolveRemaining = $resolveDue - $resAt;
    } elseif ($finished) {
        $resolveState = 'n/a';
        $resolveRemaining = 0;
    } else {
        $resolveState = $paused ? 'paused' : ($now > $resolveDue ? 'late' : 'pending');
        $resolveRemaining = $resolveDue - $now;
    }

    return [
        'priority' => $t['priority'], 'paused' => $paused,
        'response_due' => $responseDue, 'resolve_due' => $resolveDue,
        'response_state' => $responseState, 'resolve_state' => $resolveState,
        'response_remaining' => $responseRemaining, 'resolve_remaining' => $resolveRemaining,
    ];
}

/** Seconds past the resolution target for an open ticket, 0 if not late / no clock. */
function sla_resolve_overrun(array $t): int
{
    $s = sla_for($t);
    if (!$s || $s['paused'] || in_array($s['resolve_state'], ['met', 'n/a'], true)) {
        return 0;
    }
    return $s['resolve_remaining'] < 0 ? -$s['resolve_remaining'] : 0;
}

/** "3h 20m", "2d 4h", "45m" for a number of seconds. */
function sla_span(int $seconds): string
{
    $seconds = abs($seconds);
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    if ($d > 0) {
        return $d . 'd' . ($h > 0 ? ' ' . $h . 'h' : '');
    }
    if ($h > 0) {
        return $h . 'h' . ($m > 0 ? ' ' . $m . 'm' : '');
    }
    return max(1, $m) . 'm';
}

/** Human line for one target: "due in 3h 20m" / "late by 2d 4h" / "met, 1h 10m to spare" / "paused". */
function sla_line(string $state, int $remaining, string $status = ''): string
{
    return match ($state) {
        'met'     => t('Met, :span to spare', ['span' => sla_span($remaining)]),
        'late'    => $remaining <= 0 && $remaining > -60 ? t('Late') : t('Late by :span', ['span' => sla_span($remaining)]),
        'pending' => t('Due in :span', ['span' => sla_span($remaining)]),
        'paused'  => $status === 'With Vendor' ? t('Paused while with the vendor') : t('Paused while on hold'),
        default   => '—',
    };
}

/** Small badge for the ticket page / lists. */
function sla_badge(string $state): string
{
    return match ($state) {
        'met'     => '<span class="badge badge-active"><span class="dot"></span>' . e(t('Met')) . '</span>',
        'late'    => '<span class="badge badge-high"><span class="dot"></span>' . e(t('Late')) . '</span>',
        'pending' => '<span class="badge badge-open"><span class="dot"></span>' . e(t('On track')) . '</span>',
        'paused'  => '<span class="badge badge-hold"><span class="dot"></span>' . e(t('Paused')) . '</span>',
        default   => '<span class="badge badge-closed">—</span>',
    };
}
