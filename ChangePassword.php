<?php
/** SILONG - ChangePassword.php : users change their own password (current password required). */
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $current = (string)($_POST['current_password'] ?? '');
    $new     = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $uid     = currentUser()['id'];

    $stmt = getDB()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $hash = (string)$stmt->fetchColumn();

    if (!password_verify($current, $hash)) {
        $errors[] = 'Your current password is incorrect.';
        logAudit('Failed Login', 'Authentication', 'Wrong current password entered while changing password');
    }
    if ($new !== $confirm) {
        $errors[] = 'The new passwords do not match.';
    }
    if ($new === $current && $current !== '') {
        $errors[] = 'The new password must be different from the current one.';
    }
    if ($pe = passwordPolicyErrors($new)) {
        $errors[] = 'The new password needs: ' . implode(', ', $pe) . '.';
    }
    if (!$errors) {
        getDB()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
               ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
        logAudit('Password Changed', 'Users', 'User changed their own password');
        session_regenerate_id(true);
        flash('success', 'Your password was changed.');
        redirect(homePath());
    }
}

$pageTitle = 'Change Password';
$activeNav = '';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:560px">
  <h2>Change your password</h2>
  <?php if ($errors): ?><div class="alert alert-danger"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="js-validate" novalidate>
    <?= csrfField() ?>
    <div class="form-grid">
      <div class="field full"><label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
      <div class="field full"><label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password" required data-pw-policy autocomplete="new-password">
        <ul class="pw-rules"><li>At least 8 characters</li><li>One uppercase letter</li><li>One lowercase letter</li><li>One number</li><li>One special character</li></ul>
        <div class="pw-strength"><progress max="5" value="0" data-pw-strength></progress><span data-pw-strength-label>Not entered</span></div></div>
      <div class="field full"><label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" required data-match="new_password" autocomplete="new-password"></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save password</button></div>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
