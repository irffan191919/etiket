<?php
/**
 * Ticket report (Laporan tiket): ticket figures for a chosen period, counted by the date they were submitted.
 *   The vendor side lives in reports-vendor.php; both share includes/report-common.php.
 *   Admin / Ketua Bahagian: every ticket they may see.   Ketua Unit: the tickets referred to them.
 *   reports.php?from=2026-09-01&to=2026-09-30&system=ePBT      add &export=1 for the ticket list as CSV
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/report-common.php';

if (get('export') === '1') {
    audit('Exported report ticket list to CSV', $from . ' to ' . $to . ', ' . plural(count($tickets), 'row'));
    send_csv('etiket-laporan-' . $from . '-' . $to . '.csv', [
        t('Ticket')       => fn($t) => ticket_no($t),
        t('Date')         => fn($t) => fmt_datetime($t['created_at']),
        t('System')       => fn($t) => $t['system'],
        t('Module')       => fn($t) => $t['module'],
        t('Sub-module')       => fn($t) => $t['submodule'] ?? '',
        t('Priority')     => fn($t) => $t['priority'] ? t($t['priority']) : t('Needs triage'),
        t('Status')       => fn($t) => t($t['status']),
        t('Submitted by') => fn($t) => $t['submitted_by_name'],
        t('Department')   => fn($t) => department_label((int) $t['department_id']),
        t('Ketua Unit')   => fn($t) => $t['unit_head_name'] ?? '',
        t('Assigned to')  => fn($t) => $t['assigned_to_name'] ?? '',
        t('Vendor')       => fn($t) => $t['vendor_name'] ?? '',
        t('Time to fix (hours)') => fn($t) => ($s = $fixSeconds($t)) === null ? '' : round($s / 3600, 1),
        t('Fixed late')   => fn($t) => ($s = $fixSeconds($t)) === null ? '' : ($isLate($t, $s) ? t('Yes') : t('No')),
        t('Time with vendor (hours)') => fn($t) => $t['vendor_id'] || (int) $t['vendor_seconds'] ? round(sla_vendor_seconds($t) / 3600, 1) : '',
        t('Sent to vendor on') => fn($t) => ($x = $trail($t)['sent_at']) ? fmt_datetime($x) : '',
        t('Sent by')          => fn($t) => $trail($t)['sent_by'],
        t('Returned from vendor on') => fn($t) => ($x = $trail($t)['returned_at']) ? fmt_datetime($x) : '',
        t('Closed on')        => fn($t) => $t['closed_at'] ? fmt_datetime($t['closed_at']) : '',
        t('Times reopened') => fn($t) => (int) $t['reopen_count'],
    ], $tickets);
}

// ---- Totals ----
$total = count($tickets);
$merged = $finished = $waiting = $working = $reopened = $toVendor = $fixedN = $lateN = 0;
$fixSum = 0; $finishSum = 0; $finishN = 0;
foreach ($tickets as $t) {
    if ($t['merged_into']) { $merged++; continue; }
    if ($t['status'] === 'Closed') {
        $finished++;
        if (!empty($t['closed_at'])) { $finishSum += max(0, strtotime($t['closed_at']) - strtotime($t['created_at'])); $finishN++; }
    } elseif (in_array($t['status'], ['Resolved', 'Verified'], true)) {
        $waiting++;
    } else {
        $working++;
    }
    if ((int) $t['reopen_count'] > 0) { $reopened++; }
    if ($t['vendor_id'] || (int) $t['vendor_seconds'] > 0) { $toVendor++; }
    if (($s = $fixSeconds($t)) !== null) {
        $fixedN++; $fixSum += $s;
        if ($isLate($t, $s)) { $lateN++; }
    }
}

/** Group tickets by a key: received, fixed, fixed late, average time to fix. Duplicates count as received only. */
$groupBy = function (callable $keyOf, ?array $order = null) use ($tickets, $fixSeconds, $isLate): array {
    $g = [];
    foreach ($tickets as $t) {
        $k = $keyOf($t);
        if ($k === null) { continue; }
        $g[$k] ??= ['name' => $k, 'n' => 0, 'fixed' => 0, 'late' => 0, 'secs' => 0];
        $g[$k]['n']++;
        if (($s = $fixSeconds($t)) !== null) {
            $g[$k]['fixed']++; $g[$k]['secs'] += $s;
            if ($isLate($t, $s)) { $g[$k]['late']++; }
        }
    }
    if ($order) {
        $sorted = [];
        foreach ($order as $k) { if (isset($g[$k])) { $sorted[] = $g[$k]; } }
        return $sorted;
    }
    usort($g, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));
    return array_values($g);
};

