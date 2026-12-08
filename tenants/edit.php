<?php
/** SILONG - tenants/edit.php */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('tenants.edit');
require_once __DIR__ . '/TenantForm.php';
$db = getDB();

$id = toId($_GET['id'] ?? ($_POST['id'] ?? ''));
if (!$id) { invalidRequest('Tenant id is missing or not a number'); }
$stmt = $db->prepare('SELECT * FROM tenants WHERE id = ? AND is_deleted = 0'); $stmt->execute([$id]);
$tenant = $stmt->fetch();
if (!$tenant) { showErrorPage(404, 'Tenant not found', 'That tenant does not exist.'); }
$errors = []; $t = $tenant;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    [$errors, $c] = tenantValidate(true);
    $t = array_merge($tenant, $c); $t['room_id'] = $c['room_id'] ?: '';
    if (!$errors && $c['emergency_contact_number'] !== '' && !isEncryptionConfigured()) {
        $errors[] = 'Encryption is not configured, so the emergency number cannot be changed.';
    }
    if (!$errors) {
        $db->beginTransaction();
        try {
            if ($c['room_id'] && $c['room_id'] !== (int)$tenant['room_id']) {
                $msg = checkRoomForTenant($db, $c['room_id'], $id);
                if ($msg !== '') { $errors[] = $msg; }
            }
            if (!$errors) {
                $db->prepare('UPDATE tenants SET first_name=?, middle_name=?, last_name=?, gender=?, contact_number=?, email=?, home_address=?,
                        emergency_contact_name=?, room_id=?, move_in_date=?, move_out_date=?, monthly_rent=?, security_deposit=?, status=? WHERE id=?')
                   ->execute([$c['first_name'], $c['middle_name'] ?: null, $c['last_name'], $c['gender'], $c['contact_number'], $c['email'] ?: null,
                        $c['home_address'], $c['emergency_contact_name'], $c['room_id'] ?: null, $c['move_in_date'], $c['move_out_date'] ?: null,
                        $c['monthly_rent'], $c['security_deposit'], $c['status'], $id]);
                if ($c['emergency_contact_number'] !== '') {                      // re-encrypt only when a new number is typed
                    $enc = encryptData($c['emergency_contact_number']);
                    $db->prepare('UPDATE tenants SET emergency_contact_enc=?, emergency_contact_iv=?, emergency_contact_tag=? WHERE id=?')
                       ->execute([$enc['ciphertext'], $enc['iv'], $enc['tag'], $id]);
                }
                syncRoomStatus($db, $tenant['room_id'] ? (int)$tenant['room_id'] : null);   // old room
                syncRoomStatus($db, $c['room_id'] ?: null);                                  // new room
                $db->commit();
                logAudit('Tenant Updated', 'Tenants', "Updated tenant {$tenant['tenant_code']}" . ($c['status'] !== $tenant['status'] ? " (status: {$c['status']})" : ''));
                flash('success', 'Tenant ' . $tenant['tenant_code'] . ' was updated.');
                redirect('tenants/view.php?id=' . $id);
            }
            $db->rollBack();
        } catch (Throwable $e) { if ($db->inTransaction()) { $db->rollBack(); } throw $e; }
    }
}
$pageTitle = 'Edit Tenant'; $activeNav = 'tenants';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><h2>Edit Tenant <?= e($tenant['tenant_code']) ?></h2><?php tenantFormHtml($t, $errors, tenantRoomOptions($db), true, 'Save Changes'); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
