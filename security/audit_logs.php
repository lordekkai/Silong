<?php
/** SILONG - security/audit_logs.php : read-only audit trail with filters (admin only). No edit or delete exists. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('audit.view');
$db = getDB();

$userId = toId($_GET['user'] ?? ''); $action = getStr('action'); $module = getStr('module'); $q = getStr('q');
$from = getStr('from'); $to = getStr('to');
if (!isValidDate($from)) { $from = ''; }
if (!isValidDate($to))   { $to = ''; }
$where = ['1=1']; $params = [];
if ($userId) { $where[] = 'a.user_id = ?'; $params[] = $userId; }
if ($action !== '') { $where[] = 'a.action = ?'; $params[] = $action; }
if ($module !== '') { $where[] = 'a.module = ?'; $params[] = $module; }
if ($q !== '')      { $where[] = '(a.description LIKE ? OR a.ip_address LIKE ? OR a.username_snapshot LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if ($from !== '')   { $where[] = 'DATE(a.created_at) >= ?'; $params[] = $from; }
if ($to !== '')     { $where[] = 'DATE(a.created_at) <= ?'; $params[] = $to; }
$w = implode(' AND ', $where);

$cnt = $db->prepare("SELECT COUNT(*) FROM audit_logs a WHERE $w"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 20);
$stmt = $db->prepare("SELECT a.* FROM audit_logs a WHERE $w ORDER BY a.created_at DESC, a.id DESC LIMIT 20 OFFSET $offset");
$stmt->execute($params); $logs = $stmt->fetchAll();

$users = $db->query('SELECT id, username FROM users ORDER BY username')->fetchAll();
$actions = $db->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$modules = $db->query('SELECT DISTINCT module FROM audit_logs ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Audit Logs'; $activeNav = 'audit';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Audit Logs</h2><span class="muted">Read-only: entries cannot be edited or deleted here.</span></div>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Description, IP or username"></div>
    <div class="field"><label for="user">User</label><select id="user" name="user"><option value="">All</option>
      <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $userId === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="action">Action</label><select id="action" name="action"><option value="">All</option>
      <?php foreach ($actions as $a): ?><option <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="module">Module</label><select id="module" name="module"><option value="">All</option>
      <?php foreach ($modules as $m): ?><option <?= $module === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-light" href="audit_logs.php">Reset</a>
  </form>
  <?php if (!$logs): ?><div class="empty">No audit entries match.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>User</th><th>Action</th><th>Module</th><th>Description</th><th>IP address</th></tr></thead><tbody>
  <?php foreach ($logs as $l): ?>
    <tr><td><?= e(formatDateTime($l['created_at'])) ?></td><td><?= e($l['username_snapshot'] ?? 'guest') ?></td><td><strong><?= e($l['action']) ?></strong></td>
      <td><?= e($l['module']) ?></td><td><?= e($l['description']) ?></td><td><?= e($l['ip_address']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
