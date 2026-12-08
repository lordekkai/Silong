<?php
/** SILONG - rooms/delete.php : POST only; a room with active tenants cannot be deleted. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('rooms.delete');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('rooms/index.php'); }
verifyCsrf();
$db = getDB();
$id = toId($_POST['id'] ?? '');
if (!$id) { invalidRequest('Room id is missing or not a number'); }

$stmt = $db->prepare('SELECT room_number FROM rooms WHERE id = ?'); $stmt->execute([$id]);
$room = $stmt->fetch();
if (!$room) { flash('danger', 'That room does not exist.'); redirect('rooms/index.php'); }

if (roomOccupants($db, $id) > 0) {
    flash('danger', 'Room ' . $room['room_number'] . ' still has active tenants and cannot be deleted.');
} else {
    $db->prepare('DELETE FROM rooms WHERE id = ?')->execute([$id]);
    logAudit('Room Deleted', 'Rooms', 'Deleted room ' . $room['room_number']);
    flash('success', 'Room ' . $room['room_number'] . ' was deleted.');
}
redirect('rooms/index.php');
