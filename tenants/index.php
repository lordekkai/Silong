<?php
/** SILONG - tenants/index.php : search and filter tenants. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('tenants.view');
$db = getDB();

$q = getStr('q'); $roomId = toId($_GET['room'] ?? ''); $status = getStr('status');
$where = ['t.is_deleted = 0']; $params = [];
if ($q !== '') {
    $where[] = "(CONCAT_WS(' ', t.first_name, t.middle_name, t.last_name) LIKE ? OR t.tenant_code LIKE ? OR t.contact_number LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($roomId) { $where[] = 't.room_id = ?'; $params[] = $roomId; }
if (in_array($status, ['active', 'inactive', 'moved_out'], true)) { $where[] = 't.status = ?'; $params[] = $status; }
$w = implode(' AND ', $where);

$cnt = $db->prepare("SELECT COUNT(*) FROM tenants t WHERE $w"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 12);

$stmt = $db->prepare("SELECT t.*, r.room_number,
    (SELECT COALESCE(SUM(b.balance),0) FROM bills b WHERE b.tenant_id = t.id) AS balance
    FROM tenants t LEFT JOIN rooms r ON r.id = t.room_id WHERE $w ORDER BY t.last_name, t.first_name LIMIT 12 OFFSET $offset");
$stmt->execute($params);
$tenants = $stmt->fetchAll();
$roomList = $db->query('SELECT id, room_number FROM rooms ORDER BY room_number')->fetchAll();

$pageTitle = 'Tenants'; $activeNav = 'tenants';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Tenants</h2>
  <?php if (can('tenants.add')): ?><a class="btn btn-primary" href="<?= e(baseUrl('tenants/add.php')) ?>"><i class="fa-solid fa-user-plus"></i> Add Tenant</a><?php endif; ?></div>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, tenant ID or contact"></div>
    <div class="field"><label for="room">Room</label><select id="room" name="room" data-autosubmit><option value="">All rooms</option>
      <?php foreach ($roomList as $r): ?><option value="<?= (int)$r['id'] ?>" <?= $roomId === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['room_number']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Status</label><select id="status" name="status" data-autosubmit><option value="">All</option>
      <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'moved_out' => 'Moved Out'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-light" type="submit">Search</button><a class="btn btn-light" href="index.php">Reset</a>
  </form>
  <?php if (!$tenants): ?><div class="empty">No tenants found.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>ID</th><th>Tenant</th><th>Room</th><th>Contact</th><th class="num">Rent</th><th class="num">Balance</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($tenants as $t): ?>
      <tr><td><?= e($t['tenant_code']) ?></td>
        <td><strong><?= e($t['first_name'] . ' ' . $t['last_name']) ?></strong><br><small>Since <?= e(formatDate($t['move_in_date'])) ?></small></td>
        <td><?= e($t['room_number'] ?? '—') ?></td><td><?= e($t['contact_number']) ?></td>
        <td class="num"><?= e(peso($t['monthly_rent'])) ?></td><td class="num"><?= e(peso($t['balance'])) ?></td><td><?= statusBadge($t['status']) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-light btn-sm" href="<?= e(baseUrl('tenants/view.php?id=' . (int)$t['id'])) ?>">View</a>
          <?php if (can('tenants.edit')): ?><a class="btn btn-light btn-sm" href="<?= e(baseUrl('tenants/edit.php?id=' . (int)$t['id'])) ?>">Edit</a><?php endif; ?>
          <?php if (can('tenants.delete')): ?>
            <form method="post" action="<?= e(baseUrl('tenants/delete.php')) ?>" class="inline-form" data-confirm="Remove <?= e($t['first_name'] . ' ' . $t['last_name']) ?>? The tenant is deactivated and the payment history is kept.">
              <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-danger btn-sm" type="submit">Delete</button></form>
          <?php endif; ?></div></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