$byStatus   = $groupBy(fn($t) => $t['status'], TICKET_STATUSES);
$byPriority = $groupBy(fn($t) => $t['priority'] ?: 'Needs triage', ['High', 'Medium', 'Low', 'Needs triage']);
$byDept     = $groupBy(fn($t) => department_label((int) $t['department_id']));
$bySystem   = $groupBy(fn($t) => $t['system'] !== '' ? $t['system'] : '—');
$byPic      = $groupBy(fn($t) => $t['assigned_to_name'] ?: null);
$byUnitHead = $groupBy(fn($t) => $t['unit_head_name'] ?: null);
$byModule   = $groupBy(fn($t) => ($t['system'] !== '' ? $t['system'] . ' · ' : '') . ticket_module_label($t));
$bySubmitter = $groupBy(fn($t) => $t['submitted_by_name'] . ' · ' . ($t['department_name'] ?? ''));   // who reports the most
$byMonth    = $groupBy(fn($t) => substr($t['created_at'], 0, 7));
usort($byMonth, fn($a, $b) => strcmp($a['name'], $b['name']));


// ---- Ticket volume: tickets opened per day (or per week for long periods), spikes, open tickets by department ----
$periodDays = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;
$weekly = $periodDays > 62;
$volCounts = [];
foreach ($tickets as $t) {
    $d = substr($t['created_at'], 0, 10);
    if ($weekly) { $d = date('Y-m-d', strtotime($d . ' -' . ((int) date('w', strtotime($d)) + 0) . ' days')); }   // week starts on Sunday
    $volCounts[$d] = ($volCounts[$d] ?? 0) + 1;
}
$volSeries = [];
$cursor = $weekly ? date('Y-m-d', strtotime($from . ' -' . (int) date('w', strtotime($from)) . ' days')) : $from;
while ($cursor <= $to) {
    $volSeries[] = ['date' => $cursor, 'value' => $volCounts[$cursor] ?? 0, 'spike' => false];
    $cursor = date('Y-m-d', strtotime($cursor . ($weekly ? ' +7 days' : ' +1 day')));
}
$volAvg = $volSeries ? array_sum(array_column($volSeries, 'value')) / count($volSeries) : 0;
$spikeKeys = [];
foreach ($volSeries as &$pt) {
    if ($pt['value'] >= 2 && $pt['value'] > $volAvg * 1.5) { $pt['spike'] = true; $spikeKeys[$pt['date']] = true; }
}
unset($pt);
$volInsight = '';
if ($spikeKeys) {
    $top = []; $spikeTotal = 0;
    foreach ($tickets as $t) {
        $d = substr($t['created_at'], 0, 10);
        if ($weekly) { $d = date('Y-m-d', strtotime($d . ' -' . (int) date('w', strtotime($d)) . ' days')); }
        if (!isset($spikeKeys[$d])) { continue; }
        $spikeTotal++;
        $k = department_label((int) $t['department_id']) . '|' . $t['system'];
        $top[$k] ??= ['dept' => department_label((int) $t['department_id']), 'module' => $t['system'], 'n' => 0, 'ref' => ticket_no($t)];
        $top[$k]['n']++;
    }
    usort($top, fn($x, $y) => $y['n'] <=> $x['n']);
    $keys = array_keys($spikeKeys); sort($keys);
    $first = fmt_short_date($keys[0]); $last = fmt_short_date(end($keys));
    $range = $first === $last ? $first : $first . '–' . $last;
    if ($top && $top[0]['n'] >= 2) {
        $volInsight = t('Volume spiked on :range, largely from :dept :module tickets (:n of :total opened :when; see :ticket).', [
            'range' => $range, 'dept' => $top[0]['dept'], 'module' => $top[0]['module'], 'n' => $top[0]['n'],
            'total' => $spikeTotal, 'when' => count($keys) > 1 ? t('on those days') : t('that day'), 'ticket' => $top[0]['ref']]);
    } else {
        $volInsight = t('Volume spiked on :range with no single module dominating.', ['range' => $range]);
    }
}
$volDept = [];                                                    // top-level department => open, total (this period)
foreach ($tickets as $t) {
    if ($t['merged_into']) { continue; }
    $root = department_row(department_root_id((int) $t['department_id']));
    $name = $root ? $root['name'] : department_label((int) $t['department_id']);
    $volDept[$name] ??= ['name' => $name, 'open' => 0, 'total' => 0];
    $volDept[$name]['total']++;
    if (in_array($t['status'], ['Open', 'In Progress', 'Reopened'], true)) { $volDept[$name]['open']++; }
}
usort($volDept, fn($x, $y) => $y['open'] <=> $x['open'] ?: $y['total'] <=> $x['total'] ?: strcmp($x['name'], $y['name']));
$quietDepts = count(array_filter(departments(), fn($d) => $d['parent_id'] === null)) - count($volDept);

