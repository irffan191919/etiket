<?php
/**
 * Vendor report (Laporan pembekal): every ticket of the chosen period that was passed to a vendor,
 * how long each vendor held it, and whether it came back. Same period and system filter as the
 * ticket report (reports.php); shared code in includes/report-common.php.
 *   reports-vendor.php?from=2026-09-01&to=2026-09-30      add &export=1 for the vendor ticket list as CSV
 */
require __DIR__ . '/includes/bootstrap.php';
$reportRoles = ['admin', 'superadmin', 'vendor'];   // Ketua Unit do not see this page; a vendor sees only its own tickets
require __DIR__ . '/includes/report-common.php';
$isVendorUser = $user['role'] === 'vendor';

$today = date('Y-m-d');
$isReturned = fn(array $t): bool => $trail($t)['returned_at'] !== null || in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true);
$isOverdueVendor = fn(array $t): bool => $t['status'] === 'With Vendor' && !empty($t['vendor_expected']) && $t['vendor_expected'] < $today;

if (get('export') === '1') {
    audit('Exported vendor report to CSV', $from . ' to ' . $to . ', ' . plural(count($vendorTickets), 'row'));
    send_csv('etiket-laporan-pembekal-' . $from . '-' . $to . '.csv', [
        t('Ticket')        => fn($t) => ticket_no($t),
        t('Date')          => fn($t) => fmt_datetime($t['created_at']),
        t('System')        => fn($t) => $t['system'],
        t('Module')        => fn($t) => $t['module'],
        t('Sub-module')        => fn($t) => $t['submodule'] ?? '',
        t('Priority')      => fn($t) => $t['priority'] ? t($t['priority']) : t('Needs triage'),
        t('Submitted by')  => fn($t) => $t['submitted_by_name'],
        t('Department')    => fn($t) => department_label((int) $t['department_id']),
        t('Vendor')        => fn($t) => $t['vendor_name'] ?? '',
        t("Vendor's reference") => fn($t) => $t['vendor_ref'] ?? '',
        t('Expected back') => fn($t) => $t['vendor_expected'] ? fmt_date($t['vendor_expected']) : '',
        t('Sent to vendor on') => fn($t) => ($x = $trail($t)['sent_at']) ? fmt_datetime($x) : '',
        t('Sent by')       => fn($t) => $trail($t)['sent_by'],
        t('Returned from vendor on') => fn($t) => ($x = $trail($t)['returned_at']) ? fmt_datetime($x) : '',
        t('Closed on')     => fn($t) => $t['closed_at'] ? fmt_datetime($t['closed_at']) : '',
        t('Time with vendor (hours)') => fn($t) => round(sla_vendor_seconds($t) / 3600, 1),
        t('Status')        => fn($t) => t($t['status']),
    ], $vendorTickets);
}

// ---- Totals ----
$nPassed   = count($vendorTickets);
$nWith     = count(array_filter($vendorTickets, fn($t) => $t['status'] === 'With Vendor'));
$nBack     = count(array_filter($vendorTickets, $isReturned));
$nLate     = count(array_filter($vendorTickets, $isOverdueVendor));
$secsSum   = array_sum(array_map(fn($t) => sla_vendor_seconds($t), $vendorTickets));
$vendorsN  = count(array_unique(array_filter(array_map(fn($t) => $t['vendor_name'] ?? '', $vendorTickets))));
$shareText = $tickets && !$isVendorUser ? round($nPassed / count($tickets) * 100) . '%' : '—';

