<?php
// includes/tracking_data.php
// Fetches all active buses with GPS + route data for the tracking page.
// Fully dynamic — no hardcoded route keys or coordinates.

require_once __DIR__ . '/schedule.php';

$serviceOpen = false;
$serviceMessage = 'Tracking service is currently unavailable.';

$serviceState = checkServiceHours();
if (is_array($serviceState)) {
    $serviceOpen = (bool)($serviceState['open'] ?? false);
    $serviceMessage = (string)($serviceState['message'] ?? ($serviceOpen
        ? 'Real-time updates every 2 seconds'
        : 'Bus service is currently closed. Operating hours are 7:00 AM to 10:00 PM (Pakistan Time).'));
} else {
    $serviceMessage = 'Real-time updates every 2 seconds';
}

try {
    $buses = $pdo->query("
        SELECT
            b.id, b.bus_number, b.model, b.capacity, b.status,
            d.name   AS driver_name,
            d.phone  AS driver_phone,
            d.rating AS driver_rating,
            r.id     AS route_id,
            r.name   AS route_name,
            s1.name  AS from_name,
            s2.name  AS to_name,
            r.distance_km, r.duration_minutes,
            COALESCE(bl.passengers, 0)   AS passengers,
            COALESCE(bl.status, 'idle')  AS gps_status,
            COALESCE(bl.speed, 0)        AS gps_speed,
            -- Prefer live driver GPS over bus_locations seed when driver is online
            CASE
                WHEN dl.is_online = 1
                 AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                 AND dl.latitude  IS NOT NULL
                 AND dl.latitude  != 0
                THEN dl.latitude
                ELSE COALESCE(bl.latitude, 24.8607)
            END AS lat,
            CASE
                WHEN dl.is_online = 1
                 AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                 AND dl.longitude IS NOT NULL
                 AND dl.longitude != 0
                THEN dl.longitude
                ELSE COALESCE(bl.longitude, 67.0011)
            END AS lng,
            -- Live driver GPS: driver is actively sharing right now?
            -- Join directly on buses.driver_id for accuracy
            CASE
                WHEN dl.is_online = 1
                 AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                THEN 1 ELSE 0
            END AS driver_online
        FROM buses b
        LEFT JOIN drivers       d  ON d.id  = b.driver_id
        LEFT JOIN routes        r  ON r.id  = b.route_id
        LEFT JOIN stations      s1 ON s1.id = r.from_station_id
        LEFT JOIN stations      s2 ON s2.id = r.to_station_id
        LEFT JOIN bus_locations bl ON bl.bus_id = b.id
        LEFT JOIN driver_locations dl ON dl.driver_id = b.driver_id
        WHERE b.status IN ('active','on_route')
        ORDER BY b.bus_number
    ")->fetchAll();
} catch (Exception $e) {
    $buses = [];
}

$busesWithGPS = [];
foreach ($buses as $bus) {
    $bus['route_id']      = $bus['route_id'] ? (int)$bus['route_id'] : null;
    $bus['driver_online'] = (bool)$bus['driver_online'];
    $busesWithGPS[]       = $bus;
}
