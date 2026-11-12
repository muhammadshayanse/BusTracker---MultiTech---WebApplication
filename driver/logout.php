<?php
require_once '../includes/config.php';
require_once '../includes/session.php';

if (!empty($_SESSION['driver_token'])) {
    $pdo->prepare("UPDATE driver_accounts SET is_online=0, session_token=NULL, last_seen=NOW()
                   WHERE session_token=?")
        ->execute([$_SESSION['driver_token']]);
}

unset($_SESSION['driver_token'], $_SESSION['driver_id'], $_SESSION['driver_name'], $_SESSION['driver_gmail']);

header('Location: ' . APP_URL . '/driver/');
exit;
