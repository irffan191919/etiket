<?php
/**
 * Ketua Unit queue: every ticket the Admin referred to the signed-in unit head,
 * with the same search and status filters as Manage tickets.
 */
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('ketua_unit');

$q      = get('q');
$status = get('status');
$list   = filtered_manage_tickets($user, $q, $status);

$pageTitle = t('Your unit');
$activeNav = 'unit-queue';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('Your unit')) ?></h1><p><?= e(t('Tickets the Admin referred to you. Assign a PIC or pass them to a vendor, then check the fix when it comes back.')) ?></p></div>

<form class="toolbar" method="get" action="<?= e(url('unit-queue.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search by ticket number, module, or submitter')) ?>" aria-label="<?= e(t('Search tickets')) ?>">
  <select name="status" aria-label="<?= e(t('Status filter')) ?>" onchange="this.form.submit()">
    <option value=""><?= e(t('All statuses')) ?></option>
    <?php foreach (TICKET_STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(t($s)) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-secondary btn-sm" type="submit"><?= e(t('Search')) ?></button>
  <?php if ($q !== '' || $status !== ''): ?><a class="btn-text" href="<?= e(url('unit-queue.php')) ?>"><?= e(t('Clear')) ?></a><?php endif; ?>
</form>

<div class="panel"><div class="panel-body">
  <?= render_ticket_table($list, ['showSubmitter' => true, 'showDept' => true, 'showAssignee' => true, 'action' => t('Manage'), 'empty' => t('Nothing referred to you right now.')]) ?>
</div></div>
<?php require __DIR__ . '/includes/layout/footer.php';
