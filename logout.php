<?php
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->logout('user');
flashMessage('success', 'You have been logged out successfully.');
redirect(APP_URL . '/login.php');