// ---- By vendor, by system ----
$byVendor = [];
foreach ($vendorTickets as $t) {
    $k = $t['vendor_name'] ?: '—';
    $byVendor[$k] ??= ['name' => $k, 'n' => 0, 'open' => 0, 'late' => 0, 'secs' => 0];
    $byVendor[$k]['n']++;
    $byVendor[$k]['secs'] += sla_vendor_seconds($t);
    if ($t['status'] === 'With Vendor') { $byVendor[$k]['open']++; }
    if ($isOverdueVendor($t)) { $byVendor[$k]['late']++; }
}
usort($byVendor, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));
$bySystem = [];
foreach ($vendorTickets as $t) {
    $k = $t['system'] !== '' ? $t['system'] : '—';
    $bySystem[$k] ??= ['name' => $k, 'n' => 0, 'open' => 0, 'late' => 0, 'secs' => 0];
    $bySystem[$k]['n']++;
    $bySystem[$k]['secs'] += sla_vendor_seconds($t);
    if ($t['status'] === 'With Vendor') { $bySystem[$k]['open']++; }
    if ($isOverdueVendor($t)) { $bySystem[$k]['late']++; }
}
usort($bySystem, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));

/** Small breakdown table: name, passed, still with vendor, overdue, average time with the vendor. */
$small = function (string $title, array $rows) use ($span): string {
    if (!$rows) { return ''; }
    $h = '<div class="panel"><div class="panel-head"><h3>' . e($title) . '</h3></div><div class="panel-body"><div class="tblwrap"><table class="dtable compact rep-table">'
       . '<thead><tr><th></th><th class="num">' . e(t('Passed')) . '</th><th class="num">' . e(t('Still with vendor')) . '</th><th class="num">' . e(t('Overdue')) . '</th><th class="num wide">' . e(t('Average time with the vendor')) . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td class="rep-name">' . e($r['name']) . '</td><td class="tnum num">' . $r['n'] . '</td><td class="tnum num">' . $r['open'] . '</td>'
            . '<td class="tnum num' . ($r['late'] ? ' bad' : '') . '">' . $r['late'] . '</td><td class="tnum num wide">' . ($r['secs'] ? e($span((int) ($r['secs'] / $r['n']))) : '—') . '</td></tr>';
    }
    return $h . '</tbody></table></div></div></div>';
};

