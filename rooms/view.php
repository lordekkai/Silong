<?php
/** SILONG - rooms/view.php : room details and current occupants. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('rooms.view');
$db = getDB();
$id = toId($_GET['id'] ?? '');
if (!$id) { invalidRequest('Room id is missing or not a number'); }
$stmt = $db->prepare('SELECT * FROM rooms WHERE id = ?'); $stmt->execute([$id]);
$room = $stmt->fetch();
if (!$room) { showErrorPage(404, 'Room not found', 'That room does not exist.'); }

$occ = $db->prepare("SELECT id, tenant_code, first_name, last_name, contact_number, move_in_date, monthly_rent
                     FROM tenants WHERE room_id = ? AND status='active' AND is_deleted=0 ORDER BY last_name");
$occ->execute([$id]);
$occupants = $occ->fetchAll();

$pageTitle = 'Room ' . $room['room_number']; $activeNav = 'rooms';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Room <?= e($room['room_number']) ?></h2>
  <div class="actions"><?php if (can('rooms.edit')): ?><a class="btn btn-primary" href="<?= e(baseUrl('rooms/edit.php?id=' . $id)) ?>">Edit</a><?php endif; ?>
  <a class="btn btn-light" href="<?= e(baseUrl('rooms/index.php')) ?>">Back</a></div></div>
<div class="card"><div class="kv">
  <div><span>Type</span><strong><?= e($room['room_type']) ?></strong></div>
  <div><span>Monthly rate</span><strong><?= e(peso($room['monthly_rate'])) ?></strong></div>
  <div><span>Occupancy</span><strong><?= count($occupants) ?> of <?= (int)$room['capacity'] ?></strong></div>
  <div><span>Status</span><strong><?= statusBadge($room['status']) ?></strong></div>
  <div style="grid-column:1/-1"><span>Description</span><strong><?= e($room['description'] ?: '—') ?></strong></div></div></div>
<div class="card"><h3>Current occupants</h3>
  <?php if (!$occupants): ?><div class="empty">Nobody is staying in this room.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Tenant</th><th>Contact</th><th>Move-in</th><th class="num">Rent</th></tr></thead><tbody>
  <?php foreach ($occupants as $t): ?>
    <tr><td><?= e($t['tenant_code']) ?></td><td><?= can('tenants.view') ? '<a href="' . e(baseUrl('tenants/view.php?id=' . (int)$t['id'])) . '">' . e($t['first_name'] . ' ' . $t['last_name']) . '</a>' : e($t['first_name'] . ' ' . $t['last_name']) ?></td>
      <td><?= e($t['contact_number']) ?></td><td><?= e(formatDate($t['move_in_date'])) ?></td><td class="num"><?= e(peso($t['monthly_rent'])) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
