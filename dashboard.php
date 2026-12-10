<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$adminView = is_super($user) && get('view') === 'admin';   // the Ketua Bahagian (or acting) looking at the dashboard exactly as the Admin sees it
$pageTitle = t('Dashboard');
$activeNav = $adminView ? 'admin-view' : 'dashboard';
require __DIR__ . '/includes/layout/header.php';

if ($user['role'] === 'user'):
    $mine     = fetch_tickets('t.submitted_by = ?', [(int) $user['id']]);
    $open     = count(array_filter($mine, fn($t) => is_open_status($t['status'])));
    $resolved = count($mine) - $open;
    $triage   = count(array_filter($mine, fn($t) => empty($t['assigned_to']) && !in_array($t['status'], ['Resolved', 'Closed'], true)));
    $first = explode(' ', $user['name'])[0];
?>
  <div class="content-head dash-hero"><span class="dash-role"><?= e(role_label($user['role'])) ?></span><h1><?= e(t('Welcome back, :name', ['name' => $first])) ?></h1><p><?= e(t("Here's the status of the tickets you've raised.")) ?></p></div>
  <div class="stat-grid">
    <div class="stat-card"><div class="stat-value"><?= count($mine) ?></div><div class="stat-label"><?= e(t("Tickets you've submitted")) ?></div></div>
    <div class="stat-card <?= $open ? 'warn' : '' ?>"><div class="stat-value"><?= $open ?></div><div class="stat-label"><?= e(t('Still open or in progress')) ?></div></div>
    <div class="stat-card"><div class="stat-value"><?= $resolved ?></div><div class="stat-label"><?= e(t('Resolved or closed')) ?></div></div>
    <div class="stat-card"><div class="stat-value"><?= $triage ?></div><div class="stat-label"><?= e(t('Waiting for a PIC')) ?></div></div>
  </div>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Recent ticket status')) ?></h3><a class="btn-text" href="<?= e(url('my-tickets.php')) ?>"><?= e(t('View all tickets')) ?></a></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($mine, 0, 5), ['empty' => t("You haven't submitted any tickets yet.")]) ?></div>
  </div>

<?php elseif ($user['role'] === 'admin' || $adminView):
    $central    = $adminView || is_central_helpdesk();
    $dept       = $central ? fetch_tickets() : fetch_tickets(department_family_sql('t.department_id', (int) $user['department_id']));
    $open       = count(array_filter($dept, fn($t) => $t['status'] === 'Open' || $t['status'] === 'Reopened'));
    $inProgress = count(array_filter($dept, fn($t) => $t['status'] === 'In Progress'));
    $overdue    = count(array_filter($dept, 'is_overdue'));
    $withVendor = count(array_filter($dept, fn($t) => $t['status'] === 'With Vendor'));
    $unassigned = count(array_filter($dept, fn($t) => empty($t['unit_head_id']) && !in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true)));
    $attention = array_slice(array_filter($dept, fn($t) => $t['status'] !== 'Closed'), 0, 6);
