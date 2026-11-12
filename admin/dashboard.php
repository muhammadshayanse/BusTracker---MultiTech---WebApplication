<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../config/maps.php';
requireAdmin();

// ── Real DB stats (with fallback to dummy if tables empty) ──
function dbCount($pdo, $sql) {
    try { return (int)$pdo->query($sql)->fetchColumn(); } catch(Exception $e) { return 0; }
}
function dbVal($pdo, $sql) {
    try { return $pdo->query($sql)->fetchColumn() ?: 0; } catch(Exception $e) { return 0; }
}

$totalBuses    = dbCount($pdo, "SELECT COUNT(*) FROM buses");
$activeBuses   = dbCount($pdo, "SELECT COUNT(*) FROM buses WHERE status IN ('active','on_route')");
$inactiveBuses = dbCount($pdo, "SELECT COUNT(*) FROM buses WHERE status IN ('inactive','maintenance')");
$totalDrivers  = dbCount($pdo, "SELECT COUNT(*) FROM drivers");
$totalRoutes   = dbCount($pdo, "SELECT COUNT(*) FROM routes WHERE status='active'");
$totalUsers    = dbCount($pdo, "SELECT COUNT(*) FROM users");
$todayBookings = dbCount($pdo, "SELECT COUNT(*) FROM bookings WHERE DATE(booked_at)=CURDATE()");
$todayRevenue  = dbVal($pdo,   "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed' AND DATE(paid_at)=CURDATE()");
$totalRevenue  = dbVal($pdo,   "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed'");

// Use dummy values if DB is empty (demo mode)
if ($totalBuses === 0) {
    $totalBuses=128; $activeBuses=97; $inactiveBuses=31;
    $totalDrivers=110; $totalRoutes=42; $totalUsers=3840;
    $todayBookings=560; $todayRevenue=125000; $totalRevenue=1250000;
}

