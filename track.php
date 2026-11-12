<?php
/**
 * track.php — Track My Bus
 * URL: track.php?booking_id=15
 */
$pageTitle = 'Track My Bus';
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/schedule.php';
requireLogin();

/* ── Fetch booking ── */
$bookingId = (int)($_GET['booking_id'] ?? 0);
$booking   = null;

if ($bookingId > 0) {
    $stmt = $pdo->prepare("
        SELECT bk.*,
               r.name            AS route_name,
               r.distance_km,
               r.duration_minutes,
               s1.name           AS from_name,
               s2.name           AS to_name,
               b.bus_number,
               b.model           AS bus_model,
               b.ac,
               b.wifi
        FROM bookings bk
        JOIN routes   r  ON bk.route_id       = r.id
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id   = s2.id
        LEFT JOIN buses b ON bk.bus_id        = b.id
        WHERE bk.id = ? AND bk.user_id = ?
    ");
    $stmt->execute([$bookingId, $_SESSION['user_id']]);
    $booking = $stmt->fetch();
}

/* ── Tracking calculation (PHP side for initial render) ── */
$tracking  = null;
$remaining = '';

if ($booking && $booking['status'] === 'confirmed') {
    $tracking = getBusTrackingStatus(
        $booking['journey_date'],
        $booking['departure_time'],
        (int)$booking['duration_minutes']
    );

    // Remaining time string
    $tz  = new DateTimeZone('Asia/Karachi');
    $now = karachiNow();
    $dep = new DateTime($booking['journey_date'] . ' ' . $booking['departure_time'], $tz);
    if (!empty($booking['arrival_time'])) {
        $arr = new DateTime($booking['journey_date'] . ' ' . $booking['arrival_time'], $tz);
    } else {
        $arr = clone $dep;
        $arr->add(new DateInterval('PT' . (int)$booking['duration_minutes'] . 'M'));
    }

    if ($now < $dep) {
        $secs = $dep->getTimestamp() - $now->getTimestamp();
        $h = intdiv($secs, 3600); $m = intdiv($secs % 3600, 60);
        $remaining = 'Departs in ' . ($h ? $h . 'h ' : '') . $m . 'm';
    } elseif ($now < $arr) {
        $secs = $arr->getTimestamp() - $now->getTimestamp();
        $h = intdiv($secs, 3600); $m = intdiv($secs % 3600, 60);
        $remaining = ($h ? $h . 'h ' : '') . $m . 'm remaining';
    } else {
        $remaining = 'Journey complete';
    }
}

/* ── Pass data to JS for live refresh ── */
// Always resolve arrivalTime in PHP so JS never has to guess
$_arrivalTime = !empty($booking['arrival_time'])
    ? $booking['arrival_time']
    : date('H:i:s', strtotime($booking['departure_time']) + (int)$booking['duration_minutes'] * 60);

$jsData = $booking ? json_encode([
    'journeyDate'   => $booking['journey_date'],
    'departureTime' => $booking['departure_time'],
    'arrivalTime'   => $_arrivalTime,
]) : 'null';

/* ── Fetch route stops for map ── */
$routeStops = [];
if ($booking && $booking['status'] === 'confirmed') {
    $rs = $pdo->prepare("
        SELECT stop_name, stop_order, latitude, longitude
        FROM route_stops
        WHERE route_id = ?
        ORDER BY stop_order ASC
    ");
    $rs->execute([$booking['route_id']]);
    $routeStops = $rs->fetchAll();
}
$jsStops = json_encode($routeStops);

require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<style>
/* ── Track page layout ── */
.trk-wrap   { max-width: 760px; margin: 0 auto; padding: 40px 16px 60px; position: relative; z-index: 1; }
.trk-back   { display: inline-flex; align-items: center; gap: 7px; color: var(--text-muted);
              font-size: .85rem; text-decoration: none; margin-bottom: 28px; transition: color .2s; }
.trk-back:hover { color: var(--primary); }

/* ── Bus card ── */
.trk-card   { background: var(--glass-bg, rgba(255,255,255,.04));
              border: 1px solid var(--glass-border, rgba(255,255,255,.1));
              border-radius: 20px; overflow: hidden; }
.trk-card-header {
    background: linear-gradient(135deg, #b91c1c 0%, #ef4444 60%, #f97316 100%);
    padding: 24px 28px; color: #fff; }
.trk-bus-num  { font-size: 2rem; font-weight: 900; letter-spacing: 1px; }
.trk-route    { font-size: .95rem; opacity: .88; margin-top: 4px; }
.trk-card-body { padding: 24px 28px; }

/* ── Info grid ── */
.trk-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px; }
@media (max-width: 480px) { .trk-grid { grid-template-columns: 1fr; } }
.trk-field label { display: block; font-size: .68rem; text-transform: uppercase;
                   letter-spacing: .6px; color: var(--text-muted); margin-bottom: 3px; }
.trk-field span  { font-weight: 700; font-size: .95rem; }

/* ── Status badge ── */
.trk-status-row { display: flex; align-items: center; justify-content: space-between;
                  flex-wrap: wrap; gap: 10px; margin-bottom: 24px; }
.trk-status-badge {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 10px 18px; border-radius: 50px; font-weight: 700; font-size: .9rem; }
.trk-status-badge.waiting     { background: rgba(234,179,8,.12);  color: #ca8a04; border: 1px solid rgba(234,179,8,.3); }
.trk-status-badge.boarding    { background: rgba(234,179,8,.12);  color: #ca8a04; border: 1px solid rgba(234,179,8,.3); }
.trk-status-badge.leaving     { background: rgba(34,197,94,.12);  color: #16a34a; border: 1px solid rgba(34,197,94,.3); }
.trk-status-badge.on_route    { background: rgba(34,197,94,.12);  color: #16a34a; border: 1px solid rgba(34,197,94,.3); }
.trk-status-badge.approaching { background: rgba(249,115,22,.12); color: #ea580c; border: 1px solid rgba(249,115,22,.3); }
.trk-status-badge.arrived     { background: rgba(34,197,94,.12);  color: #16a34a; border: 1px solid rgba(34,197,94,.3); }

.trk-remaining { font-size: .82rem; color: var(--text-muted); font-weight: 600; }

/* ── Progress bar ── */
.trk-progress-wrap { margin-bottom: 28px; }
.trk-progress-labels {
    display: flex; justify-content: space-between;
    font-size: .72rem; color: var(--text-muted); margin-bottom: 8px; font-weight: 600; }
.trk-progress-track {
    position: relative; height: 10px; background: var(--dark-3, rgba(255,255,255,.08));
    border-radius: 10px; overflow: visible; }
.trk-progress-fill {
    height: 100%; border-radius: 10px;
    background: linear-gradient(90deg, #b91c1c, #ef4444, #f97316);
    transition: width .6s ease; min-width: 0; }
.trk-bus-icon {
    position: absolute; top: 50%; transform: translate(-50%, -50%);
    font-size: 1.3rem; transition: left .6s ease;
    filter: drop-shadow(0 2px 4px rgba(0,0,0,.3)); }

/* ── Journey stats ── */
.trk-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 24px; }
@media (max-width: 480px) { .trk-stats { grid-template-columns: 1fr 1fr; } }
.trk-stat {
    background: var(--dark-3, rgba(255,255,255,.05));
    border-radius: 12px; padding: 14px 16px; text-align: center; }
.trk-stat-val  { font-size: 1.15rem; font-weight: 800; color: var(--primary, #ef4444); }
.trk-stat-lbl  { font-size: .68rem; text-transform: uppercase; letter-spacing: .5px;
                 color: var(--text-muted); margin-top: 3px; }

/* ── Times row ── */
.trk-times {
    display: flex; justify-content: space-between; align-items: center;
    background: var(--dark-3, rgba(255,255,255,.05)); border-radius: 14px; padding: 16px 20px; }
.trk-time-block { text-align: center; }
.trk-time-block .time { font-size: 1.3rem; font-weight: 900; }
.trk-time-block .lbl  { font-size: .68rem; text-transform: uppercase;
                         letter-spacing: .5px; color: var(--text-muted); margin-top: 2px; }
.trk-time-block .place { font-size: .8rem; font-weight: 600; margin-top: 4px; }
.trk-arrow { color: var(--primary, #ef4444); font-size: 1.4rem; }

/* ── Not confirmed notice ── */
.trk-blocked {
    text-align: center; padding: 48px 24px;
    background: var(--glass-bg, rgba(255,255,255,.04));
    border: 1px solid var(--glass-border, rgba(255,255,255,.1));
    border-radius: 20px; }
.trk-blocked i { font-size: 3rem; color: var(--text-muted); margin-bottom: 16px; display: block; }

/* ── Live pulse dot ── */
.trk-live { display: inline-flex; align-items: center; gap: 6px;
            font-size: .75rem; color: #16a34a; font-weight: 700; }
.trk-live-dot {
    width: 8px; height: 8px; border-radius: 50%; background: #16a34a;
    animation: trkPulse 1.4s ease-in-out infinite; }
@keyframes trkPulse {
    0%,100% { opacity: 1; transform: scale(1); }
    50%      { opacity: .4; transform: scale(1.4); }
}

/* ── Live Map ── */
.trk-map-wrap {
    border-radius: 14px; overflow: hidden;
    border: 1px solid var(--glass-border, rgba(255,255,255,.1));
    margin-bottom: 24px; position: relative; }
.trk-map-wrap #trkMap { height: 340px; width: 100%; }
@media (max-width: 480px) { .trk-map-wrap #trkMap { height: 260px; } }
.trk-map-label {
    display: flex; align-items: center; gap: 6px;
    font-size: .72rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: .5px; color: var(--text-muted);
    margin-bottom: 8px; }
.trk-map-label span { width: 8px; height: 8px; border-radius: 50%;
                      background: #16a34a; display: inline-block;
                      animation: trkPulse 1.4s ease-in-out infinite; }
</style>

<div class="trk-wrap">

    <a href="javascript:history.back()" class="trk-back">
        <i class="fas fa-arrow-left"></i> Back to Ticket
    </a>

    <?php if (!$booking): ?>
    <!-- ── Not found ── -->
    <div class="trk-blocked">
        <i class="fas fa-search"></i>
        <h4>Booking Not Found</h4>
        <p style="color:var(--text-muted);margin-top:8px">
            This booking does not exist or does not belong to your account.
        </p>
        <a href="profile.php" class="btn-primary-red mt-3 d-inline-flex align-items-center gap-2">
            <i class="fas fa-list"></i> My Bookings
        </a>
    </div>

    <?php elseif ($booking['status'] !== 'confirmed'): ?>
    <!-- ── Not confirmed ── -->
    <div class="trk-blocked">
        <i class="fas fa-lock"></i>
        <h4>Tracking Unavailable</h4>
        <p style="color:var(--text-muted);margin-top:8px">
            Tracking is available only for <strong>confirmed</strong> bookings.<br>
            This booking is currently <strong><?= ucfirst(htmlspecialchars($booking['status'])) ?></strong>.
        </p>
        <a href="ticket.php?id=<?= $bookingId ?>" class="btn-primary-red mt-3 d-inline-flex align-items-center gap-2">
            <i class="fas fa-ticket-alt"></i> View Ticket
        </a>
    </div>

    <?php else:
        $prog     = $tracking['progress'];
        $statusKey = $tracking['status'];
        $depFmt   = date('h:i A', strtotime($booking['departure_time']));
        $arrFmt   = !empty($booking['arrival_time'])
                    ? date('h:i A', strtotime($booking['arrival_time']))
                    : date('h:i A', strtotime($booking['departure_time']) + $booking['duration_minutes'] * 60);
    ?>
    <!-- ── Tracking dashboard ── -->
    <div class="trk-card">

        <!-- Header -->
        <div class="trk-card-header">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div>
                    <div class="trk-bus-num">
                        <i class="fas fa-bus me-2"></i><?= htmlspecialchars($booking['bus_number'] ?? 'N/A') ?>
                    </div>
                    <div class="trk-route">
                        <?= htmlspecialchars($booking['from_name']) ?>
                        &nbsp;→&nbsp;
                        <?= htmlspecialchars($booking['to_name']) ?>
                    </div>
                    <div style="font-size:.82rem;opacity:.75;margin-top:4px">
                        <?= htmlspecialchars($booking['route_name']) ?>
                    </div>
                </div>
                <div class="text-end">
                    <div style="font-size:.72rem;opacity:.75;text-transform:uppercase;letter-spacing:.5px">Journey Date</div>
                    <div style="font-weight:800;font-size:1rem"><?= date('d M Y', strtotime($booking['journey_date'])) ?></div>
                    <?php if (!empty($booking['ac']) || !empty($booking['wifi'])): ?>
                    <div class="mt-1" style="font-size:.75rem;opacity:.85">
                        <?php if ($booking['ac']): ?><span style="margin-right:6px">❄️ AC</span><?php endif; ?>
                        <?php if ($booking['wifi']): ?><span>📶 WiFi</span><?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="trk-card-body">

            <!-- Live indicator + status -->
            <div class="trk-status-row">
                <div class="trk-status-badge <?= $statusKey ?>" id="trkStatusBadge">
                    <?= $tracking['label'] ?>
                </div>
                <div>
                    <div class="trk-live" id="trkLive">
                        <span class="trk-live-dot"></span> Live
                    </div>
                    <div class="trk-remaining mt-1" id="trkRemaining"><?= htmlspecialchars($remaining) ?></div>
                </div>
            </div>

            <!-- Progress bar -->
            <div class="trk-progress-wrap">
                <div class="trk-progress-labels">
                    <span>🏁 <?= htmlspecialchars($booking['from_name']) ?></span>
                    <span><?= htmlspecialchars($booking['to_name']) ?> 🏁</span>
                </div>
                <div class="trk-progress-track">
                    <div class="trk-progress-fill" id="trkFill" style="width:<?= $prog ?>%"></div>
                    <span class="trk-bus-icon" id="trkBusIcon"
                          style="left:<?= max(4, min(96, $prog)) ?>%">🚌</span>
                </div>
            </div>

            <!-- Live Map -->
            <div class="trk-map-label">
                <span></span> Live Map
            </div>
            <div class="trk-map-wrap">
                <div id="trkMap"></div>
            </div>

            <!-- Journey stats -->
            <div class="trk-stats">
                <div class="trk-stat">
                    <div class="trk-stat-val"><?= number_format((float)$booking['distance_km'], 1) ?> km</div>
                    <div class="trk-stat-lbl">Distance</div>
                </div>
                <div class="trk-stat">
                    <div class="trk-stat-val"><?= (int)$booking['duration_minutes'] ?> min</div>
                    <div class="trk-stat-lbl">Duration</div>
                </div>
                <div class="trk-stat">
                    <div class="trk-stat-val" id="trkRemainingShort">—</div>
                    <div class="trk-stat-lbl">Remaining</div>
                </div>
            </div>

            <!-- Departure / Arrival times -->
            <div class="trk-times mb-4">
                <div class="trk-time-block">
                    <div class="lbl">Departure</div>
                    <div class="time" style="color:var(--primary)"><?= $depFmt ?></div>
                    <div class="place"><?= htmlspecialchars($booking['from_name']) ?></div>
                </div>
                <div class="trk-arrow"><i class="fas fa-arrow-right"></i></div>
                <div class="trk-time-block">
                    <div class="lbl">Expected Arrival</div>
                    <div class="time" style="color:#16a34a"><?= $arrFmt ?></div>
                    <div class="place"><?= htmlspecialchars($booking['to_name']) ?></div>
                </div>
            </div>

            <!-- Booking details grid -->
            <div class="trk-grid">
                <div class="trk-field">
                    <label>Passenger</label>
                    <span><?= htmlspecialchars($booking['passenger_name']) ?></span>
                </div>
                <div class="trk-field">
                    <label>Booking Ref</label>
                    <span style="color:var(--primary)"><?= htmlspecialchars($booking['booking_ref']) ?></span>
                </div>
                <div class="trk-field">
                    <label>Seat</label>
                    <span style="color:var(--primary)"><?= htmlspecialchars($booking['seat_number']) ?></span>
                </div>
                <div class="trk-field">
                    <label>Bus Model</label>
                    <span><?= htmlspecialchars($booking['bus_model'] ?? 'N/A') ?></span>
                </div>
                <div class="trk-field">
                    <label>Booking Status</label>
                    <span class="badge-active">Confirmed</span>
                </div>
                <div class="trk-field">
                    <label>Journey Date</label>
                    <span><?= date('d M Y', strtotime($booking['journey_date'])) ?></span>
                </div>
            </div>

            <!-- Back to ticket link -->
            <div class="text-center pt-2" style="border-top:1px dashed var(--glass-border)">
                <a href="ticket.php?id=<?= $bookingId ?>"
                   class="d-inline-flex align-items-center gap-2 mt-3"
                   style="color:var(--text-muted);font-size:.85rem;text-decoration:none;transition:color .2s"
                   onmouseover="this.style.color='var(--primary)'"
                   onmouseout="this.style.color='var(--text-muted)'">
                    <i class="fas fa-ticket-alt"></i> View Full Ticket
                </a>
            </div>

        </div><!-- /trk-card-body -->
    </div><!-- /trk-card -->

    <?php endif; ?>
</div>

<?php if ($booking && $booking['status'] === 'confirmed'): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    /* ── Immutable journey data from PHP ── */
    var DATA  = <?= $jsData ?>;
    var STOPS = <?= $jsStops ?>;
    if (!DATA || !STOPS.length) return;

    /* ── HELPERS ── */

    /* Current wall-clock time in Asia/Karachi */
    function karachiNow() {
        return new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Karachi' }));
    }

    /* Parse a DB date string + DB time string into a Karachi-context Date.
       Both values are already Karachi wall-clock, so we build the Date the
       same way karachiNow() does — via toLocaleString round-trip. */
    function parseKarachi(dateStr, timeStr) {
        var p    = timeStr.split(':');
        var base = new Date(new Date(dateStr + 'T00:00:00')
                       .toLocaleString('en-US', { timeZone: 'Asia/Karachi' }));
        base.setHours(+p[0], +p[1], +(p[2] || 0), 0);
        return base;
    }

    /* Format a positive millisecond duration into a readable string */
    function fmtMs(ms) {
        if (ms <= 0) return '0 min';
        var s = Math.ceil(ms / 1000);
        var h = Math.floor(s / 3600);
        var m = Math.floor((s % 3600) / 60);
        var sec = s % 60;
        if (h > 0)  return h + 'h ' + m + 'm';
        if (m > 0)  return m + 'm ' + sec + 's';
        return sec + 's';
    }

    /* Linear interpolation between two [lat, lng] points */
    function lerp(a, b, t) {
        return [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t];
    }

    /* Return [lat, lng] at fractional progress 0-1 along the route polyline.
       Each segment between consecutive stops gets an equal share of progress.
       Purely deterministic — no random movement ever. */
    function posOnRoute(progress) {
        var pts = STOPS.map(function (s) { return [+s.latitude, +s.longitude]; });
        if (progress <= 0) return pts[0];
        if (progress >= 1) return pts[pts.length - 1];
        var n   = pts.length - 1;
        var seg = progress * n;
        var i   = Math.min(Math.floor(seg), n - 1);
        return lerp(pts[i], pts[i + 1], seg - i);
    }

    /* Derive status key and 0-1 progress from the three timestamps */
    function calcProgress(depMs, arrMs, nowMs) {
        if (nowMs < depMs - 600000) return { key: 'waiting',     p: 0 };
        if (nowMs < depMs)          return { key: 'boarding',    p: 0 };
        if (nowMs >= arrMs)         return { key: 'arrived',     p: 1 };
        var p = (nowMs - depMs) / (arrMs - depMs);
        if (p < 0.20) return { key: 'leaving',     p: p };
        if (p < 0.75) return { key: 'on_route',    p: p };
        return             { key: 'approaching', p: p };
    }

    var LABELS = {
        waiting:     '\uD83D\uDD50 Waiting at Terminal',
        boarding:    '\uD83D\uDE8C Boarding \u2014 Leaving Soon',
        leaving:     '\uD83D\uDE80 Leaving Terminal',
        on_route:    '\uD83D\uDEE3\uFE0F On The Route',
        approaching: '\uD83D\uDCCD Approaching Destination',
        arrived:     '\u2705 Arrived at Destination',
    };

    /* Pre-parse fixed timestamps once — never re-parsed inside intervals */
    var DEP_MS = parseKarachi(DATA.journeyDate, DATA.departureTime).getTime();
    var ARR_MS = parseKarachi(DATA.journeyDate, DATA.arrivalTime).getTime();

    /* ── LEAFLET MAP INIT ── */
    var pts    = STOPS.map(function (s) { return [+s.latitude, +s.longitude]; });
    var origin = pts[0];
    var dest   = pts[pts.length - 1];

    var map = L.map('trkMap', { zoomControl: true, attributionControl: true })
               .setView([(origin[0] + dest[0]) / 2, (origin[1] + dest[1]) / 2], 13);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19
    }).addTo(map);

    L.polyline(pts, { color: '#ef4444', weight: 4, opacity: 0.85, lineJoin: 'round' }).addTo(map);
    map.fitBounds(L.polyline(pts).getBounds(), { padding: [30, 30] });

    /* Origin dot — green */
    L.marker(origin, { icon: L.divIcon({
        className: '',
        html: '<div style="background:#16a34a;width:14px;height:14px;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>',
        iconSize: [14, 14], iconAnchor: [7, 7]
    }) }).addTo(map).bindPopup('<b>\uD83C\uDFC1 Origin</b><br>' + STOPS[0].stop_name);

    /* Destination dot — red */
    L.marker(dest, { icon: L.divIcon({
        className: '',
        html: '<div style="background:#ef4444;width:14px;height:14px;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>',
        iconSize: [14, 14], iconAnchor: [7, 7]
    }) }).addTo(map).bindPopup('<b>\uD83C\uDFC1 Destination</b><br>' + STOPS[STOPS.length - 1].stop_name);

    /* Bus marker — starts at origin */
    var busMarker = L.marker(origin, {
        icon: L.divIcon({
            className: '',
            html: '<div style="font-size:1.6rem;line-height:1;filter:drop-shadow(0 2px 4px rgba(0,0,0,.5))">\uD83D\uDE8C</div>',
            iconSize: [28, 28], iconAnchor: [14, 14]
        }),
        zIndexOffset: 1000
    }).addTo(map).bindPopup('\uD83D\uDE8C Bus is here');

    /*
     * Single source of truth — called every second.
     *
     * 1. Compute nowMs once.
     * 2. Derive p (0-1) and key from calcProgress — same formula for everything.
     * 3. Update countdown text (every call).
     * 4. Update progress bar, status badge, and map marker only when pct changes
     *    (saves redundant DOM writes but never causes desync because p is shared).
     */
    var lastPct = -1;

    function tick() {
        var nowMs  = karachiNow().getTime();
        var result = calcProgress(DEP_MS, ARR_MS, nowMs);
        var p      = result.p;            /* 0-1 float, single source of truth */
        var pct    = Math.round(p * 100); /* 0-100 integer */
        var key    = result.key;

        /* ── Remaining time (every second) ── */
        var remEl   = document.getElementById('trkRemaining');
        var shortEl = document.getElementById('trkRemainingShort');
        if (nowMs < DEP_MS) {
            var toGo = DEP_MS - nowMs;
            if (remEl)   remEl.textContent   = 'Departs in ' + fmtMs(toGo);
            if (shortEl) shortEl.textContent = fmtMs(toGo);
        } else if (nowMs < ARR_MS) {
            var left = ARR_MS - nowMs;
            if (remEl)   remEl.textContent   = fmtMs(left) + ' remaining';
            if (shortEl) shortEl.textContent = fmtMs(left);
        } else {
            if (remEl)   remEl.textContent   = 'Journey complete';
            if (shortEl) shortEl.textContent = '0 min';
        }

        /* ── Progress bar, badge, map marker (only when pct changes) ── */
        if (pct === lastPct) return;
        lastPct = pct;

        /* Progress bar fill — driven by the same p as the map */
        var fill = document.getElementById('trkFill');
        if (fill) fill.style.width = pct + '%';

        /* Bus emoji on progress bar — clamp 2-98 so it stays inside the track */
        var icon = document.getElementById('trkBusIcon');
        if (icon) icon.style.left = Math.max(2, Math.min(98, pct)) + '%';

        /* Status badge */
        var badge = document.getElementById('trkStatusBadge');
        if (badge) {
            badge.className   = 'trk-status-badge ' + key;
            badge.textContent = LABELS[key];
        }

        /*
         * Map marker — position derived from the exact same p value.
         *
         * waiting / boarding  → p = 0  → origin
         * leaving             → p < 0.20 → just past origin
         * on_route            → 0.20 ≤ p < 0.75 → proportional along polyline
         * approaching         → 0.75 ≤ p < 1 → near destination
         * arrived             → p = 1  → exactly on destination
         */
        busMarker.setLatLng(posOnRoute(p));
        busMarker.setPopupContent('\uD83D\uDE8C ' + LABELS[key]);
    }

    /* Run immediately on page load, then every second */
    tick();
    setInterval(tick, 1000);

})();
</script>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