$monthName = function (string $ym): string {
    $names = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return t($names[(int) substr($ym, 5, 2) - 1]) . ' ' . substr($ym, 0, 4);
};

/**
 * One breakdown panel, or nothing when there are no rows. $label turns the stored key into what is
 * shown (badge, translated text). $simple = name and count only (status, priority, month).
 */
$table = function (string $title, array $rows, ?callable $label = null, bool $simple = false, int $limit = 0, string $barClass = '') use ($span): string {
    if (!$rows) {
        return '';
    }
    $all = count($rows);
    if ($limit > 0) { $rows = array_slice($rows, 0, $limit); }
    $max = max(array_map(fn($r) => $r['n'], $rows));
    $h = '<div class="panel"><div class="panel-head"><h3>' . e($title) . '</h3></div><div class="panel-body">'
       . '<div class="tblwrap"><table class="dtable compact rep-table' . ($simple ? ' simple' : '') . '">';
    if (!$simple) {
        $h .= '<thead><tr><th></th><th>' . e(t('Received')) . '</th><th class="num">' . e(t('Fixed')) . '</th><th class="num">' . e(t('Late')) . '</th><th class="num wide">' . e(t('Average time')) . '</th></tr></thead>';
    }
    $h .= '<tbody>';
    foreach ($rows as $r) {
        $cls = $barClass === 'priority' ? ' p-' . strtolower(strtok($r['name'], ' ')) : '';
        $h .= '<tr><td class="rep-name">' . ($label ? $label($r['name']) : e($r['name'])) . '</td>'
            . '<td><div class="rep-cell"><span class="tnum">' . $r['n'] . '</span><div class="rep-bar' . $cls . '"><span style="width:' . round($r['n'] / $max * 100) . '%"></span></div></div></td>';
        if (!$simple) {
            $h .= '<td class="tnum num">' . $r['fixed'] . '</td><td class="tnum num' . ($r['late'] ? ' rep-late' : '') . '">' . $r['late'] . '</td>'
                . '<td class="tnum num wide">' . ($r['fixed'] ? e($span((int) ($r['secs'] / $r['fixed']))) : '—') . '</td>';
        }
        $h .= '</tr>';
    }
    $h .= '</tbody></table></div>';
    if ($limit > 0 && $all > $limit) {
        $h .= '<p class="rep-note muted">' . e(t('Showing the top :n. The CSV has all :total.', ['n' => $limit, 'total' => $all])) . '</p>';
    }
    return $h . '</div></div>';
};

/** Name, count and a bar: one line per row, no table chrome (status, priority, month). */
$list = function (array $rows, ?callable $label = null, string $barClass = ''): string {
    if (!$rows) { return '<p class="rep-note muted">—</p>'; }
    $max = max(array_map(fn($r) => $r['n'], $rows));
    $h = '<div class="rep-list">';
    foreach ($rows as $r) {
        $cls = $barClass === 'priority' ? ' p-' . strtolower(strtok($r['name'], ' ')) : '';
        $h .= '<div class="rep-row"><div class="rep-row-name">' . ($label ? $label($r['name']) : e($r['name'])) . '</div>'
            . '<div class="rep-cell"><span class="tnum">' . $r['n'] . '</span><div class="rep-bar' . $cls . '"><span style="width:' . round($r['n'] / $max * 100) . '%"></span></div></div></div>';
    }
    return $h . '</div>';
};

// "Jabatan X · Bahagian Y" reads better as the Bahagian with its Jabatan underneath; same for "System · Module".
$twoLine = function (string $name, bool $lastFirst): string {
    $parts = explode(' · ', $name, 2);
    if (count($parts) < 2) { return e($name); }
    [$main, $sub] = $lastFirst ? [$parts[1], $parts[0]] : [$parts[0], $parts[1]];
    return e($main) . '<span class="rep-sub">' . e($sub) . '</span>';
};


