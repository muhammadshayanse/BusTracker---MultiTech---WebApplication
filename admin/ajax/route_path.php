<?php
/**
 * AJAX: Get full route path data for a bus.
 * Returns all stops with coordinates + current bus position state.
 */
require_once '../../includes/config.php';
require_once '../../includes/session.php';

header('Content-Type: application/json');

if (!isAdminLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$busId = (int)($_GET['bus_id'] ?? 0);
if (!$busId) {
    echo json_encode(['success' => false, 'error' => 'bus_id required']);
    exit;
}

try {
    // Fetch bus + route + driver
    $stmt = $pdo->prepare("
        SELECT b.id, b.bus_number, b.model, b.capacity, b.status, b.ac, b.wifi,
               b.route_id,
               d.name  AS driver_name,
               d.phone AS driver_phone,
               r.name  AS route_name,
               r.route_number,
               r.distance_km,
               r.duration_minutes,
               s1.name      AS from_name,
               s1.latitude  AS from_lat,
               s1.longitude AS from_lng,
               s2.name      AS to_name,
               s2.latitude  AS to_lat,
               s2.longitude AS to_lng
        FROM buses b
        LEFT JOIN drivers  d  ON b.driver_id        = d.id
        LEFT JOIN routes   r  ON b.route_id          = r.id
        LEFT JOIN stations s1 ON r.from_station_id   = s1.id
        LEFT JOIN stations s2 ON r.to_station_id     = s2.id
        WHERE b.id = ?
        LIMIT 1
    ");
    $stmt->execute([$busId]);
    $bus = $stmt->fetch();

    if (!$bus) {
        echo json_encode(['success' => false, 'error' => 'Bus not found']);
        exit;
    }

    // Fetch all stations on this route (from_station + intermediate via stops JSON + to_station)
    // The routes.stops column stores intermediate station IDs as JSON array e.g. [3,4]
    $stops = [];

    if ($bus['route_id']) {
        // Get route stops column
        $rStmt = $pdo->prepare("SELECT stops FROM routes WHERE id = ?");
        $rStmt->execute([$bus['route_id']]);
        $routeRow = $rStmt->fetch();
        $intermediateIds = json_decode($routeRow['stops'] ?? '[]', true) ?: [];

        // Build ordered station ID list: from → intermediates → to
        $fromStmt = $pdo->prepare("SELECT id FROM routes WHERE id = ?");
        // Get from/to station IDs
        $routeFull = $pdo->prepare("SELECT from_station_id, to_station_id FROM routes WHERE id = ?");
        $routeFull->execute([$bus['route_id']]);
        $routeData = $routeFull->fetch();

        $stationIds = array_merge(
            [$routeData['from_station_id']],
            array_filter(array_map('intval', $intermediateIds)),
            [$routeData['to_station_id']]
        );
        // Remove duplicates while preserving order
        $stationIds = array_values(array_unique($stationIds));

        if (count($stationIds) > 0) {
            $placeholders = implode(',', array_fill(0, count($stationIds), '?'));
            $sStmt = $pdo->prepare("SELECT id, name, latitude, longitude FROM stations WHERE id IN ($placeholders)");
            $sStmt->execute($stationIds);
            $stationMap = [];
            foreach ($sStmt->fetchAll() as $s) {
                $stationMap[$s['id']] = $s;
            }
            foreach ($stationIds as $sid) {
                if (isset($stationMap[$sid])) {
                    $stops[] = $stationMap[$sid];
                }
            }
        }
    }

    // Fallback: if no stops found, use from/to coords directly
    if (empty($stops)) {
        $stops = [
            ['id' => 0, 'name' => $bus['from_name'] ?? 'Start',
             'latitude' => $bus['from_lat'], 'longitude' => $bus['from_lng']],
            ['id' => 0, 'name' => $bus['to_name'] ?? 'End',
             'latitude' => $bus['to_lat'], 'longitude' => $bus['to_lng']],
        ];
    }

    // Fetch current bus tracking state from gps_tracking
    $gpsStmt = $pdo->prepare("
        SELECT latitude, longitude, speed, heading, status, recorded_at
        FROM gps_tracking WHERE bus_id = ? ORDER BY recorded_at DESC LIMIT 1
    ");
    $gpsStmt->execute([$busId]);
    $gps = $gpsStmt->fetch();

    echo json_encode([
        'success'    => true,
        'bus'        => [
            'id'          => (int)$bus['id'],
            'bus_number'  => $bus['bus_number'],
            'model'       => $bus['model'],
            'route_name'  => $bus['route_name'] ?? 'No Route',
            'route_number'=> $bus['route_number'] ?? '',
            'driver_name' => $bus['driver_name'] ?? 'N/A',
            'driver_phone'=> $bus['driver_phone'] ?? '',
            'distance_km' => (float)($bus['distance_km'] ?? 0),
            'duration_min'=> (int)($bus['duration_minutes'] ?? 0),
            'status'      => $bus['status'],
            'ac'          => (bool)$bus['ac'],
            'wifi'        => (bool)$bus['wifi'],
        ],
        'stops'      => array_values($stops),
        'gps'        => $gps ? [
            'lat'   => (float)$gps['latitude'],
            'lng'   => (float)$gps['longitude'],
            'speed' => (float)$gps['speed'],
        ] : null,
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