?>
  <?php if ($adminView): ?>
  <div class="view-switch"><span><?= e(t('You are looking at the dashboard the way the Admin sees it. Everything here works as it does for the Admin.')) ?></span><a class="btn btn-secondary btn-sm" href="<?= e(url('dashboard.php')) ?>"><?= e(t('Back to the Ketua Bahagian dashboard')) ?></a></div>
  <?php endif; ?>
  <div class="content-head dash-hero"><span class="dash-role"><?= e($adminView ? t('Admin') . ' · ' . role_label($user['role']) : role_label($user['role'])) ?></span><h1><?= e($central ? t('IT helpdesk overview') : t(':dept overview', ['dept' => $user['department_name']])) ?></h1><p><?= e($central ? t('Tickets from every department, handled by the IT team.') : t('Ticket and staff activity for your department.')) ?></p></div>
  <div class="stat-grid">
    <div class="stat-card"><div class="stat-value"><?= $open ?></div><div class="stat-label"><?= e(t('Open or reopened tickets awaiting action')) ?></div></div>
    <div class="stat-card <?= $inProgress ? 'warn' : '' ?>"><div class="stat-value"><?= $inProgress ?></div><div class="stat-label"><?= e(t('In progress')) ?></div></div>
    <div class="stat-card <?= $overdue > 0 ? 'alert' : '' ?>"><div class="stat-value"><?= $overdue ?></div><div class="stat-label"><?= e(t('Past SLA resolution target')) ?></div></div>
    <a class="stat-card stat-link <?= $unassigned ? 'warn' : '' ?>" href="<?= e(url('manage-tickets.php', ['view' => 'unassigned'])) ?>"><div class="stat-value"><?= $unassigned ?></div><div class="stat-label"><?= e(t('Waiting to be referred')) ?> →</div></a>
    <a class="stat-card stat-link" href="<?= e(url('manage-tickets.php', ['status' => 'With Vendor'])) ?>"><div class="stat-value"><?= $withVendor ?></div><div class="stat-label"><?= e(t('With vendor')) ?> →</div></a>
  </div>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Tickets needing your attention')) ?></h3><a class="btn-text" href="<?= e(url('manage-tickets.php')) ?>"><?= e(t('Manage tickets')) ?></a></div>
    <div class="panel-body"><?= render_ticket_table($attention, ['showSubmitter' => true, 'showDept' => $central, 'showAssignee' => true, 'action' => t('Manage'), 'empty' => $central ? t('No open tickets.') : t('No open tickets in your department.')]) ?></div>
  </div>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Submitter contacts')) ?></h3><span class="muted" style="font-size:12.5px;"><?= e(t('Click an address to e-mail the person; the ticket number is filled in.')) ?></span></div>
    <div class="panel-body pad"><?= render_submitter_contacts(array_values(array_filter($dept, fn($t) => $t['merged_into'] === null && (!in_array($t['status'], ['Resolved', 'Closed'], true) || strtotime($t['updated_at']) >= strtotime('-14 days'))))) ?></div>
  </div>

<?php elseif ($user['role'] === 'pic'):
    $queue     = fetch_tickets('t.assigned_to = ?', [(int) $user['id']]);
    $active    = array_values(array_filter($queue, fn($t) => !in_array($t['status'], ['Resolved', 'Closed'], true)));
    $working   = count(array_filter($active, fn($t) => is_open_status($t['status'])));
    $dueSoon   = count(array_filter($active, function ($t) { $s = sla_for($t); return $s && !$s['paused'] && $s['resolve_state'] !== 'met' && $s['resolve_remaining'] < 24 * 3600; }));
    $vendorQ   = count(array_filter($active, fn($t) => $t['status'] === 'With Vendor'));
    $awaitConf = count(array_filter($queue, fn($t) => $t['status'] === 'Resolved'));
    $first = explode(' ', $user['name'])[0];
?>
  <div class="content-head dash-hero"><span class="dash-role"><?= e(role_label($user['role'])) ?></span><h1><?= e(t('Welcome back, :name', ['name' => $first])) ?></h1><p><?= e(t('Your queue as PIC. Work each ticket to Resolved; your Ketua Unit then checks it, finishes it and tells the submitter.')) ?></p></div>
  <div class="stat-grid">
    <a class="stat-card stat-link" href="<?= e(url('my-queue.php')) ?>"><div class="stat-value"><?= $working ?></div><div class="stat-label"><?= e(t('Assigned to me, in hand')) ?> →</div></a>
    <div class="stat-card <?= $dueSoon ? 'alert' : '' ?>"><div class="stat-value"><?= $dueSoon ?></div><div class="stat-label"><?= e(t('Due within 24 hours or late')) ?></div></div>
    <a class="stat-card stat-link" href="<?= e(url('my-queue.php', ['status' => 'With Vendor'])) ?>"><div class="stat-value"><?= $vendorQ ?></div><div class="stat-label"><?= e(t('With vendor')) ?> →</div></a>
    <div class="stat-card"><div class="stat-value"><?= $awaitConf ?></div><div class="stat-label"><?= e(t('Resolved, awaiting check')) ?></div></div>
  </div>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('My queue')) ?></h3><a class="btn-text" href="<?= e(url('my-queue.php')) ?>"><?= e(t('View all')) ?></a></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($active, 0, 8), ['showSubmitter' => true, 'showDept' => true, 'action' => t('Work'), 'empty' => t('Nothing assigned to you right now.')]) ?></div>
  </div>
  <?php $reported = array_values(array_filter(fetch_tickets('t.submitted_by = ?', [(int) $user['id']]), fn($t) => $t['status'] !== 'Closed')); ?>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('My tickets')) ?><?php if ($reported): ?><span class="badge badge-medium"><?= count($reported) ?></span><?php endif; ?></h3>
      <span><span class="muted" style="font-size:12px; margin-right:10px;"><?= e(t('Problems you reported yourself, like any staff member.')) ?></span><a class="btn btn-primary btn-sm" href="<?= e(url('submit-ticket.php')) ?>"><?= e(t('Submit ticket')) ?></a></span></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($reported, 0, 5), ['showAssignee' => true, 'action' => t('View'), 'empty' => t("You haven't submitted any tickets yet.")]) ?></div>
  </div>