// ---- Excel and PDF downloads of everything on this page ----
if (in_array(get('export'), ['xlsx', 'pdf'], true)) {
    $periodText = $longDate($from) . ' – ' . $longDate($to) . ($system !== '' ? ' · ' . $system : '');
    $avgOf = fn(array $r): string => $r['fixed'] ? $span((int) ($r['secs'] / $r['fixed'])) : '—';
    $bd = fn(array $rows, ?callable $label = null): array => array_map(fn($r) => [$label ? $label($r['name']) : $r['name'], $r['n'], $r['fixed'], $r['late'], $avgOf($r)], $rows);
    $twoText = fn(string $sep, bool $lastFirst = false) => function (string $name) use ($sep, $lastFirst): string {
        $p = explode(' · ', $name, 2);
        if (count($p) < 2) { return $name; }
        return $lastFirst ? $p[1] . $sep . $p[0] : $p[0] . $sep . $p[1];
    };
    $handled = function (array $t): string {
        if ($t['status'] === 'With Vendor' && $t['vendor_name']) { return $t['vendor_name'] . ' (' . t('Vendor') . ')'; }
        if ($t['assigned_to_name']) { return $t['assigned_to_name']; }
        return $t['vendor_name'] ? $t['vendor_name'] . ' (' . t('Vendor') . ')' : '—';
    };
    $listRows = function (string $sep) use ($tickets, $fixSeconds, $isLate, $span, $handled): array {
        $out = [];
        foreach ($tickets as $t) {
            $fs = $fixSeconds($t);
            $out[] = [
                ticket_no($t) . $sep . t($t['status']) . ($t['priority'] ? ', ' . t($t['priority']) : ''),
                ($t['system'] !== '' ? $t['system'] : '—') . ($t['module'] !== '' ? $sep . ticket_module_label($t) : ''),
                department_label((int) $t['department_id']) . $sep . $t['submitted_by_name'],
                fmt_date($t['created_at']),
                $t['unit_head_name'] ?: t('Not yet referred'),
                $handled($t),
                $t['resolved_at'] && in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true) ? fmt_date($t['resolved_at']) : t('Not yet'),
                $t['closed_at'] ? fmt_date($t['closed_at']) : t('Not yet'),
                ($fs !== null ? $span($fs) : '—') . ($isLate($t, $fs) ? ' (' . t('Late') . ')' : ''),
            ];
        }
        return $out;
    };
    $listHead = [t('Ticket'), t('System') . ' · ' . t('Module'), t('Submitted from'), t('Opened'), t('Ketua Unit'), t('Handled by'), t('Fixed on'), t('Closed on'), t('Time to fix')];
    $bdHead = fn(string $first): array => [$first, t('Received'), t('Fixed'), t('Late'), t('Average time')];
    $kpis = [
        [t('Tickets received'), $total, t('In this period')],
        [t('Finished'), $finished, t('Submitter informed')],
        [t('Waiting to be checked'), $waiting, t('Already fixed')],
        [t('Still being worked on'), $working, t('Open, with a PIC or a vendor')],
        [t('Average time to fix'), $fixedN ? $span((int) ($fixSum / $fixedN)) : '—', t('From submitted until fixed')],
        [t('Fixed within the target time'), $fixedN ? round(($fixedN - $lateN) / $fixedN * 100) . '%' : '—', $fixedN ? t(':ok of :n', ['ok' => $fixedN - $lateN, 'n' => $fixedN]) : t('Nothing fixed yet')],
        [t('Reopened by the submitter'), $reopened, t('Problem came back')],
        [t('Passed to a vendor'), $toVendor, t('Could not be fixed in-house')],
    ];
    $genLine = t('Generated :when by :name', ['when' => fmt_datetime(date('Y-m-d H:i:s')), 'name' => $user['name']]);
    $volHead = [$weekly ? t('Week of') : t('Day'), t('Tickets opened')];
    $volRows = array_map(fn($p) => [fmt_date($p['date']), $p['value']], $volSeries);
    $deptOpenRows = array_map(fn($d) => [$d['name'], $d['open'], $d['total']], $volDept);
    audit('Exported ticket report to ' . strtoupper(get('export')), $from . ' to ' . $to);

    if (get('export') === 'xlsx') {
        $tbl = fn(array $head, array $rows): array => array_merge([xr_header($head)], array_map('xr_row', $rows));
        $sheets = [
            t('Summary') => ['cols' => [34, 22, 30], 'rows' => array_merge(
                [xr_title(t('Ticket report')), [t('Period'), $periodText], [$genLine], []],
                [xr_header([t('Item'), t('Value'), ''])], array_map(fn($k) => xr_row([$k[0], is_int($k[1]) ? $k[1] : (string) $k[1], $k[2]]), $kpis))],
            t('Status and priority') => ['cols' => [28, 12, 12, 12, 18], 'rows' => array_merge(
                $tbl($bdHead(t('Status')), $bd($byStatus, fn($n) => t($n))), [[]],
                $tbl($bdHead(t('Priority')), $bd($byPriority, fn($n) => $n === 'Needs triage' ? t('Needs triage') : t($n))), [[]],
                $tbl($bdHead(t('Month')), $bd($byMonth, $monthName)))],
            t('Department') => ['cols' => [44, 12, 12, 12, 18], 'rows' => $tbl($bdHead(t('Department')), $bd($byDept))],
            t('System') => ['cols' => [30, 12, 12, 12, 18], 'rows' => $tbl($bdHead(t('System')), $bd($bySystem))],
            t('PIC and Ketua Unit') => ['cols' => [34, 12, 12, 12, 18], 'rows' => array_merge(
                $tbl($bdHead(t('PIC')), $bd($byPic)), [[]], $tbl($bdHead(t('Ketua Unit')), $bd($byUnitHead)))],
            t('Submitters') => ['cols' => [44, 12, 12, 12, 18], 'rows' => $tbl($bdHead(t('Submitted by')), $bd($bySubmitter, $twoText(' - ')))],
            t('Modules') => ['cols' => [44, 12, 12, 12, 18], 'rows' => $tbl($bdHead(t('Module')), $bd($byModule, $twoText(' - ', true)))],
            t('Ticket volume') => ['cols' => [34, 14, 14], 'rows' => array_merge(
                $tbl($volHead, $volRows), [[]], $tbl([t('Department'), t('Open'), t('Total')], $deptOpenRows))],
            t('Ticket list') => ['cols' => [26, 26, 30, 12, 24, 26, 12, 12, 18], 'rows' => $tbl($listHead, $listRows(' - '))],
        ];
        send_xlsx('etiket-laporan-tiket-' . $from . '-' . $to . '.xlsx', $sheets);
    }

    $pdf = new MiniPdf(true);
    $pdf->setTitle(t('Ticket report') . ' ' . $from . ' - ' . $to);
    $pdf->setFooter('eTiket · ' . t('Ticket report') . ' · ' . $genLine);
    $pdf->title(t('Ticket report'), $periodText . '   ·   ' . $genLine);
    $pdf->tiles(array_map(fn($k) => [$k[0], $k[1], $k[2]], $kpis), 4);
    $al = ['l', 'r', 'r', 'r', 'r'];
    $pdf->heading(t('Where the tickets stand'));
    $pdf->table($bdHead(t('Status')), $bd($byStatus, fn($n) => t($n)), [40, 15, 15, 15, 15], ['align' => $al]);
    $pdf->table($bdHead(t('Priority')), $bd($byPriority, fn($n) => $n === 'Needs triage' ? t('Needs triage') : t($n)), [40, 15, 15, 15, 15], ['align' => $al]);
    if (count($byMonth) > 1) { $pdf->table($bdHead(t('Month')), $bd($byMonth, $monthName), [40, 15, 15, 15, 15], ['align' => $al]); }
    $pdf->heading(t('Ticket list'));
    $pdf->table($listHead, $listRows("\n"), [11, 12, 15, 8, 12, 13, 8, 8, 13], ['size' => 7.5]);
    $pdf->heading(t('Ticket volume'));
    $pdf->table([t('Department'), t('Open'), t('Total')], $deptOpenRows, [60, 20, 20], ['align' => ['l', 'r', 'r']]);
    $pdf->heading(t('Where the tickets come from'));
    $pdf->table($bdHead(t('Department')), $bd($byDept, $twoText("\n")), [40, 15, 15, 15, 15], ['align' => $al]);
    $pdf->table($bdHead(t('System')), $bd($bySystem), [40, 15, 15, 15, 15], ['align' => $al]);
    if ($byPic || $byUnitHead) {
        $pdf->heading(t('Who handled them'));
        if ($byPic) { $pdf->table($bdHead(t('PIC')), $bd($byPic), [40, 15, 15, 15, 15], ['align' => $al]); }
        if ($byUnitHead) { $pdf->table($bdHead(t('Ketua Unit')), $bd($byUnitHead), [40, 15, 15, 15, 15], ['align' => $al]); }
    }
    $pdf->heading(t('Submitters and modules'));
    $pdf->table($bdHead(t('Submitted by')), $bd($bySubmitter, $twoText("\n")), [40, 15, 15, 15, 15], ['align' => $al]);
    $pdf->table($bdHead(t('Module')), $bd($byModule, $twoText("\n", true)), [40, 15, 15, 15, 15], ['align' => $al]);
    send_pdf('etiket-laporan-tiket-' . $from . '-' . $to . '.pdf', $pdf);
}

