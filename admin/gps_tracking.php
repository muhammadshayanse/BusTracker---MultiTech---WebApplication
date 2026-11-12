<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

try {
    $buses = $pdo->query("
        SELECT b.id, b.bus_number, b.model, b.status, b.capacity, b.ac, b.wifi,
               r.id AS route_id,
               r.name AS route_name, s1.name AS from_name, s2.name AS to_name,
               r.distance_km, r.duration_minutes,
               d.name AS driver_name, d.phone AS driver_phone, d.rating AS driver_rating,
               COALESCE(bl.passengers, 0)  AS passengers,
               COALESCE(bl.status, 'idle') AS gps_status,
               COALESCE(bl.speed, 0)       AS gps_speed,
               bl.latitude  AS lat,
               bl.longitude AS lng,
               bl.updated_at AS last_gps
        FROM buses b
        LEFT JOIN routes        r  ON b.route_id          = r.id
        LEFT JOIN stations      s1 ON r.from_station_id   = s1.id
        LEFT JOIN stations      s2 ON r.to_station_id     = s2.id
        LEFT JOIN drivers       d  ON b.driver_id         = d.id
        LEFT JOIN bus_locations bl ON bl.bus_id            = b.id
        ORDER BY FIELD(b.status,'on_route','active','maintenance','inactive')
    ")->fetchAll();
} catch(Exception $e) { $buses = []; }

$totalBuses = count($buses);
$onRoute    = count(array_filter($buses, fn($b) => $b['status'] === 'on_route'));

// Build ALL_BUSES in the exact format tracking.js expects
$busesForJS = [];
foreach ($buses as $b) {
    unset($b['route_key']); // remove any stale key
    $busesForJS[] = $b;
}

$appUrl = rtrim(APP_URL, '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Live GPS Tracking — <?= APP_NAME ?> Admin</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>

    <style>
    /* ── Layout ── */
    .gps-layout {
        display: grid;
        grid-template-columns: 300px 1fr;
        height: calc(100vh - 64px);
        overflow: hidden;
    }
    @media(max-width:991px) {
        .gps-layout { grid-template-columns:1fr; height:auto; }
        .gps-map-wrap { height:420px; }
    }

    /* ── Left panel ── */
    .gps-panel {
        background: var(--bg);
        border-right: 1px solid var(--glass-border);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    .gps-panel-header {
        padding: 14px 16px;
        border-bottom: 1px solid var(--glass-border);
        background: var(--bg);
        flex-shrink: 0;
    }
    .gps-panel-title { font-size:.9rem; font-weight:800; color:var(--text); }
    .gps-search {
        background: var(--bg-alt);
        border: 1.5px solid var(--glass-border);
        border-radius: 9px;
        padding: 7px 12px;
        display: flex;
        align-items: center;
        gap: 8px;
        margin-top: 10px;
    }
    .gps-search:focus-within { border-color:#EF4444; }
    .gps-search input { background:none; border:none; outline:none; color:var(--text); font-size:.83rem; width:100%; }
    .gps-bus-list { flex:1; overflow-y:auto; }
    .gps-bus-item {
        padding: 11px 16px;
        border-bottom: 1px solid var(--glass-border);
        cursor: pointer;
        transition: background .15s;
        display: flex;
        align-items: center;
        gap: 11px;
    }
    .gps-bus-item:hover  { background: rgba(239,68,68,.05); }
    .gps-bus-item.active { background: rgba(239,68,68,.09); border-left:3px solid #EF4444; }
    .gps-bus-dot { width:9px; height:9px; border-radius:50%; flex-shrink:0; }
    .gps-bus-num   { font-weight:700; font-size:.87rem; color:var(--text); }
    .gps-bus-route { font-size:.73rem; color:var(--text-muted); margin-top:1px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:160px; }
    .gps-bus-speed { font-size:.73rem; font-weight:700; color:#EF4444; margin-left:auto; white-space:nowrap; }

    /* ── Map ── */
    .gps-map-wrap { position:relative; flex:1; overflow:hidden; }
    #map {
        position: absolute;
        top:0; left:0; right:0; bottom:0;
        width: 100%;
        height: 100%;
        min-height: 600px;
        z-index: 1;
    }

    /* ── Overlay cards ── */
    .gps-info-overlay {
        position: absolute;
        top: 12px; right: 12px;
        z-index: 999;
        display: flex;
        flex-direction: column;
        gap: 8px;
        pointer-events: none;
    }
    .gps-info-card {
        background: var(--bg);
        border: 1px solid var(--glass-border);
        border-radius: 12px;
        padding: 10px 14px;
        box-shadow: 0 4px 20px rgba(0,0,0,.15);
        min-width: 150px;
        pointer-events: all;
    }
    .gps-info-label { font-size:.67rem; text-transform:uppercase; letter-spacing:.5px; color:var(--text-muted); }
    .gps-info-val   { font-size:1rem; font-weight:800; color:var(--text); margin-top:2px; }

    /* ── Live dot ── */
    .live-dot {
        width:8px; height:8px; border-radius:50%;
        background:#16a34a; display:inline-block;
        animation: blink 1.4s infinite; margin-right:5px;
    }
    @keyframes blink { 0%,100%{opacity:1} 50%{opacity:.3} }

    /* ── Follow button (from main tracking page) ── */
    .trk-follow-btn {
        position: absolute;
        bottom: 24px; right: 16px;
        z-index: 1000;
        background: linear-gradient(135deg,#D32F2F,#EF5350);
        color: #fff; border: none;
        border-radius: 24px;
        padding: 10px 20px;
        font-size: .82rem; font-weight: 700;
        cursor: pointer;
        box-shadow: 0 4px 24px rgba(211,47,47,.5);
        display: flex; align-items: center; gap: 7px;
        transition: transform .15s, box-shadow .15s;
        font-family: inherit;
        animation: followPulse 2.5s ease-in-out infinite;
    }
    @keyframes followPulse {
        0%,100%{box-shadow:0 4px 24px rgba(211,47,47,.5),0 0 0 0 rgba(211,47,47,.25)}
        50%{box-shadow:0 4px 24px rgba(211,47,47,.5),0 0 0 8px rgba(211,47,47,0)}
    }
    .trk-follow-btn:hover { transform:translateY(-2px); box-shadow:0 8px 32px rgba(211,47,47,.6); }

    /* ── Detail panel classes (used by ui.js) ── */
    .dcard {
        background: #FAFAFA;
        border: 1px solid #F0F0F0;
        border-radius: 14px;
        padding: 10px 12px;
        margin-bottom: 8px;
        transition: box-shadow .2s, transform .15s;
    }
    .dcard:hover { box-shadow:0 4px 16px rgba(0,0,0,.08); transform:translateY(-1px); }
    .dcard-label { font-size:.65rem; color:#9CA3AF; text-transform:uppercase; letter-spacing:.6px; margin-bottom:3px; font-weight:600; }
    .dcard-val   { font-size:1.05rem; font-weight:800; color:#111827; line-height:1; }
    .dcard-unit  { font-size:.65rem; color:#C0C0C0; margin-top:1px; }

    /* Timeline */
    .tl-wrap  { margin-top:4px; }
    .tl-row   { display:flex; gap:10px; align-items:stretch; }
    .tl-spine { display:flex; flex-direction:column; align-items:center; width:18px; flex-shrink:0; }
    .tl-dot   { width:14px; height:14px; border-radius:50%; flex-shrink:0; margin-top:2px; border:2px solid transparent; }
    .tl-line  { width:2px; flex:1; min-height:20px; margin:2px 0; }
    .tl-body  { padding-bottom:14px; flex:1; min-width:0; }
    .tl-body.last { padding-bottom:0; }
    .tl-name  { font-size:.82rem; font-weight:600; color:#111827; }
    .tl-name.done    { color:#C0C0C0; }
    .tl-name.current { font-weight:800; }
    .tl-name.dest    { color:#D32F2F; font-weight:700; }
    .tl-badge { font-size:.62rem; border-radius:10px; padding:1px 7px; margin-left:4px; font-weight:700; }
    .tl-eta   { font-size:.7rem; color:#C0C0C0; margin-top:2px; }

    /* ── Floating map search bar (same as tracking.php) ── */
    .trk-map-search {
        position: absolute;
        top: 16px; left: 50%;
        transform: translateX(-50%);
        z-index: 1000;
        width: 340px;
        background: rgba(255,255,255,.95);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border-radius: 16px;
        box-shadow: 0 8px 32px rgba(0,0,0,.14), 0 1px 4px rgba(0,0,0,.06);
        border: 1px solid rgba(255,255,255,.9);
        display: flex; align-items: center; gap: 8px;
        padding: 10px 14px;
        transition: box-shadow .25s;
    }
    .trk-map-search:focus-within {
        box-shadow: 0 6px 32px rgba(211,47,47,.15), 0 1px 4px rgba(0,0,0,.06);
        border-color: rgba(211,47,47,.2);
    }
    .trk-map-search input {
        border: none; outline: none; flex: 1;
        font-size: .88rem; color: #111827;
        background: transparent; font-family: inherit;
    }
    .trk-map-search input::placeholder { color: #C0C0C0; }
    .trk-search-icon { color: #C0C0C0; font-size: .85rem; flex-shrink: 0; transition: color .2s; }
    .trk-map-search:focus-within .trk-search-icon { color: #D32F2F; }
    .trk-search-btn {
        background: linear-gradient(135deg,#D32F2F,#EF5350);
        color: #fff; border: none; border-radius: 9px;
        padding: 6px 14px; font-size: .78rem; font-weight: 700;
        cursor: pointer; white-space: nowrap;
        transition: transform .15s, box-shadow .15s;
        box-shadow: 0 2px 8px rgba(211,47,47,.3);
        font-family: inherit;
    }
    .trk-search-btn:hover { transform: translateY(-1px); box-shadow: 0 4px 14px rgba(211,47,47,.4); }
    body.dark-theme .trk-map-search {
        background: rgba(22,27,34,.95);
        border: 1px solid #2B313A;
        box-shadow: 0 8px 32px rgba(0,0,0,.5);
    }
    body.dark-theme .trk-map-search input { color: #F5F5F5; }
    body.dark-theme .trk-map-search input::placeholder { color: #9CA3AF; }
    body.dark-theme .trk-search-icon { color: #9CA3AF; }
    body.dark-theme .trk-map-search:focus-within .trk-search-icon { color: #FF4D4F; }
    body.dark-theme .trk-search-btn { background: linear-gradient(135deg,#FF4D4F,#FF6B57); }

    /* Stop tooltip */
    .trk-stop-tip {
        background:#111827; color:#fff; border:none;
        border-radius:8px; font-size:.76rem; font-weight:600;
        padding:5px 10px; box-shadow:0 3px 10px rgba(0,0,0,.25);
    }
    .trk-stop-tip::before { border-top-color:#111827; }

    /* Leaflet popup */
    .leaflet-popup-content-wrapper {
        border-radius: 16px;
        box-shadow: 0 12px 40px rgba(0,0,0,.16);
        border: 1px solid #F0F0F0;
    }
    .leaflet-popup-content { margin:12px 14px; font-family:inherit; }

    /* ── Dark theme ── */
    body.dark-theme .gps-panel        { background:#141414; border-color:rgba(255,255,255,.07); }
    body.dark-theme .gps-panel-header { background:#141414; border-color:rgba(255,255,255,.07); }
    body.dark-theme .gps-bus-item     { border-color:rgba(255,255,255,.05); }
    body.dark-theme .gps-bus-item:hover  { background:rgba(239,68,68,.06); }
    body.dark-theme .gps-bus-item.active { background:rgba(239,68,68,.1); }
    body.dark-theme .gps-search       { background:#1a1a1a; border-color:rgba(255,255,255,.1); }
    body.dark-theme .gps-search input { color:#F9FAFB; }
    body.dark-theme .gps-info-card    { background:#1a1a1a; border-color:rgba(255,255,255,.08); }
    body.dark-theme .dcard            { background:#1E242D; border-color:#2B313A; }
    body.dark-theme .dcard-label      { color:#9CA3AF; }
    body.dark-theme .dcard-val        { color:#F5F5F5; }
    body.dark-theme .dcard-unit       { color:#4B5563; }
    body.dark-theme .tl-name          { color:#F5F5F5; }
    body.dark-theme .tl-name.done     { color:#4B5563; }
    body.dark-theme .tl-name.dest     { color:#FF6B6B; }
    body.dark-theme .tl-eta           { color:#4B5563; }
    body.dark-theme .leaflet-popup-content-wrapper { background:#1E242D; border-color:#2B313A; box-shadow:0 12px 40px rgba(0,0,0,.5); color:#F5F5F5; }
    body.dark-theme .leaflet-popup-tip { background:#1E242D; }
    body.dark-theme .leaflet-popup-close-button { color:#9CA3AF !important; }
    </style>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>

<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()">
                <i class="fas fa-bars fa-lg"></i>
            </button>
            <div>
                <h5 style="margin:0;font-weight:700">Live GPS Tracking</h5>
                <small style="color:var(--text-muted)">
                    <span class="live-dot"></span>Real-time · Updates every 2s
                </small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span style="font-size:.82rem;color:var(--text-muted)">
                <strong style="color:#16a34a"><?= $onRoute ?></strong> on route /
                <strong style="color:var(--text)"><?= $totalBuses ?></strong> total
            </span>
        </div>
    </div>

    <div class="gps-layout">

        <!-- ── Left: Bus List (unchanged) ── -->
        <div class="gps-panel">
            <div class="gps-panel-header">
                <div class="gps-panel-title">
                    <i class="fas fa-satellite-dish me-2" style="color:#EF4444"></i>All Buses
                </div>
                <div class="gps-search">
                    <i class="fas fa-search" style="color:var(--text-muted);font-size:.78rem"></i>
                    <input type="text" id="busSearch" placeholder="Search bus number...">
                </div>
            </div>
            <div class="gps-bus-list" id="busList">
                <?php foreach ($busesForJS as $b):
                    $color = match($b['status']) {
                        'on_route'    => '#16a34a',
                        'active'      => '#2563eb',
                        'maintenance' => '#d97706',
                        default       => '#6B7280'
                    };
                    $speed = $b['gps_speed'] ? round($b['gps_speed'], 0).' km/h' : '—';
                    $route = ($b['from_name'] && $b['to_name'])
                        ? $b['from_name'].' → '.$b['to_name']
                        : ($b['route_name'] ?? 'No Route');
                ?>
                <div class="gps-bus-item trk-bus-item"
                     data-num="<?= strtolower(htmlspecialchars($b['bus_number'])) ?>"
                     data-id="<?= (int)$b['id'] ?>"
                     data-bus-id="<?= (int)$b['id'] ?>"
                     data-bus-num="<?= htmlspecialchars($b['bus_number']) ?>"
                     onclick="TRK.selectBus(<?= (int)$b['id'] ?>)">
                    <div class="gps-bus-dot" style="background:<?= $color ?>"></div>
                    <div style="flex:1;min-width:0">
                        <div class="gps-bus-num"><?= htmlspecialchars($b['bus_number']) ?></div>
                        <div class="gps-bus-route"><?= htmlspecialchars($route) ?></div>
                        <div style="font-size:.7rem;color:var(--text-muted);margin-top:1px">
                            <?= htmlspecialchars($b['driver_name'] ?? 'No Driver') ?>
                        </div>
                    </div>
                    <div class="gps-bus-speed" id="gps-speed-<?= (int)$b['id'] ?>"><?= $speed ?></div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($busesForJS)): ?>
                <div style="padding:2rem;text-align:center;color:var(--text-muted)">
                    <i class="fas fa-bus" style="font-size:2rem;opacity:.3;display:block;margin-bottom:.5rem"></i>
                    No buses found
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── Right: Map (same as main tracking page) ── -->
        <div class="gps-map-wrap" id="mapWrap" style="position:relative">

            <!-- Floating search bar (same as tracking.php) -->
            <div class="trk-map-search" id="mapSearchBar">
                <i class="fas fa-search trk-search-icon"></i>
                <input type="text" id="busSearchMap" placeholder="Enter Bus Number (e.g. KRB-001)" autocomplete="off">
                <button onclick="TRK.searchBus()" class="trk-search-btn">Track</button>
            </div>

            <!-- Follow Bus button — shown by tracking.js when bus selected -->
            <button id="followBusBtn" class="trk-follow-btn" style="display:none"
                    onclick="TRK.enableFollow()">
                <i class="fas fa-crosshairs"></i> Follow Bus
            </button>

            <!-- Map container — same id="map" that tracking.js expects -->
            <div id="map"></div>

            <!-- CSS-fixed center marker stub (tracking.js references this) -->
            <div id="trkCenterMarker" style="display:none;position:absolute;top:50%;left:50%;transform:translate(-27px,-14px);z-index:1000;pointer-events:none;"></div>

        </div>

    </div><!-- /gps-layout -->
</div><!-- /admin-content -->

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>

<!-- Inject same globals that tracking.js expects -->
<script>
window.ALL_BUSES = <?= json_encode(array_values($busesForJS), JSON_UNESCAPED_UNICODE) ?>;
window.APP_URL   = <?= json_encode($appUrl) ?>;
</script>

<!-- Same 7 tracking modules as tracking.php — exact same files, exact same order -->
<script src="<?= $appUrl ?>/assets/js/routes.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/eta.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/stops.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/animation.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/ui.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/gps.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/tracking.js?v=<?= time() ?>"></script>

<script>
/* ── Admin GPS page adapter ─────────────────────────────────────
   Left panel search + speed sync.
   ui.js handles all selectBus highlighting via .trk-bus-item / data-bus-id
   (now present on .gps-bus-item elements above).
──────────────────────────────────────────────────────────────── */

/* Left panel search */
document.getElementById('busSearch').addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('.gps-bus-item').forEach(function(el) {
        el.style.display = el.dataset.num.includes(q) ? '' : 'none';
    });
});

/* Keep left panel speed labels in sync with live animation */
setInterval(function() {
    Object.keys(TRK.state).forEach(function(id) {
        var st = TRK.state[id];
        if (!st) return;
        var el = document.getElementById('gps-speed-' + id);
        if (!el) return;
        if (st.speed > 0)   el.textContent = st.speed + ' km/h';
        else if (st.atStop) el.textContent = 'At Stop';
        else                el.textContent = '—';
    });
}, 1000);

/* ui.js writes to #detailPanel — create a hidden stub so it doesn't throw */
if (!document.getElementById('detailPanel')) {
    var dp = document.createElement('div');
    dp.id = 'detailPanel';
    dp.style.display = 'none';
    document.body.appendChild(dp);
}

/* tracking.js references #busSideSearch — stub */
if (!document.getElementById('busSideSearch')) {
    var ss = document.createElement('input');
    ss.id = 'busSideSearch';
    ss.style.display = 'none';
    document.body.appendChild(ss);
}
</script>
</body>
</html>