// ---- Excel and PDF downloads ----
if (in_array(get('export'), ['xlsx', 'pdf'], true)) {
    $periodText = $longDate($from) . ' – ' . $longDate($to) . ($system !== '' ? ' · ' . $system : '');
    $genLine = t('Generated :when by :name', ['when' => fmt_datetime(date('Y-m-d H:i:s')), 'name' => $user['name']]);
    $bdHead = fn(string $first): array => [$first, t('Passed'), t('Still with vendor'), t('Overdue'), t('Average time with the vendor')];
    $bd = fn(array $rows): array => array_map(fn($r) => [$r['name'], $r['n'], $r['open'], $r['late'], $r['secs'] ? $span((int) ($r['secs'] / $r['n'])) : '—'], $rows);
    $listHead = [t('Ticket'), t('System') . ' · ' . t('Module'), t('Vendor'), t('Submitted from'), t('Opened'), t('Sent to vendor'), t('Returned'), t('Closed on'), t('Time with vendor')];
    $listRows = function (string $sep) use ($vendorTickets, $trail, $span, $isOverdueVendor): array {
        $out = [];
        foreach ($vendorTickets as $t) {
            $tr = $trail($t); $vs = sla_vendor_seconds($t);
            $out[] = [
                ticket_no($t) . $sep . t($t['status']) . ($t['priority'] ? ', ' . t($t['priority']) : ''),
                ($t['system'] !== '' ? $t['system'] : '—') . ($t['module'] !== '' ? $sep . ticket_module_label($t) : ''),
                ($t['vendor_name'] ?: '—') . ($t['vendor_ref'] ? $sep . t('Ref. :ref', ['ref' => $t['vendor_ref']]) : '') . ($t['vendor_expected'] && $t['status'] === 'With Vendor' ? $sep . t('Expected back') . ' ' . fmt_date($t['vendor_expected']) . ($isOverdueVendor($t) ? ' (' . t('Late') . ')' : '') : ''),
                department_label((int) $t['department_id']) . $sep . $t['submitted_by_name'],
                fmt_date($t['created_at']),
                ($tr['sent_at'] ? fmt_date($tr['sent_at']) : '—') . ($tr['sent_by'] ? $sep . t('by :name', ['name' => $tr['sent_by']]) : ''),
                $tr['returned_at'] ? fmt_date($tr['returned_at']) : t('Not yet'),
                $t['closed_at'] ? fmt_date($t['closed_at']) : t('Not yet'),
                $vs ? $span($vs) : '—',
            ];
        }
        return $out;
    };
    $kpis = [
        [$isVendorUser ? t('Passed to your company') : t('Passed to a vendor'), $nPassed, $isVendorUser ? t('In this period') : t(':share of all tickets', ['share' => $shareText])],
        [t('Still with the vendor'), $nWith, t('Waiting for the vendor to return it')],
        [t('Returned by the vendor'), $nBack, t('Back with BTM or finished')],
        [t('Overdue from the vendor'), $nLate, t('Past the expected date')],
        [t('Average time with the vendor'), $nPassed && $secsSum ? $span((int) ($secsSum / $nPassed)) : '—', t('Per ticket, while the SLA clock is paused')],
    ];
    if (!$isVendorUser) { $kpis[] = [t('Vendors involved'), $vendorsN, t('In this period')]; }
    audit('Exported vendor report to ' . strtoupper(get('export')), $from . ' to ' . $to);

    if (get('export') === 'xlsx') {
        $tbl = fn(array $head, array $rows): array => array_merge([xr_header($head)], array_map('xr_row', $rows));
        $sheets = [t('Summary') => ['cols' => [34, 22, 34], 'rows' => array_merge(
            [xr_title(t('Vendor report')), [t('Period'), $periodText], [$genLine], []],
            [xr_header([t('Item'), t('Value'), ''])], array_map(fn($k) => xr_row([$k[0], is_int($k[1]) ? $k[1] : (string) $k[1], $k[2]]), $kpis))]];
        if (!$isVendorUser) { $sheets[t('By vendor')] = ['cols' => [36, 12, 16, 12, 26], 'rows' => $tbl($bdHead(t('Vendor')), $bd($byVendor))]; }
        $sheets[t('By system')] = ['cols' => [30, 12, 16, 12, 26], 'rows' => $tbl($bdHead(t('System')), $bd($bySystem))];
        $sheets[t('Tickets passed to a vendor')] = ['cols' => [26, 26, 34, 30, 12, 30, 12, 12, 18], 'rows' => $tbl($listHead, $listRows(' - '))];
        send_xlsx('etiket-laporan-pembekal-' . $from . '-' . $to . '.xlsx', $sheets);
    }

    $pdf = new MiniPdf(true);
    $pdf->setTitle(t('Vendor report') . ' ' . $from . ' - ' . $to);
    $pdf->setFooter('eTiket · ' . t('Vendor report') . ' · ' . $genLine);
    $pdf->title(t('Vendor report'), $periodText . '   ·   ' . $genLine);
    $pdf->tiles(array_map(fn($k) => [$k[0], $k[1], $k[2]], $kpis), 3);
    $al = ['l', 'r', 'r', 'r', 'r'];
    if ($nPassed) {
        $pdf->heading($isVendorUser ? t('By system') : t('By vendor and by system'));
        if (!$isVendorUser) { $pdf->table($bdHead(t('Vendor')), $bd($byVendor), [40, 15, 15, 15, 15], ['align' => $al]); }
        $pdf->table($bdHead(t('System')), $bd($bySystem), [40, 15, 15, 15, 15], ['align' => $al]);
        $pdf->heading(t('Tickets passed to a vendor'));
        $pdf->table($listHead, $listRows("\n"), [11, 11, 14, 14, 8, 14, 8, 8, 12], ['size' => 7.5]);
    } else {
        $pdf->paragraph(t('No ticket in this period was passed to a vendor.'));
    }
    send_pdf('etiket-laporan-pembekal-' . $from . '-' . $to . '.pdf', $pdf);
}

