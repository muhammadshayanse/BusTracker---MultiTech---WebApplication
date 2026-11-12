<?php
require_once '../includes/config.php';
require_once '../includes/session.php';

// Admin login is now handled from main login.php
// Direct access to this file redirects accordingly
if (isAdminLoggedIn()) {
    redirect(APP_URL . '/admin/dashboard.php');
} else {
    redirect(APP_URL . '/login.php');
}
