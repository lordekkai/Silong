<?php
/** SILONG - rooms/add.php */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('rooms.add');
require_once __DIR__ . '/RoomForm.php';
$db = getDB();
$errors = []; $room = ['capacity' => 1, 'room_type' => 'Single'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    [$errors, $c] = roomValidate($db);
    $room = $c;
    if (!$errors) {
        $db->prepare('INSERT INTO rooms (room_number, room_type, monthly_rate, capacity, description, status) VALUES (?, ?, ?, ?, ?, ?)')
           ->execute([$c['room_number'], $c['room_type'], $c['monthly_rate'], (int)$c['capacity'], $c['description'] ?: null, $c['maintenance'] ? 'maintenance' : 'available']);
        logAudit('Room Added', 'Rooms', 'Added room ' . $c['room_number'] . ' (' . $c['room_type'] . ', ' . peso($c['monthly_rate']) . ')');
        flash('success', 'Room ' . $c['room_number'] . ' was added.');
        redirect('rooms/index.php');
    }
}
$pageTitle = 'Add Room'; $activeNav = 'rooms';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><h2>Add Room</h2><?php roomFormHtml($room, $errors, 'Save Room'); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