$pageTitle = t('Ticket report');
$activeNav = 'reports';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="rep-page">
<div class="content-head rep-head">
  <div><h1><?= e(t('Ticket report')) ?></h1><p><?= e($user['role'] === 'ketua_unit' ? t('Figures for the tickets referred to you, counted by the date they were submitted.') : t('Ticket figures for the period you choose, counted by the date they were submitted.')) ?></p></div>
  <div class="rep-actions no-print">
    <a class="btn btn-secondary btn-sm" href="<?= e(url('reports.php', $query(['export' => 'xlsx']))) ?>"><?= e(t('Download Excel')) ?></a>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('reports.php', $query(['export' => 'pdf']))) ?>"><?= e(t('Download PDF')) ?></a>
    <button class="btn btn-secondary btn-sm" type="button" onclick="window.print()"><?= e(t('Print')) ?></button>
  </div>
</div>

<?php $repPage = 'reports.php'; require __DIR__ . '/includes/layout/report-filterbar.php'; ?>

<p class="rep-line"><strong><?= e($longDate($from)) ?> – <?= e($longDate($to)) ?><?= $system !== '' ? ' · ' . e($system) : '' ?></strong>
  <?php if ($total): ?><?= e(t('In this period :n ticket(s) were received: :done finished, :wait fixed and waiting to be checked, :work still being worked on.', ['n' => $total, 'done' => $finished, 'wait' => $waiting, 'work' => $working])) ?><?= $merged ? ' ' . e(t($merged === 1 ? ':n merged as a duplicate' : ':n merged as duplicates', ['n' => $merged])) : '' ?><?php else: ?><?= e(t('Nothing in this period')) ?><?php endif; ?></p>

