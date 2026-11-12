<?php
require_once '../includes/config.php';
require_once '../includes/session.php';

// Unset all admin session keys
unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);

// If no user session is active either, destroy the whole session
if (!isset($_SESSION['user_id'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']
        );
    }
    session_destroy();
}

// Redirect to the unified login page (not admin/login.php which would loop)
redirect(APP_URL . '/login.php');
