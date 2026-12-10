<?php
/**
 * Vendor view: every ticket the council has passed to the signed-in
 * vendor's company, current and past.
 */
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('vendor');

$q      = get('q');
$status = get('status');
$list   = filtered_manage_tickets($user, $q, $status);

$pageTitle = t('Our tickets');
$activeNav = 'vendor-tickets';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('Our tickets')) ?></h1><p><?= e(t('Tickets :council has passed to :vendor. Open one to update your reference, leave a note for the IT team, or send it back when fixed.', ['council' => $appName, 'vendor' => $user['vendor_name'] ?? ''])) ?></p></div>

<form class="toolbar" method="get" action="<?= e(url('vendor-tickets.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search by ticket number or module')) ?>" aria-label="<?= e(t('Search tickets')) ?>">
  <select name="status" aria-label="<?= e(t('Status filter')) ?>" onchange="this.form.submit()">
    <option value=""><?= e(t('All statuses')) ?></option>
    <option value="With Vendor" <?= $status === 'With Vendor' ? 'selected' : '' ?>><?= e(t('With Vendor')) ?></option>
    <option value="Resolved" <?= $status === 'Resolved' ? 'selected' : '' ?>><?= e(t('Resolved')) ?></option>
    <option value="Closed" <?= $status === 'Closed' ? 'selected' : '' ?>><?= e(t('Closed')) ?></option>
  </select>
  <button class="btn btn-secondary btn-sm" type="submit"><?= e(t('Search')) ?></button>
  <?php if ($q !== '' || $status !== ''): ?><a class="btn-text" href="<?= e(url('vendor-tickets.php')) ?>"><?= e(t('Clear')) ?></a><?php endif; ?>
</form>

<div class="panel"><div class="panel-body">
  <?= render_ticket_table($list, ['showDept' => true, 'showAssignee' => true, 'action' => t('View'), 'empty' => t('No tickets have been passed to you.')]) ?>
</div></div>
<?php require __DIR__ . '/includes/layout/footer.php';
