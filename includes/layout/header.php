<?php
/**
 * App shell: sidebar + top bar. Requires a signed-in user.
 * Pages set: $pageTitle (string, already translated), $activeNav (string key).
 */
$user      = $user ?? require_login();
$activeNav = $activeNav ?? '';
$isSuper   = is_super($user);
$isAdminUp = $isSuper || $user['role'] === 'admin';
sync_time_based_notifications($user);
mail_flush_queue();
$notifs      = recent_notifications((int) $user['id'], 8);
$unreadCount = unread_notification_count((int) $user['id']);

$ICON = [
    'dashboard'     => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><rect x="3.5" y="3.5" width="7" height="7" rx="1.2" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.2" stroke="currentColor" stroke-width="1.7"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.2" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.2" stroke="currentColor" stroke-width="1.7"/></svg>',
    'submit'        => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.7"/><path d="M12 8.5V15.5M8.5 12H15.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    'tickets'       => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M4 6h16v12H4z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M8 10h8M8 14h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    'profile'       => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8.5" r="3.2" stroke="currentColor" stroke-width="1.7"/><path d="M4.5 20c1.4-3.6 4.4-5.5 7.5-5.5s6.1 1.9 7.5 5.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    'manageTikets' => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M8 4h8v3H8z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M6 7h12v13H6z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 13l2 2 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    'manageUsers'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><circle cx="9" cy="8.5" r="2.7" stroke="currentColor" stroke-width="1.7"/><path d="M3.5 19c1-2.9 3-4.4 5.5-4.4s4.5 1.5 5.5 4.4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><circle cx="17" cy="9" r="2" stroke="currentColor" stroke-width="1.7"/><path d="M15.5 14.7c2.1.2 3.6 1.5 4.4 3.8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    'rules'         => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M4 7h10M4 12h16M4 17h7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M17 5l3 2-3 2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    'settings'      => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.7"/><path d="M12 3.5v2.3M12 18.2v2.3M20.5 12h-2.3M5.8 12H3.5M17.7 6.3l-1.6 1.6M7.9 16.1l-1.6 1.6M17.7 17.7l-1.6-1.6M7.9 7.9L6.3 6.3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    'manageAdmins'  => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M12 3.5l7 2.6v5.4c0 4.4-2.9 7.7-7 8.9-4.1-1.2-7-4.5-7-8.9V6.1l7-2.6z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9.3 12l1.9 1.9 3.5-3.9" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    'reports'       => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M4 20V4M4 20h16" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><rect x="7" y="11" width="3" height="6" rx=".6" stroke="currentColor" stroke-width="1.6"/><rect x="12" y="7" width="3" height="10" rx=".6" stroke="currentColor" stroke-width="1.6"/><rect x="17" y="13" width="3" height="4" rx=".6" stroke="currentColor" stroke-width="1.6"/></svg>',
    'audit'         => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none"><circle cx="10.5" cy="10.5" r="6" stroke="currentColor" stroke-width="1.7"/><path d="M15 15l4.5 4.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
];

/** A menu entry with sub-pages: hover (or the active page) opens them; the parent links to the first one. */
$navGroup = function (string $key, string $icon, string $label, array $subs, bool $gold = false) use ($activeNav, $ICON): string {
    $open = in_array($activeNav, array_column($subs, 0), true);
    $g = $gold ? ' gold-active' : '';
    $h = '<div class="nav-group' . ($open ? ' open' : '') . '"><a class="nav-item' . $g . ($open ? ' active' : '') . '" href="' . e(url($subs[0][2])) . '" aria-haspopup="true">' . $ICON[$icon] . '<span>' . e($label) . '</span>'
       . '<span class="nav-caret" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span></a><div class="nav-sub">';
    foreach ($subs as [$k, $lbl, $href]) {
        $h .= '<a class="nav-item nav-subitem' . $g . ($activeNav === $k ? ' active' : '') . '" href="' . e(url($href)) . '"><span>' . e($lbl) . '</span></a>';
    }
    return $h . '</div></div>';
};
$reportsMenu = fn(): string => $navGroup('reports', 'reports', t('Reports'), [['reports', t('Ticket report'), 'reports.php'], ['reports-vendor', t('Vendor report'), 'reports-vendor.php']]);
$navItem = function (string $key, string $icon, string $label, string $href, bool $gold = false) use ($activeNav, $ICON): string {
    $cls = 'nav-item' . ($activeNav === $key ? ' active' : '') . ($gold ? ' gold-active' : '');
    return '<a class="' . $cls . '" href="' . e(url($href)) . '">' . $ICON[$icon] . '<span>' . e($label) . '</span></a>';
};

