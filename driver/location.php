<?php
require_once '../includes/config.php';

header('Content-Type: application/json');

// Read JSON body
$body = json_decode(file_get_contents('php://input'), true);
if (!$body || empty($body['token'])) {
    echo json_encode(['success' => false, 'error' => 'No token']);
    exit;
}

$token = $body['token'];

// Validate token
$acc = $pdo->prepare("SELECT driver_id FROM driver_accounts WHERE session_token = ? AND otp_verified = 1");
$acc->execute([$token]);
$acc = $acc->fetch();

if (!$acc) {
    echo json_encode(['success' => false, 'error' => 'Invalid token']);
    exit;
}

$driverId = (int)$acc['driver_id'];

// ── Offline signal ────────────────────────────────────────────
if (!empty($body['offline'])) {
    $pdo->prepare("UPDATE driver_accounts SET is_online=0, last_seen=NOW() WHERE driver_id=?")
        ->execute([$driverId]);
    echo json_encode(['success' => true]);
    exit;
}

// ── Ping (keep-alive, no location) ───────────────────────────
if (!empty($body['ping'])) {
    $pdo->prepare("UPDATE driver_accounts SET is_online=1, last_seen=NOW() WHERE driver_id=?")
        ->execute([$driverId]);
    echo json_encode(['success' => true]);
    exit;
}

// ── Location push ─────────────────────────────────────────────
$lat     = isset($body['lat'])     ? (float)$body['lat']     : null;
$lng     = isset($body['lng'])     ? (float)$body['lng']     : null;
$speed   = isset($body['speed'])   ? (float)$body['speed']   : 0;
$heading = isset($body['heading']) ? (float)$body['heading'] : 0;

if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    echo json_encode(['success' => false, 'error' => 'Invalid coordinates']);
    exit;
}

// Get assigned bus_id
$busRow = $pdo->prepare("SELECT bus_id FROM driver_assignments WHERE driver_id=? AND status='active' ORDER BY assigned_at DESC LIMIT 1");
$busRow->execute([$driverId]);
$busId = $busRow->fetchColumn() ?: null;

// Upsert driver_locations (one row per driver)
$pdo->prepare("INSERT INTO driver_locations (driver_id, bus_id, latitude, longitude, speed, heading, updated_at)
               VALUES (?, ?, ?, ?, ?, ?, NOW())
               ON DUPLICATE KEY UPDATE
                   bus_id=VALUES(bus_id), latitude=VALUES(latitude), longitude=VALUES(longitude),
                   speed=VALUES(speed), heading=VALUES(heading), updated_at=NOW()")
    ->execute([$driverId, $busId, $lat, $lng, $speed, $heading]);

// Update driver online status + last_seen
$pdo->prepare("UPDATE driver_accounts SET is_online=1, last_seen=NOW() WHERE driver_id=?")
    ->execute([$driverId]);

// Also push to gps_tracking history table
try {
    if ($busId) {
        $mvStatus = $speed > 2 ? 'moving' : ($speed > 0 ? 'idle' : 'stopped');
        $pdo->prepare("INSERT INTO gps_tracking (bus_id, latitude, longitude, speed, heading, status)
                       VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$busId, $lat, $lng, $speed, $heading, $mvStatus]);
    }
} catch (Exception $e) {}

echo json_encode(['success' => true, 'driver_id' => $driverId, 'bus_id' => $busId]);
