<?php
/** SILONG - security/backup.php : create, download and restore backups (admin only). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('backup.manage');
require_once __DIR__ . '/../includes/backup_lib.php';
$db = getDB();
$me = currentUser();
syncBackupRecords();

// ---- download (GET, admin only; the file lives outside the web root and is streamed by PHP) ----
if (isset($_GET['download'])) {
    $id = toId($_GET['download']);
    $s = $db->prepare("SELECT file_name FROM backups WHERE id = ? AND status = 'completed'"); $s->execute([$id]);
    $name = $s->fetchColumn();
    $path = $name ? backupPath($name) : null;
    if (!$path) { flash('danger', 'That backup file is not available.'); redirect('security/backup.php'); }
    logAudit('Backup Downloaded', 'Backup', "Downloaded $name");
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postStr('action');
    if ($action === 'create') {
        $r = createBackup('manual', $me['id']);
        if ($r['ok']) {
            logAudit('Backup Created', 'Backup', 'Created ' . $r['file'] . ' (' . humanSize($r['size']) . ')');
            flash('success', 'Backup created: ' . $r['file'] . ' (' . humanSize($r['size']) . ').');
        } else {
            logAudit('Backup Failed', 'Backup', 'A backup could not be created');
            flash('danger', $r['error']);
        }
    } elseif ($action === 'restore') {
        $id = toId($_POST['id'] ?? '');
        $pw = (string)($_POST['admin_password'] ?? '');
        $s = $db->prepare("SELECT file_name FROM backups WHERE id = ? AND status = 'completed'"); $s->execute([$id]);
        $name = $s->fetchColumn();
        $path = $name ? backupPath($name) : null;
        $h = $db->prepare('SELECT password_hash FROM users WHERE id = ?'); $h->execute([$me['id']]);
        if (postStr('confirm') !== '1') {
            flash('danger', 'Please tick the confirmation box before restoring.');
        } elseif (!$path) {
            flash('danger', 'That backup file is not available.');
        } elseif (!password_verify($pw, (string)$h->fetchColumn())) {
            logAudit('Database Restore Failed', 'Backup', "Restore of $name refused: wrong administrator password");
            createAlert('Restore Password Failure', 'medium', 'A database restore was attempted with a wrong administrator password', $me['id'], 15);
            flash('danger', 'Your administrator password is incorrect. Nothing was restored.');
        } else {
            $r = restoreBackup($path, $me['id']);
            if ($r['ok']) {
                logAudit('Database Restored', 'Backup', "Restored $name (automatic safety backup: {$r['pre']})");
                flash('success', "Database restored from $name. A safety copy was saved as {$r['pre']}.");
            } else {
                logAudit('Database Restore Failed', 'Backup', "Restore of $name failed: " . $r['error']);
                flash('danger', $r['error']);
            }
        }
    } else {
        invalidRequest('Unknown backup action');
    }
    redirect('security/backup.php');
}

$backups = $db->query('SELECT b.*, u.username FROM backups b LEFT JOIN users u ON u.id = b.created_by ORDER BY b.created_at DESC, b.id DESC')->fetchAll();
$pageTitle = 'Backup & Restore'; $activeNav = 'backup';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Backup &amp; Restore</h2>
  <form method="post"><?= csrfField() ?><input type="hidden" name="action" value="create"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-database"></i> Create Backup Now</button></form></div>

<div class="alert alert-info">Backups are stored <strong><?= backupOutsideWebRoot() ? 'outside the web folder' : 'in a protected folder' ?></strong> and cannot be opened from the browser.
  They are signed, so an edited file is refused. Restoring needs your administrator password, makes an automatic safety backup first, and never rewinds the audit log or security alerts.</div>

<div class="card"><h3>Available backups</h3>
  <?php if (!$backups): ?><div class="empty">No backups yet.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>File</th><th>Type</th><th>Created</th><th>By</th><th class="num">Size</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($backups as $b): $real = $b['status'] === 'completed' && backupPath($b['file_name']); ?>
    <tr><td class="mono"><?= e($b['file_name']) ?></td><td><?= $b['backup_type'] === 'pre_restore' ? 'Pre-restore (automatic)' : 'Manual' ?></td>
      <td><?= e(formatDateTime($b['created_at'])) ?></td><td><?= e($b['username'] ?? '—') ?></td>
      <td class="num"><?= $b['status'] === 'sample' ? '—' : e(humanSize((int)$b['file_size'])) ?></td>
      <td><?= statusBadge($b['status'] === 'completed' && !$real ? 'failed' : $b['status']) ?><?= $b['status'] === 'sample' ? '<br><small>Demo row, no file</small>' : ($b['status'] === 'completed' && !$real ? '<br><small>File missing</small>' : '') ?></td>
      <td><?php if ($real): ?><div class="row-actions">
        <a class="btn btn-light btn-sm" href="?download=<?= (int)$b['id'] ?>">Download</a>
        <button class="btn btn-danger btn-sm" type="button" data-open="restoreModal" data-fill="<?= e(json_encode(['id' => (int)$b['id'], 'file' => $b['file_name']])) ?>">Restore</button></div><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<div class="modal" id="restoreModal" hidden><div class="modal-box modal-sm"><form method="post" class="js-validate" novalidate autocomplete="off">
  <?= csrfField() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="">
  <div class="modal-head"><h3>Restore database</h3><button type="button" class="modal-close" data-close>&times;</button></div>
  <div class="modal-body">
    <div class="alert alert-warning">This replaces tenants, rooms, bills, payments, users and settings with the data in <strong data-fill-text="file"></strong>. A safety backup of the current data is made first.</div>
    <div class="field"><label for="admin_password">Your administrator password <span class="req">*</span></label><input type="password" id="admin_password" name="admin_password" required autocomplete="current-password"></div>
    <label style="display:flex;gap:.5rem;margin-top:.8rem"><input type="checkbox" name="confirm" value="1" required style="width:auto"> I understand and want to restore this backup.</label></div>
  <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-danger" type="submit">Restore now</button></div></form></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
