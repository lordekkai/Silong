<?php
/** SILONG - login.php : sign-in page (Security Features 01 and 02). */
require_once __DIR__ . '/includes/bootstrap.php';

if (isLoggedIn()) {
    redirect(homePath());
}

$error = '';
$remembered = (isset($_COOKIE['silong_user']) && is_string($_COOKIE['silong_user'])
    && preg_match('/^[A-Za-z0-9_.]{3,30}$/', $_COOKIE['silong_user'])) ? $_COOKIE['silong_user'] : '';
$username = $remembered;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = postStr('username');
    $password = (string)($_POST['password'] ?? '');       // never trimmed or logged

    if ($username === '' || $password === '' || strlen($username) > 50 || strlen($password) > 200) {
        $error = 'Please enter your username and password.';
    } else {
        $result = attemptLogin($username, $password);
        if ($result['ok']) {
            // Remember the USERNAME only (never the password).
            if (postStr('remember') === '1') {
                setcookie('silong_user', $username, ['expires' => time() + 30 * 86400, 'path' => '/',
                          'secure' => isHttps(), 'httponly' => true, 'samesite' => 'Strict']);
            } else {
                setcookie('silong_user', '', ['expires' => time() - 3600, 'path' => '/']);
            }
            redirect(homePath());
        }
        $error = $result['message'];
    }
}
$flashes = takeFlashes();
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in – SILONG</title>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/login.css')) ?>">
</head>
<body class="login-body">
  <section class="login-hero">
    <div class="logo"><i class="fa-solid fa-house"></i> SILONG</div>
    <h2>Boarding House Tenant &amp; Payment Management System</h2>
    <p>Silong means shelter and protection. Manage tenants, rooms, billing and payments in one secure place.</p>
    <div class="tagline">Stay Organized. Manage Smarter.</div>
  </section>

  <section class="login-panel">
    <h1>Welcome back</h1>
    <p class="muted">Sign in to continue to SILONG.</p>

    <?php foreach ($flashes as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" class="js-validate" autocomplete="off" novalidate>
      <?= csrfField() ?>
      <div class="field" style="margin-bottom:1rem">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($username) ?>" maxlength="50" required autofocus autocomplete="username">
      </div>
      <div class="field" style="margin-bottom:1rem">
        <label for="password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" maxlength="200" required autocomplete="current-password">
          <button type="button" class="pw-toggle" data-target="password" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
        </div>
      </div>
      <label class="remember"><input type="checkbox" name="remember" value="1" <?= $remembered !== '' ? 'checked' : '' ?>> Remember my username</label>
      <div class="form-actions"><button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">Sign in</button></div>
    </form>

    <?php if (demoMode()): ?>
      <div class="demo-box"><strong>DEMO MODE</strong> – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.<br>
        Demo accounts: <code>admin</code> / <code>Admin@123</code> &nbsp; <code>staff</code> / <code>Staff@123</code><br>Tenant portal demo: <code>juan</code> or <code>ana</code> / <code>Tenant@123</code></div>
    <?php endif; ?>
  </section>
  <div class="toast-stack" id="toastStack"></div>
  <script src="<?= e(baseUrl('assets/js/script.js')) ?>"></script>
</body>
</html>