<div class="rep-kpis">
  <div class="rep-kpi c-blue"><div class="k"><?= e(t('Tickets received')) ?></div><div class="v"><?= $total ?></div><div class="s"><?= e(t('In this period')) ?></div></div>
  <div class="rep-kpi c-green"><div class="k"><?= e(t('Finished')) ?></div><div class="v"><?= $finished ?></div><div class="s"><?= e(t('Submitter informed')) ?></div></div>
  <div class="rep-kpi c-amber"><div class="k"><?= e(t('Waiting to be checked')) ?></div><div class="v"><?= $waiting ?></div><div class="s"><?= e(t('Already fixed')) ?></div></div>
  <div class="rep-kpi c-purple"><div class="k"><?= e(t('Still being worked on')) ?></div><div class="v"><?= $working ?></div><div class="s"><?= e(t('Open, with a PIC or a vendor')) ?></div></div>
  <div class="rep-kpi c-teal"><div class="k"><?= e(t('Average time to fix')) ?></div><div class="v small"><?= $fixedN ? e($span((int) ($fixSum / $fixedN))) : '—' ?></div><div class="s"><?= e(t('From submitted until fixed')) ?></div></div>
  <div class="rep-kpi <?= $fixedN ? ($lateN ? 'bad' : 'good') : '' ?>"><div class="k"><?= e(t('Fixed within the target time')) ?></div><div class="v"><?= $fixedN ? round(($fixedN - $lateN) / $fixedN * 100) . '%' : '—' ?></div><div class="s"><?= $fixedN ? e(t(':ok of :n', ['ok' => $fixedN - $lateN, 'n' => $fixedN])) . ' · ' . e(t(':late late', ['late' => $lateN])) : e(t('Nothing fixed yet')) ?></div></div>
  <div class="rep-kpi c-pink"><div class="k"><?= e(t('Reopened by the submitter')) ?></div><div class="v"><?= $reopened ?></div><div class="s"><?= e(t('Problem came back')) ?></div></div>
  <a class="rep-kpi c-navy" href="<?= e(url('reports-vendor.php', $query())) ?>" title="<?= e(t('Open the vendor report')) ?>"><div class="k"><?= e(t('Passed to a vendor')) ?></div><div class="v"><?= $toVendor ?></div><div class="s"><?= e(t('Could not be fixed in-house')) ?> →</div></a>
