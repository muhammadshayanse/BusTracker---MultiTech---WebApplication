<?php
require_once '../../includes/config.php';
require_once '../../includes/session.php';
requireAdmin();

header('Content-Type: application/json');

// Mark drivers offline if no ping in 30 seconds
try {
    $pdo->exec("UPDATE driver_accounts SET is_online=0
                WHERE is_online=1 AND last_seen < DATE_SUB(NOW(), INTERVAL 30 SECOND)");
} catch (Exception $e) {}

try {
    $rows = $pdo->query("
        SELECT
            d.id AS driver_id, d.name AS driver_name, d.phone,
            b.bus_number, b.model,
            r.name AS route_name,
            acc.gmail, acc.is_online, acc.last_seen,
            dl.latitude, dl.longitude, dl.speed, dl.heading, dl.updated_at
        FROM driver_accounts acc
        JOIN drivers d ON acc.driver_id = d.id
        LEFT JOIN driver_assignments da ON da.driver_id = d.id AND da.status = 'active'
        LEFT JOIN buses b  ON da.bus_id   = b.id
        LEFT JOIN routes r ON da.route_id = r.id
        LEFT JOIN driver_locations dl ON dl.driver_id = d.id
        WHERE acc.otp_verified = 1
        ORDER BY acc.is_online DESC, acc.last_seen DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $drivers = [];
    foreach ($rows as $row) {
        $drivers[] = [
            'driver_id'   => (int)$row['driver_id'],
            'driver_name' => $row['driver_name'],
            'phone'       => $row['phone'],
            'bus_number'  => $row['bus_number'] ?? 'N/A',
            'model'       => $row['model'] ?? '',
            'route_name'  => $row['route_name'] ?? 'No route',
            'gmail'       => $row['gmail'],
            'is_online'   => (bool)$row['is_online'],
            'last_seen'   => $row['last_seen'] ? date('H:i:s', strtotime($row['last_seen'])) : null,
            'lat'         => $row['latitude']  ? (float)$row['latitude']  : null,
            'lng'         => $row['longitude'] ? (float)$row['longitude'] : null,
            'speed'       => (float)($row['speed'] ?? 0),
            'heading'     => (float)($row['heading'] ?? 0),
            'updated_at'  => $row['updated_at'] ? date('H:i:s', strtotime($row['updated_at'])) : null,
        ];
    }

    echo json_encode(['success' => true, 'drivers' => $drivers, 'count' => count($drivers)]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage(), 'drivers' => []]);
}
