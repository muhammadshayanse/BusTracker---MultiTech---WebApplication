<?php
// admin/ajax/revoke_tracking_token.php
header('Content-Type: application/json');
require_once '../../includes/config.php';
require_once '../../includes/session.php';

if (!isAdminLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']); exit;
}

$driverId = (int)($_POST['driver_id'] ?? 0);
if (!$driverId) {
    echo json_encode(['success' => false, 'error' => 'driver_id required']); exit;
}

$pdo->prepare("UPDATE driver_tracking_tokens SET status='revoked' WHERE driver_id=? AND status='active'")
    ->execute([$driverId]);

echo json_encode(['success' => true]);
