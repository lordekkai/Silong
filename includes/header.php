<?php
/**
 * SILONG - includes/header.php
 * Opens the page layout. Set $pageTitle and $activeNav before including.
 */
$hLoggedIn = isLoggedIn();
$hUser    = currentUser();
$hUnread   = 0;
$hSystemName = setting('system_name', 'SILONG');
if ($hLoggedIn && ($hUser['role'] ?? '') === 'admin') {
    $hUnreadStmt = getDB()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $hUnreadStmt->execute([$hUser['id']]);
    $hUnread = (int)$hUnreadStmt->fetchColumn();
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
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>">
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
        <a class="icon-btn bell" href="<?= e(baseUrl('notifications.php')) ?>" title="Notifications">
          <i class="fa-solid fa-bell"></i><?php if ($hUnread > 0): ?><span class="bell-count"><?= $hUnread ?></span><?php endif; ?>
        </a>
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
