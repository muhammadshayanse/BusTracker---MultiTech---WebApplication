<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');

require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../includes/schedule.php';

try {
    if (!isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Please log in first.', 'error' => 'Please log in first.']);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Invalid request.', 'error' => 'Invalid request.']);
        exit;
    }

    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Please try again.', 'error' => 'Session expired. Please try again.']);
        exit;
    }

    $busId = (int)($_POST['bus_id'] ?? 0);
    $routeId = (int)($_POST['route_id'] ?? 0);
    $seatNumber = sanitize($_POST['seat_number'] ?? '');
    $journeyDate = sanitize($_POST['journey_date'] ?? '');
    $departureTime = sanitize($_POST['departure_time'] ?? '');
    $userId = (int)($_SESSION['user_id'] ?? 0);

    if (!$busId || !$routeId || !$seatNumber || !$journeyDate || !$departureTime || !$userId) {
        echo json_encode(['success' => false, 'message' => 'Missing booking details.', 'error' => 'Missing booking details.']);
        exit;
    }

    $bookingWindow = getBookingWindowForDate($journeyDate, null, $routeId, $pdo);
    if (!$bookingWindow['allowed']) {
        $message = $bookingWindow['message'] ?: getBookingHoursMessage();
        echo json_encode(['success' => false, 'message' => $message, 'error' => $message]);
        exit;
    }

    cleanupExpiredSeatLocks($pdo, $routeId, $journeyDate, $departureTime);

    $lockName = sprintf('seat_lock:%d:%s:%s', $busId, $journeyDate, $seatNumber);
    $lockStmt = $pdo->prepare("SELECT GET_LOCK(?, 5)");
    $lockStmt->execute([$lockName]);
    $gotLock = (int)($lockStmt->fetchColumn() ?? 0);
    if ($gotLock !== 1) {
        echo json_encode(['success' => false, 'message' => 'Unable to reserve this seat right now. Please try again.', 'error' => 'Unable to acquire lock.']);
        exit;
    }

    try {
        $checkBooked = $pdo->prepare("SELECT id FROM bookings WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND seat_number = ? AND status IN ('confirmed','pending') LIMIT 1");
        $checkBooked->execute([$busId, $journeyDate, $departureTime, $seatNumber]);
        if ($checkBooked->fetch()) {
            echo json_encode(['success' => false, 'message' => 'This seat is already booked.', 'error' => 'This seat is already booked.']);
            exit;
        }

        $pdo->prepare("DELETE FROM seat_locks WHERE user_id = ? AND bus_id = ? AND journey_date = ? AND route_id = ? AND departure_time = ? AND status = 'reserved'")
            ->execute([$userId, $busId, $journeyDate, $routeId, $departureTime]);

        $lockResult = createSeatLock($pdo, $busId, $routeId, $seatNumber, $journeyDate, $departureTime, $userId);
        if (!$lockResult) {
            echo json_encode(['success' => false, 'message' => 'This seat is already being reserved by another user.', 'error' => 'Seat reserved by another user.']);
            exit;
        }

        echo json_encode(['success' => true, 'message' => 'Seat reserved successfully.', 'expires_at' => $lockResult['expires_at'], 'seat_number' => $seatNumber]);
        exit;
    } finally {
        $pdo->prepare("SELECT RELEASE_LOCK(?)")->execute([$lockName]);
    }
} catch (Throwable $e) {
    error_log('ajax/seat_lock.php exception: ' . $e->getMessage());
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Unable to reserve seat. Please try again.', 'error' => 'Server error occurred.']);
    exit;
}
