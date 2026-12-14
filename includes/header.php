<?php




$hLoggedIn = isLoggedIn();
$hUser    = currentUser();
$hUnread   = 0;
$hNotifications = [];
$hSystemName = setting('system_name', 'SILONG');
if ($hLoggedIn && ($hUser['role'] ?? '') === 'admin') {
    $hUnreadStmt = getDB()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $hUnreadStmt->execute([$hUser['id']]);
    $hUnread = (int)$hUnreadStmt->fetchColumn();
    $hNotificationsStmt = getDB()->prepare('SELECT title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 5');
    $hNotificationsStmt->execute([$hUser['id']]);
    $hNotifications = $hNotificationsStmt->fetchAll();
}
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($pageTitle ?? 'SILONG') . ' – ' . $hSystemName) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css?v=2')) ?>">
  <?php if (!empty($needCharts) || !empty($needStats)): ?><link rel="stylesheet" href="<?= e(baseUrl('assets/css/dashboard.css')) ?>"><?php endif; ?>
</head>
<body class="<?= $hLoggedIn ? 'app' : 'plain' ?>">
<?php if ($hLoggedIn): ?>
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="main">
  <header class="topbar">
    <button class="icon-btn menu-toggle" id="menuToggle" type="button" aria-label="Toggle menu"><i class="fa-solid fa-bars"></i></button>
    <h1 class="topbar-title"><?= e($pageTitle ?? '') ?></h1>
    <div class="topbar-right">
      <?php if (demoMode()): ?><span class="badge badge-warning demo-pill">DEMO MODE</span><?php endif; ?>
      <?php if (($hUser['role'] ?? '') === 'admin'): ?>
        <div class="notification-wrap" id="notificationWrap">
          <button class="icon-btn bell" id="notificationToggle" type="button" title="Notifications" aria-label="Notifications" aria-controls="notificationDropdown" aria-expanded="false">
            <i class="fa-solid fa-bell" aria-hidden="true"></i><?php if ($hUnread > 0): ?><span class="bell-count"><?= $hUnread ?></span><?php endif; ?>
          </button>
          <section class="notification-dropdown" id="notificationDropdown" aria-label="Recent notifications" hidden>
            <div class="notification-dropdown-head"><strong>Notifications</strong><span><?= $hUnread ?> unread</span></div>
            <?php if (!$hNotifications): ?><p class="notification-empty">No notifications.</p><?php else: ?>
              <ul class="notification-list">
                <?php foreach ($hNotifications as $notification): ?>
                  <li class="notification-item <?= $notification['is_read'] ? '' : 'is-unread' ?>">
                    <strong><?= e($notification['title']) ?></strong>
                    <p><?= e($notification['message']) ?></p>
                    <time><?= e(formatDateTime($notification['created_at'])) ?></time>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <a class="notification-all" href="<?= e(baseUrl('notifications.php')) ?>">View all notifications</a>
          </section>
        </div>
      <?php endif; ?>
      <div class="user-chip">
        <div class="avatar"><?= e(strtoupper(substr($hUser['full_name'] ?? 'U', 0, 1))) ?></div>
        <div class="user-meta">
          <strong><?= e($hUser['full_name'] ?? '') ?></strong>
          <small><?= e(ucfirst($hUser['role'] ?? '')) ?> · <a href="<?= e(baseUrl('ChangePassword.php')) ?>">Change password</a></small>
        </div>
      </div>
    </div>
  </header>
  <main class="content">
<?php else: ?>
<main class="content-plain">
<?php endif; ?>