<?php elseif ($user['role'] === 'ketua_unit'):
    $unit      = fetch_tickets('t.unit_head_id = ?', [(int) $user['id']]);
    $deciding  = array_values(array_filter($unit, fn($t) => in_array($t['status'], ['With Unit Head', 'Open', 'Reopened'], true) && $t['merged_into'] === null));
    $working   = count(array_filter($unit, fn($t) => in_array($t['status'], ['In Progress', 'On Hold'], true)));
    $vendorU   = count(array_filter($unit, fn($t) => $t['status'] === 'With Vendor'));
    $toCheck   = awaiting_verification($user);
    $first = explode(' ', $user['name'])[0];
?>
  <div class="content-head dash-hero"><span class="dash-role"><?= e(role_label($user['role'])) ?></span><h1><?= e(t('Welcome back, :name', ['name' => $first])) ?></h1><p><?= e(t('Tickets the Admin referred to you. Assign a PIC or pass them to a vendor, then check the fix when it comes back.')) ?></p></div>
  <div class="stat-grid">
    <a class="stat-card stat-link" href="<?= e(url('unit-queue.php', ['status' => 'With Unit Head'])) ?>"><div class="stat-value"><?= count($deciding) ?></div><div class="stat-label"><?= e(t('Waiting for your decision')) ?> →</div></a>
    <a class="stat-card stat-link <?= $working ? 'warn' : '' ?>" href="<?= e(url('unit-queue.php', ['status' => 'In Progress'])) ?>"><div class="stat-value"><?= $working ?></div><div class="stat-label"><?= e(t('In progress under your unit')) ?> →</div></a>
    <a class="stat-card stat-link" href="<?= e(url('unit-queue.php', ['status' => 'With Vendor'])) ?>"><div class="stat-value"><?= $vendorU ?></div><div class="stat-label"><?= e(t('With vendor')) ?> →</div></a>
    <a class="stat-card stat-link <?= $toCheck ? 'warn' : '' ?>" href="#check"><div class="stat-value"><?= count($toCheck) ?></div><div class="stat-label"><?= e(t('Waiting for your check')) ?> →</div></a>
  </div>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Waiting for your decision')) ?></h3><a class="btn-text" href="<?= e(url('unit-queue.php')) ?>"><?= e(t('View all')) ?></a></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($deciding, 0, 8), ['showSubmitter' => true, 'showDept' => true, 'action' => t('Manage'), 'empty' => t('Nothing referred to you right now.')]) ?></div>
  </div>
  <?php $mine = fetch_tickets('t.assigned_to = ? AND t.status NOT IN (\'Resolved\',\'Verified\',\'Closed\')', [(int) $user['id']]); if ($mine): ?>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Assigned to me')) ?><span class="badge badge-medium"><?= count($mine) ?></span></h3><span class="muted" style="font-size:12px;"><?= e(t('Tickets handed to you personally to fix.')) ?></span></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($mine, 0, 8), ['showSubmitter' => true, 'showDept' => true, 'action' => t('Work')]) ?></div>
  </div>
  <?php endif; ?>
  <div class="panel gold-edge" id="check">
    <div class="panel-head"><h3><?= e(t('Waiting for your check')) ?><?php if ($toCheck): ?><span class="badge badge-medium"><?= count($toCheck) ?></span><?php endif; ?></h3></div>
    <?php if (!$toCheck): ?>
      <div class="empty"><strong><?= e(t('Nothing to check')) ?></strong><?= e(t('Tickets your PICs or vendors mark Resolved will appear here for you to check and finish.')) ?></div>
    <?php else: ?>
    <div class="panel-body">
      <table class="dtable grid">
        <thead><tr><th><?= e(t('Ticket')) ?></th><th><?= e(t('Module')) ?></th><th><?= e(t('Priority')) ?></th><th><?= e(t('Resolved by')) ?></th><th><?= e(t('Resolution notes')) ?></th><th style="width:168px;"></th></tr></thead>
        <tbody>
        <?php foreach ($toCheck as $t): ?>
          <tr>
            <td class="tid"><a class="link-teal" href="<?= e(url('ticket.php', ['id' => $t['id']])) ?>"><?= e(ticket_no($t)) ?></a></td>
            <td><?= e(ticket_module_label($t)) ?></td>
            <td><?= priority_badge($t['priority']) ?></td>
            <td><?= e($t['resolved_by_name'] ?: '—') ?><div class="muted" style="font-size:12px;"><?= e(notification_when($t['resolved_at'] ?: $t['updated_at'])) ?></div></td>
            <td style="max-width:260px;"><?= e(mb_strimwidth((string) ($t['resolution'] ?: '—'), 0, 90, '…')) ?></td>
            <td class="cell-actions">
              <form class="inline-form" method="post" action="<?= e(url('ticket.php', ['id' => $t['id']])) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="finalise">
                <button type="submit" class="btn btn-primary btn-sm btn-wrap"><?= e(t('Checked — finish and inform the submitter')) ?></button>
              </form>
              <a class="btn-text" href="<?= e(url('ticket.php', ['id' => $t['id']])) ?>"><?= e(t('Review')) ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

