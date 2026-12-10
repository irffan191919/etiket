<?php
/**
 * Shared by reports.php (ticket report) and reports-vendor.php (vendor report): who may see reports,
 * the chosen period and system filter, the tickets of that period, the vendor hand-over trail and
 * the small helpers that turn seconds and dates into words. Included after bootstrap.php.
 */
$user = require_login();
require_once __DIR__ . '/xlsx.php';
require_once __DIR__ . '/pdf.php';

$reportRoles ??= ['admin', 'superadmin', 'ketua_unit'];   // the including page may narrow or widen this (the vendor report: admin, Ketua Bahagian, vendor)
if (!in_array($user['role'], $reportRoles, true) && !(in_array('superadmin', $reportRoles, true) && is_super($user))) {
    flash('error', t('You do not have access to that page.'));
    redirect('dashboard.php');
}

// ---- Period and filters ----
$validDate = fn(string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$presets = [
    '30d'   => [t('Last 30 days'), date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    'month' => [t('This month'),   date('Y-m-01'), date('Y-m-d')],
    'last'  => [t('Last month'),   date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'year'  => [t('This year'),    date('Y-01-01'), date('Y-m-d')],
];
$from = get('from');
$to   = get('to');
if (!$validDate($from) || !$validDate($to)) {
    [, $from, $to] = $presets['30d'];
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$activePreset = '';
foreach ($presets as $k => $p) {
    if ($p[1] === $from && $p[2] === $to) { $activePreset = $k; break; }
}
$systemNames = array_column(systems(), 'name');
$system = in_array(get('system'), $systemNames, true) ? get('system') : '';

[$scope, $params] = ticket_scope($user);
$where = $scope . ' AND t.created_at >= ? AND t.created_at < ?';
array_push($params, $from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00');
if ($system !== '') {
    $where .= ' AND t.system = ?';
    $params[] = $system;
}
$tickets = fetch_tickets($where, $params, 't.created_at ASC');

// ---- Vendor hand-overs: when each ticket went to the vendor, who sent it, and when it came back ----
$vendorTickets = array_values(array_filter($tickets, fn($t) => ($t['vendor_id'] || (int) $t['vendor_seconds'] > 0) && !$t['merged_into']));
$vendorTrail = [];                                          // ticket id => [sent_at, sent_by, returned_at]
if ($vendorTickets) {
    $ids = array_map(fn($t) => (int) $t['id'], $vendorTickets);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = db()->prepare("SELECT ticket_id, actor_name, note, created_at FROM ticket_history WHERE ticket_id IN ($in)
                          AND (note LIKE 'Sent to vendor%' OR note LIKE 'Returned from vendor%') ORDER BY id ASC");
    $st->execute($ids);
    foreach ($st->fetchAll() as $h) {
        $row = &$vendorTrail[(int) $h['ticket_id']];
        $row ??= ['sent_at' => null, 'sent_by' => '', 'returned_at' => null];
        if (str_starts_with($h['note'], 'Sent to vendor')) {
            if ($row['sent_at'] === null) { $row['sent_at'] = $h['created_at']; $row['sent_by'] = $h['actor_name']; }
            $row['returned_at'] = null;                      // sent again after a return: the later return counts
        } else {
            $row['returned_at'] = $h['created_at'];
        }
        unset($row);
    }
}
$trail = fn(array $t): array => $vendorTrail[(int) $t['id']] ?? ['sent_at' => null, 'sent_by' => '', 'returned_at' => null];

// ---- Per-ticket facts ----
$targets = sla_targets();
$fixSeconds = function (array $t): ?int {                       // submission to Resolved, without On Hold / With Vendor time
    if ($t['merged_into'] || empty($t['resolved_at']) || !in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true)) {
        return null;
    }
    return max(0, strtotime($t['resolved_at']) - strtotime($t['created_at']) - (int) $t['hold_seconds'] - (int) $t['vendor_seconds']);
};
$isLate = function (array $t, ?int $secs) use ($targets): bool {
    return $secs !== null && !empty($t['priority']) && $secs > $targets[$t['priority']]['resolve'] * 3600;
};
$hours = fn(?float $secs): string => $secs === null ? '—' : number_format($secs / 3600, 1);
/** "1 day 21 hours", "3 hours 20 minutes", "45 minutes": written out, because "1d 21h" is not read easily. */
$span = function (int $secs): string {
    $d = intdiv($secs, 86400); $h = intdiv($secs % 86400, 3600); $m = intdiv($secs % 3600, 60);
    $part = fn(int $n, string $unit): string => t($n === 1 ? ':n ' . $unit : ':n ' . $unit . 's', ['n' => $n]);
    if ($d > 0) { return $part($d, 'day') . ($h > 0 ? ' ' . $part($h, 'hour') : ''); }
    if ($h > 0) { return $part($h, 'hour') . ($m > 0 ? ' ' . $part($m, 'minute') : ''); }
    return $part(max(1, $m), 'minute');
};
$longDate = function (string $ymd): string {
    $names = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . t($names[(int) date('n', $ts) - 1]) . ' ' . date('Y', $ts);
};

$query = fn(array $extra = []): array => array_filter(['from' => $from, 'to' => $to, 'system' => $system] + $extra, fn($v) => $v !== '');
