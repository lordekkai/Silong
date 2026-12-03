<?php
/** SILONG - rooms/index.php : list, search and filter rooms. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('rooms.view');
$db = getDB();

$q = getStr('q'); $type = getStr('type'); $status = getStr('status');
$where = ['1=1']; $params = [];
if ($q !== '')      { $where[] = '(r.room_number LIKE ? OR r.description LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if (in_array($type, ['Single', 'Double', 'Shared', 'Other'], true)) { $where[] = 'r.room_type = ?'; $params[] = $type; }
if (in_array($status, ['available', 'occupied', 'full', 'maintenance'], true))        { $where[] = 'r.status = ?'; $params[] = $status; }
$w = implode(' AND ', $where);

$cnt = $db->prepare("SELECT COUNT(*) FROM rooms r WHERE $w"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 15);

$sql = "SELECT r.*, (SELECT COUNT(*) FROM tenants t WHERE t.room_id = r.id AND t.status='active' AND t.is_deleted=0) AS occupants
        FROM rooms r WHERE $w ORDER BY r.room_number LIMIT 15 OFFSET $offset";
$stmt = $db->prepare($sql); $stmt->execute($params);
$rooms = $stmt->fetchAll();

$pageTitle = 'Rooms'; $activeNav = 'rooms';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Rooms</h2>
  <?php if (can('rooms.add')): ?><a class="btn btn-primary" href="<?= e(baseUrl('rooms/add.php')) ?>"><i class="fa-solid fa-plus"></i> Add Room</a><?php endif; ?></div>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Room number or description"></div>
    <div class="field"><label for="type">Room type</label><select id="type" name="type" data-autosubmit>
      <option value="">All types</option><?php foreach (['Single','Double','Shared','Other'] as $t): ?><option <?= $type === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Availability</label><select id="status" name="status" data-autosubmit>
      <option value="">All</option><?php foreach (['available','occupied','full','maintenance'] as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-light" type="submit">Search</button>
    <a class="btn btn-light" href="index.php">Reset</a>
  </form>
  <?php if (!$rooms): ?><div class="empty">No rooms found.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Room</th><th>Type</th><th class="num">Rate / month</th><th>Occupancy</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($rooms as $r): ?>
      <tr><td><strong><?= e($r['room_number']) ?></strong><br><small><?= e($r['description']) ?></small></td>
        <td><?= e($r['room_type']) ?></td><td class="num"><?= e(peso($r['monthly_rate'])) ?></td>
        <td><?= (int)$r['occupants'] ?> / <?= (int)$r['capacity'] ?></td><td><?= statusBadge($r['status']) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-light btn-sm" href="<?= e(baseUrl('rooms/view.php?id=' . (int)$r['id'])) ?>">View</a>
          <?php if (can('rooms.edit')): ?><a class="btn btn-light btn-sm" href="<?= e(baseUrl('rooms/edit.php?id=' . (int)$r['id'])) ?>">Edit</a><?php endif; ?>
          <?php if (can('rooms.delete')): ?>
            <form method="post" action="<?= e(baseUrl('rooms/delete.php')) ?>" class="inline-form" data-confirm="Delete room <?= e($r['room_number']) ?>? This cannot be undone.">
              <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-danger btn-sm" type="submit">Delete</button></form>
          <?php endif; ?></div></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