<?php elseif ($user['role'] === 'vendor'):
    $ours     = fetch_tickets('t.vendor_id = ?', [(int) ($user['vendor_id'] ?? 0)]);
    $withUs   = array_values(array_filter($ours, fn($t) => $t['status'] === 'With Vendor'));
    $lateUs   = count(array_filter($withUs, fn($t) => $t['vendor_expected'] && strtotime($t['vendor_expected']) < strtotime('today')));
    $returned = count(array_filter($ours, fn($t) => $t['status'] !== 'With Vendor' && strtotime($t['updated_at']) >= strtotime('-30 days')));
?>
  <div class="content-head dash-hero"><span class="dash-role"><?= e(role_label($user['role'])) ?></span><h1><?= e($user['vendor_name'] ?? t('Vendor')) ?></h1><p><?= e(t('Tickets :council has passed to your company. Open one to update your reference, leave a note, or send it back when fixed.', ['council' => $appName])) ?></p></div>
  <div class="stat-grid">
    <a class="stat-card stat-link" href="<?= e(url('vendor-tickets.php', ['status' => 'With Vendor'])) ?>"><div class="stat-value"><?= count($withUs) ?></div><div class="stat-label"><?= e(t('With you now')) ?> →</div></a>
    <div class="stat-card <?= $lateUs ? 'alert' : '' ?>"><div class="stat-value"><?= $lateUs ?></div><div class="stat-label"><?= e(t('Past the expected date')) ?></div></div>
    <div class="stat-card"><div class="stat-value"><?= $returned ?></div><div class="stat-label"><?= e(t('Returned in the last 30 days')) ?></div></div>
  </div>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('With you now')) ?></h3><a class="btn-text" href="<?= e(url('vendor-tickets.php')) ?>"><?= e(t('View all')) ?></a></div>
    <div class="panel-body"><?= render_ticket_table($withUs, ['showDept' => true, 'showAssignee' => true, 'action' => t('View'), 'empty' => t('Nothing is with you at the moment.')]) ?></div>
  </div>

