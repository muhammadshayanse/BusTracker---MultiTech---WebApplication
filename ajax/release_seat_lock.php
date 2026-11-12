<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../includes/schedule.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Please log in first.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request.']);
    exit;
}

if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'error' => 'Session expired. Please try again.']);
    exit;
}

$busId = (int)($_POST['bus_id'] ?? 0);
$seatNumber = sanitize($_POST['seat_number'] ?? '');
$journeyDate = sanitize($_POST['journey_date'] ?? '');
$departureTime = sanitize($_POST['departure_time'] ?? '');
$userId = (int)$_SESSION['user_id'];

if (!$busId || !$seatNumber || !$journeyDate || !$departureTime) {
    echo json_encode(['success' => false, 'error' => 'Missing release details.']);
    exit;
}

releaseSeatLock($pdo, $busId, $seatNumber, $journeyDate, $userId, $departureTime);

echo json_encode(['success' => true]);
