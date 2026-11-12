<?php
/**
 * api/cancel_booking.php
 * POST-only AJAX endpoint — cancels a booking if departure is > 2 hours away.
 * All validation is server-side; client-side is an extra UX guard only.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/session.php';

header('Content-Type: application/json');

/* ── helpers ── */
function fail(string $msg, int $code = 400): never {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg]);
    exit;
}
function ok(array $data = []): never {
    echo json_encode(array_merge(['success' => true], $data));
    exit;
}

/* ── auth ── */
if (!isLoggedIn()) {
    fail('Please log in to cancel a booking.', 401);
}

/* ── method ── */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Invalid request method.', 405);
}

/* ── CSRF ── */
$token = $_POST['csrf_token'] ?? '';
if (!verifyCSRF($token)) {
    fail('Invalid security token. Please refresh the page.', 403);
}

/* ── input ── */
$bookingId = (int)($_POST['booking_id'] ?? 0);
if ($bookingId <= 0) {
    fail('Invalid booking ID.');
}

/* ── fetch booking (must belong to this user) ── */
$stmt = $pdo->prepare("
    SELECT id, user_id, status, seat_number, bus_id,
           journey_date, departure_time
    FROM bookings
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$bookingId, $_SESSION['user_id']]);
$booking = $stmt->fetch();

if (!$booking) {
    fail('Booking not found.', 404);
}

/* ── already cancelled / completed ── */
if ($booking['status'] === 'cancelled') {
    fail('This booking is already cancelled.');
}
if ($booking['status'] === 'completed') {
    fail('Completed bookings cannot be cancelled.');
}

/* ── 2-hour rule — use MySQL NOW() so server clock is authoritative ── */
$timeCheck = $pdo->prepare("
    SELECT TIMESTAMPDIFF(
        SECOND,
        NOW(),
        CONCAT(?, ' ', ?)
    ) AS seconds_until_departure
");
$timeCheck->execute([$booking['journey_date'], $booking['departure_time']]);
$row = $timeCheck->fetch();
$secondsLeft = (int)$row['seconds_until_departure'];

if ($secondsLeft < 7200) {   /* 7200 s = 2 hours */
    fail('Ticket cancellation is not allowed within 2 hours of departure.');
}

/* ── cancel + release seat in a transaction ── */
try {
    $pdo->beginTransaction();

    /* mark booking cancelled */
    $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?")
        ->execute([$bookingId]);

    /* release the seat: decrement passengers on the bus (if bus assigned) */
    if (!empty($booking['bus_id'])) {
        $pdo->prepare("
            UPDATE buses
            SET capacity = capacity + 1
            WHERE id = ?
        ")->execute([$booking['bus_id']]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fail('A database error occurred. Please try again.', 500);
}

/* ── return updated booking info for UI refresh ── */
ok([
    'message'    => 'Your ticket has been successfully cancelled.',
    'booking_id' => $bookingId,
]);