<?php else:
    $all        = fetch_tickets();
    $openAll    = count(array_filter($all, fn($t) => $t['status'] === 'Open' || $t['status'] === 'Reopened'));
    $overdueAll = count(array_filter($all, 'is_overdue'));
    $withVendorAll = count(array_filter($all, fn($t) => $t['status'] === 'With Vendor'));
    $escalated  = array_values(array_filter($all, 'is_escalated'));
    $awaiting   = awaiting_confirmation($user);
    $toCheckAll = count(array_filter($all, fn($t) => $t['status'] === 'Resolved' && $t['merged_into'] === null));
    $autoDays   = (int) setting('auto_close_days', '5');
    $toRefer    = array_values(array_filter($all, fn($t) => empty($t['unit_head_id']) && $t['merged_into'] === null && !in_array($t['status'], ['Resolved', 'Verified', 'Closed'], true)));   // the Admin's desk: new tickets nobody has referred yet
    $byDept = db()->query("SELECT d.name,
                                  SUM(t.status IN ('Open','In Progress','Reopened')) AS open_count,
                                  COUNT(t.id) AS total
                           FROM departments d
                           LEFT JOIN departments c ON c.id = d.id OR c.parent_id = d.id
                           LEFT JOIN tickets t ON t.department_id = c.id
                           WHERE d.parent_id IS NULL
                           GROUP BY d.id, d.name ORDER BY d.id")->fetchAll();
    $trend = ticket_trend(14);
    $disabledModules = array_map(fn($m) => $m['name'], array_filter(systems(), fn($m) => !(int) $m['is_enabled']));
    $dbOk = true;
    try { db()->query('SELECT 1'); } catch (Throwable) { $dbOk = false; }
?>
  <div class="content-head dash-hero"><span class="dash-role"><?= e(role_label($user['role'])) ?></span><h1><?= e(t('System-wide overview')) ?><span class="badge-gold-header"><?= e(t('System-wide')) ?></span></h1><p><?= e(t('Ticket volume and system health across every department.')) ?></p></div>
  <div class="stat-grid">
    <div class="stat-card"><div class="stat-value"><?= $openAll ?></div><div class="stat-label"><?= e(t('Open tickets, all departments')) ?></div></div>
    <div class="stat-card <?= $overdueAll > 0 ? 'alert' : '' ?>"><div class="stat-value"><?= $overdueAll ?></div><div class="stat-label"><?= e(t('Past SLA resolution target')) ?></div></div>
    <a class="stat-card stat-link <?= $toRefer ? 'warn' : '' ?>" href="<?= $toRefer ? '#refer' : e(url('manage-tickets.php', ['view' => 'unassigned'])) ?>"><div class="stat-value"><?= count($toRefer) ?></div><div class="stat-label"><?= e(t('Waiting to be referred')) ?> →</div></a>
    <a class="stat-card stat-link" href="<?= e(url('manage-tickets.php', ['status' => 'With Vendor'])) ?>"><div class="stat-value"><?= $withVendorAll ?></div><div class="stat-label"><?= e(t('With vendor')) ?> →</div></a>
    <a class="stat-card stat-link" href="#check"><div class="stat-value"><?= $toCheckAll ?></div><div class="stat-label"><?= e(t('Waiting to be checked')) ?> →</div></a>
    <a class="stat-card stat-link <?= $awaiting ? 'warn' : '' ?>" href="#confirm"><div class="stat-value"><?= count($awaiting) ?></div><div class="stat-label"><?= e(t('Checked — ready to finish')) ?> →</div></a>
  </div>

  <?php if ($escalated): ?>
  <div class="panel red-edge">
    <div class="panel-head"><h3><?= e(t('Escalated tickets')) ?><span class="badge badge-escalated"><?= count($escalated) ?></span></h3><span class="sw-pill alert"><?= e(t('Needs your review')) ?></span></div>
    <div class="panel-body"><?= render_ticket_table($escalated, ['showSubmitter' => true, 'showDept' => true, 'showAssignee' => true, 'action' => t('Manage')]) ?></div>
  </div>
  <?php endif; ?>


  <?php if ($toRefer): ?>
  <div class="panel" id="refer">
    <div class="panel-head"><h3><?= e(t("Admin's desk: waiting to be referred")) ?><span class="badge badge-medium"><?= count($toRefer) ?></span></h3><span class="muted" style="font-size:12px;"><?= e(t('Normally the Admin refers new tickets to a Ketua Unit. While the Admin is away, you can refer them here.')) ?></span></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($toRefer, 0, 8), ['showSubmitter' => true, 'showDept' => true, 'action' => t('Refer')]) ?></div>
  </div>
  <?php endif; ?>

    <?php $mine = fetch_tickets('t.assigned_to = ? AND t.status NOT IN (\'Resolved\',\'Verified\',\'Closed\')', [(int) $user['id']]); if ($mine): ?>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Assigned to me')) ?><span class="badge badge-medium"><?= count($mine) ?></span></h3><span class="muted" style="font-size:12px;"><?= e(t('Tickets handed to you personally to fix.')) ?></span></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($mine, 0, 8), ['showSubmitter' => true, 'showDept' => true, 'action' => t('Work')]) ?></div>
  </div>
  <?php endif; ?>
  <div class="panel gold-edge" id="confirm">
  <div class="panel-head"><h3><?= e(t('Ready to finish')) ?><?php if ($awaiting): ?><span class="badge badge-medium"><?= count($awaiting) ?></span><?php endif; ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
    <?php if (!$awaiting): ?>
      <div class="empty"><strong><?= e(t('Nothing to finish')) ?></strong><?= e(t('Tickets checked by a Ketua Unit will appear here for you to finish and inform the submitter.')) ?></div>
    <?php else: ?>
    <div class="panel-body">
      <table class="dtable grid">
        <thead><tr><th><?= e(t('Ticket')) ?></th><th><?= e(t('Module')) ?></th><th><?= e(t('Priority')) ?></th><th><?= e(t('Department')) ?></th><th><?= e(t('Checked by')) ?></th><th><?= e(t('Resolution notes')) ?></th><th style="width:168px;"></th></tr></thead>
        <tbody>
        <?php foreach ($awaiting as $t): ?>
          <tr>
            <td class="tid"><a class="link-teal" href="<?= e(url('ticket.php', ['id' => $t['id']])) ?>"><?= e(ticket_no($t)) ?></a></td>
            <td><?= e(ticket_module_label($t)) ?></td>
            <td><?= priority_badge($t['priority']) ?></td>
            <td><?= e($t['department_name']) ?></td>
            <td><?= e($t['verified_by_name'] ?: '—') ?><div class="muted" style="font-size:12px;"><?= e(notification_when($t['verified_at'] ?: $t['updated_at'])) ?></div></td>
            <td style="max-width:260px;"><?= e(mb_strimwidth((string) ($t['resolution'] ?: '—'), 0, 90, '…')) ?></td>
            <td class="cell-actions">
              <form class="inline-form" method="post" action="<?= e(url('ticket.php', ['id' => $t['id']])) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="confirm_close">
                <button type="submit" class="btn btn-primary btn-sm btn-wrap"><?= e(t('Finish and inform the submitter')) ?></button>
              </form>
              <a class="btn-text" href="<?= e(url('ticket.php', ['id' => $t['id']])) ?>"><?= e(t('Review')) ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($autoDays > 0): ?><p class="muted" style="font-size:12.5px; padding:10px 18px 6px; margin:0;"><?= e(t('Anything not confirmed within :n days closes automatically.', ['n' => $autoDays])) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php $toCheckList = array_values(array_filter($all, fn($t) => $t['status'] === 'Resolved' && $t['merged_into'] === null)); if ($toCheckList): ?>
  <div class="panel" id="check">
    <div class="panel-head"><h3><?= e(t('Waiting to be checked')) ?><span class="badge badge-medium"><?= count($toCheckList) ?></span></h3><span class="muted" style="font-size:12px;"><?= e(t('Fixed, not yet checked. The Ketua Unit checks these; you can check an urgent one yourself.')) ?></span></div>
    <div class="panel-body"><?= render_ticket_table(array_slice($toCheckList, 0, 8), ['showSubmitter' => true, 'showDept' => true, 'showAssignee' => true, 'action' => t('Check')]) ?></div>
  </div>
  <?php endif; ?>
  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Ticket volume')) ?></h3><a class="btn-text" href="<?= e(url('manage-tickets.php')) ?>"><?= e(t('View all tickets')) ?></a></div>
    <div class="volume-grid">
      <div class="volume-chart">
        <div class="volume-title"><?= e(t('Last 14 days')) ?></div>
        <?= render_trend_chart($trend['series']) ?>
        <div class="legend"><span><span class="swatch"></span><?= e(t('Above-average day')) ?></span></div>
        <p class="insight"><?= e($trend['insight'] ?: t('No unusual spikes in the last 14 days.')) ?></p>
      </div>
      <div class="volume-dept">
        <div class="volume-title"><?= e(t('Open tickets by department')) ?></div>
        <table class="dtable compact grid"><thead><tr><th><?= e(t('Department')) ?></th><th class="ta-right"><?= e(t('Open')) ?></th><th class="ta-right"><?= e(t('Total')) ?></th></tr></thead>
        <tbody>
        <?php $busy = array_values(array_filter($byDept, fn($d) => (int) $d['total'] > 0)); $quiet = count($byDept) - count($busy); ?>
        <?php foreach ($busy ?: $byDept as $d): ?>
          <tr><td><?= e($d['name']) ?></td><td class="tnum ta-right"><?= (int) $d['open_count'] ?></td><td class="tnum ta-right"><?= (int) $d['total'] ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php if ($busy && $quiet > 0): ?><p class="muted" style="font-size:12.5px; margin:10px 0 0;"><?= e(tn($quiet, ':n other department has no tickets yet.', ':n other departments have no tickets yet.')) ?></p><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-head"><h3><?= e(t('Submitter contacts')) ?></h3><span class="muted" style="font-size:12.5px;"><?= e(t('Click an address to e-mail the person; the ticket number is filled in.')) ?></span></div>
    <div class="panel-body pad"><?= render_submitter_contacts(array_values(array_filter($all, fn($t) => $t['merged_into'] === null && (!in_array($t['status'], ['Resolved', 'Closed'], true) || strtotime($t['updated_at']) >= strtotime('-14 days'))))) ?></div>
  </div>

  <div class="panel gold-edge">
    <div class="panel-head"><h3><?= e(t('System health summary')) ?></h3><span class="sw-pill"><?= e(t('System-wide')) ?></span></div>
    <div class="panel-body pad">
      <div class="kv-row"><span class="k"><?= e(t('Application servers')) ?></span><span class="v ok"><?= e(t('Operational')) ?></span></div>
      <div class="kv-row"><span class="k"><?= e(t('Database')) ?></span><span class="v <?= $dbOk ? 'ok' : '' ?>"><?= e($dbOk ? t('Operational') : t('Unreachable')) ?></span></div>
      <div class="kv-row"><span class="k"><?= e(t('Last automated backup')) ?></span><span class="v"><?= e(fmt_datetime(setting('last_backup_at')) ?: '—') ?></span></div>
      <div class="kv-row"><span class="k"><?= e(t('Systems currently disabled')) ?></span><span class="v"><?= $disabledModules ? e(implode(', ', $disabledModules)) : e(t('None')) ?></span></div>
      <?php $mq = mail_queue_counts(); ?>
      <div class="kv-row"><span class="k"><?= e(t('E-mail delivery')) ?></span><span class="v <?= mail_available() && !$mq['failed'] ? 'ok' : '' ?>"><?= e(mail_status_text()) ?> <?= mail_available() ? '· ' . e(t(':pending pending, :failed failed', ['pending' => $mq['pending'], 'failed' => $mq['failed']])) : '' ?></span></div>
    </div>
  </div>

<?php endif; ?>

<?php require __DIR__ . '/includes/layout/footer.php';
