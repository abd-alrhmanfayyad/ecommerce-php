<?php
// auth/logout.php
// Logs the user out. POST only, with CSRF (a plain link could be triggered by another site).

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
verify_csrf();

// Remember who it was BEFORE emptying the session: admins go back to their own login page
$was_admin = ($_SESSION['user_role'] ?? '') === 'admin';

// Empty the session and get a new id (the old session is deleted)
$_SESSION = [];
session_regenerate_id(true);

set_flash('success', 'You have been logged out.');
redirect($was_admin ? 'admin/login.php' : 'auth/login.php');