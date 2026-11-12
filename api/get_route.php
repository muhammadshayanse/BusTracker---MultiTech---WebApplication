<?php
// api/get_route.php
// Returns route meta + ordered stops for Google DirectionsService.

header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';

$routeId = filter_input(INPUT_GET, 'route_id', FILTER_VALIDATE_INT);
if (!$routeId || $routeId <= 0) {
    echo json_encode(['error' => 'Invalid route_id']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT r.id, r.name, r.distance_km, r.duration_minutes, r.base_fare,
               s1.name AS from_name, s1.latitude AS from_lat, s1.longitude AS from_lng,
               s2.name AS to_name,   s2.latitude AS to_lat,   s2.longitude AS to_lng
        FROM   routes r
        JOIN   stations s1 ON s1.id = r.from_station_id
        JOIN   stations s2 ON s2.id = r.to_station_id
        WHERE  r.id = ?
    ");
    $stmt->execute([$routeId]);
    $route = $stmt->fetch();

    if (!$route) {
        echo json_encode(['error' => 'Route not found']);
        exit;
    }

    $stmt2 = $pdo->prepare("
        SELECT id, stop_name, stop_order, latitude, longitude, distance_km
        FROM   route_stops
        WHERE  route_id = ?
        ORDER  BY stop_order ASC
    ");
    $stmt2->execute([$routeId]);
    $stops = $stmt2->fetchAll();

    // Waypoints = intermediate stops (not first, not last)
    $waypoints = [];
    for ($i = 1; $i < count($stops) - 1; $i++) {
        $waypoints[] = [
            'location' => ['lat' => (float)$stops[$i]['latitude'], 'lng' => (float)$stops[$i]['longitude']],
            'stopover' => true,
        ];
    }

    echo json_encode([
        'route_id'    => (int)$route['id'],
        'route_name'  => $route['name'],
        'distance_km' => (float)$route['distance_km'],
        'duration_min'=> (int)$route['duration_minutes'],
        'base_fare'   => (float)$route['base_fare'],
        'origin'      => ['lat' => (float)$route['from_lat'], 'lng' => (float)$route['from_lng'], 'name' => $route['from_name']],
        'destination' => ['lat' => (float)$route['to_lat'],   'lng' => (float)$route['to_lng'],   'name' => $route['to_name']],
        'waypoints'   => $waypoints,
        'stops'       => array_map(fn($s) => [
            'id'          => (int)$s['id'],
            'name'        => $s['stop_name'],
            'order'       => (int)$s['stop_order'],
            'lat'         => (float)$s['latitude'],
            'lng'         => (float)$s['longitude'],
            'distance_km' => (float)$s['distance_km'],
        ], $stops),
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
