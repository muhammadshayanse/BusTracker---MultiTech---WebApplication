<?php
// api/get_route_stops.php
// Returns ordered stops with lat/lng for a route_id.
// Used by animation.js to build OSRM path dynamically for any bus/route.

header('Content-Type: application/json');
header('Cache-Control: public, max-age=300'); // stops rarely change — cache 5 min

require_once __DIR__ . '/../includes/config.php';

$routeId = filter_input(INPUT_GET, 'route_id', FILTER_VALIDATE_INT);
if (!$routeId || $routeId <= 0) {
    echo json_encode(['error' => 'Invalid route_id']);
    exit;
}

try {
    // Try route_stops table first (has explicit lat/lng per stop)
    $stmt = $pdo->prepare("
        SELECT stop_name AS name, latitude, longitude, stop_order
        FROM   route_stops
        WHERE  route_id = ?
        ORDER  BY stop_order ASC
    ");
    $stmt->execute([$routeId]);
    $stops = $stmt->fetchAll();

    // Fallback: build from routes + stations (from_station → intermediates → to_station)
    if (empty($stops)) {
        $rStmt = $pdo->prepare("
            SELECT r.stops AS intermediate_ids,
                   s1.name AS from_name, s1.latitude AS from_lat, s1.longitude AS from_lng,
                   s2.name AS to_name,   s2.latitude AS to_lat,   s2.longitude AS to_lng
            FROM   routes r
            JOIN   stations s1 ON s1.id = r.from_station_id
            JOIN   stations s2 ON s2.id = r.to_station_id
            WHERE  r.id = ?
        ");
        $rStmt->execute([$routeId]);
        $route = $rStmt->fetch();

        if ($route) {
            $stops[] = ['name' => $route['from_name'], 'latitude' => $route['from_lat'], 'longitude' => $route['from_lng']];

            $intermediateIds = json_decode($route['intermediate_ids'] ?? '[]', true) ?: [];
            if (!empty($intermediateIds)) {
                $ph = implode(',', array_fill(0, count($intermediateIds), '?'));
                $sStmt = $pdo->prepare("SELECT id, name, latitude, longitude FROM stations WHERE id IN ($ph)");
                $sStmt->execute(array_map('intval', $intermediateIds));
                $stMap = [];
                foreach ($sStmt->fetchAll() as $s) { $stMap[$s['id']] = $s; }
                foreach ($intermediateIds as $sid) {
                    if (isset($stMap[$sid])) {
                        $stops[] = ['name' => $stMap[$sid]['name'], 'latitude' => $stMap[$sid]['latitude'], 'longitude' => $stMap[$sid]['longitude']];
                    }
                }
            }

            $stops[] = ['name' => $route['to_name'], 'latitude' => $route['to_lat'], 'longitude' => $route['to_lng']];
        }
    }

    if (empty($stops)) {
        echo json_encode(['error' => 'No stops found for route']);
        exit;
    }

    echo json_encode([
        'route_id' => $routeId,
        'stops'    => array_map(fn($s) => [
            'name' => $s['name'],
            'lat'  => (float)$s['latitude'],
            'lng'  => (float)$s['longitude'],
        ], $stops),
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
