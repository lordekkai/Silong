<?php
/**
 * SILONG - includes/permissions.php
 * Role-Based Access Control (Security Feature 03).
 * The permission is checked on the SERVER for every page and action.
 * Hiding a menu item is only cosmetic; this is the real protection.
 */
const ROLE_PERMISSIONS = [
    'admin' => ['*'],   // administrators may do everything
    'tenant' => ['portal.view'],   // Tenant Portal: own bills and payments only
    'staff' => [
        'dashboard.view',
        'tenants.view', 'tenants.add',
        'rooms.view',
        'billing.view',
        'payments.view', 'payments.add',
        'receipts.view',
        'reports.view',
    ],
];

/** Reports a staff member may open (admin sees all). */
const STAFF_REPORTS = ['tenant_info', 'room_occupancy', 'unpaid_bills', 'overdue', 'payment_history'];

function can(string $permission): bool
{
    $role = currentUser()['role'] ?? '';
    $list = ROLE_PERMISSIONS[$role] ?? [];
    return in_array('*', $list, true) || in_array($permission, $list, true);
}

/** Use at the top of every protected page / action handler. */
function requirePermission(string $permission): void
{
    requireLogin();
    if (!can($permission)) {
        denyAccess($permission);
    }
}

function denyAccess(string $permission): void
{
    logAudit('Unauthorized Access Attempt', 'Security', 'Blocked access to ' . requestPath() . " (needs '$permission')");
    createAlert('Unauthorized Access Attempt', 'medium', 'A user tried to open a restricted page: ' . requestPath(), currentUser()['id'] ?? null, 10);
    if (countRecentAudit('Unauthorized Access Attempt', 10) >= 3) {
        createAlert('Repeated Unauthorized Access', 'high', 'Three or more blocked page requests within 10 minutes', currentUser()['id'] ?? null, 10);
    }
    showErrorPage(403, 'Access denied', 'You do not have permission to open this page. This attempt has been recorded.');
}

/** Friendly error page (inside the layout when signed in). Ends the request. */
function showErrorPage(int $code, string $title, string $message): void
{
    http_response_code($code);
    $pageTitle = $title;
    $activeNav = '';
    require __DIR__ . '/header.php';
    echo '<div class="card error-card"><h2>' . e($code . ' – ' . $title) . '</h2><p>' . e($message) . '</p>'
       . '<a class="btn btn-primary" href="' . e(baseUrl(isLoggedIn() ? homePath() : 'login.php')) . '">Go back</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}
