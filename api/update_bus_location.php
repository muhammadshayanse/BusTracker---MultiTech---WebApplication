<?php
// api/update_bus_location.php
// POST endpoint: GPS device or admin updates a bus position.
// Body (JSON or form): bus_id, lat, lng, speed, heading, passengers, status

header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true) ?: $_POST;

$providedToken = (string)($_SERVER['HTTP_X_GPS_TOKEN'] ?? '');
$configuredToken = _env('GPS_UPDATE_TOKEN');
$validDevice = $configuredToken !== '' && hash_equals($configuredToken, $providedToken);
$validAdmin = isAdminLoggedIn()
    && verifyCSRF($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf_token'] ?? ''));

if (!$validDevice && !$validAdmin) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

$busId        = isset($data['bus_id']) ? (int)$data['bus_id'] : 0;
$lat          = isset($data['lat']) && is_numeric($data['lat']) ? (float)$data['lat'] : null;
$lng          = isset($data['lng']) && is_numeric($data['lng']) ? (float)$data['lng'] : null;
$speed        = !isset($data['speed']) || is_numeric($data['speed']) ? (float)($data['speed'] ?? 0) : NAN;
$heading      = !isset($data['heading']) || is_numeric($data['heading']) ? (float)($data['heading'] ?? 0) : NAN;
$passengers   = !isset($data['passengers']) || filter_var($data['passengers'], FILTER_VALIDATE_INT) !== false
    ? (int)($data['passengers'] ?? 0)
    : -1;
$status    = isset($data['status'])    ? $data['status']               : 'moving';

if (!$busId || $lat === null || $lng === null) {
    http_response_code(400);
    echo json_encode(['error' => 'bus_id, lat, lng required']);
    exit;
}

if (!is_finite($lat) || !is_finite($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180
    || !is_finite($speed) || $speed < 0 || $speed > 300 || !is_finite($heading)
    || $heading < 0 || $heading >= 360 || $passengers < 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Location or telemetry values are out of range']);
    exit;
}

$allowed = ['moving', 'stopped', 'idle'];
if (!in_array($status, $allowed)) $status = 'moving';

try {
    $busStmt = $pdo->prepare('SELECT capacity FROM buses WHERE id = ?');
    $busStmt->execute([$busId]);
    $capacity = $busStmt->fetchColumn();
    if ($capacity === false) {
        http_response_code(404);
        echo json_encode(['error' => 'Bus not found']);
        exit;
    }
    if ($passengers > (int)$capacity) {
        http_response_code(400);
        echo json_encode(['error' => 'Passenger count exceeds bus capacity']);
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO bus_locations (bus_id, latitude, longitude, speed, heading, passengers, status, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            latitude=VALUES(latitude), longitude=VALUES(longitude),
            speed=VALUES(speed), heading=VALUES(heading),
            passengers=VALUES(passengers), status=VALUES(status),
            updated_at=NOW()
    ");
    $stmt->execute([$busId, $lat, $lng, $speed, $heading, $passengers, $status]);
    echo json_encode(['success' => true, 'updated_at' => date('H:i:s')]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
