<?php
/** SILONG - security/alerts.php : intrusion alerts; admins review or resolve them (audited). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('alerts.manage');
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $id = toId($_POST['id'] ?? ''); $do = postStr('do');
    if (!$id || !in_array($do, ['reviewed', 'resolved'], true)) { invalidRequest('Invalid alert action'); }
    $s = $db->prepare('SELECT alert_type, status FROM security_alerts WHERE id = ?'); $s->execute([$id]);
    $a = $s->fetch();
    if ($a) {
        $db->prepare('UPDATE security_alerts SET status = ?, resolved_by = ?, resolved_at = NOW() WHERE id = ?')->execute([$do, currentUser()['id'], $id]);
        logAudit($do === 'resolved' ? 'Security Alert Resolved' : 'Security Alert Reviewed', 'Security', "Alert #$id ({$a['alert_type']}) marked $do");
        flash('success', "Alert #$id marked as $do.");
    }
    redirect('security/alerts.php?' . http_build_query(array_filter(['status' => getStr('status')])));
}

$status = getStr('status'); $severity = getStr('severity');
$where = ['1=1']; $params = [];
if (in_array($status, ['open', 'reviewed', 'resolved'], true)) { $where[] = 'a.status = ?'; $params[] = $status; }
if (in_array($severity, ['low', 'medium', 'high', 'critical'], true)) { $where[] = 'a.severity = ?'; $params[] = $severity; }
$w = implode(' AND ', $where);
$cnt = $db->prepare("SELECT COUNT(*) FROM security_alerts a WHERE $w"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 15);
$stmt = $db->prepare("SELECT a.*, u.username AS related, r.username AS resolver FROM security_alerts a
    LEFT JOIN users u ON u.id = a.related_user_id LEFT JOIN users r ON r.id = a.resolved_by
    WHERE $w ORDER BY (a.status='open') DESC, a.detected_at DESC, a.id DESC LIMIT 15 OFFSET $offset");
$stmt->execute($params); $alerts = $stmt->fetchAll();

$pageTitle = 'Security Alerts'; $activeNav = 'alerts';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Security Alerts</h2><a class="btn btn-light" href="<?= e(baseUrl('dashboard.php')) ?>">Back to Dashboard</a></div>
<div class="card">
  <p class="muted">Alerts only warn you. SILONG never bans a user automatically: unlocking accounts is your decision (User Management).</p>
  <form class="filters" method="get">
    <div class="field"><label for="status">Status</label><select id="status" name="status" data-autosubmit><option value="">All</option>
      <?php foreach (['open', 'reviewed', 'resolved'] as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="severity">Severity</label><select id="severity" name="severity" data-autosubmit><option value="">All</option>
      <?php foreach (['low', 'medium', 'high', 'critical'] as $s): ?><option value="<?= e($s) ?>" <?= $severity === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select></div>
    <a class="btn btn-light" href="alerts.php">Reset</a></form>
  <?php if (!$alerts): ?><div class="empty">No alerts.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Detected</th><th>Alert</th><th>Severity</th><th>Details</th><th>User / IP</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($alerts as $a): ?>
    <tr><td><?= e(formatDateTime($a['detected_at'])) ?></td><td><strong><?= e($a['alert_type']) ?></strong><?= ($a['is_demo'] && demoMode()) ? '<br><span class="badge badge-neutral">Demo sample</span>' : '' ?></td>
      <td><?= statusBadge($a['severity']) ?></td><td><?= e($a['description']) ?></td><td><?= e($a['related'] ?? '—') ?><br><small><?= e($a['ip_address']) ?></small></td>
      <td><?= statusBadge($a['status']) ?><?= $a['resolver'] ? '<br><small>by ' . e($a['resolver']) . '</small>' : '' ?></td>
      <td><?php if ($a['status'] !== 'resolved'): ?><div class="row-actions">
        <?php if ($a['status'] === 'open'): ?><form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="do" value="reviewed"><button class="btn btn-light btn-sm" type="submit">Mark reviewed</button></form><?php endif; ?>
        <form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="do" value="resolved"><button class="btn btn-success btn-sm" type="submit">Resolve</button></form></div><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
