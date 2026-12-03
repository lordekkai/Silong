<?php
/** SILONG - includes/sidebar.php : menu items are shown only when the role allows them. */
$navItems = [
    ['dashboard',  'Dashboard',        'dashboard.php',            'fa-gauge-high',      'dashboard.view'],
    ['tenants',    'Tenants',          'tenants/index.php',        'fa-users',           'tenants.view'],
    ['rooms',      'Rooms',            'rooms/index.php',          'fa-door-open',       'rooms.view'],
    ['billing',    'Billing',          'billing/index.php',        'fa-file-invoice',    'billing.view'],
    ['payments',   'Payments',         'payments/index.php',       'fa-money-bill-wave', 'payments.view'],
    ['history',    'Payment History',  'payments/history.php',     'fa-clock-rotate-left', 'payments.view'],
    ['reports',    'Reports',          'reports/index.php',        'fa-chart-column',    'reports.view'],
    ['users',      'User Management',  'users/index.php',          'fa-user-gear',       'users.manage'],
    ['security',   'Security Center',  'security/index.php',       'fa-shield-halved',   'security.view'],
    ['audit',      'Audit Logs',       'security/audit_logs.php',  'fa-list-check',      'audit.view'],
    ['backup',     'Backup & Restore', 'security/backup.php',      'fa-database',        'backup.manage'],
    ['settings',   'Settings',         'settings.php',             'fa-gear',            'settings.manage'],
];
?>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= e(baseUrl('dashboard.php')) ?>">
    <i class="fa-solid fa-house"></i><span>SILONG</span>
  </a>
  <nav>
    <?php foreach ($navItems as [$navKey, $navLabel, $navPath, $navIcon, $navPerm]): ?>
      <?php if (can($navPerm)): ?>
        <a class="nav-link <?= ($activeNav ?? '') === $navKey ? 'active' : '' ?>" href="<?= e(baseUrl($navPath)) ?>">
          <i class="fa-solid <?= e($navIcon) ?>"></i><span><?= e($navLabel) ?></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
    <form method="post" action="<?= e(baseUrl('logout.php')) ?>">
      <?= csrfField() ?>
      <button type="submit" class="nav-link nav-logout"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></button>
    </form>
  </nav>
  <div class="sidebar-foot">Stay Organized. Manage Smarter.</div>
</aside>
