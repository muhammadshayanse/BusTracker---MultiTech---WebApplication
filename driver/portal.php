<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../config/maps.php';

// ── Token-based auto-login (invitation link) ──────────────────
if (isset($_GET['token']) && empty($_SESSION['driver_token'])) {
    $rawToken = trim($_GET['token']);

    $inv = $pdo->prepare("
        SELECT di.*, d.name AS driver_name, d.phone, d.driver_id AS drv_code,
               b.bus_number, b.model, b.capacity, b.ac, b.wifi,
               r.name AS route_name, r.route_number
        FROM driver_invitations di
        JOIN drivers d ON di.driver_id = d.id
        JOIN buses   b ON di.bus_id    = b.id
        LEFT JOIN routes r ON di.route_id = r.id
        WHERE di.token = ?
    ");
    $inv->execute([$rawToken]);
    $inv = $inv->fetch();

    // Show error page immediately — do not fall through
    if (!$inv || $inv['status'] === 'expired') {
        showInviteError('expired');
    } elseif ($inv['status'] === 'accepted') {
        showInviteError('used');
    } elseif (strtotime($inv['expires_at']) < time()) {
        $pdo->prepare("UPDATE driver_invitations SET status='expired' WHERE token=?")
            ->execute([$rawToken]);
        showInviteError('expired');
    } else {
        // Valid — mark accepted, create session
        $pdo->prepare("UPDATE driver_invitations SET status='accepted' WHERE token=?")
            ->execute([$rawToken]);

        $sessionToken = bin2hex(random_bytes(32));
        $driverId     = (int)$inv['driver_id'];

        $pdo->prepare("
            INSERT INTO driver_accounts (driver_id, gmail, otp_verified, session_token, is_online, last_seen)
            VALUES (?, ?, 1, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                otp_verified=1, session_token=VALUES(session_token),
                is_online=1, last_seen=NOW()
        ")->execute([$driverId, $inv['driver_email'], $sessionToken]);

        $_SESSION['driver_token'] = $sessionToken;
        $_SESSION['driver_id']    = $driverId;
        $_SESSION['driver_name']  = $inv['driver_name'];
        $_SESSION['driver_gmail'] = $inv['driver_email'];

        header('Location: ' . APP_URL . '/driver/portal.php');
        exit;
    }
}

function showInviteError(string $type): never {
    $msg = ($type === 'used')
        ? 'This invitation link has already been used.'
        : 'This invitation has expired. Please contact the administrator.';
    $appName = defined('APP_NAME') ? APP_NAME : 'KarachiRedBus';
    $appUrl  = defined('APP_URL')  ? APP_URL  : '';
    http_response_code(410);
    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width,initial-scale=1'>
    <title>Invitation Expired</title>
    <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css'>
    </head><body style='background:#0f0f0f;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px'>
    <div style='max-width:420px;width:100%;background:#1a1a1a;border-radius:20px;overflow:hidden;border:1px solid #2a2a2a;text-align:center'>
      <div style='background:linear-gradient(135deg,#EF4444,#FF6B3D);padding:28px 24px'>
        <div style='font-size:2.5rem'>⏰</div>
        <h2 style='color:#fff;margin:10px 0 0;font-size:1.3rem;font-weight:800'>$appName</h2>
      </div>
      <div style='padding:32px 24px'>
        <div style='font-size:2rem;margin-bottom:12px'>🔒</div>
        <h5 style='color:#f5f5f5;font-weight:700;margin-bottom:12px'>Invitation Expired</h5>
        <p style='color:#9ca3af;font-size:.9rem;line-height:1.6;margin-bottom:24px'>$msg</p>
        <a href='$appUrl' style='display:inline-block;background:linear-gradient(135deg,#EF4444,#FF6B3D);color:#fff;
           text-decoration:none;padding:12px 28px;border-radius:10px;font-weight:700;font-size:.9rem'>
          Go to Homepage
        </a>
      </div>
    </div></body></html>";
    exit;
}

// ── Session auth check ────────────────────────────────────────
if (empty($_SESSION['driver_token'])) {
    header('Location: ' . APP_URL . '/driver/');
    exit;
}

$token    = $_SESSION['driver_token'];
$driverId = (int)$_SESSION['driver_id'];

$acc = $pdo->prepare("SELECT da.*, d.name AS driver_name, d.phone, d.driver_id AS drv_code
                       FROM driver_accounts da
                       JOIN drivers d ON da.driver_id = d.id
                       WHERE da.session_token = ? AND da.driver_id = ?");
$acc->execute([$token, $driverId]);
$acc = $acc->fetch();

if (!$acc) {
    unset($_SESSION['driver_token'], $_SESSION['driver_id'], $_SESSION['driver_name'], $_SESSION['driver_gmail']);
    header('Location: ' . APP_URL . '/driver/');
    exit;
}

// Get active assignment
$assignment = $pdo->prepare("
    SELECT da.*, b.bus_number, b.model, b.capacity, b.ac, b.wifi,
           r.name AS route_name, r.route_number,
           s1.name AS from_station, s2.name AS to_station
    FROM driver_assignments da
    JOIN buses b ON da.bus_id = b.id
    LEFT JOIN routes r ON da.route_id = r.id
    LEFT JOIN stations s1 ON r.from_station_id = s1.id
    LEFT JOIN stations s2 ON r.to_station_id   = s2.id
    WHERE da.driver_id = ? AND da.status = 'active'
    ORDER BY da.assigned_at DESC LIMIT 1
");
$assignment->execute([$driverId]);
$assignment = $assignment->fetch();

$pdo->prepare("UPDATE driver_accounts SET is_online=1, last_seen=NOW() WHERE driver_id=?")
    ->execute([$driverId]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Driver Portal — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
    body { background: var(--bg-alt); min-height: 100vh; }
    .portal-wrap { max-width: 520px; margin: 0 auto; padding: 20px 16px 40px; }
    .p-card {
        background: var(--bg); border: 1px solid var(--glass-border);
        border-radius: 18px; padding: 1.4rem; margin-bottom: 1rem;
        position: relative; overflow: hidden;
    }
    .p-card::before { content:''; position:absolute; top:0; left:0; right:0; height:3px;
                      background:linear-gradient(90deg,#EF4444,#FF6B3D); }
    .status-pill {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 6px 14px; border-radius: 20px; font-weight: 700; font-size: .82rem;
    }
    .pill-online  { background: rgba(22,163,74,.12); color: #16a34a; border: 1px solid rgba(22,163,74,.25); }
    .pill-offline { background: rgba(107,114,128,.12); color: #6B7280; border: 1px solid rgba(107,114,128,.25); }
    .pill-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
    .pill-dot.blink { animation: blink 1.4s infinite; }
    @keyframes blink { 0%,100%{opacity:1} 50%{opacity:.3} }
    .info-row { display: flex; justify-content: space-between; align-items: center;
                padding: 8px 0; border-bottom: 1px solid var(--glass-border); font-size: .88rem; }
    .info-row:last-child { border-bottom: none; }
    .info-label { color: var(--text-muted); font-size: .78rem; }
    .info-val   { font-weight: 600; color: var(--text); }
    .gps-map { height: 350px; border-radius: 12px; border: 1px solid var(--glass-border); margin-top: .8rem; overflow: hidden; }
    .coord-box { background: var(--bg-alt); border-radius: 10px; padding: 10px 14px;
                 font-family: monospace; font-size: .82rem; color: var(--text-muted); margin-top: .6rem; }
    </style>
</head>
<body>
<div class="portal-wrap">

    <!-- Header -->
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h5 style="font-weight:800;margin:0">
                <i class="fas fa-bus me-2" style="color:#EF4444"></i>Driver Portal
            </h5>
            <small style="color:var(--text-muted)"><?= htmlspecialchars($acc['driver_name']) ?> · <?= htmlspecialchars($acc['drv_code']) ?></small>
        </div>
        <a href="<?= APP_URL ?>/driver/logout.php" class="btn-outline-red" style="padding:6px 14px;font-size:.82rem">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>

    <!-- GPS Status Card -->
    <div class="p-card">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h6 style="font-weight:700;margin:0"><i class="fas fa-satellite-dish me-2" style="color:#EF4444"></i>GPS Tracking</h6>
            <span class="status-pill pill-offline" id="gpsPill">
                <span class="pill-dot" id="pillDot"></span>
                <span id="pillText">Waiting for GPS...</span>
            </span>
        </div>

        <button id="startGpsBtn" class="btn-primary-red w-100" style="justify-content:center;padding:12px;margin-bottom:.8rem"
                onclick="startGPS()">
            <i class="fas fa-location-arrow me-2"></i>Enable GPS &amp; Start Tracking
        </button>

        <div id="gpsError" style="display:none" class="alert alert-danger" style="border-radius:10px;font-size:.85rem"></div>

        <div class="coord-box" id="coordBox">
            Latitude: —&nbsp;&nbsp;|&nbsp;&nbsp;Longitude: —&nbsp;&nbsp;|&nbsp;&nbsp;Speed: — km/h
        </div>

        <div id="driverMap" class="gps-map" style="display:none;min-height:350px"></div>

        <div style="font-size:.75rem;color:var(--text-muted);margin-top:.6rem;text-align:center">
            Location updates every 10 seconds · <span id="lastPingTime">Not started</span>
        </div>
    </div>

    <!-- Assignment Info -->
    <?php if ($assignment): ?>
    <div class="p-card">
        <h6 style="font-weight:700;margin-bottom:.8rem"><i class="fas fa-clipboard-list me-2" style="color:#EF4444"></i>Your Assignment</h6>
        <div class="info-row">
            <span class="info-label">Bus Number</span>
            <span class="info-val" style="color:var(--primary)"><?= htmlspecialchars($assignment['bus_number']) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Model</span>
            <span class="info-val"><?= htmlspecialchars($assignment['model']) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Route</span>
            <span class="info-val"><?= htmlspecialchars($assignment['route_name'] ?? 'Not assigned') ?></span>
        </div>
        <?php if ($assignment['from_station']): ?>
        <div class="info-row">
            <span class="info-label">From → To</span>
            <span class="info-val" style="font-size:.82rem"><?= htmlspecialchars($assignment['from_station']) ?> → <?= htmlspecialchars($assignment['to_station']) ?></span>
        </div>
        <?php endif; ?>
        <div class="info-row">
            <span class="info-label">Capacity</span>
            <span class="info-val"><?= $assignment['capacity'] ?> seats</span>
        </div>
        <div class="info-row">
            <span class="info-label">Amenities</span>
            <span class="info-val">
                <?= $assignment['ac']   ? '<span style="color:#2563eb"><i class="fas fa-snowflake"></i> AC</span> ' : '' ?>
                <?= $assignment['wifi'] ? '<span style="color:#16a34a"><i class="fas fa-wifi"></i> WiFi</span>' : '' ?>
                <?= (!$assignment['ac'] && !$assignment['wifi']) ? 'None' : '' ?>
            </span>
        </div>
        <div class="info-row">
            <span class="info-label">Assigned At</span>
            <span class="info-val" style="font-size:.82rem"><?= date('d M Y, H:i', strtotime($assignment['assigned_at'])) ?></span>
        </div>
    </div>
    <?php else: ?>
    <div class="p-card" style="text-align:center;padding:2rem">
        <i class="fas fa-exclamation-triangle" style="font-size:2rem;color:#d97706;margin-bottom:.5rem;display:block"></i>
        <div style="font-weight:700;margin-bottom:.3rem">No Active Assignment</div>
        <div style="color:var(--text-muted);font-size:.85rem">Ask your admin to assign you to a bus.</div>
    </div>
    <?php endif; ?>

    <!-- Driver Info -->
    <div class="p-card">
        <h6 style="font-weight:700;margin-bottom:.8rem"><i class="fas fa-id-card me-2" style="color:#EF4444"></i>Your Info</h6>
        <div class="info-row">
            <span class="info-label">Name</span>
            <span class="info-val"><?= htmlspecialchars($acc['driver_name']) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Gmail</span>
            <span class="info-val" style="font-size:.82rem"><?= htmlspecialchars($acc['gmail']) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Phone</span>
            <span class="info-val"><?= htmlspecialchars($acc['phone']) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Last Update</span>
            <span class="info-val" style="font-size:.82rem" id="lastUpdateDisplay">—</span>
        </div>
    </div>

</div><!-- /portal-wrap -->

<script>
const DRIVER_TOKEN = <?= json_encode($token) ?>;
const PUSH_URL     = <?= json_encode(APP_URL . '/driver/location.php') ?>;

let watchId      = null;
let driverMap    = null;
let driverMark   = null;
let mapReady     = false;
let mapsApiReady = false;
let lastPos      = null;

// Called by Maps API script on load
function initDriverMap() {
    mapsApiReady = true;
}

// Initialise map only after div is visible with real GPS coords
function initMapOnVisible(lat, lng) {
    if (mapReady) return;
    if (!mapsApiReady) return;
    const mapDiv = document.getElementById('driverMap');
    mapDiv.style.display = 'block';
    try {
        driverMap = new google.maps.Map(mapDiv, {
            center: { lat, lng }, zoom: 15,
            mapTypeControl: false, streetViewControl: false, zoomControl: true
        });
        google.maps.event.trigger(driverMap, 'resize');
        driverMap.setCenter({ lat, lng });
        mapReady = true;
    } catch(e) { console.error('[GoogleMaps] Map init failed:', e); }
}

function startGPS() {
    if (!navigator.geolocation) { showGpsError('Geolocation not supported.'); return; }
    const btn = document.getElementById('startGpsBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Requesting permission...';

    navigator.geolocation.getCurrentPosition(
        pos => {
            btn.style.display = 'none';
            setPillOnline();
            initMapOnVisible(pos.coords.latitude, pos.coords.longitude);
            onPosition(pos);

            watchId = navigator.geolocation.watchPosition(onPosition, onGpsError, {
                enableHighAccuracy: true, maximumAge: 5000, timeout: 15000
            });
            setInterval(() => { if (lastPos) pushLocation(lastPos); }, 10000);
        },
        onGpsError,
        { enableHighAccuracy: true, timeout: 15000 }
    );
}

function onPosition(pos) {
    lastPos = pos;
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    const spd = pos.coords.speed ? (pos.coords.speed * 3.6).toFixed(1) : 0;
    document.getElementById('coordBox').textContent =
        `Latitude: ${lat.toFixed(6)}  |  Longitude: ${lng.toFixed(6)}  |  Speed: ${spd} km/h`;
    pushLocation(pos);
    updateMap(lat, lng);
}

function pushLocation(pos) {
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    const spd = pos.coords.speed ? (pos.coords.speed * 3.6).toFixed(2) : 0;
    const hdg = pos.coords.heading || 0;

    fetch(PUSH_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token: DRIVER_TOKEN, lat, lng, speed: spd, heading: hdg })
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            const t = new Date().toLocaleTimeString();
            document.getElementById('lastPingTime').textContent = 'Last ping: ' + t;
            document.getElementById('lastUpdateDisplay').textContent = t;
        }
    })
    .catch(() => {});
}

function updateMap(lat, lng) {
    if (!mapReady || !driverMap) return;
    const pos = { lat, lng };
    if (!driverMark) {
        driverMark = new google.maps.Marker({
            position: pos, map: driverMap, title: 'Your Location',
            icon: { path: google.maps.SymbolPath.CIRCLE, scale: 10,
                    fillColor: '#EF4444', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2 }
        });
        driverMap.setCenter(pos);
    } else {
        driverMark.setPosition(pos);
        driverMap.panTo(pos);
    }
}

function onGpsError(err) {
    const msgs = {
        1: 'Location permission denied. Please allow location access in your browser settings.',
        2: 'Location unavailable. Check your GPS signal.',
        3: 'Location request timed out. Try again.'
    };
    showGpsError(msgs[err.code] || 'GPS error.');
    setPillOffline();
    const btn = document.getElementById('startGpsBtn');
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-location-arrow me-2"></i>Enable GPS & Start Tracking';
}

function showGpsError(msg) {
    const el = document.getElementById('gpsError');
    el.style.display = 'block';
    el.textContent = msg;
}

function setPillOnline() {
    document.getElementById('gpsPill').className = 'status-pill pill-online';
    document.getElementById('pillDot').classList.add('blink');
    document.getElementById('pillText').textContent = 'Tracking Active';
}
function setPillOffline() {
    document.getElementById('gpsPill').className = 'status-pill pill-offline';
    document.getElementById('pillDot').classList.remove('blink');
    document.getElementById('pillText').textContent = 'GPS Off';
}

// Keep-alive ping every 20s
setInterval(() => {
    fetch(PUSH_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token: DRIVER_TOKEN, ping: true })
    }).catch(() => {});
}, 20000);

// Mark offline on close/logout
window.addEventListener('beforeunload', () => {
    navigator.sendBeacon(PUSH_URL, JSON.stringify({ token: DRIVER_TOKEN, offline: true }));
});
</script>
<?php if (defined('GOOGLE_MAPS_API_KEY') && GOOGLE_MAPS_API_KEY !== 'YOUR_GOOGLE_MAPS_API_KEY'): ?>
<script>
window.gm_authFailure = function() {
    const mapDiv = document.getElementById('driverMap');
    if (mapDiv) {
        mapDiv.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;background:var(--bg-alt);border-radius:12px;flex-direction:column;gap:8px"><i class="fas fa-exclamation-triangle" style="color:#d97706;font-size:1.5rem"></i><span style="font-size:.82rem;color:var(--text-muted);text-align:center;padding:0 12px">Maps auth failed — check API key, billing, and Maps JavaScript API activation.</span></div>';
    }
    mapsApiReady = false;
    console.error('[GoogleMaps] gm_authFailure: InvalidKeyMapError | BillingNotEnabledMapError | ApiNotActivatedMapError | RefererNotAllowedMapError');
};
</script>
<script src="https://maps.googleapis.com/maps/api/js?key=<?= htmlspecialchars(GOOGLE_MAPS_API_KEY) ?>&callback=initDriverMap&loading=async"
    async defer></script>
<?php else: ?>
<script>
mapsApiReady = false;
console.warn('[GoogleMaps] No API key in config/maps.php — map disabled.');
</script>
<?php endif; ?>
</body>
</html>
