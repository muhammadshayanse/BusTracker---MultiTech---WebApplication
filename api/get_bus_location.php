<?php
// api/get_bus_location.php
// Returns live GPS position + full bus info for one bus.
// Called every 2 s by gps.js. Simulates realistic movement along route stops.

header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schedule.php';

$busId = filter_input(INPUT_GET, 'bus_id', FILTER_VALIDATE_INT)
       ?? (isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : 0);
if (!$busId || $busId <= 0) {
    echo json_encode(['error' => 'Invalid bus_id']);
    exit;
}

try {
    // Query from buses as primary — works even if bus_locations row doesn't exist yet.
    // location_token.php creates the bus_locations row on first GPS push, but we
    // must not fail before that happens.
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(bl.latitude,  24.8607) AS latitude,
            COALESCE(bl.longitude, 67.0011) AS longitude,
            COALESCE(bl.speed,  0)          AS speed,
            COALESCE(bl.heading, 0)         AS heading,
            COALESCE(bl.passengers, 0)      AS passengers,
            COALESCE(bl.status, 'idle')     AS status,
            COALESCE(bl.stop_index, 0)      AS stop_index,
            COALESCE(bl.route_id, b.route_id) AS route_id,
            b.bus_number, b.capacity, b.model, b.status AS bus_status,
            d.name   AS driver_name,
            d.phone  AS driver_phone,
            d.rating AS driver_rating,
            r.name   AS route_name,
            r.distance_km, r.duration_minutes
        FROM   buses b
        LEFT JOIN bus_locations bl ON bl.bus_id = b.id
        LEFT JOIN drivers d ON d.id = b.driver_id
        LEFT JOIN routes  r ON r.id = COALESCE(bl.route_id, b.route_id)
        WHERE  b.id = ?
    ");
    $stmt->execute([$busId]);
    $row = $stmt->fetch();

    if (!$row) {
        echo json_encode(['error' => 'Bus not found']);
        exit;
    }

    $serviceState = checkServiceHours();
    $serviceOpen = $serviceState['open'];
    $serviceMessage = $serviceState['message'];

    if (!$serviceOpen) {
        $outLat    = (float)$row['latitude'];
        $outLng    = (float)$row['longitude'];
        $outSpeed  = (float)$row['speed'];
        $outHdg    = (float)$row['heading'];
        $updatedAt = date('H:i:s');

        if ($outLat === 0 && $outLng === 0) {
            $outLat = 24.8607;
            $outLng = 67.0011;
        }

        echo json_encode([
            'bus_id'         => $busId,
            'bus_number'     => $row['bus_number'],
            'model'          => $row['model'],
            'capacity'       => (int)$row['capacity'],
            'passengers'     => (int)$row['passengers'],
            'driver_name'    => $row['driver_name']   ?? 'N/A',
            'driver_phone'   => $row['driver_phone']  ?? '',
            'driver_rating'  => (float)($row['driver_rating'] ?? 5.0),
            'route_id'       => (int)$row['route_id'],
            'route_name'     => $row['route_name']    ?? '',
            'lat'            => round($outLat, 7),
            'lng'            => round($outLng, 7),
            'speed'          => round($outSpeed, 1),
            'heading'        => round($outHdg, 1),
            'status'         => 'offline',
            'stop_index'     => (int)$row['stop_index'],
            'updated_at'     => $updatedAt,
            'service_open'   => false,
            'service_message'=> $serviceMessage,
            'driver_online'  => false,
            'live_lat'       => null,
            'live_lng'       => null,
            'live_speed'     => null,
            'live_heading'   => null,
        ]);
        exit;
    }

    // ── Live driver GPS — check BEFORE simulation so we can skip it ──
    $liveStmt = $pdo->prepare(
        "SELECT dl.latitude, dl.longitude, dl.speed, dl.heading, dl.is_online, dl.updated_at
        FROM driver_locations dl
        JOIN buses b ON b.driver_id = dl.driver_id AND b.id = ?
        WHERE dl.is_online = 1
          AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
        ORDER BY dl.updated_at DESC
        LIMIT 1
    ");
    $liveStmt->execute([$busId]);
    $liveGps = $liveStmt->fetch() ?: null;

    // When driver is live, sync route_id and skip simulation entirely
    if ($liveGps) {
        $pdo->prepare(
            "INSERT INTO bus_locations (bus_id, route_id, latitude, longitude, speed, heading, status, updated_at)
            VALUES (?, (SELECT route_id FROM buses WHERE id=?), ?, ?, ?, ?, 'moving', NOW())
            ON DUPLICATE KEY UPDATE
                route_id=(SELECT route_id FROM buses WHERE id=VALUES(bus_id)),
                latitude=VALUES(latitude), longitude=VALUES(longitude),
                speed=VALUES(speed), heading=VALUES(heading),
                status='moving', updated_at=NOW()
        ")->execute([$busId, $busId,
            (float)$liveGps['latitude'], (float)$liveGps['longitude'],
            (float)$liveGps['speed'],    (float)$liveGps['heading']]);
    }

    // ── Simulate movement along route stops (only when driver is offline) ──
    if (!$liveGps && $row['status'] === 'moving' && $row['route_id']) {
        $stopIdx = (int)$row['stop_index'];

        // Fetch current and next stop
        $sStmt = $pdo->prepare(
            "SELECT latitude, longitude, stop_order
            FROM   route_stops
            WHERE  route_id = ?
            ORDER  BY stop_order ASC
        ");
        $sStmt->execute([$row['route_id']]);
        $stops = $sStmt->fetchAll();

        if (count($stops) > 1) {
            $curStop  = $stops[$stopIdx]  ?? $stops[0];
            $nextStop = $stops[$stopIdx + 1] ?? null;

            if ($nextStop) {
                // Move ~0.00012° per tick (~13 m) toward next stop
                $dLat = (float)$nextStop['latitude']  - (float)$row['latitude'];
                $dLng = (float)$nextStop['longitude'] - (float)$row['longitude'];
                $dist = sqrt($dLat * $dLat + $dLng * $dLng);

                $step = 0.00012;
                if ($dist < $step * 1.5) {
                    // Arrived at next stop — advance stop index
                    $newLat   = (float)$nextStop['latitude'];
                    $newLng   = (float)$nextStop['longitude'];
                    $newIdx   = min($stopIdx + 1, count($stops) - 1);
                    $newSpeed = ($newIdx >= count($stops) - 1) ? 0.0 : 0.0;
                    $newStatus = ($newIdx >= count($stops) - 1) ? 'stopped' : 'stopped';
                    $newHeading = (float)$row['heading'];
                } else {
                    $ratio    = $step / $dist;
                    $newLat   = (float)$row['latitude']  + $dLat * $ratio;
                    $newLng   = (float)$row['longitude'] + $dLng * $ratio;
                    $newIdx   = $stopIdx;
                    $newSpeed = max(18, min(55, (float)$row['speed'] + (mt_rand(-4, 4) / 2)));
                    $newStatus = 'moving';

                    // Heading from current pos toward next stop
                    $dLngRad = ($newLng - (float)$row['longitude']) * M_PI / 180;
                    $lat1    = (float)$row['latitude']  * M_PI / 180;
                    $lat2    = $newLat * M_PI / 180;
                    $y       = sin($dLngRad) * cos($lat2);
                    $x       = cos($lat1) * sin($lat2) - sin($lat1) * cos($lat2) * cos($dLngRad);
                    $newHeading = fmod((atan2($y, $x) * 180 / M_PI) + 360, 360);
                }

                $pdo->prepare(
                    "UPDATE bus_locations
                    SET latitude=?, longitude=?, speed=?, heading=?,
                        status=?, stop_index=?, updated_at=NOW()
                    WHERE bus_id=?
                ")->execute([$newLat, $newLng, $newSpeed, $newHeading, $newStatus, $newIdx, $busId]);

                $row['latitude']   = $newLat;
                $row['longitude']  = $newLng;
                $row['speed']      = $newSpeed;
                $row['heading']    = $newHeading;
                $row['status']     = $newStatus;
                $row['stop_index'] = $newIdx;
            }
        }
    }

    $outLat    = $liveGps ? (float)$liveGps['latitude']  : (float)$row['latitude'];
    $outLng    = $liveGps ? (float)$liveGps['longitude'] : (float)$row['longitude'];
    $outSpeed  = $liveGps ? (float)$liveGps['speed']     : (float)$row['speed'];
    $outHdg    = $liveGps ? (float)$liveGps['heading']   : (float)$row['heading'];
    $updatedAt = $liveGps ? date('H:i:s', strtotime($liveGps['updated_at'])) : date('H:i:s');

    // Never return 0,0 — fall back to Karachi centre only as last resort
    if ($outLat == 0 && $outLng == 0) {
        $outLat = 24.8607;
        $outLng = 67.0011;
    }

    echo json_encode([
        'bus_id'         => $busId,
        'bus_number'     => $row['bus_number'],
        'model'          => $row['model'],
        'capacity'       => (int)$row['capacity'],
        'passengers'     => (int)$row['passengers'],
        'driver_name'    => $row['driver_name']   ?? 'N/A',
        'driver_phone'   => $row['driver_phone']  ?? '',
        'driver_rating'  => (float)($row['driver_rating'] ?? 5.0),
        'route_id'       => (int)$row['route_id'],
        'route_name'     => $row['route_name']    ?? '',
        'lat'            => round($outLat, 7),
        'lng'            => round($outLng, 7),
        'speed'          => round($outSpeed, 1),
        'heading'        => round($outHdg, 1),
        'status'         => $serviceOpen ? $row['status'] : 'offline',
        'stop_index'     => (int)$row['stop_index'],
        'updated_at'     => $updatedAt,
        'service_open'   => $serviceOpen,
        'service_message'=> $serviceMessage,
        // Live driver GPS fields
        'driver_online'  => $serviceOpen && (bool)($liveGps['is_online'] ?? false),
        'live_lat'       => $serviceOpen && $liveGps ? round((float)$liveGps['latitude'],  7) : null,
        'live_lng'       => $serviceOpen && $liveGps ? round((float)$liveGps['longitude'], 7) : null,
        'live_speed'     => $serviceOpen && $liveGps ? round((float)$liveGps['speed'], 1)     : null,
        'live_heading'   => $serviceOpen && $liveGps ? round((float)$liveGps['heading'], 1)   : null,
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
