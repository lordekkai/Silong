<?php
/**
 * SILONG - includes/portal.php : helpers for the Tenant Portal.
 * The tenant is ALWAYS taken from the signed-in account on the server, never from the URL or a form,
 * so a tenant can never ask for somebody else's data by changing a number.
 */
if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

/** Require a signed-in tenant account and return that tenant's record. */
function requirePortalTenant(): array
{
    requireLogin();
    if ((currentUser()['role'] ?? '') !== 'tenant') {          // staff and admin have their own pages
        redirect(homePath());
    }
    $s = getDB()->prepare('SELECT t.*, r.room_number, r.room_type FROM users u
                           JOIN tenants t ON t.id = u.tenant_id LEFT JOIN rooms r ON r.id = t.room_id
                           WHERE u.id = ? AND t.is_deleted = 0');
    $s->execute([currentUser()['id']]);
    $tenant = $s->fetch();
    if (!$tenant) {
        showErrorPage(403, 'Account not linked', 'Your account is not linked to a tenant record. Please contact the boarding house owner.');
    }
    return $tenant;
}
