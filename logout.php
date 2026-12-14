<?php

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isLoggedIn()) {
    redirect(isLoggedIn() ? 'dashboard.php' : 'login.php');
}
verifyCsrf();
logoutUser();
session_start();
flash('success', 'You have been signed out.');
redirect('login.php');
