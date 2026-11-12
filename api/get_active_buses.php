<?php
// api/get_active_buses.php
// Returns all active buses with basic info for auto-discovery on the tracking page.
// Called every 10s by gps.js to detect new buses that came online after page load.

header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schedule.php';

try {
    $stmt = $pdo->query("
        SELECT
            b.id, b.bus_number, b.model, b.capacity, b.status,
            b.route_id,
            d.name   AS driver_name,
            d.phone  AS driver_phone,
            d.rating AS driver_rating,
            r.name   AS route_name,
            COALESCE(bl.passengers, 0)   AS passengers,
            COALESCE(bl.status, 'idle')  AS gps_status,
            COALESCE(bl.speed, 0)        AS gps_speed,
            COALESCE(bl.latitude,  24.8607) AS lat,
            COALESCE(bl.longitude, 67.0011) AS lng,
            CASE
                WHEN dl.is_online = 1
                 AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                THEN 1 ELSE 0
            END AS driver_online
        FROM buses b
        LEFT JOIN drivers          d  ON d.id  = b.driver_id
        LEFT JOIN routes           r  ON r.id  = b.route_id
        LEFT JOIN bus_locations    bl ON bl.bus_id = b.id
        LEFT JOIN driver_locations dl ON dl.driver_id = b.driver_id
        WHERE b.status IN ('active','on_route')
        ORDER BY b.bus_number
    ");

    $buses = [];
    foreach ($stmt->fetchAll() as $bus) {
        $buses[] = [
            'id'            => (int)$bus['id'],
            'bus_number'    => $bus['bus_number'],
            'model'         => $bus['model'],
            'capacity'      => (int)$bus['capacity'],
            'status'        => $bus['status'],
            'route_id'      => $bus['route_id'] ? (int)$bus['route_id'] : null,
            'route_name'    => $bus['route_name'] ?? '',
            'driver_name'   => $bus['driver_name'] ?? '',
            'driver_phone'  => $bus['driver_phone'] ?? '',
            'driver_rating' => (float)($bus['driver_rating'] ?? 5.0),
            'passengers'    => (int)$bus['passengers'],
            'gps_status'    => $bus['gps_status'],
            'gps_speed'     => (float)$bus['gps_speed'],
            'driver_online' => (bool)$bus['driver_online'],
            'lat'           => (float)$bus['lat'],
            'lng'           => (float)$bus['lng'],
        ];
    }

    $serviceState = checkServiceHours();
    $serviceOpen = $serviceState['open'];
    $serviceMessage = $serviceState['open']
        ? 'Real-time updates every 2 seconds'
        : 'Bus service is currently closed. Operating hours are 7:00 AM to 10:00 PM (Pakistan Time).';

    echo json_encode([
        'service_open' => $serviceOpen,
        'service_message' => $serviceMessage,
        'buses' => $buses,
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
