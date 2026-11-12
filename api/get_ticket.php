<?php
/**
 * api/get_ticket.php
 * Returns full ticket JSON for a given booking_id.
 * Auth: user must own the booking (or be admin).
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/session.php';

header('Content-Type: application/json');

function fail(string $m, int $c = 400): never {
    http_response_code($c);
    echo json_encode(['success' => false, 'message' => $m]);
    exit;
}

if (!isLoggedIn()) fail('Unauthenticated.', 401);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) fail('Invalid booking ID.');

$stmt = $pdo->prepare("
    SELECT bk.*,
           r.name        AS route_name,
           s1.name       AS from_name,
           s2.name       AS to_name,
           b.bus_number,
           b.model       AS bus_model,
           b.ac,
           d.name        AS driver_name,
           p.method      AS payment_method,
           p.payment_ref
    FROM bookings bk
    JOIN routes   r  ON bk.route_id        = r.id
    JOIN stations s1 ON r.from_station_id  = s1.id
    JOIN stations s2 ON r.to_station_id    = s2.id
    LEFT JOIN buses   b ON bk.bus_id       = b.id
    LEFT JOIN drivers d ON b.driver_id     = d.id
    LEFT JOIN payments p ON p.booking_id   = bk.id
    WHERE bk.id = ? AND bk.user_id = ?
");
$stmt->execute([$id, $_SESSION['user_id']]);
$t = $stmt->fetch();

if (!$t) fail('Booking not found.', 404);

echo json_encode(['success' => true, 'ticket' => $t]);