// Live bus status from DB (last 5 active buses with GPS)
try {
    $liveBuses = $pdo->query("
        SELECT b.bus_number, r.name AS route_name,
               bl.status AS gps_status, bl.speed,
               CASE WHEN dl.is_online=1 AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                    THEN 1 ELSE 0 END AS driver_live
        FROM buses b
        LEFT JOIN routes r ON b.route_id = r.id
        LEFT JOIN bus_locations bl ON bl.bus_id = b.id
        LEFT JOIN driver_locations dl ON dl.driver_id = b.driver_id
        WHERE b.status IN ('active','on_route')
        ORDER BY driver_live DESC, bl.updated_at DESC
        LIMIT 5
    ")->fetchAll();
} catch(Exception $e) { $liveBuses = []; }
try {
    $monthlyData = $pdo->query("
        SELECT DATE_FORMAT(booked_at,'%b') AS m, COUNT(*) AS cnt
        FROM bookings WHERE booked_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY MONTH(booked_at), m ORDER BY MONTH(booked_at)
    ")->fetchAll();
} catch(Exception $e) { $monthlyData = []; }

// Dummy chart data if empty
$chartMonths   = !empty($monthlyData) ? array_column($monthlyData,'m')   : ['Nov','Dec','Jan','Feb','Mar','Apr'];
$chartTrips    = !empty($monthlyData) ? array_column($monthlyData,'cnt') : [4200,5100,4800,6200,5800,7100];
$chartRevenue  = [320000,410000,380000,520000,490000,580000];
$chartPassengers=[14200,17800,16500,21000,19800,24500];
$chartBusUsage = [78,82,75,88,85,92];

// Recent bookings
try {
    $recentBookings = $pdo->query("
        SELECT bk.booking_ref, bk.passenger_name, bk.fare, bk.status, bk.booked_at,
               s1.name AS from_name, s2.name AS to_name, b.bus_number
        FROM bookings bk
        JOIN routes r ON bk.route_id = r.id
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id = s2.id
        LEFT JOIN buses b ON bk.bus_id = b.id
        ORDER BY bk.booked_at DESC LIMIT 8
    ")->fetchAll();
} catch(Exception $e) { $recentBookings = []; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>

    /* ══ Dashboard Layout Fixes ══ */

    /* Reduce top whitespace */
    .admin-page-content {
        padding: 18px 20px 24px;
    }

    /* Topbar: prevent wrap on small screens */
    .admin-topbar {
        flex-wrap: nowrap;
        gap: 8px;
        padding: 12px 18px;
    }
    .admin-topbar > div:last-child {
        flex-shrink: 0;
        flex-wrap: nowrap;
        gap: 8px !important;
    }
    @media (max-width: 520px) {
        .admin-topbar > div:last-child .btn-outline-red { display: none; }
        .admin-topbar > div:last-child span { font-size: .78rem; }
    }

    /* KPI cards — equal height, consistent alignment */
    .kpi-card {
        min-height: 100px;
        align-items: flex-start;
        height: 100%;
    }
    .kpi-card .kpi-icon {
        margin-top: 2px;
        flex-shrink: 0;
    }
    .kpi-card > div:last-child {
        min-width: 0;
        flex: 1;
    }
    .kpi-val {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .kpi-label {
        white-space: normal;
        word-break: break-word;
        line-height: 1.3;
        font-size: .78rem;
    }
    .kpi-trend {
        white-space: normal;
        word-break: break-word;
        line-height: 1.3;
    }
    /* Make col wrappers stretch so cards fill equal height */
    .row.g-3 > [class*="col-"] {
        display: flex;
        flex-direction: column;
    }
    .row.g-3 > [class*="col-"] > .kpi-card {
        flex: 1;
    }

    /* Charts row: equal-height glass cards */
    .glass-card.h-flex {
        display: flex;
        flex-direction: column;
        height: 100%;
    }
    .glass-card.h-flex canvas {
        flex: 1;
        min-height: 0;
    }

    /* ── Track Bus Section ── */
    .track-section {
        background: var(--bg);
        border: 1px solid var(--glass-border);
        border-radius: 18px;
        padding: 1.25rem 1.5rem;
        margin-bottom: 1.4rem;
        box-shadow: 0 2px 16px rgba(0,0,0,0.06);
        position: relative;
        overflow: hidden;
    }
    .track-section::before {
        content: '';
        position: absolute; top: 0; left: 0; right: 0;
        height: 3px;
        background: linear-gradient(90deg, #EF4444, #FF6B3D);
    }
    .track-search-bar {
        display: flex; gap: 8px; align-items: center;
        flex-wrap: wrap;
    }
    .track-input {
        flex: 1; min-width: 200px;
        background: var(--bg-alt);
        border: 1.5px solid var(--glass-border);
        border-radius: 10px;
        padding: 10px 16px;
        font-size: .92rem;
        color: var(--text);
        outline: none;
        transition: border-color .25s;
    }
    .track-input:focus { border-color: #EF4444; box-shadow: 0 0 0 3px rgba(239,68,68,.1); }
    .track-input::placeholder { color: var(--text-muted); }
    .track-btn {
        background: linear-gradient(135deg, #EF4444, #FF6B3D);
        color: #fff; border: none;
        padding: 10px 22px; border-radius: 10px;
        font-weight: 700; font-size: .9rem;
        cursor: pointer; transition: all .25s;
        display: flex; align-items: center; gap: 8px;
        box-shadow: 0 4px 14px rgba(239,68,68,.3);
        white-space: nowrap;
    }
    .track-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(239,68,68,.45); }
    .track-btn:disabled { opacity: .6; cursor: not-allowed; transform: none; }
    .track-map-wrap {
        display: none;
        grid-template-columns: 1fr 300px;
        gap: 16px;
        margin-top: 1.2rem;
    }
    .track-map-wrap.visible {
        display: grid;
    }
    @media(max-width:991px) { .track-map-wrap { grid-template-columns: 1fr; } }
    #trackMap {
        height: 380px;
        border-radius: 12px;
        border: 1px solid var(--glass-border);
        overflow: hidden;
    }
    .track-info-panel {
        display: flex; flex-direction: column; gap: 10px;
    }
    .tinfo-card {
        background: var(--bg-alt);
        border: 1px solid var(--glass-border);
        border-radius: 12px;
        padding: 12px 14px;
    }
    .tinfo-label {
        font-size: .7rem; text-transform: uppercase;
        letter-spacing: .6px; color: var(--text-muted);
        margin-bottom: 3px;
    }
    .tinfo-val {
        font-size: 1.1rem; font-weight: 800;
        color: var(--text); line-height: 1.2;
    }
    .tinfo-sub { font-size: .78rem; color: var(--text-muted); margin-top: 2px; }
    .tinfo-badge {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 3px 10px; border-radius: 20px;
        font-size: .75rem; font-weight: 700;
    }
    /* Spinner */
    .track-spinner {
        display: none; width: 18px; height: 18px;
        border: 2.5px solid rgba(255,255,255,.4);
        border-top-color: #fff;
        border-radius: 50%;
        animation: spin .7s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    /* Bus-not-found popup */
    #busNotFoundPopup {
        display: none;
        position: fixed; inset: 0;
        z-index: 9999;
        background: rgba(0,0,0,.55);
        align-items: center; justify-content: center;
    }
    #busNotFoundPopup.show { display: flex; }
    .bnf-box {
        background: var(--bg);
        border: 1px solid var(--glass-border);
        border-radius: 18px;
        padding: 2.5rem 2rem;
        text-align: center;
        max-width: 360px; width: 90%;
        box-shadow: 0 20px 60px rgba(0,0,0,.25);
        animation: popIn .3s cubic-bezier(.34,1.56,.64,1);
    }
    @keyframes popIn { from { transform: scale(.7); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    .bnf-icon {
        width: 70px; height: 70px; border-radius: 50%;
        background: rgba(239,68,68,.1);
        display: flex; align-items: center; justify-content: center;
        margin: 0 auto 1rem;
        font-size: 2rem; color: #EF4444;
    }
    .bnf-title { font-size: 1.3rem; font-weight: 800; color: var(--text); margin-bottom: .4rem; }
    .bnf-msg   { font-size: .88rem; color: var(--text-muted); margin-bottom: 1.4rem; }
    .bnf-close {
        background: linear-gradient(135deg,#EF4444,#FF6B3D);
        color: #fff; border: none;
        padding: 9px 28px; border-radius: 9px;
        font-weight: 700; cursor: pointer;
        box-shadow: 0 4px 14px rgba(239,68,68,.3);
    }
    /* Address chip */
    .addr-chip {
        font-size: .8rem; color: var(--text-muted);
        display: flex; align-items: flex-start; gap: 5px;
        margin-top: 4px;
    }
    /* Pulse ring on tracked marker */
    .pulse-ring {
        width: 44px; height: 44px;
        border-radius: 50%;
        border: 3px solid #EF4444;
        animation: pulseRing 1.4s ease-out infinite;
        position: absolute; top: -3px; left: -3px;
    }
    @keyframes pulseRing { 0%{transform:scale(1);opacity:.8} 100%{transform:scale(2.2);opacity:0} }

    .kpi-card {
        background: var(--bg);
        border: 1px solid var(--glass-border);
        border-radius: 16px;
        padding: 1.1rem 1.2rem;
        display: flex; align-items: center; gap: .85rem;
        transition: all .25s;
        box-shadow: 0 2px 12px rgba(0,0,0,0.05);
        position: relative; overflow: hidden;
    }
    .kpi-card::before {
        content: '';
        position: absolute; top: 0; left: 0; right: 0;
        height: 3px;
    }
    .kpi-card.red::before   { background: linear-gradient(90deg,#EF4444,#FF6B3D); }
    .kpi-card.green::before { background: linear-gradient(90deg,#16a34a,#22c55e); }
    .kpi-card.blue::before  { background: linear-gradient(90deg,#2563eb,#60a5fa); }
    .kpi-card.yellow::before{ background: linear-gradient(90deg,#d97706,#fbbf24); }
    .kpi-card.purple::before{ background: linear-gradient(90deg,#7c3aed,#a78bfa); }
    .kpi-card.teal::before  { background: linear-gradient(90deg,#0d9488,#2dd4bf); }
    .kpi-card:hover { transform: translateY(-4px); box-shadow: 0 8px 28px rgba(0,0,0,0.1); }
    .kpi-icon {
        width: 46px; height: 46px; border-radius: 11px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.15rem; flex-shrink: 0;
    }
    .kpi-icon.red    { background: rgba(239,68,68,0.1);  color: #EF4444; }
    .kpi-icon.green  { background: rgba(22,163,74,0.1);  color: #16a34a; }
    .kpi-icon.blue   { background: rgba(37,99,235,0.1);  color: #2563eb; }
    .kpi-icon.yellow { background: rgba(217,119,6,0.1);  color: #d97706; }
    .kpi-icon.purple { background: rgba(124,58,237,0.1); color: #7c3aed; }
    .kpi-icon.teal   { background: rgba(13,148,136,0.1); color: #0d9488; }
    .kpi-val  { font-size: 1.55rem; font-weight: 900; line-height: 1; color: var(--text); }
    .kpi-label{ font-size: .78rem; color: var(--text-muted); margin-top: 3px; }
    .kpi-trend{ font-size: .72rem; font-weight: 600; margin-top: 4px; }
    .trend-up  { color: #16a34a; }
    .trend-down{ color: #EF4444; }
    .activity-dot {
        width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0;
        animation: blink 1.5s ease-in-out infinite;
    }
    @keyframes blink { 0%,100%{opacity:1} 50%{opacity:.3} }
    /* ── Responsive KPI grid ── */
    @media (max-width: 400px) {
        .kpi-card { padding: .9rem 1rem; gap: .65rem; }
        .kpi-icon { width: 38px; height: 38px; font-size: 1rem; }
        .kpi-val  { font-size: 1.25rem; }
    }
    /* ── Charts row equal height ── */
    .row.g-4 > [class*="col-"] { display: flex; flex-direction: column; }
    .row.g-4 > [class*="col-"] > .glass-card { flex: 1; }
    </style>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>

<div class="admin-content">
    <!-- Topbar -->
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button id="sidebarToggle" class="btn p-0 d-lg-none" style="color:var(--text);flex-shrink:0" onclick="toggleSidebar()">
                <i class="fas fa-bars fa-lg"></i>
            </button>
            <div>
                <h5 style="margin:0;font-weight:700">Dashboard</h5>
                <small style="color:var(--text-muted)"><?= date('l, d F Y') ?></small>
            </div>
        </div>
        <div class="d-flex align-items-center" style="gap:8px;flex-shrink:0">
            <div style="display:flex;align-items:center;gap:5px;background:#F0FFF4;border:1px solid rgba(22,163,74,.2);border-radius:8px;padding:5px 10px;white-space:nowrap">
                <div style="width:7px;height:7px;border-radius:50%;background:#16a34a;animation:blink 1.5s infinite;flex-shrink:0"></div>
                <span style="font-size:.78rem;color:#16a34a;font-weight:600">System Live</span>
            </div>
            <span style="color:var(--text-muted);font-size:.85rem;white-space:nowrap">
                <i class="fas fa-user-shield me-1" style="color:var(--primary)"></i>
                <a href="<?= APP_URL ?>/admin/profile.php" style="color:inherit;text-decoration:none;font-weight:600"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></a>
            </span>
            <a href="<?= APP_URL ?>/admin/logout.php" class="btn-outline-red" style="padding:5px 12px;font-size:.82rem;white-space:nowrap">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <div class="admin-page-content">

        <!-- ══════════════════════════════════════════
             TRACK BUS BY NUMBER
        ══════════════════════════════════════════ -->
        <div class="track-section">
            <div class="d-flex align-items-center gap-2 mb-2">
                <div style="width:36px;height:36px;border-radius:9px;background:rgba(239,68,68,.1);display:flex;align-items:center;justify-content:center;color:#EF4444">
                    <i class="fas fa-satellite-dish"></i>
                </div>
                <div>
                    <h6 style="margin:0;font-weight:800">Track Bus by Number</h6>
                    <small style="color:var(--text-muted)">Live GPS · Updates every 5 seconds</small>
                </div>
                <div id="trackLiveIndicator" style="display:none;margin-left:auto;align-items:center;gap:5px;background:rgba(22,163,74,.08);border:1px solid rgba(22,163,74,.2);border-radius:8px;padding:4px 10px;flex-shrink:0">
                    <div style="width:7px;height:7px;border-radius:50%;background:#16a34a;animation:blink 1.5s infinite"></div>
                    <span id="trackLiveLabel" style="font-size:.78rem;color:#16a34a;font-weight:600">Tracking...</span>
                </div>
            </div>

            <!-- Search bar -->
            <div class="track-search-bar" style="margin-top:.6rem">
                <input type="text" id="trackBusInput" class="track-input"
                       placeholder="Enter Bus Number (e.g. KHI-101, KRB-001, RBT-205)"
                       autocomplete="off" spellcheck="false">
                <button class="track-btn" id="trackBusBtn" onclick="startTracking()">
                    <i class="fas fa-search-location"></i>
                    <span id="trackBtnText">Track Bus</span>
                    <div class="track-spinner" id="trackSpinner"></div>
                </button>
                <button class="btn-outline-red" id="stopTrackBtn" style="display:none;padding:10px 18px;font-size:.88rem" onclick="stopTracking()">
                    <i class="fas fa-stop-circle"></i> Stop
                </button>
            </div>

            <!-- Map + Info panel (hidden until a bus is tracked) -->
            <div class="track-map-wrap" id="trackMapWrap">
                <div id="trackMap"></div>
                <div class="track-info-panel" id="trackInfoPanel">
                    <!-- Populated by JS -->
                </div>
            </div>
        </div>

        <!-- Bus Not Found Popup -->
        <div id="busNotFoundPopup">
            <div class="bnf-box">
                <div class="bnf-icon"><i class="fas fa-bus-slash"></i></div>
                <div class="bnf-title">Bus Not Found</div>
                <div class="bnf-msg" id="bnfMsg">No bus with that number exists in the system.</div>
                <button class="bnf-close" onclick="closeBNF()">OK, Got It</button>
            </div>
        </div>

        <!-- ── Row 1: Main KPIs ── -->
        <div class="row g-3 mb-3">
            <?php
            $kpis = [
                ['Total Buses',      $totalBuses,    'fas fa-bus',           'blue',   '+5 this month',  true],
                ['Active Buses',     $activeBuses,   'fas fa-check-circle',  'green',  'On road now',    true],
                ['Inactive/Maint.',  $inactiveBuses, 'fas fa-tools',         'yellow', 'Need attention', false],
                ['Total Drivers',    $totalDrivers,  'fas fa-id-card',       'purple', '+3 this month',  true],
                ['Active Routes',    $totalRoutes,   'fas fa-route',         'teal',   'All operational',true],
                ['Registered Users', $totalUsers,    'fas fa-users',         'blue',   '+120 this week', true],
            ];
            foreach ($kpis as [$label, $val, $icon, $color, $trend, $up]):
            ?>
            <div class="col-6 col-md-4 col-xl-2">
                <div class="kpi-card <?= $color ?>">
                    <div class="kpi-icon <?= $color ?>"><i class="<?= $icon ?>"></i></div>
                    <div>
                        <div class="kpi-val"><?= number_format($val) ?></div>
                        <div class="kpi-label"><?= $label ?></div>
                        <div class="kpi-trend <?= $up ? 'trend-up' : 'trend-down' ?>">
                            <i class="fas fa-arrow-<?= $up ? 'up' : 'down' ?>"></i> <?= $trend ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── Row 2: Revenue KPIs ── -->
        <div class="row g-3 mb-3">
            <?php
            $revKpis = [
                ["Today's Trips",      number_format(560),          'fas fa-map-marked-alt','red',   '+12% vs yesterday'],
                ["Today's Passengers", number_format(14200),        'fas fa-users',         'green', '+8% vs yesterday'],
                ["Today's Revenue",    '₨'.number_format($todayRevenue),'fas fa-money-bill-wave','teal','Live'],
                ["Total Revenue",      '₨'.number_format($totalRevenue),'fas fa-chart-line',  'purple','All time'],
                ["Delayed Buses",      4,                           'fas fa-exclamation-triangle','yellow','Needs action'],
                ["Cancelled Trips",    1,                           'fas fa-times-circle',  'red',   'Today'],
            ];
            foreach ($revKpis as [$label, $val, $icon, $color, $trend]):
            ?>
            <div class="col-6 col-md-4 col-xl-2">
                <div class="kpi-card <?= $color ?>">
                    <div class="kpi-icon <?= $color ?>"><i class="<?= $icon ?>"></i></div>
                    <div>
                        <div class="kpi-val" style="font-size:1.3rem"><?= $val ?></div>
                        <div class="kpi-label"><?= $label ?></div>
                        <div class="kpi-trend" style="color:var(--text-muted)"><?= $trend ?></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── Charts Row ── -->
        <div class="row g-4 mb-4">
            <div class="col-lg-8">
                <div class="glass-card h-flex">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 style="font-weight:700;margin:0">Monthly Trips & Revenue</h6>
                        <span class="route-badge">Last 6 Months</span>
                    </div>
                    <canvas id="tripsRevenueChart" height="110"></canvas>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="glass-card h-flex">
                    <h6 style="font-weight:700;margin-bottom:1rem">Bus Status Distribution</h6>
                    <canvas id="busStatusChart" height="200"></canvas>
                    <div class="d-flex justify-content-center gap-3 mt-3" style="font-size:.8rem">
                        <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#EF4444;margin-right:4px"></span>Active</span>
                        <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#d97706;margin-right:4px"></span>Maintenance</span>
                        <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#6B7280;margin-right:4px"></span>Inactive</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="glass-card h-flex">
                    <h6 style="font-weight:700;margin-bottom:1rem">Passenger Growth</h6>
                    <canvas id="passengerChart" height="130"></canvas>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="glass-card h-flex">
                    <h6 style="font-weight:700;margin-bottom:1rem">Bus Utilization (%)</h6>
                    <canvas id="utilizationChart" height="130"></canvas>
                </div>
            </div>
        </div>

        <!-- ── Recent Activity + Map ── -->
        <div class="row g-4 mb-4">
            <div class="col-lg-8">
                <div class="glass-card">
                    <div class="d-flex justify-content-between align-items-center mb-3" style="flex-wrap:nowrap;gap:8px">
                        <h6 style="font-weight:700;margin:0">Recent Activity</h6>
                        <a href="bookings.php" class="btn-outline-red" style="padding:5px 12px;font-size:.8rem;white-space:nowrap">View All</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table-dark-custom w-100">
                            <thead>
                                <tr><th>Bus</th><th>Passenger</th><th>Route</th><th>Status</th><th>Time</th></tr>
                            </thead>
                            <tbody>
                                <?php
                                $activities = [
                                    ['KHI-102','Ahmed Raza',   'Saddar → Gulshan',        'running',  '2 min ago'],
                                    ['KHI-305','Bilal Hassan', 'City Terminal → N.Nazimabad','arrived','5 min ago'],
                                    ['KHI-450','Imran Shah',   'Clifton → Korangi',       'delayed',  '8 min ago'],
                                    ['KHI-201','Zubair Ali',   'Saddar → Malir',          'running',  '12 min ago'],
                                    ['KHI-088','Tariq Mehmood','City Terminal → Landhi',  'running',  '15 min ago'],
                                    ['KHI-330','Nasir Khan',   'Gulshan → Korangi',       'stopped',  '18 min ago'],
                                    ['KHI-175','Usman Farooq', 'N.Nazimabad → Saddar',    'running',  '22 min ago'],
                                    ['KHI-412','Kamran Baig',  'Malir → City Terminal',   'arrived',  '25 min ago'],
                                ];
                                foreach ($recentBookings as $b):
                                ?>
                                <tr>
                                    <td><strong style="color:var(--primary)"><?= htmlspecialchars($b['bus_number'] ?? 'N/A') ?></strong></td>
                                    <td style="font-size:.85rem"><?= htmlspecialchars($b['passenger_name']) ?></td>
                                    <td style="font-size:.85rem"><?= htmlspecialchars($b['from_name']) ?> → <?= htmlspecialchars($b['to_name']) ?></td>
                                    <td>
                                        <?php $bc = match($b['status']) { 'confirmed'=>'badge-active','pending'=>'badge-pending','cancelled'=>'badge-danger',default=>'badge-inactive' }; ?>
                                        <span class="<?= $bc ?>"><?= ucfirst($b['status']) ?></span>
                                    </td>
                                    <td style="color:var(--text-muted);font-size:.8rem"><?= date('H:i', strtotime($b['booked_at'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($recentBookings)):
                                foreach ($activities as [$bus,$driver,$route,$status,$time]):
                                    $badge = match($status) { 'running'=>'badge-active','arrived'=>'badge-inactive','delayed'=>'badge-pending',default=>'badge-inactive' };
                                ?>
                                <tr>
                                    <td><strong style="color:var(--primary)"><?= $bus ?></strong></td>
                                    <td style="font-size:.85rem"><?= $driver ?></td>
                                    <td style="font-size:.85rem"><?= $route ?></td>
                                    <td>
                                        <span class="<?= $badge ?>"><?= ucfirst($status) ?></span>
                                    </td>
                                    <td style="color:var(--text-muted);font-size:.8rem"><?= $time ?></td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="col-lg-4">
                <div class="glass-card mb-4">
                    <h6 style="font-weight:700;margin-bottom:1rem">Quick Actions</h6>
                    <div class="d-grid gap-2">
                        <a href="buses.php" class="btn-primary-red" style="justify-content:center;padding:10px"><i class="fas fa-plus"></i> Add New Bus</a>
                        <a href="drivers.php" class="btn-outline-red" style="justify-content:center;padding:10px"><i class="fas fa-user-plus"></i> Add Driver</a>
                        <a href="routes.php" class="btn-outline-red" style="justify-content:center;padding:10px"><i class="fas fa-route"></i> Manage Routes</a>
                        <a href="reports.php" class="btn-outline-red" style="justify-content:center;padding:10px"><i class="fas fa-chart-bar"></i> View Reports</a>
                    </div>
                </div>
                <div class="glass-card">
                    <h6 style="font-weight:700;margin-bottom:1rem">Live Bus Status</h6>
                    <?php
                    foreach ($liveBuses as $lb):
                        $spd = (float)($lb['speed'] ?? 0);
                        if ($lb['driver_live']) { $color = '#16a34a'; $lbl = 'Live GPS'; }
                        elseif ($lb['gps_status'] === 'moving' && $spd > 0) { $color = '#2563eb'; $lbl = 'Moving'; }
                        elseif ($lb['gps_status'] === 'stopped') { $color = '#d97706'; $lbl = 'Stopped'; }
                        else { $color = '#6B7280'; $lbl = 'Idle'; }
                        $route = htmlspecialchars($lb['route_name'] ?? 'No Route');
                    ?>
                    <div class="d-flex align-items-center justify-content-between mb-2 p-2" style="background:var(--bg-alt);border-radius:8px">
                        <div class="d-flex align-items-center gap-2">
                            <div class="activity-dot" style="background:<?= $color ?>"></div>
                            <div>
                                <div style="font-weight:600;font-size:.85rem;color:var(--text)"><?= htmlspecialchars($lb['bus_number']) ?></div>
                                <div style="color:var(--text-muted);font-size:.75rem"><?= $route ?></div>
                            </div>
                        </div>
                        <span style="font-size:.75rem;font-weight:600;color:<?= $color ?>"><?= $lbl ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php if (empty($liveBuses)): ?>
                    <div style="color:var(--text-muted);font-size:.82rem;text-align:center;padding:1rem">No active buses.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ══════════════════════════════════════════
             LIVE DRIVER TRACKING MAP
        ══════════════════════════════════════════ -->
        <div class="track-section" id="liveDriverSection">
            <div class="d-flex align-items-center gap-2 mb-2">
                <div style="width:36px;height:36px;border-radius:9px;background:rgba(22,163,74,.1);display:flex;align-items:center;justify-content:center;color:#16a34a">
                    <i class="fas fa-map-marked-alt"></i>
                </div>
                <div style="flex:1">
                    <h6 style="margin:0;font-weight:800">Live Driver Tracking</h6>
                    <small style="color:var(--text-muted)">Real-time GPS · Updates every 10 seconds</small>
                </div>
                <div id="driverLiveIndicator" style="display:flex;align-items:center;gap:5px;background:rgba(22,163,74,.08);border:1px solid rgba(22,163,74,.2);border-radius:8px;padding:4px 10px;flex-shrink:0">
                    <div style="width:7px;height:7px;border-radius:50%;background:#16a34a;animation:blink 1.5s infinite"></div>
                    <span id="driverOnlineCount" style="font-size:.78rem;color:#16a34a;font-weight:600">Loading...</span>
                </div>
                <a href="<?= APP_URL ?>/admin/assign_driver.php" class="btn-primary-red" style="padding:7px 14px;font-size:.82rem;white-space:nowrap;flex-shrink:0">
                    <i class="fas fa-user-check"></i> Assign Driver
                </a>
            </div>

            <div style="display:grid;grid-template-columns:1fr 320px;gap:16px;margin-top:.8rem" id="driverTrackGrid">
                <!-- Map -->
                <div id="driverTrackMap" style="height:380px;border-radius:12px;border:1px solid var(--glass-border)"></div>

                <!-- Driver list panel -->
                <div style="display:flex;flex-direction:column;gap:8px;overflow-y:auto;max-height:380px" id="driverListPanel">
                    <div style="color:var(--text-muted);font-size:.82rem;text-align:center;padding:2rem">
                        <i class="fas fa-spinner fa-spin"></i> Loading drivers...
                    </div>
                </div>
            </div>

            <style>
            @media(max-width:991px) { #driverTrackGrid { grid-template-columns: 1fr !important; } }
            .drv-card {
                background: var(--bg-alt); border: 1px solid var(--glass-border);
                border-radius: 10px; padding: 10px 12px; cursor: pointer;
                transition: border-color .2s;
            }
            .drv-card:hover { border-color: rgba(239,68,68,.4); }
            .drv-card.active { border-color: #EF4444; background: rgba(239,68,68,.04); }
            </style>
        </div>

    </div><!-- /admin-page-content -->
</div><!-- /admin-content -->

<?php require_once '../includes/theme_switcher.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>

<script>
/* ============================================================
   TRACK BUS — Google Maps + AJAX + Animated Marker
   ============================================================ */
let trackMap       = null;   // Google Map instance
let trackMarker    = null;   // Current tracked bus marker
let trackInterval  = null;   // 5-second polling interval
let currentBusNum  = null;   // Bus number being tracked
let geocoder       = null;   // Reverse geocoder
let isMapReady     = false;  // Flag: map initialized

// Called by Google Maps API callback (async defer)
function initTrackMap() {
    trackMap = new google.maps.Map(document.getElementById('trackMap'), {
        center: { lat: 24.8607, lng: 67.0011 },
        zoom: 13,
        mapTypeControl: false,
        streetViewControl: false,
        fullscreenControl: true,
        styles: getMapStyle()
    });
    geocoder  = new google.maps.Geocoder();
    isMapReady = true;
}

// ── Start tracking ──────────────────────────────────────────
function startTracking() {
    const input = document.getElementById('trackBusInput');
    const busNum = input.value.trim().toUpperCase();
    if (!busNum) { input.focus(); return; }

    // Stop any existing poll
    stopTracking(false);
    currentBusNum = busNum;

    setLoading(true);
    fetchBusData(busNum, true);
}

// ── Stop tracking ────────────────────────────────────────────
function stopTracking(clearInput = true) {
    clearInterval(trackInterval);
    trackInterval = null;
    currentBusNum = null;
    document.getElementById('trackLiveIndicator').style.display = 'none';
    document.getElementById('stopTrackBtn').style.display = 'none';
    if (clearInput) {
        document.getElementById('trackBusInput').value = '';
        document.getElementById('trackMapWrap').classList.remove('visible');
        if (trackMarker) { trackMarker.setMap(null); trackMarker = null; }
    }
}

// ── Fetch bus data via AJAX ──────────────────────────────────
function fetchBusData(busNum, isFirstLoad = false) {
    fetch(`ajax/track_bus.php?bus_number=${encodeURIComponent(busNum)}`)
        .then(r => r.json())
        .then(data => {
            setLoading(false);
            if (!data.success) {
                showBNF(busNum, data.error);
                stopTracking(false);
                return;
            }
            renderBusData(data, isFirstLoad);
            // Start 5-second polling after first successful load
            if (isFirstLoad) {
        document.getElementById('trackLiveIndicator').style.cssText =
            'display:flex;margin-left:auto;align-items:center;gap:6px;background:rgba(22,163,74,.08);border:1px solid rgba(22,163,74,.2);border-radius:8px;padding:5px 11px';
                document.getElementById('stopTrackBtn').style.display = '';
                trackInterval = setInterval(() => {
                    if (currentBusNum) fetchBusData(currentBusNum, false);
                }, 5000);
            }
        })
        .catch(() => {
            setLoading(false);
            showBNF(busNum, 'Network error. Please try again.');
        });
}

// ── Render bus data on map + info panel ─────────────────────
function renderBusData(d, isFirstLoad) {
    const pos = { lat: d.lat, lng: d.lng };

    // Show map wrapper
    document.getElementById('trackMapWrap').classList.add('visible');

    if (!isMapReady) return;

    if (isFirstLoad || !trackMarker) {
        // Remove old marker
        if (trackMarker) trackMarker.setMap(null);

        // Custom SVG marker with pulse
        trackMarker = new google.maps.Marker({
            position: pos,
            map: trackMap,
            title: d.bus_number,
            icon: buildMarkerIcon(d.status_color),
            animation: google.maps.Animation.DROP
        });

        // Info window
        const iw = new google.maps.InfoWindow({ content: buildInfoWindow(d) });
        trackMarker.addListener('click', () => iw.open(trackMap, trackMarker));

        trackMap.panTo(pos);
        trackMap.setZoom(15);
    } else {
        // Animate marker smoothly to new position
        animateMarkerTo(trackMarker, pos, 60, 800);
        trackMarker.setIcon(buildMarkerIcon(d.status_color));
    }

    // Reverse geocode for address
    if (geocoder) {
        geocoder.geocode({ location: pos }, (results, status) => {
            const addr = (status === 'OK' && results[0])
                ? results[0].formatted_address
                : `${d.lat}, ${d.lng}`;
            updateInfoPanel(d, addr);
        });
    } else {
        updateInfoPanel(d, `${d.lat}, ${d.lng}`);
    }

    // Update live label
    document.getElementById('trackLiveLabel').textContent = `Updated ${d.last_updated}`;
}

// ── Smooth marker animation ──────────────────────────────────
function animateMarkerTo(marker, newPos, frames, durationMs) {
    const startPos  = marker.getPosition();
    const startLat  = startPos.lat();
    const startLng  = startPos.lng();
    const deltaLat  = newPos.lat - startLat;
    const deltaLng  = newPos.lng - startLng;
    const frameTime = durationMs / frames;
    let   frame     = 0;

    const tick = setInterval(() => {
        frame++;
        // Ease-out cubic
        const t = 1 - Math.pow(1 - frame / frames, 3);
        marker.setPosition({
            lat: startLat + deltaLat * t,
            lng: startLng + deltaLng * t
        });
        if (frame >= frames) clearInterval(tick);
    }, frameTime);
}

// ── Build custom SVG marker icon ─────────────────────────────
function buildMarkerIcon(color) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 44 44">
        <circle cx="22" cy="22" r="20" fill="${color}" stroke="white" stroke-width="3"/>
        <text x="22" y="29" text-anchor="middle" fill="white" font-size="18">🚌</text>
    </svg>`;
    return {
        url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg),
        scaledSize: new google.maps.Size(44, 44),
        anchor: new google.maps.Point(22, 22)
    };
}

// ── Build info window HTML ────────────────────────────────────
function buildInfoWindow(d) {
    return `<div style="font-family:Segoe UI,sans-serif;min-width:170px;padding:4px">
        <div style="font-weight:800;font-size:1rem;color:#111">${d.bus_number}</div>
        <div style="font-size:.78rem;color:#6B7280;margin-bottom:6px">${d.route_name}</div>
        <div style="font-size:.82rem"><b style="color:#EF4444">${d.speed}</b> km/h &nbsp;·&nbsp; ETA <b>${d.eta} min</b></div>
        <div style="font-size:.78rem;color:#6B7280;margin-top:3px">Driver: ${d.driver_name}</div>
    </div>`;
}

// ── Update right-side info panel ─────────────────────────────
function updateInfoPanel(d, address) {
    const statusDot = `<span style="width:8px;height:8px;border-radius:50%;background:${d.status_color};display:inline-block"></span>`;
    document.getElementById('trackInfoPanel').innerHTML = `
        <!-- Bus header -->
        <div class="tinfo-card" style="border-top:3px solid ${d.status_color}">
            <div style="display:flex;align-items:center;gap:10px">
                <div style="width:40px;height:40px;border-radius:10px;background:rgba(239,68,68,.1);display:flex;align-items:center;justify-content:center;font-size:1.3rem">🚌</div>
                <div style="flex:1">
                    <div style="font-weight:800;font-size:1rem">${d.bus_number}</div>
                    <div style="font-size:.75rem;color:var(--text-muted)">${d.model}</div>
                </div>
                <span class="tinfo-badge" style="background:${d.status_color}18;color:${d.status_color};border:1px solid ${d.status_color}40">
                    ${statusDot} ${d.status_label}
                </span>
            </div>
        </div>

        <!-- Speed + ETA -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="tinfo-card">
                <div class="tinfo-label">Speed</div>
                <div class="tinfo-val" style="color:#EF4444">${d.speed} <span style="font-size:.75rem;font-weight:400;color:var(--text-muted)">km/h</span></div>
            </div>
            <div class="tinfo-card">
                <div class="tinfo-label">ETA</div>
                <div class="tinfo-val">${d.eta} <span style="font-size:.75rem;font-weight:400;color:var(--text-muted)">min</span></div>
            </div>
        </div>

        <!-- GPS Coordinates -->
        <div class="tinfo-card">
            <div class="tinfo-label"><i class="fas fa-map-pin" style="color:#EF4444"></i> GPS Coordinates</div>
            <div style="font-size:.82rem;font-weight:600;margin-top:3px">${d.lat}, ${d.lng}</div>
            <div class="addr-chip"><i class="fas fa-location-dot" style="color:#EF4444;margin-top:1px"></i><span>${address}</span></div>
        </div>

        <!-- Route -->
        <div class="tinfo-card">
            <div class="tinfo-label"><i class="fas fa-route" style="color:#EF4444"></i> Route</div>
            <div style="font-weight:700;font-size:.85rem;margin-top:3px">${d.route_name}</div>
            ${d.from_name ? `<div style="font-size:.78rem;color:var(--text-muted);margin-top:3px">🟢 ${d.from_name} → 📍 ${d.to_name}</div>` : ''}
            ${d.distance_km ? `<div style="font-size:.75rem;color:var(--text-muted);margin-top:2px">${d.distance_km} km</div>` : ''}
        </div>

        <!-- Driver -->
        <div class="tinfo-card">
            <div class="tinfo-label"><i class="fas fa-id-card" style="color:#EF4444"></i> Driver</div>
            <div style="display:flex;align-items:center;gap:9px;margin-top:6px">
                <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#EF4444,#FF6B3D);display:flex;align-items:center;justify-content:center;font-weight:800;color:#fff;font-size:.88rem;flex-shrink:0">${d.driver_name.charAt(0)}</div>
                <div>
                    <div style="font-weight:700;font-size:.85rem">${d.driver_name}</div>
                    <div style="font-size:.75rem;color:var(--text-muted)">${d.driver_phone}</div>
                    <div style="font-size:.75rem;color:#d97706">★ ${d.driver_rating}</div>
                </div>
            </div>
        </div>

        <!-- Amenities -->
        <div class="tinfo-card">
            <div class="tinfo-label">Amenities</div>
            <div style="display:flex;gap:8px;margin-top:6px;flex-wrap:wrap">
                ${d.ac   ? '<span style="background:rgba(37,99,235,.1);color:#2563eb;padding:3px 9px;border-radius:20px;font-size:.75rem;font-weight:600"><i class="fas fa-snowflake"></i> AC</span>' : ''}
                ${d.wifi ? '<span style="background:rgba(22,163,74,.1);color:#16a34a;padding:3px 9px;border-radius:20px;font-size:.75rem;font-weight:600"><i class="fas fa-wifi"></i> WiFi</span>' : ''}
                <span style="background:rgba(239,68,68,.1);color:#EF4444;padding:3px 9px;border-radius:20px;font-size:.75rem;font-weight:600"><i class="fas fa-users"></i> ${d.capacity} seats</span>
            </div>
        </div>`;
}

// ── Loading state ─────────────────────────────────────────────
function setLoading(on) {
    const btn     = document.getElementById('trackBusBtn');
    const spinner = document.getElementById('trackSpinner');
    const txt     = document.getElementById('trackBtnText');
    btn.disabled  = on;
    spinner.style.display = on ? 'block' : 'none';
    txt.textContent = on ? 'Searching...' : 'Track Bus';
}

// ── Bus Not Found popup ───────────────────────────────────────
function showBNF(busNum, msg) {
    document.getElementById('bnfMsg').textContent =
        msg === 'Bus not found'
            ? `Bus "${busNum}" does not exist in the system.`
            : msg;
    document.getElementById('busNotFoundPopup').classList.add('show');
}
function closeBNF() {
    document.getElementById('busNotFoundPopup').classList.remove('show');
    document.getElementById('trackBusInput').focus();
}

// Allow Enter key to trigger search
document.getElementById('trackBusInput').addEventListener('keydown', e => {
    if (e.key === 'Enter') startTracking();
});

// ── Google Maps dark/light style ─────────────────────────────
function getMapStyle() {
    const isDark = document.body.classList.contains('dark-theme');
    if (!isDark) return [];
    return [
        {elementType:'geometry',stylers:[{color:'#1a1a1a'}]},
        {elementType:'labels.text.stroke',stylers:[{color:'#1a1a1a'}]},
        {elementType:'labels.text.fill',stylers:[{color:'#9CA3AF'}]},
        {featureType:'road',elementType:'geometry',stylers:[{color:'#2a2a2a'}]},
        {featureType:'road',elementType:'geometry.stroke',stylers:[{color:'#333'}]},
        {featureType:'road.highway',elementType:'geometry',stylers:[{color:'#3a1a1a'}]},
        {featureType:'water',elementType:'geometry',stylers:[{color:'#0d1117'}]},
        {featureType:'poi',elementType:'geometry',stylers:[{color:'#1a1a1a'}]},
        {featureType:'transit',elementType:'geometry',stylers:[{color:'#222'}]},
    ];
}
</script>
<script>
const months   = <?= json_encode($chartMonths) ?>;
const trips    = <?= json_encode($chartTrips) ?>;
const revenue  = <?= json_encode($chartRevenue) ?>;
const passengers = <?= json_encode($chartPassengers) ?>;
const utilization = <?= json_encode($chartBusUsage) ?>;

const gridColor = 'rgba(0,0,0,0.05)';
const tickColor = '#6B7280';

// 1. Trips + Revenue combo
new Chart(document.getElementById('tripsRevenueChart'), {
    data: {
        labels: months,
        datasets: [
            {
                type: 'bar', label: 'Trips',
                data: trips,
                backgroundColor: 'rgba(239,68,68,0.15)',
                borderColor: '#EF4444', borderWidth: 2, borderRadius: 6,
                yAxisID: 'y'
            },
            {
                type: 'line', label: 'Revenue (PKR)',
                data: revenue,
                borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,0.08)',
                borderWidth: 2.5, fill: true, tension: 0.4,
                pointBackgroundColor: '#16a34a', pointRadius: 4,
                yAxisID: 'y1'
            }
        ]
    },
    options: {
        responsive: true,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { labels: { color: tickColor, padding: 16 } } },
        scales: {
            x:  { grid: { color: gridColor }, ticks: { color: tickColor } },
            y:  { grid: { color: gridColor }, ticks: { color: tickColor }, position: 'left' },
            y1: { grid: { display: false },   ticks: { color: '#16a34a' }, position: 'right' }
        }
    }
});

// 2. Bus status doughnut
new Chart(document.getElementById('busStatusChart'), {
    type: 'doughnut',
    data: {
        labels: ['Active', 'Maintenance', 'Inactive'],
        datasets: [{ data: [<?= $activeBuses ?: 97 ?>, <?= max(0,$inactiveBuses-10) ?: 21 ?>, 10],
            backgroundColor: ['#EF4444','#d97706','#6B7280'], borderWidth: 0, hoverOffset: 6 }]
    },
    options: {
        responsive: true, cutout: '70%',
        plugins: { legend: { display: false } }
    }
});

// 3. Passenger growth line
new Chart(document.getElementById('passengerChart'), {
    type: 'line',
    data: {
        labels: months,
        datasets: [{ label: 'Passengers', data: passengers,
            borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.08)',
            borderWidth: 2.5, fill: true, tension: 0.4,
            pointBackgroundColor: '#2563eb', pointRadius: 4 }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { color: gridColor }, ticks: { color: tickColor } },
            y: { grid: { color: gridColor }, ticks: { color: tickColor } }
        }
    }
});

// Combined Google Maps init — called once by API callback
function initAllMaps() {
    initTrackMap();
    initDriverTrackMap();
}
</script>
<?php if (GOOGLE_MAPS_API_KEY !== ''): ?>
<script async defer src="https://maps.googleapis.com/maps/api/js?key=<?= htmlspecialchars(GOOGLE_MAPS_API_KEY, ENT_QUOTES, 'UTF-8') ?>&callback=initAllMaps"></script>
<?php else: ?>
<script>
['trackMap', 'driverTrackMap'].forEach(function(id) {
    const map = document.getElementById(id);
    if (!map) return;
    map.textContent = 'Live map requires a Google Maps API key. Add GOOGLE_MAPS_API_KEY to .env.';
    map.style.cssText += ';display:flex;align-items:center;justify-content:center;padding:24px;text-align:center;color:#64748b;background:#f8fafc';
});
</script>
<?php endif; ?>
<script>
/* ============================================================
   LIVE DRIVER TRACKING — polls every 10s, updates map markers
   ============================================================ */
let driverTrackMap  = null;
let driverMarkers   = {};   // keyed by driver_id
let driverMapReady  = false;
let selectedDriver  = null;

function initDriverTrackMap() {
    driverTrackMap = new google.maps.Map(document.getElementById('driverTrackMap'), {
        center: { lat: 24.8607, lng: 67.0011 },
        zoom: 12,
        mapTypeControl: false,
        streetViewControl: false,
        fullscreenControl: true,
        styles: getMapStyle()
    });
    driverMapReady = true;
    fetchDriverLocations();
    setInterval(fetchDriverLocations, 10000);
}

function fetchDriverLocations() {
    fetch('ajax/driver_tracking.php')
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            updateDriverMap(data.drivers);
            updateDriverList(data.drivers);
            const online = data.drivers.filter(d => d.is_online).length;
            document.getElementById('driverOnlineCount').textContent =
                online + ' Online / ' + data.drivers.length + ' Total';
        })
        .catch(() => {});
}

function updateDriverMap(drivers) {
    if (!driverMapReady) return;

    const seen = new Set();
    drivers.forEach(d => {
        if (!d.lat || !d.lng) return;
        seen.add(d.driver_id);
        const pos   = { lat: d.lat, lng: d.lng };
        const color = d.is_online ? '#16a34a' : '#6B7280';
        const svg   = `<svg xmlns="http://www.w3.org/2000/svg" width="42" height="42" viewBox="0 0 42 42">
            <circle cx="21" cy="21" r="19" fill="${color}" stroke="white" stroke-width="2.5"/>
            <text x="21" y="27" text-anchor="middle" fill="white" font-size="15">🚌</text>
        </svg>`;
        const icon = {
            url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg),
            scaledSize: new google.maps.Size(42, 42),
            anchor: new google.maps.Point(21, 21)
        };

        if (driverMarkers[d.driver_id]) {
            // Smooth move
            animateMarkerTo(driverMarkers[d.driver_id], pos, 40, 600);
            driverMarkers[d.driver_id].setIcon(icon);
        } else {
            const marker = new google.maps.Marker({
                position: pos, map: driverTrackMap,
                title: d.driver_name, icon,
                animation: google.maps.Animation.DROP
            });
            const iw = new google.maps.InfoWindow({ content: buildDriverIW(d) });
            marker.addListener('click', () => {
                iw.setContent(buildDriverIW(d));
                iw.open(driverTrackMap, marker);
                highlightDriverCard(d.driver_id);
            });
            driverMarkers[d.driver_id] = marker;
        }
    });

    // Remove markers for drivers no longer in list
    Object.keys(driverMarkers).forEach(id => {
        if (!seen.has(parseInt(id))) {
            driverMarkers[id].setMap(null);
            delete driverMarkers[id];
        }
    });
}

function buildDriverIW(d) {
    return `<div style="font-family:Segoe UI,sans-serif;min-width:160px;padding:4px">
        <div style="font-weight:800;font-size:.95rem">${d.driver_name}</div>
        <div style="font-size:.75rem;color:#6B7280;margin-bottom:5px">${d.bus_number} · ${d.route_name}</div>
        <div style="font-size:.78rem">
            <span style="color:${d.is_online ? '#16a34a' : '#6B7280'};font-weight:700">
                ${d.is_online ? '● Online' : '○ Offline'}
            </span>
            ${d.speed ? ` · ${d.speed} km/h` : ''}
        </div>
        <div style="font-size:.72rem;color:#6B7280;margin-top:3px">${d.gmail}</div>
        ${d.last_seen ? `<div style="font-size:.72rem;color:#6B7280">Last seen: ${d.last_seen}</div>` : ''}
    </div>`;
}

function updateDriverList(drivers) {
    const panel = document.getElementById('driverListPanel');
    if (!drivers.length) {
        panel.innerHTML = `<div style="color:var(--text-muted);font-size:.82rem;text-align:center;padding:2rem">
            <i class="fas fa-user-slash" style="font-size:1.5rem;margin-bottom:.4rem;display:block;opacity:.3"></i>
            No verified drivers yet.<br>
            <a href="<?= APP_URL ?>/admin/assign_driver.php" style="color:#EF4444">Assign a driver</a>
        </div>`;
        return;
    }

    panel.innerHTML = drivers.map(d => `
        <div class="drv-card ${selectedDriver === d.driver_id ? 'active' : ''}"
             id="drvCard_${d.driver_id}"
             onclick="focusDriver(${d.driver_id}, ${d.lat || 'null'}, ${d.lng || 'null'})"
        >
            <div style="display:flex;align-items:center;gap:8px">
                <div style="width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,#EF4444,#FF6B3D);
                            display:flex;align-items:center;justify-content:center;font-weight:800;color:#fff;font-size:.82rem;flex-shrink:0">
                    ${d.driver_name.charAt(0)}
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.85rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${d.driver_name}</div>
                    <div style="font-size:.72rem;color:var(--text-muted)">${d.bus_number} · ${d.route_name}</div>
                </div>
                <div style="text-align:right;flex-shrink:0">
                    <div style="width:8px;height:8px;border-radius:50%;background:${d.is_online ? '#16a34a' : '#6B7280'};
                                margin-left:auto;margin-bottom:3px"></div>
                    <div style="font-size:.68rem;color:${d.is_online ? '#16a34a' : '#6B7280'};font-weight:600">
                        ${d.is_online ? 'Online' : 'Offline'}
                    </div>
                </div>
            </div>
            ${d.lat ? `<div style="font-size:.72rem;color:var(--text-muted);margin-top:5px">
                <i class="fas fa-location-dot" style="color:#EF4444"></i>
                ${d.lat.toFixed(4)}, ${d.lng.toFixed(4)}
                ${d.speed ? ` · ${d.speed} km/h` : ''}
                ${d.updated_at ? ` · ${d.updated_at}` : ''}
            </div>` : `<div style="font-size:.72rem;color:var(--text-muted);margin-top:5px">No GPS data yet</div>`}
        </div>
    `).join('');
}

function focusDriver(driverId, lat, lng) {
    selectedDriver = driverId;
    highlightDriverCard(driverId);
    if (lat && lng && driverMapReady) {
        driverTrackMap.panTo({ lat, lng });
        driverTrackMap.setZoom(15);
        if (driverMarkers[driverId]) {
            google.maps.event.trigger(driverMarkers[driverId], 'click');
        }
    }
}

function highlightDriverCard(driverId) {
    document.querySelectorAll('.drv-card').forEach(c => c.classList.remove('active'));
    const card = document.getElementById('drvCard_' + driverId);
    if (card) { card.classList.add('active'); card.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
}
</script>
</body>
</html>
