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
    ['alerts',     'Security Alerts',  'security/alerts.php',       'fa-triangle-exclamation', 'alerts.manage'],
    ['attempts',   'Login Attempts',   'security/LoginAttempts.php','fa-right-to-bracket', 'security.view'],
    ['audit',      'Audit Logs',       'security/AuditLogs.php',  'fa-list-check',      'audit.view'],
    ['backup',     'Backup & Restore', 'security/backup.php',      'fa-database',        'backup.manage'],
    ['settings',   'Settings',         'settings.php',             'fa-gear',            'settings.manage'],
];
if (($user_role = (currentUser()['role'] ?? '')) === 'tenant') {          // Tenant Portal menu
    $navItems = [
        ['portal',    'My Account',  'portal/index.php',    'fa-house-user',      'portal.view'],
        ['bills',     'My Bills',    'portal/bills.php',    'fa-file-invoice',    'portal.view'],
        ['payments',  'My Payments', 'portal/payments.php', 'fa-money-bill-wave', 'portal.view'],
    ];
}
?>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= e(baseUrl(homePath())) ?>">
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