require __DIR__ . '/head.php';
?>
<body class="role-<?= e($user['role']) ?>">
<div id="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-top">
      <div class="mark"><svg width="15" height="15" viewBox="0 0 24 24" fill="none"><path d="M4 21V10L12 4L20 10V21" stroke="#fff" stroke-width="1.9" stroke-linejoin="round"/><path d="M9 21V14H15V21" stroke="#fff" stroke-width="1.9" stroke-linejoin="round"/></svg></div>
      <div><div class="name"><?= e($appName) ?></div><div class="sub"><?= e(t('IT Service Management')) ?></div></div>
    </div>
    <nav class="nav-section">
      <?= $navItem('dashboard', 'dashboard', t('Dashboard'), 'dashboard.php') ?>
      <?php if ($user['role'] === 'user'): ?>
        <?= $navItem('submit', 'submit', t('Submit ticket'), 'submit-ticket.php') ?>
        <?= $navItem('tickets', 'tickets', t('My tickets'), 'my-tickets.php') ?>
      <?php elseif ($user['role'] === 'pic'): ?>
        <?= $navItem('queue', 'manageTikets', t('My queue'), 'my-queue.php') ?>
        <?= $navItem('submit', 'submit', t('Submit ticket'), 'submit-ticket.php') ?>
        <?= $navItem('tickets', 'tickets', t('My tickets'), 'my-tickets.php') ?>
      <?php elseif ($user['role'] === 'ketua_unit'): ?>
        <?= $navItem('unit-queue', 'manageTikets', t('Your unit'), 'unit-queue.php') ?>
        <?= $isSuper ? $reportsMenu() : $navItem('reports', 'reports', t('Reports'), 'reports.php') ?>
      <?php elseif ($user['role'] === 'vendor'): ?>
        <?= $navItem('vendor-tickets', 'manageTikets', t('Our tickets'), 'vendor-tickets.php') ?>
        <?= $navItem('reports-vendor', 'reports', t('Vendor report'), 'reports-vendor.php') ?>
      <?php endif; ?>
    </nav>
    <?php if ($isSuper): ?>
      <div class="nav-divider"></div>
      <nav class="nav-section">
        <div class="nav-section-label"><span><?= e(t("Admin's desk")) ?></span></div>
        <?= $navItem('admin-view', 'dashboard', t('View as Admin'), 'dashboard.php?view=admin') ?>
      </nav>
    <?php endif; ?>
    <?php if ($user['role'] === 'ketua_unit' && !$isSuper && unit_head_ops_enabled()): ?>
      <div class="nav-divider"></div>
      <nav class="nav-section">
        <div class="nav-section-label"><span><?= e(t('Operational settings')) ?></span><span class="sw-pill"><?= e(t('Delegated')) ?></span></div>
        <?= $navItem('settings', 'settings', t('Operational settings'), 'settings.php') ?>
        <?= $navGroup('accounts', 'manageUsers', t('Accounts'), [['manage-pics', 'PIC', 'manage-pics.php'], ['manage-vendor-users', t('Vendors'), 'manage-vendor-users.php']]) ?>
      </nav>
    <?php endif; ?>
    <?php if ($isAdminUp): ?>
      <div class="nav-divider"></div>
      <nav class="nav-section">
        <div class="nav-section-label"><?= e(is_central_helpdesk() ? t('Helpdesk tools') : t('Department tools')) ?></div>
        <?= $navItem('manage-tickets', 'manageTikets', t('Manage tickets'), 'manage-tickets.php') ?>
        <?= $navItem('manage-users', 'manageUsers', t('Manage users'), 'manage-users.php') ?>
        <?php if ($user['role'] !== 'ketua_unit'): ?><?= $reportsMenu() ?><?php endif; ?>   <?php // an acting Ketua Bahagian already has Laporan in their own menu ?>
      </nav>
    <?php endif; ?>
    <?php if ($isSuper): ?>
      <nav class="nav-section nav-system">
        <div class="gold-rule"></div>
        <div class="nav-section-label"><span><?= e(t('System administration')) ?></span></div>
        <?= $navItem('settings', 'settings', t('System settings'), 'settings.php', true) ?>
        <?= $navGroup('accounts', 'manageUsers', t('Accounts'), [['manage-admins', t('Admin'), 'manage-admins.php'], ['manage-unit-heads', t('Ketua Unit'), 'manage-unit-heads.php'], ['manage-pics', 'PIC', 'manage-pics.php'], ['manage-vendor-users', t('Vendors'), 'manage-vendor-users.php']], true) ?>
        <?= $navItem('audit-log', 'audit', t('Audit log'), 'audit-log.php', true) ?>
      </nav>
    <?php endif; ?>
    <div class="sidebar-bottom">
      <a class="who<?= $activeNav === 'profile' ? ' active' : '' ?>" href="<?= e(url('profile.php')) ?>" title="<?= e(t('View and update your account details.')) ?>" aria-current="<?= $activeNav === 'profile' ? 'page' : 'false' ?>">
        <div class="avatar"><?= e(initials($user['name'])) ?></div>
        <div class="who-text">
          <div class="n"><?= e($user['name']) ?></div>
          <div class="r"><?= e(role_label($user['role'])) ?><?= $user['role'] === 'ketua_unit' && !empty($user['acting_head']) ? ' · ' . e(t('Acting Ketua Bahagian')) : '' ?> · <?= e($user['department_name']) ?></div>
        </div>
        <span class="who-hint"><?= $ICON['profile'] ?></span>
      </a>
      <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="logout-btn" type="submit"><?= e(t('Sign out')) ?></button></form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <h2><?= e($pageTitle ?? t('Dashboard')) ?></h2>
      <div class="topbar-right">
        <div class="meta"><?= e($user['department_name']) ?> · <?= e(fmt_long_date()) ?></div>
        <div class="gsearch-wrap">
          <input type="search" id="global-search" placeholder="<?= e($isAdminUp ? t('Search tickets, people...') : t('Search tickets...')) ?>" autocomplete="off" aria-label="<?= e(t('Global search')) ?>">
          <div id="global-search-results" class="dropdown" hidden data-l10n-tickets="<?= e(t('Tickets')) ?>" data-l10n-people="<?= e(t('People')) ?>" data-l10n-none="<?= e(t('No matches found.')) ?>" data-l10n-error="<?= e(t('Search is unavailable right now.')) ?>"></div>
        </div>
        <?= render_lang_switch() ?>
        <div class="notif-wrap">
          <button id="notif-bell" type="button" aria-label="<?= e(t('Notifications')) ?>" aria-haspopup="true">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M6 9a6 6 0 0112 0v5l1.7 2.5H4.3L6 14V9z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M10 19.5a2 2 0 004 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            <?php if ($unreadCount): ?><span id="notif-count"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span><?php endif; ?>
          </button>
          <div id="notif-panel" class="dropdown" hidden>
            <div class="dropdown-title notif-head">
              <span><?= e(t('Notifications')) ?></span>
              <?php if ($unreadCount): ?>
                <form method="post" action="<?= e(url('notifications.php')) ?>" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="mark_all_read"><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                  <button type="submit" class="btn-text"><?= e(t('Mark all read')) ?></button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (!$notifs): ?>
              <div class="dropdown-empty"><?= e(t('No notifications yet.')) ?></div>
            <?php else: ?>
              <?php foreach ($notifs as $n): ?>
                <a class="notif-item <?= $n['read_at'] ? '' : 'unread' ?>" href="<?= e(url('notifications.php', ['open' => $n['id']])) ?>">
                  <div class="notif-text"><?= e(notification_text($n)) ?></div>
                  <div class="notif-when"><?= e(notification_when($n['created_at'])) ?></div>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
            <a class="notif-all" href="<?= e(url('notifications.php')) ?>"><?= e(t('View all notifications')) ?></a>
          </div>
        </div>
      </div>
    </header>

    <main class="content">
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