$pageTitle = t('Vendor report');
$activeNav = 'reports-vendor';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="rep-page">
<div class="content-head rep-head">
  <div><h1><?= e(t('Vendor report')) ?></h1><p><?= e($isVendorUser ? t('Tickets :council passed to your company in the period you choose, counted by the date they were submitted.', ['council' => $appName]) : t('Tickets passed to a vendor in the period you choose, counted by the date they were submitted.')) ?></p></div>
  <div class="rep-actions no-print">
    <?php if (!$isVendorUser): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('reports.php', $query())) ?>"><?= e(t('Ticket report')) ?></a><?php endif; ?>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('reports-vendor.php', $query(['export' => 'xlsx']))) ?>"><?= e(t('Download Excel')) ?></a>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('reports-vendor.php', $query(['export' => 'pdf']))) ?>"><?= e(t('Download PDF')) ?></a>
    <button class="btn btn-secondary btn-sm" type="button" onclick="window.print()"><?= e(t('Print')) ?></button>
  </div>
</div>

<?php $repPage = 'reports-vendor.php'; require __DIR__ . '/includes/layout/report-filterbar.php'; ?>

<p class="rep-line"><strong><?= e($longDate($from)) ?> – <?= e($longDate($to)) ?><?= $system !== '' ? ' · ' . e($system) : '' ?></strong>
  <?php if ($nPassed && $isVendorUser): ?><?= e(t('In this period :n tickets were passed to your company: :back returned, :with still with you.', ['n' => $nPassed, 'back' => $nBack, 'with' => $nWith])) ?><?php elseif ($nPassed): ?><?= e(t('In this period :n of :total tickets were passed to a vendor (:share): :back came back, :with still with the vendor.', ['n' => $nPassed, 'total' => count($tickets), 'share' => $shareText, 'back' => $nBack, 'with' => $nWith])) ?><?php else: ?><?= e(t('No ticket in this period was passed to a vendor.')) ?><?php endif; ?></p>

<div class="rep-kpis">
  <div class="rep-kpi c-navy"><div class="k"><?= e($isVendorUser ? t('Passed to your company') : t('Passed to a vendor')) ?></div><div class="v"><?= $nPassed ?></div><div class="s"><?= e($isVendorUser ? t('In this period') : t(':share of all tickets', ['share' => $shareText])) ?></div></div>
  <div class="rep-kpi c-amber"><div class="k"><?= e(t('Still with the vendor')) ?></div><div class="v"><?= $nWith ?></div><div class="s"><?= e(t('Waiting for the vendor to return it')) ?></div></div>
  <div class="rep-kpi c-green"><div class="k"><?= e(t('Returned by the vendor')) ?></div><div class="v"><?= $nBack ?></div><div class="s"><?= e(t('Back with BTM or finished')) ?></div></div>
  <div class="rep-kpi <?= $nLate ? 'bad' : ($nPassed ? 'good' : '') ?>"><div class="k"><?= e(t('Overdue from the vendor')) ?></div><div class="v"><?= $nLate ?></div><div class="s"><?= e(t('Past the expected date')) ?></div></div>
  <div class="rep-kpi c-teal"><div class="k"><?= e(t('Average time with the vendor')) ?></div><div class="v small"><?= $nPassed && $secsSum ? e($span((int) ($secsSum / $nPassed))) : '—' ?></div><div class="s"><?= e(t('Per ticket, while the SLA clock is paused')) ?></div></div>
  <?php if (!$isVendorUser): ?><div class="rep-kpi c-purple"><div class="k"><?= e(t('Vendors involved')) ?></div><div class="v"><?= $vendorsN ?></div><div class="s"><?= e(t('In this period')) ?></div></div><?php endif; ?>
</div>

<?php if ($nPassed): ?>
<h2 class="rep-h"><?= e($isVendorUser ? t('By system') : t('By vendor and by system')) ?></h2>
<div class="rep-two">
  <?php if (!$isVendorUser): ?><?= $small(t('By vendor'), $byVendor) ?><?php endif; ?>
  <?= $small(t('By system'), $bySystem) ?>
