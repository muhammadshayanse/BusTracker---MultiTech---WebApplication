<?php
// admin/ajax/send_tracking_link.php
// POST: driver_id → generate token → return WhatsApp link
header('Content-Type: application/json');
require_once '../../includes/config.php';
require_once '../../includes/session.php';

if (!isAdminLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']); exit;
}

$driverId = (int)($_POST['driver_id'] ?? 0);
$hours    = max(1, min(24, (int)($_POST['hours'] ?? 8))); // expiry: 1–24h

if (!$driverId) {
    echo json_encode(['success' => false, 'error' => 'driver_id required']); exit;
}

// Get driver + assigned bus
$driver = $pdo->prepare("
    SELECT d.*, da.bus_id,
           b.bus_number,
           r.name AS route_name
    FROM drivers d
    LEFT JOIN driver_assignments da ON da.driver_id = d.id AND da.status = 'active'
    LEFT JOIN buses b ON b.id = da.bus_id
    LEFT JOIN routes r ON r.id = b.route_id
    WHERE d.id = ?
    LIMIT 1
");
$driver->execute([$driverId]);
$driver = $driver->fetch();

if (!$driver) {
    echo json_encode(['success' => false, 'error' => 'Driver not found']); exit;
}

// Expire any old active tokens for this driver
$pdo->prepare("UPDATE driver_tracking_tokens SET status='expired' WHERE driver_id=? AND status='active'")
    ->execute([$driverId]);

// Generate new token
$token     = bin2hex(random_bytes(24));
$expiresAt = date('Y-m-d H:i:s', time() + $hours * 3600);

$pdo->prepare("
    INSERT INTO driver_tracking_tokens (driver_id, bus_id, token, expires_at, status, created_at)
    VALUES (?, ?, ?, ?, 'active', NOW())
")->execute([$driverId, $driver['bus_id'] ?: null, $token, $expiresAt]);

// Build tracking URL
$trackUrl = APP_URL . '/driver/track.php?token=' . $token;

// WhatsApp message
$msg = "Hello {$driver['name']}! 👋\n\n"
     . "Please open the link below to start live bus tracking.\n"
     . "After opening the page, allow location permission so your live location can be shared with the admin and passengers.\n\n"
     . "🔗 {$trackUrl}\n\n"
     . "Bus: " . ($driver['bus_number'] ?: 'Not assigned') . "\n"
     . "Route: " . ($driver['route_name'] ?: 'Not assigned') . "\n"
     . "Link expires in: {$hours} hour(s)\n\n"
     . "— KarachiRedBus Admin";

// Clean phone: remove spaces, dashes; ensure starts with country code
$phone = preg_replace('/[^0-9]/', '', $driver['phone']);
if (str_starts_with($phone, '0')) {
    $phone = '92' . substr($phone, 1); // Pakistan: 0300 → 92300
}

$waUrl = 'https://wa.me/' . $phone . '?text=' . rawurlencode($msg);

echo json_encode([
    'success'    => true,
    'track_url'  => $trackUrl,
    'wa_url'     => $waUrl,
    'driver'     => $driver['name'],
    'phone'      => $driver['phone'],
    'expires_at' => $expiresAt,
    'bus'        => $driver['bus_number'] ?: 'Not assigned',
]);
