<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('admin', 'superadmin');

$q      = get('q');
$status = get('status');
$view   = in_array(get('view'), ['assigned', 'unassigned'], true) ? get('view') : '';

// ---------------------------------------------------------------
// Bulk actions
// ---------------------------------------------------------------
if (is_post()) {
    csrf_check();
    $action = post('bulk_action');
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    $back = ['q' => $q, 'status' => $status, 'view' => $view];

    if (!$ids) {
        flash('error', t('Select at least one ticket first.'));
        redirect('manage-tickets.php', $back);
    }
    [$scope, $params] = ticket_scope($user);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $selected = fetch_tickets('t.id IN (' . $ph . ') AND ' . $scope, array_merge($ids, $params));
    if (count($selected) !== count($ids)) {
        flash('error', t('One or more selected tickets are outside your scope.'));
        redirect('manage-tickets.php', $back);
    }
    $labels = implode(', ', array_map(fn($t) => ticket_no($t), $selected));
    $n = count($selected);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($action === 'reassign') {
            if (!is_super($user)) {
                throw new RuntimeException(t('Only the Ketua Unit assigns PICs. Refer the ticket to a Ketua Unit instead.'));
            }
            $depts = array_unique(array_map(fn($t) => (int) $t['department_id'], $selected));
            if (count($depts) !== 1 && !is_central_helpdesk()) {
                throw new RuntimeException(t('Tickets from different departments cannot be reassigned together.'));
            }
            $deptId = (int) reset($depts);
            $assignee = (int) post('assignee', '0');
            $match = array_filter(staff_for_department($deptId), fn($s) => (int) $s['id'] === $assignee);
            if (!$match) {
                throw new RuntimeException(is_central_helpdesk() ? t('Choose an active PIC.') : t('Choose an active PIC from :dept.', ['dept' => department_name($deptId)]));
            }
            $name = reset($match)['name'];
            $upd = $pdo->prepare('UPDATE tickets SET assigned_to = ? WHERE id = ?');
            foreach ($selected as $t) {
                $upd->execute([$assignee, $t['id']]);
                ticket_history_add((int) $t['id'], 'Assigned to ' . $name . '.');
                notify($assignee, 'ticket_assigned_you', ['ticket' => ticket_no($t), 'module' => ticket_subject($t)], 'ticket.php?id=' . (int) $t['id'], (int) $t['id']);
                notify((int) $t['submitted_by'], 'ticket_assigned', ['ticket' => ticket_no($t), 'name' => $name], 'ticket.php?id=' . (int) $t['id'], (int) $t['id']);
            }
            audit('Bulk-assigned ' . plural($n, 'ticket') . ' to ' . $name, $labels, $deptId);
            $msg = t(':n tickets reassigned to :name.', ['n' => $n, 'name' => $name]);
        } elseif ($action === 'resolve' || $action === 'close') {
            if ($action === 'close' && !is_super($user)) {
                throw new RuntimeException(t('Only the Ketua Bahagian can finish a ticket. Mark it Resolved; the Ketua Unit checks it first.'));
            }
            $newStatus = $action === 'resolve' ? 'Resolved' : 'Closed';
            $upd = $pdo->prepare('UPDATE tickets SET status = ? WHERE id = ?');
            $changed = 0;
            foreach ($selected as $t) {
                if ($t['status'] === $newStatus) {
                    continue;
                }
                $upd->execute([$newStatus, $t['id']]);
                ticket_history_add((int) $t['id'], 'Status changed to ' . $newStatus . '.');
                notify(array_merge(ticket_audience($t), [(int) ($t['assigned_to'] ?? 0)]), 'status_changed', ['ticket' => ticket_no($t), 'status' => $newStatus], 'ticket.php?id=' . (int) $t['id'], (int) $t['id']);
                if ($newStatus === 'Resolved') {
                    mark_resolved((int) $t['id'], (int) $user['id']);
                    $pdo->prepare('UPDATE tickets SET responded_at = COALESCE(responded_at, NOW()), hold_seconds = hold_seconds + IF(on_hold_since IS NULL, 0, GREATEST(0, TIMESTAMPDIFF(SECOND, on_hold_since, NOW()))), on_hold_since = NULL, vendor_seconds = vendor_seconds + IF(vendor_since IS NULL, 0, GREATEST(0, TIMESTAMPDIFF(SECOND, vendor_since, NOW()))), vendor_since = NULL WHERE id = ?')->execute([$t['id']]);
                    if (!is_super($user)) {
                        notify_needs_confirmation($t, $user);
                    }
                } else {
                    $pdo->prepare('UPDATE tickets SET closed_by = ?, closed_at = NOW() WHERE id = ?')->execute([(int) $user['id'], $t['id']]);
                }
                $changed++;
            }
            audit(($action === 'resolve' ? 'Bulk-marked ' . plural($n, 'ticket') . ' as Resolved' : 'Bulk-closed ' . plural($n, 'ticket')), $labels,
                  $user['role'] === 'admin' ? (int) $user['department_id'] : null);
            $msg = t(':n tickets marked as :status.', ['n' => $changed, 'status' => t($newStatus)]);
        } else {
            throw new RuntimeException(t('Unknown bulk action.'));
        }
        $pdo->commit();
        flash('success', $msg);
    } catch (RuntimeException $ex) {
        $pdo->rollBack();
        flash('error', $ex->getMessage());
    }
    redirect('manage-tickets.php', $back);
}