</div>

<h2 class="rep-h"><?= e(t('Tickets passed to a vendor')) ?></h2>
<div class="panel rep-vendor"><div class="panel-head"><h3><?= e(t('Every ticket in this period that went to a vendor')) ?></h3></div>
<div class="panel-body"><p class="rep-note muted" style="margin:0 0 8px;"><?= e(t('which system and module, where it came from, when it went out and when it came back')) ?></p><div class="tblwrap"><table class="dtable compact rep-table rep-vendor-table">
  <thead><tr>
    <th><?= e(t('Ticket')) ?></th><th><?= e(t('System')) ?> · <?= e(t('Module')) ?></th><th><?= e(t('Vendor')) ?></th>
    <th><?= e(t('Submitted from')) ?></th><th><?= e(t('Opened')) ?></th><th><?= e(t('Sent to vendor')) ?></th>
    <th><?= e(t('Returned')) ?></th><th><?= e(t('Closed on')) ?></th><th><?= e(t('Time with vendor')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($vendorTickets as $t): $tr = $trail($t); $vs = sla_vendor_seconds($t); ?>
    <tr<?= $isOverdueVendor($t) ? ' class="rep-late"' : '' ?>>
      <td class="tnum"><a href="ticket.php?id=<?= (int) $t['id'] ?>"><?= e(ticket_no($t)) ?></a>
        <div class="rep-sub rep-badges"><?= status_badge($t['status']) ?> <?= $t['priority'] ? priority_badge($t['priority']) : '' ?></div></td>
      <td><?= e($t['system'] !== '' ? $t['system'] : '—') ?><?php if ($t['module'] !== ''): ?><div class="rep-sub"><?= e(ticket_module_label($t)) ?></div><?php endif; ?></td>
      <td><?= e($t['vendor_name'] ?: '—') ?>
        <?php if ($t['vendor_ref']): ?><div class="rep-sub"><?= e(t('Ref. :ref', ['ref' => $t['vendor_ref']])) ?></div><?php endif; ?>
        <?php if ($t['vendor_expected'] && $t['status'] === 'With Vendor'): ?><div class="rep-sub<?= $isOverdueVendor($t) ? ' bad' : '' ?>"><?= e(t('Expected back')) ?> <?= e(fmt_date($t['vendor_expected'])) ?></div><?php endif; ?></td>
      <td><?= e(department_label((int) $t['department_id'])) ?><div class="rep-sub"><?= e($t['submitted_by_name']) ?></div></td>
      <td class="tnum"><?= e(fmt_date($t['created_at'])) ?></td>
      <td class="tnum"><?= $tr['sent_at'] ? e(fmt_date($tr['sent_at'])) : '—' ?>
        <?php if ($tr['sent_by']): ?><div class="rep-sub"><?= e(t('by :name', ['name' => $tr['sent_by']])) ?></div><?php endif; ?>
        <?php if ($t['assigned_to_name']): ?><div class="rep-sub"><?= e(t('PIC')) ?>: <?= e($t['assigned_to_name']) ?></div><?php endif; ?></td>
      <td class="tnum"><?= $tr['returned_at'] ? e(fmt_date($tr['returned_at'])) : '<span class="muted">' . e(t('Not yet')) . '</span>' ?></td>
      <td class="tnum"><?= $t['closed_at'] ? e(fmt_date($t['closed_at'])) : '<span class="muted">' . e(t('Not yet')) . '</span>' ?></td>
      <td class="tnum"><?= $vs ? e($span($vs)) : '—' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="rep-note muted"><?= e(t('"Time with vendor" is the time a ticket spent in the With Vendor status, when the SLA clock is paused. "Overdue" means the vendor\'s expected date has passed and the ticket is still with the vendor.')) ?></p>
</div></div>
<?php endif; ?>
<p class="rep-note muted print-only"><?= e(t('Printed :when by :name.', ['when' => fmt_datetime(date('Y-m-d H:i:s')), 'name' => $user['name']])) ?></p>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
