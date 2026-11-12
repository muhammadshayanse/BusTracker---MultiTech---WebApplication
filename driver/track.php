<?php
// driver/track.php — Token-based GPS sharing page (no login needed)
require_once '../includes/config.php';

$rawToken = trim($_GET['token'] ?? '');

if (!$rawToken) {
    http_response_code(400);
    die('<h2 style="font-family:sans-serif;color:#EF4444;padding:20px">Invalid link.</h2>');
}

// Validate token
$row = $pdo->prepare("
    SELECT t.*, d.name AS driver_name, d.phone,
           b.bus_number, r.name AS route_name
    FROM driver_tracking_tokens t
    JOIN drivers d ON d.id = t.driver_id
    LEFT JOIN buses b ON b.id = t.bus_id
    LEFT JOIN routes r ON r.id = b.route_id
    WHERE t.token = ?
    LIMIT 1
");
$row->execute([$rawToken]);
$row = $row->fetch();

// Error states
if (!$row) { showError('Invalid Link', 'This tracking link is not valid.'); }
if ($row['status'] === 'revoked') { showError('Link Revoked', 'This tracking link has been revoked by the admin.'); }
if ($row['status'] === 'expired' || strtotime($row['expires_at']) < time()) {
    $pdo->prepare("UPDATE driver_tracking_tokens SET status='expired' WHERE token=?")->execute([$rawToken]);
    showError('Link Expired', 'This tracking link has expired. Ask admin to send a new one.');
}

// Mark as used (first open)
if ($row['status'] === 'active') {
    $pdo->prepare("UPDATE driver_tracking_tokens SET status='used', used_at=NOW() WHERE token=?")
        ->execute([$rawToken]);
}

function showError(string $title, string $msg): never {
    $appUrl = defined('APP_URL') ? APP_URL : '';
    http_response_code(410);
    echo "<!DOCTYPE html><html><head><meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width,initial-scale=1'>
    <title>{$title}</title>
    <style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;
    justify-content:center;background:#0f0f0f;font-family:system-ui,sans-serif;padding:20px}
    .card{max-width:400px;width:100%;background:#1a1a1a;border-radius:20px;overflow:hidden;
    border:1px solid #2a2a2a;text-align:center}
    .top{background:linear-gradient(135deg,#EF4444,#FF6B3D);padding:28px 24px}
    .top h2{color:#fff;margin:8px 0 0;font-size:1.2rem}
    .body{padding:28px 24px}
    p{color:#9ca3af;font-size:.9rem;line-height:1.6}
    a{display:inline-block;background:linear-gradient(135deg,#EF4444,#FF6B3D);color:#fff;
    text-decoration:none;padding:11px 26px;border-radius:10px;font-weight:700;font-size:.88rem}
    </style></head><body>
    <div class='card'>
      <div class='top'><div style='font-size:2rem'>🔒</div><h2>{$title}</h2></div>
      <div class='body'><p>{$msg}</p><a href='{$appUrl}'>Go to Homepage</a></div>
    </div></body></html>";
    exit;
}

$driverName = htmlspecialchars($row['driver_name']);
$busNumber  = htmlspecialchars($row['bus_number'] ?? 'Not assigned');
$routeName  = htmlspecialchars($row['route_name'] ?? 'Not assigned');
$expiresAt  = date('d M Y, h:i A', strtotime($row['expires_at']));
$pushUrl    = APP_URL . '/driver/location_token.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Live Tracking — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
    * { box-sizing: border-box; }
    body {
        margin: 0; min-height: 100vh;
        background: #0f1117; color: #f5f5f5;
        font-family: system-ui, -apple-system, sans-serif;
    }
    .wrap { max-width: 480px; margin: 0 auto; padding: 16px 14px 40px; }
    .card {
        background: #1a1f2e; border: 1px solid #2a3040;
        border-radius: 16px; padding: 1.2rem; margin-bottom: 1rem;
        position: relative; overflow: hidden;
    }
    .card::before {
        content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
        background: linear-gradient(90deg, #EF4444, #FF6B3D);
    }
    .info-row {
        display: flex; justify-content: space-between; align-items: center;
        padding: 7px 0; border-bottom: 1px solid #2a3040; font-size: .86rem;
    }
    .info-row:last-child { border-bottom: none; }
    .lbl { color: #6b7280; font-size: .76rem; }
    .val { font-weight: 600; }
    #map {
        height: 340px; width: 100%;
        border-radius: 12px; border: 1px solid #2a3040; margin-top: .8rem;
        background: #1a1f2e; /* fallback while tiles load */
    }
    /* Bus marker wrapper — rotation applied here */
    .drv-bus-wrap {
        width: 54px; height: 28px;
        transition: transform 0.4s ease;
        filter: drop-shadow(0 0 6px rgba(239,68,68,.75)) drop-shadow(0 3px 6px rgba(0,0,0,.5));
    }
    /* Follow-mode toggle button */
    .follow-btn {
        position: absolute; bottom: 14px; right: 14px; z-index: 1000;
        background: #1a1f2e; border: 1.5px solid #EF4444; border-radius: 10px;
        color: #EF4444; font-size: .78rem; font-weight: 700; padding: 7px 13px;
        cursor: pointer; display: flex; align-items: center; gap: 6px;
        font-family: inherit; box-shadow: 0 4px 14px rgba(0,0,0,.4);
    }
    .follow-btn.active { background: #EF4444; color: #fff; }
    /* Leaflet popup dark theme */
    .leaflet-popup-content-wrapper {
        background: #1a1f2e !important; border: 1px solid #2a3040 !important;
        border-radius: 12px !important; box-shadow: 0 8px 24px rgba(0,0,0,.5) !important;
        color: #f5f5f5 !important;
    }
    .leaflet-popup-tip { background: #1a1f2e !important; }
    .leaflet-popup-close-button { color: #6b7280 !important; }
    .pop-row { display:flex; justify-content:space-between; gap:16px;
               font-size:.8rem; padding:3px 0; border-bottom:1px solid #2a3040; }
    .pop-row:last-child { border-bottom:none; }
    .pop-lbl { color:#6b7280; }
    .pop-val { font-weight:700; color:#f5f5f5; }
    .coord-box {
        background: #0f1117; border-radius: 10px; padding: 10px 14px;
        font-family: monospace; font-size: .8rem; color: #6b7280; margin-top: .6rem;
    }
    .pill {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 5px 12px; border-radius: 20px; font-weight: 700; font-size: .78rem;
    }
    .pill-on  { background: rgba(22,163,74,.12); color: #16a34a; border: 1px solid rgba(22,163,74,.25); }
    .pill-off { background: rgba(107,114,128,.12); color: #6b7280; border: 1px solid rgba(107,114,128,.25); }
    .dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
    .dot.blink { animation: blink 1.4s infinite; }
    @keyframes blink { 0%,100%{opacity:1} 50%{opacity:.25} }
    .btn-start {
        width: 100%; padding: 14px; border: none; border-radius: 12px; cursor: pointer;
        background: linear-gradient(135deg, #EF4444, #FF6B3D);
        color: #fff; font-size: 1rem; font-weight: 700; font-family: inherit;
        display: flex; align-items: center; justify-content: center; gap: 8px;
        transition: opacity .2s;
    }
    .btn-start:disabled { opacity: .6; cursor: not-allowed; }
    .btn-stop {
        width: 100%; padding: 12px; border: 1.5px solid #EF4444; border-radius: 12px;
        background: transparent; color: #EF4444; font-size: .9rem; font-weight: 700;
        font-family: inherit; cursor: pointer; margin-top: .5rem;
        display: none; align-items: center; justify-content: center; gap: 8px;
    }
    .err { background: rgba(239,68,68,.1); border: 1px solid rgba(239,68,68,.3);
           border-radius: 10px; padding: 10px 14px; font-size: .84rem; color: #EF4444;
           margin-top: .6rem; display: none; }
    </style>
</head>
<body>
<div class="wrap">

    <!-- Header -->
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:1rem">
        <div style="width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,#EF4444,#FF6B3D);
                    display:flex;align-items:center;justify-content:center;flex-shrink:0">
            <i class="fas fa-bus" style="color:#fff;font-size:1.1rem"></i>
        </div>
        <div>
            <div style="font-weight:800;font-size:1rem"><?= $driverName ?></div>
            <div style="color:#6b7280;font-size:.78rem">KarachiRedBus — Live Tracking</div>
        </div>
    </div>

    <!-- GPS Card -->
    <div class="card">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem">
            <h6 style="font-weight:700;margin:0;font-size:.95rem">
                <i class="fas fa-satellite-dish me-2" style="color:#EF4444"></i>GPS Sharing
            </h6>
            <span class="pill pill-off" id="pill">
                <span class="dot" id="pillDot"></span>
                <span id="pillTxt">Waiting...</span>
            </span>
        </div>

        <button class="btn-start" id="startBtn" onclick="startTracking()">
            <i class="fas fa-location-arrow"></i> Start Sharing Location
        </button>
        <button class="btn-stop" id="stopBtn" onclick="stopTracking()">
            <i class="fas fa-stop-circle"></i> Stop Sharing
        </button>

        <div class="err" id="errBox"></div>

        <div class="coord-box" id="coordBox">
            Lat: — &nbsp;|&nbsp; Lng: — &nbsp;|&nbsp; Speed: — km/h
        </div>

        <div style="position:relative">
            <div id="map"></div>
            <button class="follow-btn active" id="followBtn" onclick="toggleFollow()" style="display:none">
                <i class="fas fa-crosshairs"></i> <span id="followTxt">Following</span>
            </button>
        </div>

        <div style="font-size:.72rem;color:#4b5563;margin-top:.6rem;text-align:center">
            Updates every 5 seconds &nbsp;·&nbsp; <span id="lastPing">Not started</span>
        </div>
    </div>

    <!-- Bus Info -->
    <div class="card">
        <h6 style="font-weight:700;margin-bottom:.7rem;font-size:.9rem">
            <i class="fas fa-info-circle me-2" style="color:#EF4444"></i>Assignment
        </h6>
        <div class="info-row"><span class="lbl">Driver</span><span class="val"><?= $driverName ?></span></div>
        <div class="info-row"><span class="lbl">Bus</span><span class="val" style="color:#EF4444"><?= $busNumber ?></span></div>
        <div class="info-row"><span class="lbl">Route</span><span class="val"><?= $routeName ?></span></div>
        <div class="info-row"><span class="lbl">Link Expires</span><span class="val" style="font-size:.8rem"><?= $expiresAt ?></span></div>
    </div>

</div><!-- /wrap -->

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const TOKEN       = <?= json_encode($rawToken) ?>;
const PUSH        = <?= json_encode($pushUrl) ?>;
const BUS_NUMBER  = <?= json_encode($busNumber) ?>;
const DRIVER_NAME = <?= json_encode($driverName) ?>;

let watchId  = null;
let map      = null;
let marker   = null;
let interval = null;
let lastPos  = null;
let tracking = false;
let followMode = true;

// ── Smooth animation state ────────────────────────────────────
let animFrom    = null;   // {lat, lng}
let animTo      = null;   // {lat, lng}
let animStart   = null;
const ANIM_DUR  = 800;    // ms — matches GPS push interval feel
let rafId       = null;
let curHeading  = 0;
let lastSpeed   = 0;
let lastUpdated = '—';

// ── Bus SVG (same style as animation.js) ─────────────────────
function busSVG() {
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 54 28" width="54" height="28">
        <defs>
          <linearGradient id="bd2" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#ef4444"/>
            <stop offset="100%" stop-color="#b91c1c"/>
          </linearGradient>
          <radialGradient id="sh2" cx="50%" cy="50%" r="50%">
            <stop offset="0%" stop-color="rgba(0,0,0,.35)"/>
            <stop offset="100%" stop-color="rgba(0,0,0,0)"/>
          </radialGradient>
        </defs>
        <ellipse cx="27" cy="26" rx="22" ry="3" fill="url(#sh2)"/>
        <rect x="6"  y="1"  width="8" height="5" rx="1.5" fill="#111"/>
        <rect x="6"  y="22" width="8" height="5" rx="1.5" fill="#111"/>
        <rect x="38" y="1"  width="8" height="5" rx="1.5" fill="#111"/>
        <rect x="38" y="22" width="8" height="5" rx="1.5" fill="#111"/>
        <rect x="4" y="4" width="46" height="20" rx="3" fill="url(#bd2)"/>
        <rect x="6" y="4" width="42" height="7" rx="2" fill="rgba(255,255,255,.15)"/>
        <line x1="4" y1="14" x2="50" y2="14" stroke="rgba(0,0,0,.2)" stroke-width="1"/>
        <rect x="14" y="5"  width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>
        <rect x="25" y="5"  width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>
        <rect x="36" y="5"  width="7" height="6" rx="1" fill="rgba(147,210,255,.85)"/>
        <rect x="14" y="17" width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>
        <rect x="25" y="17" width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>
        <rect x="36" y="17" width="7" height="6" rx="1" fill="rgba(147,210,255,.85)"/>
        <rect x="45" y="5" width="5" height="18" rx="1" fill="rgba(147,210,255,.9)"/>
        <rect x="48" y="5"  width="2" height="4" rx=".5" fill="#fef08a"/>
        <rect x="48" y="19" width="2" height="4" rx=".5" fill="#fef08a"/>
        <rect x="4" y="6" width="4" height="16" rx="1" fill="rgba(0,0,0,.2)"/>
        <rect x="18" y="3" width="16" height="3" rx="1" fill="rgba(0,0,0,.25)"/>
    </svg>`;
}

function makeBusIcon(heading) {
    const rot = (heading - 90).toFixed(1); // SVG front faces RIGHT; 0°=North needs -90°
    return L.divIcon({
        className: '',
        html: `<div class="drv-bus-wrap" style="transform:rotate(${rot}deg);transform-origin:27px 14px">${busSVG()}</div>`,
        iconSize:    [54, 28],
        iconAnchor:  [27, 14],
        popupAnchor: [0, -20],
    });
}

function popupHTML() {
    return `<div style="min-width:160px;padding:2px 0">
        <div style="font-weight:800;font-size:.9rem;color:#EF4444;margin-bottom:6px">
            🚌 ${BUS_NUMBER}
        </div>
        <div class="pop-row"><span class="pop-lbl">Driver</span><span class="pop-val">${DRIVER_NAME}</span></div>
        <div class="pop-row"><span class="pop-lbl">Speed</span><span class="pop-val" id="popSpeed">${lastSpeed} km/h</span></div>
        <div class="pop-row"><span class="pop-lbl">Updated</span><span class="pop-val" id="popTime">${lastUpdated}</span></div>
    </div>`;
}

// ── Map init ──────────────────────────────────────────────────
function initMap(lat, lng) {
    map = L.map('map', { zoomControl: true, attributionControl: false })
           .setView([lat, lng], 16);
    // Primary: OSM standard tiles (most reliable, no CORS issues)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        crossOrigin: true,
    }).addTo(map);

    // Pause follow when user drags
    map.on('dragstart', () => { if (followMode) setFollow(false); });

    // Critical: force Leaflet to recalculate container size after render
    setTimeout(() => { map.invalidateSize(); }, 250);

    document.getElementById('followBtn').style.display = 'flex';
}

// ── Marker create / update ────────────────────────────────────
function updateMap(lat, lng, heading, speed) {
    if (!map) return;

    if (!marker) {
        // First fix — create marker
        marker = L.marker([lat, lng], { icon: makeBusIcon(heading), zIndexOffset: 9000 })
                  .addTo(map);
        marker.bindPopup(popupHTML(), { maxWidth: 220, className: 'drv-popup' });
        animFrom = animTo = { lat, lng };
        curHeading = heading;
        map.setView([lat, lng], 16, { animate: true });
        return;
    }

    // Smooth heading update directly on DOM — no setIcon flicker
    const el = marker.getElement();
    if (el) {
        const wrap = el.querySelector('.drv-bus-wrap');
        if (wrap) {
            const rot = (heading - 90).toFixed(1);
            wrap.style.transform = `rotate(${rot}deg)`;
            wrap.style.transformOrigin = '27px 14px';
        }
    }
    curHeading = heading;

    // Kick off smooth position interpolation
    animFrom  = { lat: animTo ? animTo.lat : lat, lng: animTo ? animTo.lng : lng };
    animTo    = { lat, lng };
    animStart = performance.now();
    if (!rafId) rafId = requestAnimationFrame(animTick);
}

// ── rAF smooth interpolation ──────────────────────────────────
function animTick(ts) {
    if (!animFrom || !animTo || !marker) { rafId = null; return; }
    const t   = Math.min((ts - animStart) / ANIM_DUR, 1);
    const te  = 1 - Math.pow(1 - t, 3); // ease-out cubic
    const lat = animFrom.lat + (animTo.lat - animFrom.lat) * te;
    const lng = animFrom.lng + (animTo.lng - animFrom.lng) * te;
    marker.setLatLng([lat, lng]);

    if (followMode) map.panTo([lat, lng], { animate: false });

    if (t < 1) {
        rafId = requestAnimationFrame(animTick);
    } else {
        rafId = null;
        // Update popup content if open
        if (marker.isPopupOpen()) {
            const ps = document.getElementById('popSpeed');
            const pt = document.getElementById('popTime');
            if (ps) ps.textContent = lastSpeed + ' km/h';
            if (pt) pt.textContent = lastUpdated;
        }
    }
}

// ── Follow toggle ─────────────────────────────────────────────
function setFollow(on) {
    followMode = on;
    const btn = document.getElementById('followBtn');
    const txt = document.getElementById('followTxt');
    if (on) {
        btn.classList.add('active');
        txt.textContent = 'Following';
        if (marker) map.panTo(marker.getLatLng(), { animate: true, duration: 0.4 });
    } else {
        btn.classList.remove('active');
        txt.textContent = 'Follow Bus';
    }
}
function toggleFollow() { setFollow(!followMode); }

// ── GPS handlers ──────────────────────────────────────────────
function startTracking() {
    if (!navigator.geolocation) { showErr('Geolocation not supported by your browser.'); return; }
    const btn = document.getElementById('startBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Requesting permission...';

    navigator.geolocation.getCurrentPosition(
        pos => {
            tracking = true;
            btn.style.display = 'none';
            document.getElementById('stopBtn').style.display = 'flex';
            setPillOn();
            // Show waiting state — do NOT use pos coords yet if 0,0
            const initLat = pos.coords.latitude;
            const initLng = pos.coords.longitude;
            if (initLat === 0 && initLng === 0) {
                document.getElementById('coordBox').textContent = 'Waiting for real GPS location...';
                initMap(24.8607, 67.0011); // neutral map center, no marker yet
            } else {
                initMap(initLat, initLng);
                onPos(pos);
            }
            watchId  = navigator.geolocation.watchPosition(onPos, onGpsErr,
                { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
            interval = setInterval(() => { if (lastPos) push(lastPos); }, 5000);
        },
        onGpsErr,
        { enableHighAccuracy: true, timeout: 15000 }
    );
}

function stopTracking() {
    if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
    if (interval)         { clearInterval(interval); interval = null; }
    if (rafId)            { cancelAnimationFrame(rafId); rafId = null; }
    tracking = false;
    push(null, true);
    setPillOff();
    document.getElementById('stopBtn').style.display = 'none';
    const btn = document.getElementById('startBtn');
    btn.style.display = 'flex'; btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-location-arrow"></i> Start Sharing Location';
    document.getElementById('followBtn').style.display = 'none';
}

function onPos(pos) {
    lastPos = pos;
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    const acc = pos.coords.accuracy || 9999;
    const spd = pos.coords.speed ? +(pos.coords.speed * 3.6).toFixed(1) : 0;
    const hdg = pos.coords.heading || 0;

    // Reject 0,0 and wildly inaccurate fixes (>200m)
    if (lat === 0 && lng === 0) return;
    if (acc > 200) {
        document.getElementById('coordBox').textContent =
            `Waiting for accurate GPS... (accuracy: ${Math.round(acc)}m)`;
        return;
    }

    lastSpeed   = spd;
    lastUpdated = new Date().toLocaleTimeString();

    document.getElementById('coordBox').textContent =
        `Lat: ${lat.toFixed(6)}  |  Lng: ${lng.toFixed(6)}  |  Speed: ${spd} km/h  |  Acc: ±${Math.round(acc)}m`;

    push(pos);
    updateMap(lat, lng, hdg, spd);
}

function push(pos, offline = false) {
    if (!offline && pos) {
        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        // Never push 0,0 or invalid coordinates
        if (lat === 0 && lng === 0) return;
        if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return;
    }
    const body = offline
        ? { token: TOKEN, offline: true }
        : {
            token:   TOKEN,
            lat:     pos.coords.latitude,
            lng:     pos.coords.longitude,
            speed:   pos.coords.speed ? +(pos.coords.speed * 3.6).toFixed(2) : 0,
            heading: pos.coords.heading || 0,
          };
    fetch(PUSH, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    })
    .then(r => r.json())
    .then(d => {
        if (d.success && !offline)
            document.getElementById('lastPing').textContent = 'Last ping: ' + new Date().toLocaleTimeString();
        if (d.revoked) { stopTracking(); showErr('This link has been revoked by the admin.'); }
    })
    .catch(() => {});
}

function onGpsErr(err) {
    const msgs = {
        1: 'Location permission denied. Please allow location in browser settings.',
        2: 'Location unavailable. Check GPS signal.',
        3: 'Location request timed out.',
    };
    showErr(msgs[err.code] || 'GPS error.');
    setPillOff();
    const btn = document.getElementById('startBtn');
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-location-arrow"></i> Start Sharing Location';
}

function showErr(msg) {
    const el = document.getElementById('errBox');
    el.style.display = 'block'; el.textContent = msg;
}
function setPillOn() {
    document.getElementById('pill').className = 'pill pill-on';
    document.getElementById('pillDot').classList.add('blink');
    document.getElementById('pillTxt').textContent = 'Sharing Live';
}
function setPillOff() {
    document.getElementById('pill').className = 'pill pill-off';
    document.getElementById('pillDot').classList.remove('blink');
    document.getElementById('pillTxt').textContent = 'Stopped';
}

window.addEventListener('beforeunload', () => {
    if (tracking) navigator.sendBeacon(PUSH, JSON.stringify({ token: TOKEN, offline: true }));
});
</script>
</body>
</html>
