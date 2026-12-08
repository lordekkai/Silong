<?php
/** SILONG - security/LoginAttempts.php : every sign-in attempt (admin only). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('security.view');
$db = getDB();
$result = getStr('result'); $q = getStr('q');
$where = ['1=1']; $params = [];
if ($result === 'success') { $where[] = 'was_successful = 1'; } elseif ($result === 'failed') { $where[] = 'was_successful = 0'; }
if ($q !== '') { $where[] = '(username_attempted LIKE ? OR ip_address LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
$w = implode(' AND ', $where);
$cnt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE $w"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 20);
$stmt = $db->prepare("SELECT * FROM login_attempts WHERE $w ORDER BY attempted_at DESC, id DESC LIMIT 20 OFFSET $offset");
$stmt->execute($params); $rows = $stmt->fetchAll();

$pageTitle = 'Login Attempts'; $activeNav = 'attempts';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Login Attempts</h2><a class="btn btn-light" href="<?= e(baseUrl('dashboard.php')) ?>">Back to Dashboard</a></div>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Username or IP"></div>
    <div class="field"><label for="result">Result</label><select id="result" name="result" data-autosubmit><option value="">All</option>
      <option value="success" <?= $result === 'success' ? 'selected' : '' ?>>Successful</option><option value="failed" <?= $result === 'failed' ? 'selected' : '' ?>>Failed</option></select></div>
    <button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-light" href="LoginAttempts.php">Reset</a></form>
  <?php if (!$rows): ?><div class="empty">No attempts recorded.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>Username typed</th><th>IP address</th><th>Result</th><?php if (demoMode()): ?><th>Source</th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= e(formatDateTime($r['attempted_at'])) ?></td><td><?= e($r['username_attempted']) ?></td><td><?= e($r['ip_address']) ?></td>
      <td><?= $r['was_successful'] ? '<span class="badge badge-success">Success</span>' : '<span class="badge badge-danger">Failed</span>' ?></td>
      <?php if (demoMode()): ?><td><?= $r['is_demo'] ? '<span class="badge badge-neutral">Demo sample</span>' : 'Live' ?></td><?php endif; ?></tr>
  <?php endforeach; ?></tbody></table></div><?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
