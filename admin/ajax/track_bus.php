<?php
/**
 * AJAX endpoint: Track Bus by Number
 * Returns bus info + latest GPS coordinates as JSON.
 * Called every 5 seconds from dashboard.php
 */
require_once '../../includes/config.php';
require_once '../../includes/session.php';

header('Content-Type: application/json');

// Only allow admin + AJAX requests
if (!isAdminLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$busNumber = trim($_GET['bus_number'] ?? '');
if ($busNumber === '') {
    echo json_encode(['success' => false, 'error' => 'Bus number required']);
    exit;
}

try {
    // Fetch bus with driver and route info
    $stmt = $pdo->prepare("
        SELECT
            b.id, b.bus_number, b.model, b.capacity, b.status, b.ac, b.wifi,
            d.name  AS driver_name,
            d.phone AS driver_phone,
            d.rating AS driver_rating,
            r.name  AS route_name,
            s1.name AS from_name,
            s2.name AS to_name,
            r.distance_km,
            r.duration_minutes
        FROM buses b
        LEFT JOIN drivers  d  ON b.driver_id        = d.id
        LEFT JOIN routes   r  ON b.route_id          = r.id
        LEFT JOIN stations s1 ON r.from_station_id   = s1.id
        LEFT JOIN stations s2 ON r.to_station_id     = s2.id
        WHERE b.bus_number = ?
        LIMIT 1
    ");
    $stmt->execute([$busNumber]);
    $bus = $stmt->fetch();

    if (!$bus) {
        echo json_encode(['success' => false, 'error' => 'Bus not found']);
        exit;
    }

    // Fetch latest GPS — prefer live driver GPS, fall back to bus_locations
    $liveStmt = $pdo->prepare("
        SELECT dl.latitude, dl.longitude, dl.speed, dl.heading, dl.is_online, dl.updated_at
        FROM driver_locations dl
        JOIN buses b ON b.driver_id = dl.driver_id AND b.id = ?
        WHERE dl.is_online = 1
          AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
        ORDER BY dl.updated_at DESC LIMIT 1
    ");
    $liveStmt->execute([$bus['id']]);
    $liveGps = $liveStmt->fetch() ?: null;

    $gpsStmt = $pdo->prepare("
        SELECT latitude, longitude, speed, heading, status, updated_at AS recorded_at
        FROM bus_locations WHERE bus_id = ? LIMIT 1
    ");
    $gpsStmt->execute([$bus['id']]);
    $gps = $gpsStmt->fetch() ?: null;

    // Use real GPS only — never fake coordinates
    if ($liveGps) {
        $lat   = (float)$liveGps['latitude'];
        $lng   = (float)$liveGps['longitude'];
        $speed = (float)$liveGps['speed'];
        $isLive = true;
    } elseif ($gps && (float)$gps['latitude'] != 0 && (float)$gps['longitude'] != 0
              && !((float)$gps['latitude'] == 24.8607 && (float)$gps['longitude'] == 67.0011)) {
        $lat   = (float)$gps['latitude'];
        $lng   = (float)$gps['longitude'];
        $speed = (float)$gps['speed'];
        $isLive = false;
    } else {
        // No real GPS available — do NOT fake it
        echo json_encode([
            'success'      => true,
            'bus_number'   => $bus['bus_number'],
            'model'        => $bus['model'],
            'driver_name'  => $bus['driver_name']  ?? 'N/A',
            'driver_phone' => $bus['driver_phone'] ?? '',
            'driver_rating'=> number_format((float)($bus['driver_rating'] ?? 5), 1),
            'route_name'   => $bus['route_name']   ?? 'No Route Assigned',
            'from_name'    => $bus['from_name']    ?? '',
            'to_name'      => $bus['to_name']      ?? '',
            'distance_km'  => $bus['distance_km']  ?? 0,
            'capacity'     => (int)$bus['capacity'],
            'ac'           => (bool)$bus['ac'],
            'wifi'         => (bool)$bus['wifi'],
            'lat'          => null,
            'lng'          => null,
            'speed'        => 0,
            'eta'          => 0,
            'status_label' => 'Waiting for GPS',
            'status_color' => '#6B7280',
            'last_updated' => date('H:i:s'),
            'gps_available'=> false,
        ]);
        exit;
    }

    // Status based on real GPS speed
    if ($speed == 0) {
        $statusLabel = 'Stopped';
        $statusColor = '#d97706';
    } elseif ($speed < 10) {
        $statusLabel = 'Slow';
        $statusColor = '#d97706';
    } else {
        $statusLabel = $isLive ? 'Live' : 'Moving';
        $statusColor = $isLive ? '#16a34a' : '#2563eb';
    }

    // ETA: rough estimate based on route duration and speed
    $eta = ($bus['duration_minutes'] && $speed > 0)
        ? max(1, (int)($bus['duration_minutes'] * 0.5))
        : 0;

    echo json_encode([
        'success'       => true,
        'bus_number'    => $bus['bus_number'],
        'model'         => $bus['model'],
        'driver_name'   => $bus['driver_name']   ?? 'N/A',
        'driver_phone'  => $bus['driver_phone']  ?? '',
        'driver_rating' => number_format((float)($bus['driver_rating'] ?? 5), 1),
        'route_name'    => $bus['route_name']    ?? 'No Route Assigned',
        'from_name'     => $bus['from_name']     ?? '',
        'to_name'       => $bus['to_name']       ?? '',
        'distance_km'   => $bus['distance_km']   ?? 0,
        'capacity'      => (int)$bus['capacity'],
        'ac'            => (bool)$bus['ac'],
        'wifi'          => (bool)$bus['wifi'],
        'lat'           => round($lat, 6),
        'lng'           => round($lng, 6),
        'speed'         => round($speed, 1),
        'eta'           => $eta,
        'status_label'  => $statusLabel,
        'status_color'  => $statusColor,
        'last_updated'  => date('H:i:s'),
        'gps_available' => true,
        'is_live'       => $isLive,
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
