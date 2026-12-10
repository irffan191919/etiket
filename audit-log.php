<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('superadmin');

$q = get('q');
$where = '1 = 1';
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where = '(user_name LIKE ? OR action LIKE ? OR target LIKE ? OR department_name LIKE ?)';
    $params = [$like, $like, $like, $like];
}
$st = db()->prepare('SELECT * FROM audit_log WHERE ' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 500');
$st->execute($params);
$rows = $st->fetchAll();

$pageTitle = t('Audit log');
$activeNav = 'audit-log';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('Audit log')) ?><span class="badge-gold-header"><?= e(t('System-wide')) ?></span></h1><p><?= e(t('A record of who did what, and when, across :app.', ['app' => $appName])) ?></p></div>

<form class="toolbar" method="get" action="<?= e(url('audit-log.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search by user, action, target, or department')) ?>" aria-label="<?= e(t('Search audit log')) ?>">
  <button class="btn btn-secondary btn-sm" type="submit"><?= e(t('Search')) ?></button>
  <?php if ($q !== ''): ?><a class="btn-text" href="<?= e(url('audit-log.php')) ?>"><?= e(t('Clear')) ?></a><?php endif; ?>
  <a class="btn btn-secondary btn-sm push" href="<?= e(url('export.php', ['type' => 'audit', 'q' => $q])) ?>"><?= e(t('Export CSV')) ?></a>
</form>

<div class="panel gold-edge"><div class="panel-body">
  <?php if (!$rows): ?>
    <div class="empty"><strong><?= e(t('No matching entries')) ?></strong><?= e(t('Try a different search term.')) ?></div>
  <?php else: ?>
    <table class="dtable">
      <thead><tr><th><?= e(t('Timestamp')) ?></th><th><?= e(t('User')) ?></th><th><?= e(t('Action')) ?></th><th><?= e(t('Target')) ?></th><th><?= e(t('Department')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="tnum"><?= e(fmt_datetime($r['created_at'])) ?></td>
          <td><?= e($r['user_name']) ?></td>
          <td><?= e($r['action']) ?></td>
          <td><?= e($r['target']) ?></td>
          <td><?= e($r['department_name'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div></div>
<p class="muted" style="font-size:12.5px;"><?= e(t('Audit entries are recorded in English as the system of record.')) ?><?= count($rows) === 500 ? ' ' . e(t('Showing the 500 most recent entries. Use search or CSV export for older records.')) : '' ?></p>
<?php require __DIR__ . '/includes/layout/footer.php';
