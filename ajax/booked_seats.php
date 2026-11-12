<?php
// ajax/booked_seats.php — Returns booked seats as JSON
require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../includes/schedule.php';

header('Content-Type: application/json');

$busId = (int)($_GET['bus_id'] ?? 0);
$date  = sanitize($_GET['date'] ?? '');
$departureTime = sanitize($_GET['departure_time'] ?? '');
$lastSeen = (int)($_GET['last_seen'] ?? 0);
$stmt = null;
$lastChange = 0;

if (!$busId || !$date) {
    echo json_encode(['seats' => [], 'last_change' => 0]);
    exit;
}

$routeId = 0;
$routeStmt = $pdo->prepare("SELECT route_id FROM buses WHERE id = ?");
$routeStmt->execute([$busId]);
$routeRow = $routeStmt->fetch();
if ($routeRow) {
    $routeId = (int)($routeRow['route_id'] ?? 0);
}
$bookingWindow = getBookingWindowForDate($date, null, $routeId, $pdo);
cleanupExpiredSeatLocks($pdo);

if ($departureTime !== '') {
    $stmt = $pdo->prepare("SELECT seat_number FROM bookings WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND status IN ('confirmed','pending')");
    $stmt->execute([$busId, $date, $departureTime]);
} else {
    $stmt = $pdo->prepare("SELECT seat_number FROM bookings WHERE bus_id = ? AND journey_date = ? AND status IN ('confirmed','pending')");
    $stmt->execute([$busId, $date]);
}
$bookedSeats = array_column($stmt->fetchAll(), 'seat_number');

if ($departureTime !== '') {
    $lockStmt = $pdo->prepare("SELECT seat_number FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND status = 'reserved' AND expires_at > NOW()");
    $lockStmt->execute([$busId, $date, $departureTime]);
} else {
    $lockStmt = $pdo->prepare("SELECT seat_number FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND status = 'reserved' AND expires_at > NOW()");
    $lockStmt->execute([$busId, $date]);
}
$reservedSeats = array_column($lockStmt->fetchAll(), 'seat_number');

$lastChange = time();

echo json_encode([
    'seats' => $bookedSeats,
    'reserved_seats' => $reservedSeats,
    'booking_open' => $bookingWindow['allowed'],
    'message' => $bookingWindow['message'] ?: '',
    'last_change' => $lastChange,
]);
