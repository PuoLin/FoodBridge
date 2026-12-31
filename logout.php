<?php
require_once 'db.php';
require_once 'includes/auth_check.php';

// Buang semua maklumat login dari session
session_unset();
session_regenerate_id(true);

set_flash('success', 'You have been logged out.');
header('Location: ' . base_url('login.php'));
exit;