</div>

<?php if ($total): ?>
<h2 class="rep-h"><?= e(t('Ticket volume')) ?></h2>
<div class="panel rep-volume">
  <div class="volume-grid">
    <div class="volume-chart">
      <div class="volume-title"><?= e($weekly ? t('Tickets opened per week') : t('Tickets opened per day')) ?> · <?= e($longDate($from)) ?> – <?= e($longDate($to)) ?></div>
      <?= render_trend_chart($volSeries, $weekly) ?>
      <div class="legend"><span><span class="swatch"></span><?= e($weekly ? t('Above-average week') : t('Above-average day')) ?></span></div>
      <p class="insight"><?= e($volInsight ?: t('No unusual spikes in this period.')) ?></p>
    </div>
    <div class="volume-dept">
      <div class="volume-title"><?= e(t('Open tickets by department')) ?></div>
      <table class="dtable compact grid"><thead><tr><th><?= e(t('Department')) ?></th><th class="ta-right"><?= e(t('Open')) ?></th><th class="ta-right"><?= e(t('Total')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($volDept as $d): ?>
        <tr><td><?= e($d['name']) ?></td><td class="tnum ta-right"><?= $d['open'] ?></td><td class="tnum ta-right"><?= $d['total'] ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$volDept): ?><tr><td colspan="3" class="muted"><?= e(t('No tickets in this period.')) ?></td></tr><?php endif; ?>
      </tbody></table>
      <?php if ($quietDepts > 0): ?><p class="muted" style="font-size:12.5px; margin:10px 18px 0;"><?= e(tn($quietDepts, ':n other department has no tickets in this period.', ':n other departments have no tickets in this period.')) ?></p><?php endif; ?>
    </div>
  </div>
</div>

<h2 class="rep-h"><?= e(t('Where the tickets stand')) ?></h2>
<div class="panel rep-split">
  <div class="rep-split-col"><div class="rep-split-title"><?= e(t('By status')) ?></div><?= $list($byStatus, fn($n) => status_badge($n)) ?></div>
  <div class="rep-split-col"><div class="rep-split-title"><?= e(t('By priority')) ?></div><?= $list($byPriority, fn($n) => $n === 'Needs triage' ? e(t('Needs triage')) : priority_badge($n), 'priority') ?>
    <?php if (count($byMonth) > 1): ?><div class="rep-split-title"><?= e(t('Month by month')) ?></div><?= $list($byMonth, fn($n) => e($monthName($n))) ?><?php endif; ?></div>
</div>

