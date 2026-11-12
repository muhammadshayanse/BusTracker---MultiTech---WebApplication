<?php
// driver/location_token.php — receives GPS from driver/track.php (token-based, no session)
header('Content-Type: application/json');
require_once '../includes/config.php';

$body = json_decode(file_get_contents('php://input'), true);
if (!$body || empty($body['token'])) {
    echo json_encode(['success' => false, 'error' => 'No token']); exit;
}

$rawToken = trim($body['token']);

// Validate token — must be 'used' (accepted) or 'active', not expired/revoked
$row = $pdo->prepare("
    SELECT t.driver_id, t.bus_id, t.status, t.expires_at
    FROM driver_tracking_tokens t
    WHERE t.token = ?
    LIMIT 1
");
$row->execute([$rawToken]);
$row = $row->fetch();

if (!$row) {
    echo json_encode(['success' => false, 'error' => 'Invalid token']); exit;
}
if ($row['status'] === 'revoked') {
    echo json_encode(['success' => false, 'revoked' => true]); exit;
}
if ($row['status'] === 'expired' || strtotime($row['expires_at']) < time()) {
    $pdo->prepare("UPDATE driver_tracking_tokens SET status='expired' WHERE token=?")->execute([$rawToken]);
    echo json_encode(['success' => false, 'revoked' => true]); exit;
}

$driverId = (int)$row['driver_id'];
$busId    = $row['bus_id'] ? (int)$row['bus_id'] : null;

// ── Offline signal ────────────────────────────────────────────
if (!empty($body['offline'])) {
    // Set updated_at to a past time so the 60s live-window check immediately excludes this driver
    $pdo->prepare("UPDATE driver_locations SET is_online=0, updated_at=DATE_SUB(NOW(), INTERVAL 120 SECOND) WHERE driver_id=?")
        ->execute([$driverId]);
    if ($busId) {
        $pdo->prepare("UPDATE bus_locations SET status='idle', speed=0, updated_at=NOW() WHERE bus_id=?")
            ->execute([$busId]);
    }
    echo json_encode(['success' => true]); exit;
}

// ── Location push ─────────────────────────────────────────────
$lat     = isset($body['lat'])     ? (float)$body['lat']     : null;
$lng     = isset($body['lng'])     ? (float)$body['lng']     : null;
$speed   = isset($body['speed'])   ? (float)$body['speed']   : 0;
$heading = isset($body['heading']) ? (float)$body['heading'] : 0;

if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180
    || ($lat == 0 && $lng == 0)) {
    echo json_encode(['success' => false, 'error' => 'Invalid coordinates']); exit;
}

// If bus_id not in token, try active assignment
if (!$busId) {
    $r = $pdo->prepare("SELECT bus_id FROM driver_assignments WHERE driver_id=? AND status='active' ORDER BY assigned_at DESC LIMIT 1");
    $r->execute([$driverId]);
    $busId = $r->fetchColumn() ?: null;
}

// Upsert driver_locations
$pdo->prepare("
    INSERT INTO driver_locations (driver_id, bus_id, latitude, longitude, speed, heading, is_online, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
    ON DUPLICATE KEY UPDATE
        bus_id=VALUES(bus_id), latitude=VALUES(latitude), longitude=VALUES(longitude),
        speed=VALUES(speed), heading=VALUES(heading), is_online=1, updated_at=NOW()
")->execute([$driverId, $busId, $lat, $lng, $speed, $heading]);

// Also update bus_locations for the tracking map
if ($busId) {
    $mvStatus = $speed > 2 ? 'moving' : ($speed > 0 ? 'idle' : 'stopped');
    // Get route_id from buses table to keep it accurate
    $routeRow = $pdo->prepare("SELECT route_id FROM buses WHERE id=? LIMIT 1");
    $routeRow->execute([$busId]);
    $routeId = $routeRow->fetchColumn() ?: null;

    $pdo->prepare("
        INSERT INTO bus_locations (bus_id, route_id, latitude, longitude, speed, heading, status, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            route_id=VALUES(route_id), latitude=VALUES(latitude), longitude=VALUES(longitude),
            speed=VALUES(speed), heading=VALUES(heading),
            status=VALUES(status), updated_at=NOW()
    ")->execute([$busId, $routeId, $lat, $lng, $speed, $heading, $mvStatus]);
}

echo json_encode(['success' => true, 'driver_id' => $driverId, 'bus_id' => $busId]);