// ---------------------------------------------------------------
// List
// ---------------------------------------------------------------
$list     = filtered_manage_tickets($user, $q, $status, $view);
$myOpen   = count(array_filter(fetch_tickets('t.assigned_to = ?', [(int) $user['id']]), fn($t) => is_open_status($t['status'])));
$isSuper  = is_super($user);
$deptIds  = array_unique(array_map(fn($t) => (int) $t['department_id'], $list));
$staffMap = [];
foreach ($deptIds as $d) {
    $staffMap[$d] = array_map(fn($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'role' => $s['role']], staff_for_department($d));
}

$pageTitle = t('Manage tickets');
$activeNav = 'manage-tickets';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head">
  <h1><?= e(t('Manage tickets')) ?><?= ($isSuper || is_central_helpdesk()) ? '<span class="badge-teal-header">' . e(t('All departments')) . '</span>' : '' ?></h1>
  <p><?= e(($isSuper || is_central_helpdesk()) ? t('Tickets from every department.') : t('All tickets raised within :dept.', ['dept' => $user['department_name']])) ?></p>
</div>

<form class="toolbar" method="get" action="<?= e(url('manage-tickets.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search by ticket number, module, or submitter')) ?>" aria-label="<?= e(t('Search tickets')) ?>">
  <select name="status" aria-label="<?= e(t('Status filter')) ?>" onchange="this.form.submit()">
    <option value=""><?= e(t('All statuses')) ?></option>
    <option value="confirm" <?= $status === 'confirm' ? 'selected' : '' ?>><?= e(t('Awaiting confirmation')) ?></option>
    <?php foreach (TICKET_STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(t($s)) ?></option><?php endforeach; ?>
  </select>
  <label class="check-pill <?= $view === 'unassigned' ? 'on' : '' ?>"><input type="checkbox" name="view" value="unassigned" <?= $view === 'unassigned' ? 'checked' : '' ?> onchange="this.form.submit()"><?= e(t('Unassigned')) ?></label>
  <button class="btn btn-secondary btn-sm" type="submit"><?= e(t('Search')) ?></button>
  <?php if ($q !== '' || $status !== '' || $view !== ''): ?><a class="btn-text" href="<?= e(url('manage-tickets.php')) ?>"><?= e(t('Clear')) ?></a><?php endif; ?>
  <a class="btn btn-secondary btn-sm push" href="<?= e(url('export.php', ['type' => 'tickets', 'q' => $q, 'status' => $status, 'view' => $view])) ?>"><?= e(t('Export CSV')) ?></a>
</form>

<form method="post" action="<?= e(url('manage-tickets.php', ['q' => $q, 'status' => $status, 'view' => $view])) ?>" id="bulk-form"
      data-central="<?= is_central_helpdesk() ? 1 : 0 ?>" data-l10n-reassign="<?= e(t('Reassign to...')) ?>" data-l10n-mixed="<?= e(t('Mixed departments')) ?>"
      data-l10n-mixed-title="<?= e(t('Select tickets from the same department to reassign together')) ?>"
      data-l10n-selected="<?= e(t(':n selected')) ?>" data-l10n-admin="<?= e(t('Admin')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="bulk_action" id="bulk-action" value="">
  <div class="bulk-bar" id="bulk-bar" hidden>
    <strong id="bulk-count">0</strong>
    <select name="assignee" id="bulk-reassign-select" aria-label="<?= e(t('Reassign to')) ?>"><option value=""><?= e(t('Reassign to...')) ?></option></select>
    <button type="submit" class="btn btn-secondary btn-sm" id="bulk-reassign-btn" data-bulk-action="reassign"><?= e(t('Reassign')) ?></button>
    <button type="submit" class="btn btn-secondary btn-sm" data-bulk-action="resolve"><?= e(t('Mark resolved')) ?></button>
    <?php if ($isSuper): ?><button type="submit" class="btn btn-secondary btn-sm" data-bulk-action="close"><?= e(t('Close selected')) ?></button><?php endif; ?>
    <button type="button" class="btn-text push" id="bulk-clear-btn"><?= e(t('Clear selection')) ?></button>
  </div>
  <div class="panel"><div class="panel-body">
    <?= render_ticket_table($list, ['showSubmitter' => true, 'showDept' => $isSuper, 'showAssignee' => true, 'bulk' => true, 'action' => t('Manage'), 'empty' => t('Nothing matches right now.')]) ?>
  </div></div>
</form>
<script>window.STAFF_BY_DEPT = <?= json_encode($staffMap, JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php require __DIR__ . '/includes/layout/footer.php';
