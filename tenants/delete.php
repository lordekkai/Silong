<?php
/**
 * SILONG - tenants/delete.php : POST only.
 * "Delete" = soft delete. The tenant is hidden and marked Moved Out, the room is released,
 * and every bill / payment record is KEPT for the financial history.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('tenants.delete');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('tenants/index.php'); }
verifyCsrf();
$db = getDB();
$id = toId($_POST['id'] ?? '');
if (!$id) { invalidRequest('Tenant id is missing or not a number'); }

$db->beginTransaction();
try {
    $s = $db->prepare('SELECT * FROM tenants WHERE id = ? AND is_deleted = 0 FOR UPDATE'); $s->execute([$id]);
    $t = $s->fetch();
    if (!$t) { $db->rollBack(); flash('danger', 'That tenant does not exist.'); redirect('tenants/index.php'); }
    $db->prepare("UPDATE tenants SET is_deleted = 1, status = 'moved_out', room_id = NULL, move_out_date = COALESCE(move_out_date, CURDATE()) WHERE id = ?")->execute([$id]);
    syncRoomStatus($db, $t['room_id'] ? (int)$t['room_id'] : null);
    $db->commit();
} catch (Throwable $e) { if ($db->inTransaction()) { $db->rollBack(); } throw $e; }

logAudit('Tenant Deleted', 'Tenants', "Deactivated (soft-deleted) tenant {$t['tenant_code']}; financial records kept");
flash('success', 'Tenant ' . $t['tenant_code'] . ' was removed. Payment history is preserved.');
redirect('tenants/index.php');
