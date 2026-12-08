<?php
/** SILONG - logout.php : POST only (with CSRF token) so a link on another site cannot log you out. */
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isLoggedIn()) {
    redirect(isLoggedIn() ? 'dashboard.php' : 'login.php');
}
verifyCsrf();
logoutUser();
session_start();
flash('success', 'You have been signed out.');
redirect('login.php');
