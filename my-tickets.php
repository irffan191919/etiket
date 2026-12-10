<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('user', 'pic');

$q      = get('q');
$status = get('status');
$list   = filtered_manage_tickets($user, $q, $status, $user['role'] === 'user' ? '' : 'submitted');   // a PIC's own reports, not their queue

$pageTitle = t('My tickets');
$activeNav = 'tickets';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('My tickets')) ?></h1><p><?= e(t("Tickets you've personally submitted.")) ?></p></div>

<form class="toolbar" method="get" action="<?= e(url('my-tickets.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search by ticket number or module')) ?>" aria-label="<?= e(t('Search tickets')) ?>">
  <select name="status" aria-label="<?= e(t('Status filter')) ?>" onchange="this.form.submit()">
    <option value=""><?= e(t('All statuses')) ?></option>
    <?php foreach (TICKET_STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(t($s)) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-secondary btn-sm" type="submit"><?= e(t('Search')) ?></button>
  <?php if ($q !== '' || $status !== ''): ?><a class="btn-text" href="<?= e(url('my-tickets.php')) ?>"><?= e(t('Clear')) ?></a><?php endif; ?>
  <a class="btn btn-primary btn-sm push" href="<?= e(url('submit-ticket.php')) ?>"><?= e(t('Submit a ticket')) ?></a>
</form>

<div class="panel"><div class="panel-body">
  <?= render_ticket_table($list, ['showAssignee' => true, 'empty' => t('Nothing matches right now.')]) ?>
</div></div>
<?php require __DIR__ . '/includes/layout/footer.php';
