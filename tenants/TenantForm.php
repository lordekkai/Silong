<?php
/** SILONG - tenants/TenantForm.php : shared validation, room list and form for add/edit. */
if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

/** Validate tenant input on the server. Returns [errors, clean values]. */
function tenantValidate(bool $isEdit): array
{
    $errors = [];
    $c = [];
    foreach (['first_name', 'middle_name', 'last_name', 'gender', 'contact_number', 'email', 'home_address',
              'emergency_contact_name', 'emergency_contact_number', 'room_id', 'move_in_date', 'move_out_date',
              'monthly_rent', 'security_deposit', 'status'] as $f) {
        $c[$f] = postStr($f);
    }
    if (!isValidName($c['first_name']))                        { $errors[] = 'First name is required (letters only, max 50).'; }
    if ($c['middle_name'] !== '' && !isValidName($c['middle_name'])) { $errors[] = 'Middle name may contain letters only (max 50).'; }
    if (!isValidName($c['last_name']))                         { $errors[] = 'Last name is required (letters only, max 50).'; }
    if (!in_array($c['gender'], ['Male', 'Female', 'Other'], true)) { $errors[] = 'Please choose a gender.'; }
    if (!isValidPhone($c['contact_number']))                   { $errors[] = 'Contact number must be 11 digits starting with 09 (example: 09171234567).'; }
    if ($c['email'] !== '' && !isValidEmail($c['email']))      { $errors[] = 'Email address is not valid.'; }
    if ($c['home_address'] === '' || mb_strlen($c['home_address']) > 255) { $errors[] = 'Home address is required (max 255 characters).'; }
    if (mb_strlen($c['emergency_contact_name']) < 2 || mb_strlen($c['emergency_contact_name']) > 100) { $errors[] = 'Emergency contact name is required (2-100 characters).'; }
    if (!$isEdit || $c['emergency_contact_number'] !== '') {
        if (!isValidPhone($c['emergency_contact_number']))     { $errors[] = 'Emergency contact number must be 11 digits starting with 09.'; }
    }
    if (!in_array($c['status'], ['active', 'inactive', 'moved_out'], true)) { $errors[] = 'Please choose a valid status.'; }
    if (!isValidDate($c['move_in_date']))                      { $errors[] = 'Move-in date is not a valid date.'; }
    elseif ($c['move_in_date'] > date('Y-m-d', strtotime('+1 year'))) { $errors[] = 'Move-in date is too far in the future.'; }
    if ($c['move_out_date'] !== '' && !isValidDate($c['move_out_date'])) { $errors[] = 'Move-out date is not a valid date.'; }
    if (!isValidMoney($c['monthly_rent']) || (float)$c['monthly_rent'] <= 0) { $errors[] = 'Monthly rent must be a positive amount.'; }
    if (!isValidMoney($c['security_deposit']))                 { $errors[] = 'Security deposit must be 0 or more.'; }
    if ($c['room_id'] !== '' && !toId($c['room_id']))          { $errors[] = 'Invalid room selected.'; }
    if ($c['status'] === 'active' && $c['room_id'] === '')     { $errors[] = 'An active tenant must be assigned to a room.'; }
    if ($c['move_out_date'] !== '' && isValidDate($c['move_in_date']) && isValidDate($c['move_out_date']) && $c['move_out_date'] < $c['move_in_date']) {
        $errors[] = 'Move-out date cannot be before the move-in date.';
    }
    // Tenants who are not active do not occupy a room.
    $c['room_id'] = ($c['status'] === 'active') ? (int)toId($c['room_id']) : 0;
    if ($c['status'] === 'moved_out' && $c['move_out_date'] === '') { $c['move_out_date'] = date('Y-m-d'); }
    if ($c['status'] === 'active') { $c['move_out_date'] = ''; }
    return [$errors, $c];
}

