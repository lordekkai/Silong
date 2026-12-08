<?php
/** SILONG - settings.php : system and security settings (admin only, validated, audited). */
require_once __DIR__ . '/includes/bootstrap.php';
requirePermission('settings.manage');
$db = getDB();

function saveSettings(PDO $db, array $values, int $userId): void
{
    $st = $db->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?,?,?)
                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    foreach ($values as $k => $v) { $st->execute([$k, (string)$v, $userId]); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $section = postStr('section');
    $errors = [];
    if ($section === 'system') {
        $v = ['system_name' => postStr('system_name'), 'boarding_house_name' => postStr('boarding_house_name'), 'owner_name' => postStr('owner_name'),
              'contact_number' => postStr('contact_number'), 'address' => postStr('address'), 'default_due_day' => postStr('default_due_day')];
        if ($v['system_name'] === '' || mb_strlen($v['system_name']) > 50)                 { $errors[] = 'System name is required (max 50 characters).'; }
        if ($v['boarding_house_name'] === '' || mb_strlen($v['boarding_house_name']) > 100) { $errors[] = 'Boarding house name is required (max 100 characters).'; }
        if ($v['owner_name'] === '' || mb_strlen($v['owner_name']) > 100)                  { $errors[] = 'Owner name is required (max 100 characters).'; }
        if (!preg_match('/^[0-9+\- ]{7,20}$/', $v['contact_number']))                      { $errors[] = 'Contact number: 7-20 digits, spaces, + or -.'; }
        if ($v['address'] === '' || mb_strlen($v['address']) > 200 || !preg_match('/Cagayan de Oro City/i', $v['address'])) { $errors[] = 'Address must be within Cagayan de Oro City (max 200 characters).'; }
        if (!preg_match('/^[0-9]{1,2}$/', $v['default_due_day']) || $v['default_due_day'] < 1 || $v['default_due_day'] > 28) { $errors[] = 'Default due day must be 1 to 28.'; }
        if (!$errors) {
            saveSettings($db, $v, currentUser()['id']);
            logAudit('Settings Updated', 'Settings', 'System settings were updated');
            flash('success', 'System settings saved.');
        }
    } elseif ($section === 'security') {
        $v = ['max_login_attempts' => postStr('max_login_attempts'), 'lockout_minutes' => postStr('lockout_minutes'), 'session_timeout_minutes' => postStr('session_timeout_minutes')];
        if (!preg_match('/^[0-9]$/', $v['max_login_attempts']) || $v['max_login_attempts'] < 3 || $v['max_login_attempts'] > 5) { $errors[] = 'Maximum login attempts must be between 3 and 5.'; }
        if (!preg_match('/^[0-9]{1,4}$/', $v['lockout_minutes']) || $v['lockout_minutes'] < 1 || $v['lockout_minutes'] > 1440)   { $errors[] = 'Lockout duration must be 1 to 1440 minutes.'; }
        if (!preg_match('/^[0-9]{1,3}$/', $v['session_timeout_minutes']) || $v['session_timeout_minutes'] < 5 || $v['session_timeout_minutes'] > 240) { $errors[] = 'Session timeout must be 5 to 240 minutes.'; }
        if (!$errors) {
            $old = [];
            foreach ($v as $k => $_) { $old[$k] = setting($k); }
            saveSettings($db, $v, currentUser()['id']);
            $changes = [];
            foreach ($v as $k => $n) { if ((string)$old[$k] !== (string)$n) { $changes[] = "$k: {$old[$k]} → $n"; } }
            logAudit('Security Settings Changed', 'Settings', $changes ? implode('; ', $changes) : 'Saved without changes');
            flash('success', 'Security settings saved.');
        }
    } else {
        invalidRequest('Unknown settings section');
    }
    foreach ($errors as $er) { flash('danger', $er); }
    redirect('settings.php');
}

$pageTitle = 'Settings'; $activeNav = 'settings';
require __DIR__ . '/includes/header.php';
?>
<div class="grid-2">
<div class="card"><h2>System settings</h2>
  <form method="post" class="js-validate" novalidate><?= csrfField() ?><input type="hidden" name="section" value="system">
    <div class="form-grid">
      <div class="field"><label for="system_name">System name</label><input type="text" id="system_name" name="system_name" maxlength="50" required value="<?= e(setting('system_name')) ?>"></div>
      <div class="field"><label for="boarding_house_name">Boarding house name</label><input type="text" id="boarding_house_name" name="boarding_house_name" maxlength="100" required value="<?= e(setting('boarding_house_name')) ?>"></div>
      <div class="field"><label for="owner_name">Owner name</label><input type="text" id="owner_name" name="owner_name" maxlength="100" required value="<?= e(setting('owner_name')) ?>"></div>
      <div class="field"><label for="contact_number">Contact number</label><input type="text" id="contact_number" name="contact_number" maxlength="20" required value="<?= e(setting('contact_number')) ?>"></div>
      <div class="field full"><label for="address">Boarding house address (Cagayan de Oro City)</label><input type="text" id="address" name="address" maxlength="200" required placeholder="Street, Barangay, Cagayan de Oro City" value="<?= e(setting('address')) ?>"></div>
      <div class="field"><label>Default currency</label><input type="text" value="PHP (₱ Philippine Peso)" readonly></div>
      <div class="field"><label for="default_due_day">Default due date (day of month)</label><input type="number" id="default_due_day" name="default_due_day" min="1" max="28" required value="<?= e(setting('default_due_day', '5')) ?>"></div>
    </div><div class="form-actions"><button class="btn btn-primary" type="submit">Save system settings</button></div></form></div>

<div class="card"><h2>Security settings</h2>
  <form method="post" class="js-validate" novalidate data-confirm="Change the security settings?"><?= csrfField() ?><input type="hidden" name="section" value="security">
    <div class="form-grid">
      <div class="field"><label for="max_login_attempts">Maximum login attempts</label><input type="number" id="max_login_attempts" name="max_login_attempts" min="3" max="5" required value="<?= e(setting('max_login_attempts', '5')) ?>"><span class="hint">Between 3 and 5.</span></div>
      <div class="field"><label for="lockout_minutes">Account lockout duration (minutes)</label><input type="number" id="lockout_minutes" name="lockout_minutes" min="1" max="1440" required value="<?= e(setting('lockout_minutes', '15')) ?>"></div>
      <div class="field"><label for="session_timeout_minutes">Sign out after inactivity (minutes)</label><input type="number" id="session_timeout_minutes" name="session_timeout_minutes" min="5" max="240" required value="<?= e(setting('session_timeout_minutes', '30')) ?>"><span class="hint">The system signs users out after this many idle minutes.</span></div>
    </div>
    <h3 style="margin-top:1.2rem">Password policy (fixed)</h3>
    <ul class="muted" style="margin-top:0"><li>At least 8 characters</li><li>Uppercase and lowercase letters</li><li>At least one number</li><li>At least one special character</li></ul>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save security settings</button></div></form></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
