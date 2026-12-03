<?php
/** SILONG - notifications.php : in-app notifications for administrators. */
require_once __DIR__ . '/includes/bootstrap.php';
requirePermission('security.view');
$db  = getDB();
$uid = currentUser()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
    flash('success', 'All notifications marked as read.');
    redirect('notifications.php');
}
$stmt = $db->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 50');
$stmt->execute([$uid]);
$rows = $stmt->fetchAll();

$pageTitle = 'Notifications';
$activeNav = '';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h2>Notifications</h2>
  <form method="post"><?= csrfField() ?><button class="btn btn-light" type="submit">Mark all as read</button></form></div>
<div class="card">
  <?php if (!$rows): ?><div class="empty">No notifications.</div><?php else: ?>
  <ul class="list-plain">
    <?php foreach ($rows as $n): ?>
      <li><span><?= $n['is_read'] ? '' : '<span class="badge badge-danger">New</span> ' ?><strong><?= e($n['title']) ?></strong><br><small><?= e($n['message']) ?></small></span>
          <small><?= e(formatDateTime($n['created_at'])) ?></small></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p style="margin-top:1rem"><a href="<?= e(baseUrl('security/alerts.php')) ?>">Open Security Alerts &rarr;</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