<h2 class="rep-h"><?= e(t('Ticket list')) ?></h2>
<div class="panel rep-vendor rep-ticketlist"><div class="panel-head"><h3><?= e(t('Every ticket in this period')) ?></h3></div>
<div class="panel-body"><p class="rep-note muted" style="margin:0 0 8px;"><?= e(t('which system and module, where it came from, who handled it, when it was fixed and closed')) ?></p><div class="tblwrap"><table class="dtable compact rep-table rep-vendor-table">
  <thead><tr>
    <th><?= e(t('Ticket')) ?></th><th><?= e(t('System')) ?> · <?= e(t('Module')) ?></th><th><?= e(t('Submitted from')) ?></th>
    <th><?= e(t('Opened')) ?></th><th><?= e(t('Ketua Unit')) ?></th><th><?= e(t('Handled by')) ?></th>
    <th><?= e(t('Fixed on')) ?></th><th><?= e(t('Closed on')) ?></th><th><?= e(t('Time to fix')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($tickets as $t): $fs = $fixSeconds($t); $late = $isLate($t, $fs); ?>
    <tr<?= $late ? ' class="rep-late"' : '' ?>>
      <td class="tnum"><a href="ticket.php?id=<?= (int) $t['id'] ?>"><?= e(ticket_no($t)) ?></a>
        <div class="rep-sub rep-badges"><?= status_badge($t['status']) ?> <?= $t['priority'] ? priority_badge($t['priority']) : '' ?></div>
        <?php if ($t['merged_into']): ?><div class="rep-sub"><?= e(t('Merged into :ticket', ['ticket' => ticket_no((int) $t['merged_into'])])) ?></div><?php endif; ?></td>
      <td><?= e($t['system'] !== '' ? $t['system'] : '—') ?><?php if ($t['module'] !== ''): ?><div class="rep-sub"><?= e(ticket_module_label($t)) ?></div><?php endif; ?></td>
      <td><?= e(department_label((int) $t['department_id'])) ?><div class="rep-sub"><?= e($t['submitted_by_name']) ?></div></td>
      <td class="tnum"><?= e(fmt_date($t['created_at'])) ?></td>
      <td><?= $t['unit_head_name'] ? e($t['unit_head_name']) : '<span class="muted">' . e(t('Not yet referred')) . '</span>' ?></td>
      <td><?php if ($t['status'] === 'With Vendor' && $t['vendor_name']): ?><?= e($t['vendor_name']) ?><div class="rep-sub"><?= e(t('Vendor')) ?></div>
          <?php elseif ($t['assigned_to_name']): ?><?= e($t['assigned_to_name']) ?><?php if ($t['vendor_name']): ?><div class="rep-sub"><?= e(t('Vendor')) ?>: <?= e($t['vendor_name']) ?></div><?php endif; ?>
          <?php elseif ($t['vendor_name']): ?><?= e($t['vendor_name']) ?><div class="rep-sub"><?= e(t('Vendor')) ?></div>
          <?php else: ?><span class="muted">—</span><?php endif; ?></td>
      <td class="tnum"><?= $t['resolved_at'] && in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true) ? e(fmt_date($t['resolved_at'])) : '<span class="muted">' . e(t('Not yet')) . '</span>' ?></td>
      <td class="tnum"><?= $t['closed_at'] ? e(fmt_date($t['closed_at'])) : '<span class="muted">' . e(t('Not yet')) . '</span>' ?></td>
      <td class="tnum<?= $late ? ' bad' : '' ?>"><?= $fs !== null ? e($span($fs)) : '—' ?><?php if ($late): ?><div class="rep-sub bad"><?= e(t('Late')) ?></div><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div></div>

<h2 class="rep-h"><?= e(t('Where the tickets come from')) ?></h2>
<div class="rep-two">
  <?= $table(t('By department'), $byDept, fn($n) => $twoLine($n, true), false, 6) ?>
  <?= $table(t('By system'), $bySystem, null, false, 6) ?>
</div>

<?php if ($byPic || $byUnitHead): ?>
<h2 class="rep-h"><?= e(t('Who handled them')) ?></h2>
<div class="rep-two">
  <?= $table(t('By PIC'), $byPic, null, false, 8) ?>
  <?php if ($byUnitHead && $user['role'] !== 'ketua_unit'): ?><?= $table(t('By Ketua Unit'), $byUnitHead) ?><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($bySubmitter || $byModule): ?>
<h2 class="rep-h"><?= e(t('Submitters and modules')) ?></h2>
<div class="rep-two">
  <?= $table(t('By submitter'), $bySubmitter, fn($n) => $twoLine($n, false), false, 8) ?>
  <?= $table(t('Modules with the most tickets'), $byModule, fn($n) => $twoLine($n, true), false, 8) ?>
</div>
<?php endif; ?>

<details class="rep-more">
  <summary><?= e(t('More detail')) ?> <span class="muted"><?= e(t('how the figures are counted')) ?></span></summary>
  <?php if ($finishN): ?>
  <p class="rep-note muted"><?= e(t('Average time to finish (submitted to closed)')) ?>: <strong><?= e($span((int) ($finishSum / $finishN))) ?></strong></p>
  <?php endif; ?>
  <p class="rep-note muted"><?= e(t('"Time to fix" runs from submission to the moment the PIC or vendor marked the ticket Resolved, without the time it was On Hold or With Vendor. "Fixed late" compares that with the resolution target of the ticket\'s priority in System settings. Duplicates merged into another ticket are counted as received but not as fixed.')) ?></p>
</details>
<?php endif; ?>
<p class="rep-note muted print-only"><?= e(t('Printed :when by :name.', ['when' => fmt_datetime(date('Y-m-d H:i:s')), 'name' => $user['name']])) ?></p>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
