<?php
/**
 * SILONG - includes/bootstrap.php
 * Every page starts with this one file: configuration, security headers,
 * session and all helper libraries.
 */
if (defined('SILONG_BOOTSTRAPPED')) {
    return;
}
define('SILONG_BOOTSTRAPPED', true);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

define('BASE_URL', env('APP_BASE_URL', '/silong'));
date_default_timezone_set('Asia/Manila');

// Never show PHP errors to visitors; write them to the private log instead.
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e) {
    logSystemError(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><title>SILONG</title><p style="font-family:sans-serif;padding:2rem">'
       . 'Something went wrong. Please try again or contact the administrator.</p>';
});

// Browser-side protections
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdnjs.cloudflare.com; "
     . "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com; "
     . "font-src 'self' https://cdnjs.cloudflare.com https://fonts.gstatic.com; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');

foreach (['functions', 'csrf', 'audit', 'alerts', 'permissions', 'auth', 'billing_logic'] as $lib) {
    require_once __DIR__ . '/' . $lib . '.php';
}

startSecureSession();
