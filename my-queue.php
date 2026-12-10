<?php
/**
 * PIC queue: every ticket assigned to the signed-in PIC, with the same
 * search and status filters as Manage tickets.
 */
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('pic');

$q      = get('q');
$status = get('status');
$list   = filtered_manage_tickets($user, $q, $status, 'assigned');   // the queue: tickets handed to this PIC, not the ones they reported

$pageTitle = t('My queue');
$activeNav = 'queue';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('My queue')) ?></h1><p><?= e(t('Tickets assigned to you. Open one to update its status, pass it to a vendor, or mark it resolved.')) ?></p></div>

<form class="toolbar" method="get" action="<?= e(url('my-queue.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search by ticket number, module, or submitter')) ?>" aria-label="<?= e(t('Search tickets')) ?>">
  <select name="status" aria-label="<?= e(t('Status filter')) ?>" onchange="this.form.submit()">
    <option value=""><?= e(t('All statuses')) ?></option>
    <?php foreach (TICKET_STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(t($s)) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-secondary btn-sm" type="submit"><?= e(t('Search')) ?></button>
  <?php if ($q !== '' || $status !== ''): ?><a class="btn-text" href="<?= e(url('my-queue.php')) ?>"><?= e(t('Clear')) ?></a><?php endif; ?>
</form>

<div class="panel"><div class="panel-body">
  <?= render_ticket_table($list, ['showSubmitter' => true, 'showDept' => true, 'action' => t('Work'), 'empty' => t('Nothing assigned to you right now.')]) ?>
</div></div>
<?php require __DIR__ . '/includes/layout/footer.php';
