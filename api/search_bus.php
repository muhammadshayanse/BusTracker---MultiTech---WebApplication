<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../includes/config.php';

$busNumber = trim($_GET['bus_number'] ?? '');
$trackId   = trim($_GET['track_id']   ?? '');
$routeId   = (int)($_GET['route_id']  ?? 0);

if (!$busNumber && !$trackId) {
    echo json_encode(['found' => false, 'message' => 'Bus number is required.']);
    exit;
}

try {
    // Search by tracking ID first if provided
    if ($trackId) {
        $stmt = $pdo->prepare("
            SELECT b.id, b.bus_number, r.id AS route_id, r.name AS route_name
            FROM bookings bk
            JOIN buses b ON b.id = bk.bus_id
            LEFT JOIN routes r ON r.id = b.route_id
            WHERE bk.booking_reference = ? AND b.status != 'maintenance'
            LIMIT 1
        ");
        $stmt->execute([$trackId]);
        $row = $stmt->fetch();
        if ($row) {
            echo json_encode(['found' => true, 'bus_id' => (int)$row['id'], 'bus_number' => $row['bus_number'], 'route_name' => $row['route_name']]);
            exit;
        }
    }

    // Search by bus number (+ optional route filter)
    $sql = "
        SELECT b.id, b.bus_number, r.id AS route_id, r.name AS route_name
        FROM buses b
        LEFT JOIN routes r ON r.id = b.route_id
        WHERE b.bus_number = ? AND b.status != 'maintenance'
    ";
    $params = [$busNumber];
    if ($routeId > 0) {
        $sql .= " AND b.route_id = ?";
        $params[] = $routeId;
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    if ($row) {
        echo json_encode(['found' => true, 'bus_id' => (int)$row['id'], 'bus_number' => $row['bus_number'], 'route_name' => $row['route_name']]);
    } else {
        echo json_encode(['found' => false, 'message' => 'No active bus found with that number. Please check and try again.']);
    }
} catch (Exception $e) {
    echo json_encode(['found' => false, 'message' => 'Server error. Please try again.']);
}
