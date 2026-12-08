<?php
/** SILONG - users/index.php : user management (admin only). All actions are POST + CSRF + permission checked. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('users.manage');
$db = getDB();
$me = currentUser();

/** Active administrators other than $excludeId (protects against removing the last admin). */
function otherActiveAdmins(PDO $db, int $excludeId): int
{
    $s = $db->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND id <> ?");
    $s->execute([$excludeId]);
    return (int)$s->fetchColumn();
}

function passwordErrors(string $pw, string $confirm): array
{
    $errs = [];
    if ($pw !== $confirm) { $errs[] = 'The passwords do not match.'; }
    if ($pe = passwordPolicyErrors($pw)) { $errs[] = 'Password needs: ' . implode(', ', $pe) . '.'; }
    return $errs;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postStr('action');
    $uid = toId($_POST['id'] ?? '');
    $errors = [];
    $back = 'users/index.php';

    $target = null;
    if ($action !== 'create') {
        if (!$uid) { invalidRequest('User id is missing or not a number'); }
        $s = $db->prepare('SELECT * FROM users WHERE id = ?'); $s->execute([$uid]);
        $target = $s->fetch();
        if (!$target) { flash('danger', 'That user does not exist.'); redirect('users/index.php'); }
    }

    switch ($action) {
        case 'create':
            $name = postStr('full_name'); $username = postStr('username'); $role = postStr('role'); $tenantLink = toId($_POST['tenant_id'] ?? '');
            $pw = (string)($_POST['password'] ?? ''); $cf = (string)($_POST['confirm_password'] ?? '');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) { $errors[] = 'Full name is required (2-100 characters).'; }
            if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) { $errors[] = 'Username: 3-30 letters, numbers, dots or underscores.'; }
            if (!in_array($role, ['admin', 'staff', 'tenant'], true)) { $errors[] = 'Please choose a valid role.'; }
            $errors = array_merge($errors, passwordErrors($pw, $cf));
            if (!$errors) {
                $d = $db->prepare('SELECT id FROM users WHERE username = ?'); $d->execute([$username]);
                if ($d->fetch()) { $errors[] = 'That username is already taken.'; }
                if ($role === 'tenant') {                               // Tenant Portal account: must point to ONE active tenant without an account
                    $ok = $db->prepare("SELECT t.id FROM tenants t WHERE t.id = ? AND t.is_deleted = 0 AND t.status = 'active'
                                        AND NOT EXISTS (SELECT 1 FROM users u WHERE u.tenant_id = t.id)");
                    $ok->execute([$tenantLink]);
                    if (!$tenantLink || !$ok->fetch()) { $errors[] = 'Choose an active tenant that does not have a portal account yet.'; }
                } else {
                    $tenantLink = 0;                                    // staff and admin are never linked to a tenant
                }
            }
            if (!$errors) {
                $db->prepare('INSERT INTO users (full_name, username, password_hash, role, must_change_password, tenant_id) VALUES (?,?,?,?,?,?)')
                   ->execute([$name, $username, password_hash($pw, PASSWORD_DEFAULT), $role, postStr('must_change') === '1' ? 1 : 0, $tenantLink ?: null]);
                logAudit('User Created', 'Users', "Created $role account '$username'" . ($tenantLink ? " linked to tenant id $tenantLink" : ''));
                flash('success', "User '$username' was created.");
            }
            break;

        case 'edit':
            $name = postStr('full_name'); $role = postStr('role'); $status = postStr('status');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) { $errors[] = 'Full name is required (2-100 characters).'; }
            if ($target['role'] === 'tenant')                      { $role = 'tenant'; }          // portal accounts keep their role
            elseif (!in_array($role, ['admin', 'staff'], true))   { $errors[] = 'Please choose a valid role.'; }
            if (!in_array($status, ['active', 'inactive'], true)) { $errors[] = 'Please choose a valid status.'; }
            $losesAdmin = $target['role'] === 'admin' && $target['status'] === 'active' && ($role !== 'admin' || $status !== 'active');
            if (!$errors && $losesAdmin && otherActiveAdmins($db, $uid) === 0) {
                $errors[] = 'This is the only active administrator. Create or keep another active administrator first.';
            }
            if (!$errors) {
                $db->prepare('UPDATE users SET full_name=?, role=?, status=? WHERE id=?')->execute([$name, $role, $status, $uid]);
                logAudit('User Updated', 'Users', "Updated '{$target['username']}' (role: $role, status: $status)");
                flash('success', "User '{$target['username']}' was updated.");
            }
            break;

        case 'reset_password':
            $pw = (string)($_POST['password'] ?? ''); $cf = (string)($_POST['confirm_password'] ?? '');
            $errors = passwordErrors($pw, $cf);
            if (!$errors) {
                $db->prepare('UPDATE users SET password_hash=?, must_change_password=1, failed_attempts=0, locked_until=NULL WHERE id=?')
                   ->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]);
                logAudit('Password Changed', 'Users', "Administrator reset the password of '{$target['username']}' (change required at next login)");
                flash('success', "Password reset for '{$target['username']}'. They must change it at the next login.");
            }
            break;

        case 'unlock':
            $db->prepare('UPDATE users SET failed_attempts=0, locked_until=NULL WHERE id=?')->execute([$uid]);
            logAudit('Account Unlocked', 'Security', "Administrator unlocked account '{$target['username']}'");
            flash('success', "Account '{$target['username']}' was unlocked.");
            redirect($back);

        default:
            invalidRequest('Unknown user action');
    }
    foreach ($errors as $er) { flash('danger', $er); }
    redirect('users/index.php');
}

