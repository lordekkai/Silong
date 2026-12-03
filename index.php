<?php
/** SILONG - index.php : send visitors to the right place. */
require_once __DIR__ . '/includes/bootstrap.php';
redirect(isLoggedIn() ? 'dashboard.php' : 'login.php');
