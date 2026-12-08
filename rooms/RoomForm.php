<?php
/** SILONG - rooms/RoomForm.php : shared validation + form for add.php and edit.php. */
if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

const ROOM_TYPES = ['Single', 'Double', 'Shared', 'Other'];

/** Validate room input (server side). Returns [errors, clean values]. */
function roomValidate(PDO $db, int $editingId = 0): array
{
    $errors = [];
    $c = [
        'room_number' => postStr('room_number'),
        'room_type'   => postStr('room_type'),
        'monthly_rate'=> postStr('monthly_rate'),
        'capacity'    => postStr('capacity'),
        'description' => postStr('description'),
        'maintenance' => postStr('maintenance') === '1' ? 1 : 0,
    ];
    if (!preg_match('/^[A-Za-z0-9-]{1,10}$/', $c['room_number'])) { $errors[] = 'Room number: letters, numbers and dashes only (max 10).'; }
    if (!in_array($c['room_type'], ROOM_TYPES, true))            { $errors[] = 'Please choose a valid room type.'; }
    if (!isValidMoney($c['monthly_rate']) || (float)$c['monthly_rate'] <= 0) { $errors[] = 'Monthly rate must be a positive amount.'; }
    if (!preg_match('/^[0-9]{1,2}$/', $c['capacity']) || (int)$c['capacity'] < 1 || (int)$c['capacity'] > 20) { $errors[] = 'Capacity must be a whole number from 1 to 20.'; }
    if (mb_strlen($c['description']) > 255)                      { $errors[] = 'Description is too long (max 255 characters).'; }

    if (!$errors) {
        $dup = $db->prepare('SELECT id FROM rooms WHERE room_number = ? AND id <> ?');
        $dup->execute([$c['room_number'], $editingId]);
        if ($dup->fetch()) { $errors[] = 'That room number already exists.'; }
        if ($editingId) {
            $occ = roomOccupants($db, $editingId);
            if ((int)$c['capacity'] < $occ)  { $errors[] = "Capacity cannot be lower than the $occ current occupant(s)."; }
            if ($c['maintenance'] && $occ > 0) { $errors[] = 'A room with active tenants cannot be put under maintenance.'; }
        }
    }
    return [$errors, $c];
}

function roomFormHtml(array $r, array $errors, string $submitLabel): void
{ ?>
  <?php if ($errors): ?><div class="alert alert-danger"><strong>Please fix:</strong><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="js-validate" novalidate>
    <?= csrfField() ?>
    <div class="form-grid">
      <div class="field"><label for="room_number">Room number <span class="req">*</span></label>
        <input type="text" id="room_number" name="room_number" maxlength="10" required pattern="[A-Za-z0-9\-]{1,10}" value="<?= e($r['room_number'] ?? '') ?>"></div>
      <div class="field"><label for="room_type">Room type <span class="req">*</span></label>
        <select id="room_type" name="room_type" required>
          <?php foreach (ROOM_TYPES as $t): ?><option <?= ($r['room_type'] ?? 'Single') === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="monthly_rate">Monthly rental rate (₱) <span class="req">*</span></label>
        <input type="number" id="monthly_rate" name="monthly_rate" min="1" max="99999999" step="0.01" required value="<?= e($r['monthly_rate'] ?? '') ?>">
        <span class="hint">For Shared rooms this is the rate per person.</span></div>
      <div class="field"><label for="capacity">Maximum capacity <span class="req">*</span></label>
        <input type="number" id="capacity" name="capacity" min="1" max="20" required value="<?= e($r['capacity'] ?? 1) ?>"></div>
      <div class="field full"><label for="description">Description (optional)</label>
        <input type="text" id="description" name="description" maxlength="255" value="<?= e($r['description'] ?? '') ?>"></div>
      <div class="field full"><label><input type="checkbox" name="maintenance" value="1" style="width:auto" <?= !empty($r['maintenance']) ? 'checked' : '' ?>>
        Room is under maintenance (cannot receive new tenants)</label></div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= e($submitLabel) ?></button>
      <a class="btn btn-light" href="<?= e(baseUrl('rooms/index.php')) ?>">Cancel</a>
    </div>
  </form>
<?php }