$users = $db->query('SELECT u.id, u.full_name, u.username, u.role, u.status, u.failed_attempts, u.locked_until, u.last_login, u.created_at, t.tenant_code
                     FROM users u LEFT JOIN tenants t ON t.id = u.tenant_id ORDER BY u.role, u.full_name')->fetchAll();
$unlinked = $db->query("SELECT t.id, t.tenant_code, t.first_name, t.last_name FROM tenants t WHERE t.is_deleted = 0 AND t.status = 'active'
                        AND NOT EXISTS (SELECT 1 FROM users u WHERE u.tenant_id = t.id) ORDER BY t.last_name, t.first_name")->fetchAll();
$pageTitle = 'User Management'; $activeNav = 'users';
require __DIR__ . '/../includes/header.php';

/** Password fields shared by the create and reset modals. */
function pwFields(string $prefix): void { ?>
  <div class="field"><label for="<?= $prefix ?>_pw">Password <span class="req">*</span></label>
    <div class="pw-wrap"><input type="password" id="<?= $prefix ?>_pw" name="password" required data-pw-policy autocomplete="new-password">
      <button type="button" class="pw-toggle" data-target="<?= $prefix ?>_pw" aria-label="Show or hide"><i class="fa-solid fa-eye"></i></button></div>
    <ul class="pw-rules"><li>At least 8 characters</li><li>One uppercase letter</li><li>One lowercase letter</li><li>One number</li><li>One special character</li></ul>
    <div class="pw-strength"><progress max="5" value="0" data-pw-strength></progress><span data-pw-strength-label>Not entered</span></div></div>
  <div class="field"><label for="<?= $prefix ?>_cf">Confirm password <span class="req">*</span></label>
    <input type="password" id="<?= $prefix ?>_cf" name="confirm_password" required data-match="password" autocomplete="new-password"></div>
<?php }
?>
<div class="page-head"><h2>User Management</h2>
  <button class="btn btn-primary" type="button" data-open="createModal"><i class="fa-solid fa-user-plus"></i> Create User</button></div>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>ID</th><th>Full name</th><th>Username</th><th>Role</th><th>Status</th><th>Created</th><th>Last login</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($users as $u): $locked = $u['locked_until'] && strtotime($u['locked_until']) > time(); ?>
    <tr><td><?= (int)$u['id'] ?></td><td><strong><?= e($u['full_name']) ?></strong></td><td><?= e($u['username']) ?></td>
      <td><?= e(ucfirst($u['role'])) ?><?= $u['tenant_code'] ? '<br><small>' . e($u['tenant_code']) . '</small>' : '' ?></td>
      <td><?= statusBadge($u['status']) ?> <?= $locked ? '<span class="badge badge-danger">Locked</span>' : '' ?></td>
      <td><?= e(formatDate($u['created_at'])) ?></td><td><?= e(formatDateTime($u['last_login'])) ?></td>
      <td><div class="row-actions">
        <button class="btn btn-light btn-sm" type="button" data-open="editModal" data-fill="<?= e(json_encode(['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'status' => $u['status'], 'username' => $u['username']])) ?>">Edit</button>
        <button class="btn btn-light btn-sm" type="button" data-open="resetModal" data-fill="<?= e(json_encode(['id' => (int)$u['id'], 'username' => $u['username']])) ?>">Reset password</button>
        <?php if ($locked || (int)$u['failed_attempts'] > 0): ?>
          <form method="post" class="inline-form"><?= csrfField() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-accent btn-sm" type="submit">Unlock</button></form><?php endif; ?></div></td></tr>
  <?php endforeach; ?></tbody></table></div></div>

<div class="modal" id="createModal" hidden><div class="modal-box"><form method="post" class="js-validate" novalidate autocomplete="off">
  <?= csrfField() ?><input type="hidden" name="action" value="create">
  <div class="modal-head"><h3>Create user</h3><button type="button" class="modal-close" data-close>&times;</button></div>
  <div class="modal-body"><div class="form-grid">
    <div class="field"><label for="c_name">Full name <span class="req">*</span></label><input type="text" id="c_name" name="full_name" maxlength="100" required></div>
    <div class="field"><label for="c_user">Username <span class="req">*</span></label><input type="text" id="c_user" name="username" maxlength="30" pattern="[A-Za-z0-9_.]{3,30}" required></div>
    <div class="field"><label for="c_role">Role <span class="req">*</span></label><select id="c_role" name="role"><option value="staff">Staff</option><option value="admin">Admin</option><option value="tenant">Tenant (portal)</option></select></div>
    <div class="field"><label for="c_tenant">Linked tenant (Tenant role only)</label><select id="c_tenant" name="tenant_id"><option value="">— not a tenant account —</option>
      <?php foreach ($unlinked as $ut): ?><option value="<?= (int)$ut['id'] ?>"><?= e($ut['tenant_code'] . ' – ' . $ut['last_name'] . ', ' . $ut['first_name']) ?></option><?php endforeach; ?></select>
      <span class="hint">A tenant account can only see that tenant's own bills and payments.</span></div>
    <div class="field"><label>&nbsp;</label><label><input type="checkbox" name="must_change" value="1" style="width:auto"> Require password change at first login</label></div>
    <?php pwFields('c'); ?></div></div>
  <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary" type="submit">Create user</button></div></form></div></div>

<div class="modal" id="editModal" hidden><div class="modal-box modal-sm"><form method="post" class="js-validate" novalidate>
  <?= csrfField() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="">
  <div class="modal-head"><h3>Edit user</h3><button type="button" class="modal-close" data-close>&times;</button></div>
  <div class="modal-body"><div class="form-grid" style="grid-template-columns:1fr">
    <div class="field"><label>Username</label><input type="text" name="username" readonly></div>
    <div class="field"><label for="e_name">Full name</label><input type="text" id="e_name" name="full_name" maxlength="100" required></div>
    <div class="field"><label for="e_role">Role</label><select id="e_role" name="role"><option value="staff">Staff</option><option value="admin">Admin</option><option value="tenant" disabled>Tenant (fixed)</option></select></div>
    <div class="field"><label for="e_status">Account status</label><select id="e_status" name="status"><option value="active">Active</option><option value="inactive">Inactive (deactivated)</option></select></div></div></div>
  <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div></form></div></div>

<div class="modal" id="resetModal" hidden><div class="modal-box modal-sm"><form method="post" class="js-validate" novalidate autocomplete="off">
  <?= csrfField() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="">
  <div class="modal-head"><h3>Reset password: <span data-fill-text="username"></span></h3><button type="button" class="modal-close" data-close>&times;</button></div>
  <div class="modal-body"><div class="form-grid" style="grid-template-columns:1fr"><?php pwFields('r'); ?></div>
    <p class="muted">The user must choose a new password at the next login. The account is also unlocked.</p></div>
  <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary" type="submit">Reset password</button></div></form></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
