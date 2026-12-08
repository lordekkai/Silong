<?php
/** SILONG - tenants/add.php : register a tenant (emergency number encrypted with AES-256-GCM). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('tenants.add');
require_once __DIR__ . '/TenantForm.php';
$db = getDB();
$errors = []; $t = ['status' => 'active', 'move_in_date' => date('Y-m-d'), 'security_deposit' => '0'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    [$errors, $c] = tenantValidate(false);
    $t = $c; $t['room_id'] = $c['room_id'] ?: '';
    if (!$errors && !isEncryptionConfigured()) {
        $errors[] = 'Encryption is not configured, so sensitive data cannot be saved. Ask the administrator to set APP_ENCRYPTION_KEY.';
    }
    if (!$errors) {
        $db->beginTransaction();
        try {
            if ($c['room_id']) {
                $msg = checkRoomForTenant($db, $c['room_id'], 0);
                if ($msg !== '') { $errors[] = $msg; }
            }
            if (!$errors) {
                $next = (int)$db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(tenant_code, 5) AS UNSIGNED)), 0) + 1 FROM tenants FOR UPDATE")->fetchColumn();
                $code = sprintf('TNT-%04d', $next);
                $enc  = encryptData($c['emergency_contact_number']);          // AES-256-GCM
                $db->prepare('INSERT INTO tenants (tenant_code, first_name, middle_name, last_name, gender, contact_number, email, home_address,
                        emergency_contact_name, emergency_contact_enc, emergency_contact_iv, emergency_contact_tag, room_id, move_in_date,
                        move_out_date, monthly_rent, security_deposit, status, created_by)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                   ->execute([$code, $c['first_name'], $c['middle_name'] ?: null, $c['last_name'], $c['gender'], $c['contact_number'],
                        $c['email'] ?: null, $c['home_address'], $c['emergency_contact_name'], $enc['ciphertext'], $enc['iv'], $enc['tag'],
                        $c['room_id'] ?: null, $c['move_in_date'], $c['move_out_date'] ?: null, $c['monthly_rent'], $c['security_deposit'],
                        $c['status'], currentUser()['id']]);
                syncRoomStatus($db, $c['room_id'] ?: null);
                $db->commit();
                logAudit('Tenant Added', 'Tenants', "Registered tenant $code ({$c['first_name']} {$c['last_name']})");
                flash('success', "Tenant $code was registered.");
                redirect('tenants/index.php');
            }
            $db->rollBack();
        } catch (Throwable $e) { if ($db->inTransaction()) { $db->rollBack(); } throw $e; }
    }
}
$pageTitle = 'Add Tenant'; $activeNav = 'tenants';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><h2>Register Tenant</h2><?php tenantFormHtml($t, $errors, tenantRoomOptions($db), false, 'Save Tenant'); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