/** Rooms for the dropdown, with live occupant counts. */
function tenantRoomOptions(PDO $db): array
{
    return $db->query("SELECT r.id, r.room_number, r.room_type, r.monthly_rate, r.capacity, r.status,
            (SELECT COUNT(*) FROM tenants t WHERE t.room_id = r.id AND t.status='active' AND t.is_deleted=0) AS occupants
            FROM rooms r ORDER BY r.room_number")->fetchAll();
}

/**
 * Check (and lock) the chosen room inside a transaction.
 * Returns an error text or '' when the tenant may move in.
 */
function checkRoomForTenant(PDO $db, int $roomId, int $tenantId): string
{
    $r = $db->prepare('SELECT room_number, capacity, status FROM rooms WHERE id = ? FOR UPDATE');
    $r->execute([$roomId]);
    $room = $r->fetch();
    if (!$room) { return 'The selected room does not exist.'; }
    if ($room['status'] === 'maintenance') { return 'Room ' . $room['room_number'] . ' is under maintenance and cannot receive tenants.'; }
    if (roomOccupants($db, $roomId, $tenantId) >= (int)$room['capacity']) { return 'Room ' . $room['room_number'] . ' is already full.'; }
    return '';
}

function tenantFormHtml(array $t, array $errors, array $rooms, bool $isEdit, string $submitLabel): void
{
    $sel = fn($a, $b) => (string)$a === (string)$b ? 'selected' : ''; ?>
  <?php if ($errors): ?><div class="alert alert-danger"><strong>Please fix:</strong><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="js-validate" novalidate>
    <?= csrfField() ?>
    <h3>Personal information</h3>
    <div class="form-grid">
      <div class="field"><label for="first_name">First name <span class="req">*</span></label><input type="text" id="first_name" name="first_name" maxlength="50" required value="<?= e($t['first_name'] ?? '') ?>"></div>
      <div class="field"><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" maxlength="50" value="<?= e($t['middle_name'] ?? '') ?>"></div>
      <div class="field"><label for="last_name">Last name <span class="req">*</span></label><input type="text" id="last_name" name="last_name" maxlength="50" required value="<?= e($t['last_name'] ?? '') ?>"></div>
      <div class="field"><label for="gender">Gender <span class="req">*</span></label>
        <select id="gender" name="gender" required><option value="">Select…</option>
          <?php foreach (['Male', 'Female', 'Other'] as $g): ?><option <?= $sel($t['gender'] ?? '', $g) ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="contact_number">Contact number <span class="req">*</span></label><input type="text" id="contact_number" name="contact_number" maxlength="11" required pattern="09[0-9]{9}" placeholder="09XXXXXXXXX" value="<?= e($t['contact_number'] ?? '') ?>"></div>
      <div class="field"><label for="email">Email (optional)</label><input type="email" id="email" name="email" maxlength="100" value="<?= e($t['email'] ?? '') ?>"></div>
      <div class="field full"><label for="home_address">Home address <span class="req">*</span></label><input type="text" id="home_address" name="home_address" maxlength="255" required value="<?= e($t['home_address'] ?? '') ?>"></div>
    </div>
    <h3 style="margin-top:1.4rem">Emergency contact</h3>
    <div class="form-grid">
      <div class="field"><label for="emergency_contact_name">Name <span class="req">*</span></label><input type="text" id="emergency_contact_name" name="emergency_contact_name" maxlength="100" required value="<?= e($t['emergency_contact_name'] ?? '') ?>"></div>
      <div class="field"><label for="emergency_contact_number">Number <?= $isEdit ? '' : '<span class="req">*</span>' ?></label>
        <input type="text" id="emergency_contact_number" name="emergency_contact_number" maxlength="11" pattern="09[0-9]{9}" placeholder="09XXXXXXXXX" <?= $isEdit ? '' : 'required' ?> value="" autocomplete="off">
        <span class="hint"><?= $isEdit ? 'Leave blank to keep the current number. ' : '' ?>Stored encrypted (AES-256-GCM).</span></div>
    </div>
    <h3 style="margin-top:1.4rem">Room and rent</h3>
    <div class="form-grid">
      <div class="field"><label for="room_id">Assigned room</label>
        <select id="room_id" name="room_id" data-rate-target="monthly_rent"><option value="">— none —</option>
          <?php foreach ($rooms as $r):
              $isCurrent = (string)$r['id'] === (string)($t['room_id'] ?? '');
              $blocked = !$isCurrent && ($r['status'] === 'maintenance' || (int)$r['occupants'] >= (int)$r['capacity']); ?>
            <option value="<?= (int)$r['id'] ?>" data-rate="<?= e($r['monthly_rate']) ?>" <?= $sel($t['room_id'] ?? '', $r['id']) ?> <?= $blocked ? 'disabled' : '' ?>>
              <?= e($r['room_number'] . ' – ' . $r['room_type'] . ' (' . peso($r['monthly_rate']) . ') · ' . $r['occupants'] . '/' . $r['capacity'] . ($r['status'] === 'maintenance' ? ' · maintenance' : ($blocked ? ' · full' : ''))) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label for="move_in_date">Move-in date <span class="req">*</span></label><input type="date" id="move_in_date" name="move_in_date" required value="<?= e($t['move_in_date'] ?? date('Y-m-d')) ?>"></div>
      <div class="field"><label for="monthly_rent">Monthly rental fee (₱) <span class="req">*</span></label><input type="number" id="monthly_rent" name="monthly_rent" min="1" max="99999999" step="0.01" required value="<?= e($t['monthly_rent'] ?? '') ?>">
        <?php if ($isEdit): ?><span class="hint">A new rent applies to future bills only; old bills are kept.</span><?php endif; ?></div>
      <div class="field"><label for="security_deposit">Security deposit (₱)</label><input type="number" id="security_deposit" name="security_deposit" min="0" max="99999999" step="0.01" value="<?= e($t['security_deposit'] ?? '0') ?>"></div>
      <div class="field"><label for="status">Status <span class="req">*</span></label>
        <select id="status" name="status" required>
          <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'moved_out' => 'Moved Out'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $sel($t['status'] ?? 'active', $k) ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <span class="hint">Inactive and Moved Out tenants release their room.</span></div>
      <div class="field"><label for="move_out_date">Move-out date</label><input type="date" id="move_out_date" name="move_out_date" value="<?= e($t['move_out_date'] ?? '') ?>"></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= e($submitLabel) ?></button>
      <a class="btn btn-light" href="<?= e(baseUrl('tenants/index.php')) ?>">Cancel</a></div>
  </form>
<?php }
