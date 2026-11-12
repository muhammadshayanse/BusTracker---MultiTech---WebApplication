<?php
/**
 * AJAX: Live dashboard stats refresh
 * Returns KPI counts + live bus list as JSON
 */
require_once '../../includes/config.php';
require_once '../../includes/session.php';

header('Content-Type: application/json');

if (!isAdminLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

try {
    // ── KPI counts ──────────────────────────────────────────────
    function q($pdo, $sql) {
        try { return (int)$pdo->query($sql)->fetchColumn(); } catch(Exception $e) { return 0; }
    }
    function qv($pdo, $sql) {
        try { return (float)($pdo->query($sql)->fetchColumn() ?: 0); } catch(Exception $e) { return 0; }
    }

    $totalBuses    = q($pdo, "SELECT COUNT(*) FROM buses");
    $activeBuses   = q($pdo, "SELECT COUNT(*) FROM buses WHERE status IN ('active','on_route')");
    $inactiveBuses = q($pdo, "SELECT COUNT(*) FROM buses WHERE status IN ('inactive','maintenance')");
    $totalDrivers  = q($pdo, "SELECT COUNT(*) FROM drivers");
    $totalRoutes   = q($pdo, "SELECT COUNT(*) FROM routes WHERE status='active'");
    $totalUsers    = q($pdo, "SELECT COUNT(*) FROM users");
    $todayBookings = q($pdo, "SELECT COUNT(*) FROM bookings WHERE DATE(booked_at)=CURDATE()");
    $todayRevenue  = qv($pdo, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed' AND DATE(paid_at)=CURDATE()");
    $totalRevenue  = qv($pdo, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed'");
    $delayedBuses  = q($pdo, "SELECT COUNT(*) FROM buses WHERE status='on_route'");
    $cancelledToday= q($pdo, "SELECT COUNT(*) FROM bookings WHERE status='cancelled' AND DATE(booked_at)=CURDATE()");
    $todayPassengers = q($pdo, "SELECT COALESCE(SUM(1),0) FROM bookings WHERE DATE(booked_at)=CURDATE() AND status IN ('confirmed','completed')");

    // Yesterday comparison
    $yestBookings  = q($pdo, "SELECT COUNT(*) FROM bookings WHERE DATE(booked_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)");
    $yestRevenue   = qv($pdo, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed' AND DATE(paid_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)");

    $bookingChange  = $yestBookings  > 0 ? round((($todayBookings  - $yestBookings)  / $yestBookings)  * 100, 1) : 0;
    $revenueChange  = $yestRevenue   > 0 ? round((($todayRevenue   - $yestRevenue)   / $yestRevenue)   * 100, 1) : 0;

    // ── Live bus status (real data) ──────────────────────────────
    $liveBuses = $pdo->query("
        SELECT b.bus_number, b.status,
               r.name AS route_name,
               s1.name AS from_name,
               s2.name AS to_name,
               d.name AS driver_name,
               (SELECT speed FROM gps_tracking WHERE bus_id=b.id ORDER BY recorded_at DESC LIMIT 1) AS speed
        FROM buses b
        LEFT JOIN routes r ON b.route_id = r.id
        LEFT JOIN stations s1 ON r.from_station_id = s1.id
        LEFT JOIN stations s2 ON r.to_station_id = s2.id
        LEFT JOIN drivers d ON b.driver_id = d.id
        WHERE b.status IN ('active','on_route','maintenance')
        ORDER BY FIELD(b.status,'on_route','active','maintenance')
        LIMIT 8
    ")->fetchAll();

    // ── Recent activity (real bookings) ─────────────────────────
    $recentActivity = $pdo->query("
        SELECT bk.booking_ref, bk.passenger_name, bk.fare, bk.status, bk.booked_at,
               s1.name AS from_name, s2.name AS to_name,
               b.bus_number, d.name AS driver_name
        FROM bookings bk
        JOIN routes r ON bk.route_id = r.id
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id = s2.id
        LEFT JOIN buses b ON bk.bus_id = b.id
        LEFT JOIN drivers d ON b.driver_id = d.id
        ORDER BY bk.booked_at DESC
        LIMIT 8
    ")->fetchAll();

    echo json_encode([
        'success'         => true,
        'totalBuses'      => $totalBuses,
        'activeBuses'     => $activeBuses,
        'inactiveBuses'   => $inactiveBuses,
        'totalDrivers'    => $totalDrivers,
        'totalRoutes'     => $totalRoutes,
        'totalUsers'      => $totalUsers,
        'todayBookings'   => $todayBookings,
        'todayRevenue'    => $todayRevenue,
        'totalRevenue'    => $totalRevenue,
        'todayPassengers' => $todayPassengers,
        'delayedBuses'    => $delayedBuses,
        'cancelledToday'  => $cancelledToday,
        'bookingChange'   => $bookingChange,
        'revenueChange'   => $revenueChange,
        'liveBuses'       => $liveBuses,
        'recentActivity'  => $recentActivity,
        'timestamp'       => date('H:i:s'),
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
