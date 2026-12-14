<?php

require_once __DIR__ . '/includes/bootstrap.php';
redirect(isLoggedIn() ? homePath() : 'login.php');
