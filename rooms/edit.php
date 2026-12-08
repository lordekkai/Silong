<?php
/** SILONG - rooms/edit.php */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('rooms.edit');
require_once __DIR__ . '/RoomForm.php';
$db = getDB();

$id = toId($_GET['id'] ?? ($_POST['id'] ?? ''));
if (!$id) { invalidRequest('Room id is missing or not a number'); }
$stmt = $db->prepare('SELECT * FROM rooms WHERE id = ?'); $stmt->execute([$id]);
$room = $stmt->fetch();
if (!$room) { showErrorPage(404, 'Room not found', 'That room does not exist.'); }
$room['maintenance'] = $room['status'] === 'maintenance' ? 1 : 0;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    [$errors, $c] = roomValidate($db, $id);
    $room = array_merge($room, $c);
    if (!$errors) {
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE rooms SET room_number=?, room_type=?, monthly_rate=?, capacity=?, description=?, status=? WHERE id=?')
               ->execute([$c['room_number'], $c['room_type'], $c['monthly_rate'], (int)$c['capacity'], $c['description'] ?: null,
                          $c['maintenance'] ? 'maintenance' : 'available', $id]);
            syncRoomStatus($db, $id);            // recalculates available / occupied / full
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        logAudit('Room Updated', 'Rooms', 'Updated room ' . $c['room_number']);
        flash('success', 'Room ' . $c['room_number'] . ' was updated.');
        redirect('rooms/index.php');
    }
}
$pageTitle = 'Edit Room'; $activeNav = 'rooms';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><h2>Edit Room <?= e($room['room_number']) ?></h2><?php roomFormHtml($room, $errors, 'Save Changes'); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
