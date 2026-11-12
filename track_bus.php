<?php
/**
 * track_bus.php — AJAX endpoint for Track Your Bus card
 * POST: bus_number
 * Returns JSON
 */
require_once 'includes/config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
    exit;
}

$busNumber = trim($_POST['bus_number'] ?? '');

if ($busNumber === '') {
    echo json_encode(['status' => 'error', 'message' => 'Bus number is required.']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT b.*, d.name AS driver_name
        FROM buses b
        LEFT JOIN drivers d ON b.driver_id = d.id
        WHERE b.bus_number = ? AND b.status != 'maintenance'
        LIMIT 1
    ");
    $stmt->execute([$busNumber]);
    $bus = $stmt->fetch();

    if (!$bus) {
        echo json_encode(['status' => 'error', 'message' => 'Bus not found. Please check the bus number.']);
        exit;
    }

    // Simulate live GPS data (replace with real GPS table if available)
    $locations = ['Shahrah-e-Faisal', 'Saddar', 'Clifton', 'Gulshan-e-Iqbal', 'North Nazimabad', 'Korangi'];
    $speeds    = [32, 38, 44, 48, 52, 42];
    $etas      = [5, 8, 10, 12, 15, 7];

    echo json_encode([
        'status'      => 'success',
        'bus'         => $bus['bus_number'],
        'driver'      => $bus['driver_name'] ?? 'N/A',
        'speed'       => $speeds[array_rand($speeds)],
        'eta'         => $etas[array_rand($etas)],
        'location'    => $locations[array_rand($locations)],
        'last_update' => 'Just now',
        'lat'         => 24.8607 + (rand(-100, 100) / 10000),
        'lng'         => 67.0011 + (rand(-100, 100) / 10000),
    ]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Server error. Please try again.']);
}
