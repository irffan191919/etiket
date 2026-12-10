<?php
/**
 * Notification inbox: full history, unread filter, mark-all-read, and the
 * "open" redirect that marks a single notification read before following its link.
 */
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];

// Follow a notification's link (from the bell or the list), marking it read.
if (get('open') !== '') {
    $st = db()->prepare('SELECT * FROM notifications WHERE id = ? AND user_id = ?');
    $st->execute([(int) get('open'), $uid]);
    if ($n = $st->fetch()) {
        mark_notifications_read($uid, (int) $n['id']);
        $link = (string) $n['link'];
        // Only follow relative in-app links.
        if ($link !== '' && !preg_match('#^[a-z]+:|^//#i', $link)) {
            redirect($link);
        }
    }
    redirect('notifications.php');
}

if (is_post()) {
    csrf_check();
    if (post('action') === 'mark_all_read') {
        mark_notifications_read($uid);
        flash('success', t('All notifications marked as read.'));
    }
    $back = post('back');
    // Return to the page the bell was opened from, if it is an in-app path.
    if ($back !== '' && str_starts_with($back, app_base() . '/') && !preg_match('#^[a-z]+:|^//#i', $back)) {
        header('Location: ' . $back);
        exit;
    }
    redirect('notifications.php');
}

$filter  = get('filter') === 'unread' ? 'unread' : 'all';
$page    = max(1, (int) get('page', '1'));
$perPage = 50;
$where   = 'user_id = ?' . ($filter === 'unread' ? ' AND read_at IS NULL' : '');
$total   = (int) db()->prepare("SELECT COUNT(*) FROM notifications WHERE $where")->execute([$uid]) ?: 0;
$st = db()->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
$st->execute([$uid]);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page  = min($page, $pages);
$st = db()->prepare("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC, id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$st->execute([$uid]);
$rows = $st->fetchAll();
$unread = unread_notification_count($uid);

$pageTitle = t('Notifications');
$activeNav = 'notifications';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head">
  <h1><?= e(t('Notifications')) ?><?php if ($unread): ?> <span class="badge badge-high"><?= e(tn($unread, ':n unread', ':n unread')) ?></span><?php endif; ?></h1>
  <p><?= e(t('Your notifications, newest first. Click one to open the related ticket.')) ?></p>
</div>

<div class="toolbar">
  <a class="btn btn-secondary btn-sm <?= $filter === 'all' ? 'is-on' : '' ?>" href="<?= e(url('notifications.php')) ?>"><?= e(t('All')) ?></a>
  <a class="btn btn-secondary btn-sm <?= $filter === 'unread' ? 'is-on' : '' ?>" href="<?= e(url('notifications.php', ['filter' => 'unread'])) ?>"><?= e(t('Unread only')) ?></a>
  <?php if ($unread): ?>
    <form method="post" action="<?= e(url('notifications.php')) ?>" class="push">
      <?= csrf_field() ?><input type="hidden" name="action" value="mark_all_read">
      <button type="submit" class="btn btn-primary btn-sm"><?= e(t('Mark all read')) ?></button>
    </form>
  <?php endif; ?>
</div>

<div class="panel"><div class="panel-body flush">
  <?php if (!$rows): ?>
    <div class="empty"><strong><?= e(t('No notifications yet.')) ?></strong><?= e($filter === 'unread' ? t('You are all caught up.') : t('Activity on your tickets will appear here.')) ?></div>
  <?php else: ?>
    <?php foreach ($rows as $n): ?>
      <a class="notif-item notif-row <?= $n['read_at'] ? '' : 'unread' ?>" href="<?= e(url('notifications.php', ['open' => $n['id']])) ?>">
        <div class="notif-text"><?= e(notification_text($n)) ?></div>
        <div class="notif-when"><?= e(fmt_datetime($n['created_at'])) ?> · <?= e(notification_when($n['created_at'])) ?><?= $n['read_at'] ? '' : ' · <strong>' . e(t('Unread')) . '</strong>' ?></div>
      </a>
    <?php endforeach; ?>
  <?php endif; ?>
</div></div>

<?php if ($pages > 1): ?>
<div class="toolbar">
  <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('notifications.php', ['filter' => $filter, 'page' => $page - 1])) ?>"><?= e(t('Newer')) ?></a><?php endif; ?>
  <span class="muted" style="font-size:13px;"><?= e(t('Page :page of :pages', ['page' => $page, 'pages' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('notifications.php', ['filter' => $filter, 'page' => $page + 1])) ?>"><?= e(t('Older')) ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout/footer.php';
