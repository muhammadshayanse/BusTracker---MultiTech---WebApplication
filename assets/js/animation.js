// assets/js/animation.js
// Ground-up rewrite: single rAF master loop, CSS-overlay center marker,
// smooth interpolation, realistic movement. Works for every bus/route.
'use strict';

// ── Easing ────────────────────────────────────────────────────────
function easeInOut(t) { return t < 0.5 ? 2*t*t : -1+(4-2*t)*t; }
function easeOut(t)   { return 1 - Math.pow(1-t, 3); }
function easeIn(t)    { return t * t * t; }

// ── Inject CSS once ───────────────────────────────────────────────
(function() {
    if (document.getElementById('trk-anim-css')) return;
    var s = document.createElement('style');
    s.id  = 'trk-anim-css';
    s.textContent =
        // Wrapper — rotation applied here, origin = bus centre
        '.tbw{position:relative;width:54px;height:28px;}' +
        // SVG element
        '.tbb{display:block;width:54px;height:28px;}' +
        // Moving glow
        '.tbw.mv .tbb{filter:drop-shadow(0 0 5px rgba(220,38,38,.8)) drop-shadow(0 3px 5px rgba(0,0,0,.5));}' +
        // Idle shadow only
        '.tbw:not(.mv) .tbb{filter:drop-shadow(0 3px 5px rgba(0,0,0,.45));}' +
        // Stop bounce
        '@keyframes tbBounce{0%{transform:scale(1)}40%{transform:scale(1.15)}70%{transform:scale(.95)}100%{transform:scale(1)}}' +
        '.tbw.bounce .tbb{animation:tbBounce .4s ease both}';
    document.head.appendChild(s);
}());

// ── Realistic top-view bus SVG ────────────────────────────────────
// 54×28px, front faces RIGHT. No circle, no stem, no background.
function _busSVG() {
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 54 28" width="54" height="28">' +
        '<defs>' +
          '<linearGradient id="bd" x1="0" y1="0" x2="0" y2="1">' +
            '<stop offset="0%" stop-color="#ef4444"/>' +
            '<stop offset="100%" stop-color="#b91c1c"/>' +
          '</linearGradient>' +
          '<radialGradient id="sh" cx="50%" cy="50%" r="50%">' +
            '<stop offset="0%" stop-color="rgba(0,0,0,.35)"/>' +
            '<stop offset="100%" stop-color="rgba(0,0,0,0)"/>' +
          '</radialGradient>' +
        '</defs>' +
        // Shadow ellipse
        '<ellipse cx="27" cy="26" rx="22" ry="3" fill="url(#sh)"/>' +
        // Tyres
        '<rect x="6"  y="1"  width="8" height="5" rx="1.5" fill="#111"/>' +
        '<rect x="6"  y="22" width="8" height="5" rx="1.5" fill="#111"/>' +
        '<rect x="38" y="1"  width="8" height="5" rx="1.5" fill="#111"/>' +
        '<rect x="38" y="22" width="8" height="5" rx="1.5" fill="#111"/>' +
        // Body
        '<rect x="4" y="4" width="46" height="20" rx="3" fill="url(#bd)"/>' +
        // Roof shine
        '<rect x="6" y="4" width="42" height="7" rx="2" fill="rgba(255,255,255,.15)"/>' +
        // Panel line
        '<line x1="4" y1="14" x2="50" y2="14" stroke="rgba(0,0,0,.2)" stroke-width="1"/>' +
        // Left windows
        '<rect x="14" y="5"  width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>' +
        '<rect x="25" y="5"  width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>' +
        '<rect x="36" y="5"  width="7" height="6" rx="1" fill="rgba(147,210,255,.85)"/>' +
        // Right windows
        '<rect x="14" y="17" width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>' +
        '<rect x="25" y="17" width="8" height="6" rx="1" fill="rgba(147,210,255,.85)"/>' +
        '<rect x="36" y="17" width="7" height="6" rx="1" fill="rgba(147,210,255,.85)"/>' +
        // Front windshield
        '<rect x="45" y="5" width="5" height="18" rx="1" fill="rgba(147,210,255,.9)"/>' +
        // Headlights
        '<rect x="48" y="5"  width="2" height="4" rx=".5" fill="#fef08a"/>' +
        '<rect x="48" y="19" width="2" height="4" rx=".5" fill="#fef08a"/>' +
        // Rear
        '<rect x="4" y="6" width="4" height="16" rx="1" fill="rgba(0,0,0,.2)"/>' +
        // Roof AC
        '<rect x="18" y="3" width="16" height="3" rx="1" fill="rgba(0,0,0,.25)"/>' +
    '</svg>';
}

// ── Build Leaflet DivIcon ─────────────────────────────────────────
// Created ONCE. Rotation updated via _updateMarkerDOM — no setIcon calls.
function _busIcon(heading, isMoving, bounce, busNum) {
    var cls = 'tbw' + (isMoving ? ' mv' : '') + (bounce ? ' bounce' : '');
    var rot = (heading - 90).toFixed(1);
    var label = busNum !== undefined && busNum !== null
        ? '<div style="position:absolute;top:-16px;left:50%;transform:translateX(-50%);' +
          'background:#D32F2F;color:#fff;font-size:10px;font-weight:800;font-family:system-ui,sans-serif;' +
          'min-width:18px;height:18px;padding:0 5px;border-radius:9px;white-space:nowrap;pointer-events:none;' +
          'display:flex;align-items:center;justify-content:center;' +
          'box-shadow:0 2px 6px rgba(0,0,0,.45);letter-spacing:.2px;line-height:1">' +
          busNum + '</div>'
        : '';
    return L.divIcon({
        className : '',
        html      : '<div style="position:relative;display:inline-block">' + label +
                    '<div class="' + cls + '" style="transform:rotate(' + rot + 'deg);transform-origin:27px 14px">' +
                    '<div class="tbb">' + _busSVG() + '</div>' +
                    '</div></div>',
        iconSize    : [54, 28],
        iconAnchor  : [27, 14],
        popupAnchor : [0, -32],
    });
}

// ── Update marker DOM directly — zero flicker, no setIcon ─────────
function _updateMarkerDOM(marker, heading, isMoving) {
    var el = marker.getElement();
    if (!el) return;
    var w = el.querySelector('.tbw');
    if (!w) return;
    // bearing 0=North, SVG front faces RIGHT, so subtract 90° to align
    w.style.transform       = 'rotate(' + (heading - 90).toFixed(1) + 'deg)';
    w.style.transformOrigin = '27px 14px';
    if (isMoving) { w.classList.add('mv'); w.classList.remove('bounce'); }
    else            w.classList.remove('mv');
}

// ── Decode OSRM polyline ──────────────────────────────────────────
function _decodePolyline(str) {
    var index = 0, lat = 0, lng = 0, result = [];
    while (index < str.length) {
        var b, shift = 0, res = 0;
        do { b = str.charCodeAt(index++) - 63; res |= (b & 0x1f) << shift; shift += 5; } while (b >= 0x20);
        var dlat = (res & 1) ? ~(res >> 1) : (res >> 1); lat += dlat;
        shift = 0; res = 0;
        do { b = str.charCodeAt(index++) - 63; res |= (b & 0x1f) << shift; shift += 5; } while (b >= 0x20);
        var dlng = (res & 1) ? ~(res >> 1) : (res >> 1); lng += dlng;
        result.push([lat / 1e5, lng / 1e5]);
    }
    return result;
}

// ── OSRM fetch with fallback ──────────────────────────────────────
function _fetchOSRM(def, callback) {
    var pts = [def.origin]
        .concat(def.waypoints.map(function(w) { return w.location; }))
        .concat([def.destination]);
    var coords = pts.map(function(p) { return p.lng + ',' + p.lat; }).join(';');
    var url = 'https://router.project-osrm.org/route/v1/driving/' + coords +
              '?overview=full&geometries=polyline&steps=false';
    fetch(url)
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(d) {
            if (!d || !d.routes || !d.routes[0]) { callback(_fallbackPath(def)); return; }
            callback(_decodePolyline(d.routes[0].geometry));
        })
        .catch(function() { callback(_fallbackPath(def)); });
}

function _fallbackPath(def) {
    var pts = [def.origin]
        .concat(def.waypoints.map(function(w) { return w.location; }))
        .concat([def.destination]);
    var path = [];
    for (var i = 0; i < pts.length - 1; i++) {
        var a = pts[i], b = pts[i + 1];
        for (var j = 0; j <= 60; j++) {
            var t = j / 60;
            path.push([a.lat + (b.lat - a.lat) * t, a.lng + (b.lng - a.lng) * t]);
        }
    }
    return path;
}

// ── Stop indices ──────────────────────────────────────────────────
function _buildStopIndices(def, path) {
    return def.stops.map(function(_, si) {
        if (si === 0) return 0;
        if (si === def.stops.length - 1) return path.length - 1;
        var wp = def.waypoints[si - 1] && def.waypoints[si - 1].location;
        if (!wp) return Math.round((si / (def.stops.length - 1)) * (path.length - 1));
        var best = 0, bestDist = Infinity;
        for (var pi = 0; pi < path.length; pi++) {
            var d = haversineKm(path[pi], [wp.lat, wp.lng]);
            if (d < bestDist) { bestDist = d; best = pi; }
        }
        return best;
    });
}

// ── Overlay marker ───────────────────────────────────────────────
// Overlay is no longer used — real Leaflet marker handles all modes.
// These stubs keep tracking.js calls from throwing errors.
function _showOverlayMarker() {}
function _hideOverlayMarker() {}

// ── Camera follow ─────────────────────────────────────────────────
// Called every rAF frame for the selected bus when followMode is on.
// panTo with noMoveStart + linear easing keeps tiles smooth.
var _lastPanLat = null, _lastPanLng = null;

function _cameraFollow(lat, lng, heading, isMoving) {
    if (!TRK.followMode || TRK.selectedBusId === null) return;

    // Real marker stays visible and Leaflet positions it correctly at all zooms
    var s = TRK.state[TRK.selectedBusId];
    if (s && s.marker) {
        var el = s.marker.getElement();
        if (el) el.style.visibility = '';
        _updateMarkerDOM(s.marker, heading, isMoving);
    }

    // Only pan when position has meaningfully changed
    if (_lastPanLat !== null &&
        Math.abs(lat - _lastPanLat) < 4e-7 &&
        Math.abs(lng - _lastPanLng) < 4e-7) return;
    _lastPanLat = lat;
    _lastPanLng = lng;

    TRK.map.panTo([lat, lng], {
        animate:      true,
        duration:     0.2,
        easeLinearity: 1,
        noMoveStart:  true,
    });
}

// ── Polylines ─────────────────────────────────────────────────────
// polylineGlow  — full route path, NEVER sliced, always visible as background glow
// travelledLine — completed portion (origin → current position)
// polyline      — remaining portion (current position → destination)
function _buildPolylines(busId) {
    var s = TRK.state[busId];
    // Glow spans the ENTIRE route — its path never changes after init
    s.polylineGlow = L.polyline(s.pathPts, {
        color: '#EF5350', weight: 14, opacity: 0.12,
        lineCap: 'round', lineJoin: 'round',
    });
    s.travelledLine = L.polyline([], {
        color: '#8B0000', weight: 6, opacity: 0.65,
        lineCap: 'round', lineJoin: 'round',
    });
    // Remaining route starts as full path, shrinks as bus advances
    s.polyline = L.polyline(s.pathPts, {
        color: '#E53935', weight: 6, opacity: 0.95,
        lineCap: 'round', lineJoin: 'round',
    });
}

function _updateRouteLines(busId) {
    var s = TRK.state[busId];
    if (!s || !s.pathPts.length) return;
    var idx = Math.min(Math.max(s.ptIndex, 0), s.pathPts.length - 1);

    // polylineGlow: always the FULL route — never update its path
    // (it was set to s.pathPts in _buildPolylines and must stay that way)

    // travelledLine: origin → current position
    if (s.travelledLine && idx > 0)
        s.travelledLine.setLatLngs(s.pathPts.slice(0, idx + 1));

    // polyline: current position → destination (remaining)
    // Always keep ≥2 points so Leaflet renders a visible line
    if (s.polyline) {
        var remaining = s.pathPts.slice(idx);
        if (remaining.length < 2)
            remaining = s.pathPts.slice(Math.max(0, s.pathPts.length - 2));
        s.polyline.setLatLngs(remaining);
    }
}

// ── Real position check ──────────────────────────────────────────
// Returns true only if lat/lng is a genuine GPS fix:
// rejects 0,0 and the exact Karachi-centre fallback seed.
function _isRealPos(lat, lng) {
    if (!lat || !lng || lat === 0 || lng === 0) return false;
    if (lat === 24.8607 && lng === 67.0011) return false;
    return true;
}

// ── Init one bus ──────────────────────────────────────────────────
function initBus(bus) {
    if (TRK.state[bus.id]) return;

    // Use known GPS position if available, otherwise Karachi centre
    var initLat = (bus.lat && bus.lat !== 0) ? parseFloat(bus.lat) : 24.8607;
    var initLng = (bus.lng && bus.lng !== 0) ? parseFloat(bus.lng) : 67.0011;
    var origin  = { lat: initLat, lng: initLng };

    // Sequential number (1-based) from ALL_BUSES order — shown on map marker and sidebar
    var busSeqNum = ALL_BUSES.findIndex(function(b) { return b.id === bus.id; }) + 1;

    var marker = L.marker([origin.lat, origin.lng], {
        icon:         _busIcon(0, false, false, busSeqNum),
        title:        bus.bus_number,
        zIndexOffset: 9000,
        pane:         'markerPane',
    }).addTo(TRK.map);

    marker.on('click', (function(bid) {
        return function() { TRK.selectBus(bid); };
    }(bus.id)));

    TRK.state[bus.id] = {
        data:      bus,
        seqNum:    busSeqNum,
        pathPts:   [],
        stops:     [],
        stopIndices: [],
        ptIndex:   0,
        marker:    marker,
        polyline:  null, polylineGlow: null, travelledLine: null,
        stopMarkers: [], highlightLine: null,
        animStart:    null,
        animDuration: 1500,
        fromLat: origin.lat, fromLng: origin.lng,
        toLat:   origin.lat, toLng:   origin.lng,
        curLat:  origin.lat, curLng:  origin.lng,
        baseSpeed:   12 + (bus.id % 4) * 3,
        speed:       0,
        heading:     0,
        prevHeading: 0,
        smoothHeading: 0,
        atStop:      false,
        stopTimer:   null,
        ready:       false,
    };

    // Load route dynamically from DB, stagger to avoid hammering API
    var delay = ALL_BUSES.findIndex(function(b) { return b.id === bus.id; }) * 600;
    setTimeout(function() {
        loadRouteDef(bus.route_id || null, function(def) {
            var s = TRK.state[bus.id];
            if (!s) return;
            s.stops = def.stops;
            // Only move marker to route origin if driver is NOT live.
            // If driver is live, keep the real GPS position already set.
            if (!s.data.driver_online) {
                s.fromLat = s.toLat = s.curLat = def.origin.lat;
                s.fromLng = s.toLng = s.curLng = def.origin.lng;
                s.marker.setLatLng([def.origin.lat, def.origin.lng]);
            }
            _fetchOSRM(def, function(path) { _onPathReady(bus, def, path); });
        });
    }, delay);
}

function _onPathReady(bus, def, path) {
    var s = TRK.state[bus.id];
    s.pathPts     = path;
    s.stopIndices = _buildStopIndices(def, path);

    // Determine seed position:
    // 1. Driver live GPS — s.data.lat/lng is already real GPS from tracking_data.php
    //    when driver was online at page load, OR from a GPS poll that fired before path ready
    // 2. Last known GPS from bus_locations (bus.lat/lng) — only if not the Karachi default
    // 3. Route first stop (fallback)
    var seedLat, seedLng, useRealPos;

    var dataLat = s.data && s.data.lat ? parseFloat(s.data.lat) : 0;
    var dataLng = s.data && s.data.lng ? parseFloat(s.data.lng) : 0;
    var busLat  = bus.lat ? parseFloat(bus.lat) : 0;
    var busLng  = bus.lng ? parseFloat(bus.lng) : 0;

    if (s.data && s.data.driver_online && _isRealPos(dataLat, dataLng)) {
        // Driver actively sharing — s.data already has real GPS (from tracking_data.php seed
        // or from a GPS poll that fired before OSRM returned)
        seedLat    = dataLat;
        seedLng    = dataLng;
        useRealPos = true;
    } else if (_isRealPos(busLat, busLng)) {
        // Use last known position from bus_locations (not the Karachi default)
        seedLat    = busLat;
        seedLng    = busLng;
        useRealPos = true;
    } else {
        // No real position — start at route first stop
        seedLat    = path[0][0];
        seedLng    = path[0][1];
        useRealPos = false;
    }

    if (useRealPos) {
        // Find closest path point to seed position
        var bestIdx = 0, bestDist = Infinity;
        for (var pi = 0; pi < path.length; pi++) {
            var d = haversineKm(path[pi], [seedLat, seedLng]);
            if (d < bestDist) { bestDist = d; bestIdx = pi; }
        }
        s.ptIndex = bestIdx;
        s.fromLat = s.toLat = s.curLat = seedLat;
        s.fromLng = s.toLng = s.curLng = seedLng;
        s.marker.setLatLng([seedLat, seedLng]);
    } else {
        s.ptIndex = 0;
        s.fromLat = s.toLat = s.curLat = seedLat;
        s.fromLng = s.toLng = s.curLng = seedLng;
    }

    s.heading = s.prevHeading = s.smoothHeading = 0;
    s.ready   = true;

    _buildPolylines(bus.id);
    _updateRouteLines(bus.id);

    // Do NOT add to map yet — only add when this bus is selected
    s.stopMarkers = def.stops.map(function(_, i) {
        return buildStopMarker(bus.id, i);
    }).filter(Boolean);

    // Remove marker from map (initBus added it); keep off until selected
    if (TRK.map.hasLayer(s.marker)) TRK.map.removeLayer(s.marker);

    // If no bus is selected, show this marker immediately (all-buses view)
    if (TRK.selectedBusId === null) {
        s.marker.addTo(TRK.map);
        var _el = s.marker.getElement();
        if (_el) { _el.style.opacity = '1'; }
    }

    // Kick off this bus's first segment
    _nextSegment(bus.id);
    setTimeout(function() { updateBusListItem(bus.id); }, 50);
}

// ── Segment scheduling ────────────────────────────────────────────
// Each bus independently schedules its next segment.
// No shared rAF — each bus drives its own animation via the master loop.

function _nextSegment(busId) {
    var s = TRK.state[busId];
    if (!s || !s.ready || s.pathPts.length < 2) return;
    if (s.ptIndex >= s.pathPts.length - 1) s.ptIndex = 0;

    var from = s.pathPts[s.ptIndex];
    var to   = s.pathPts[s.ptIndex + 1];
    if (!to) { s.ptIndex = 0; _nextSegment(busId); return; }

    var distKm   = haversineKm(from, to);
    var jitter   = (Math.random() - 0.5) * 6;
    var speedKmh = Math.max(8, Math.min(22, s.baseSpeed + jitter));
    var durMs    = Math.max(150, (distKm / speedKmh) * 3600000);

    s.fromLat = s.curLat; s.fromLng = s.curLng;
    s.toLat   = to[0];    s.toLng   = to[1];
    s.animStart    = null;  // reset so master loop picks up fresh timestamp
    s.animDuration = durMs;
    s.prevHeading  = s.smoothHeading;
    s.heading      = calcBearing(from, to);
    s.speed        = Math.round(speedKmh);

    if (TRK.selectedBusId === busId) updateDetailPanel(busId);
    updateBusListItem(busId);
}

// ── Master rAF loop ───────────────────────────────────────────────
// Single loop drives ALL buses. No per-bus requestAnimationFrame chains.
// This eliminates the "only one bus animates" bug entirely.

var _masterRAF = null;

function _startMasterLoop() {
    if (_masterRAF) return;
    _masterRAF = requestAnimationFrame(_masterTick);
}

function _masterTick(ts) {
    _masterRAF = requestAnimationFrame(_masterTick);

    var ids = Object.keys(TRK.state);
    for (var i = 0; i < ids.length; i++) {
        _tickBus(ids[i], ts);
    }
}

function _tickBus(busId, ts) {
    var s = TRK.state[busId];
    if (!s || !s.ready || s.pathPts.length < 2 || s.atStop) return;
    if (typeof SERVICE_OPEN !== 'undefined' && !SERVICE_OPEN) return;
    // When driver is sharing live GPS, skip simulation entirely
    if (s.data && s.data.driver_online) return;

    // Init animStart on first tick of this segment
    if (!s.animStart) s.animStart = ts;

    var raw = (ts - s.animStart) / s.animDuration;
    var t   = Math.min(raw, 1);

    // Ease: accelerate in, cruise, decelerate out
    var te;
    if      (t < 0.15) te = easeIn(t / 0.15) * 0.15;
    else if (t > 0.85) te = 0.85 + easeOut((t - 0.85) / 0.15) * 0.15;
    else               te = t;

    var lat = s.fromLat + (s.toLat - s.fromLat) * te;
    var lng = s.fromLng + (s.toLng - s.fromLng) * te;

    // Smooth heading: shortest-angle lerp, faster at start of turn
    var dh = s.heading - s.smoothHeading;
    if (dh > 180)  dh -= 360;
    if (dh < -180) dh += 360;
    s.smoothHeading = s.smoothHeading + dh * Math.min(t * 5, 1);

    s.curLat = lat; s.curLng = lng;
    s.data.lat = lat; s.data.lng = lng;

    // Update real marker position (always — needed for polyline logic)
    s.marker.setLatLng([lat, lng]);

    // Update marker rotation/glow directly on DOM — never recreate the icon
    var isFollowed = TRK.followMode && String(TRK.selectedBusId) === String(busId);
    if (!isFollowed) {
        _updateMarkerDOM(s.marker, s.smoothHeading, s.speed > 0);
    }

    // Update route lines every 4th frame to reduce DOM work
    if (Math.round(ts) % 4 === 0) _updateRouteLines(busId);

    // Camera follow for selected bus
    if (isFollowed) {
        _cameraFollow(lat, lng, s.smoothHeading, s.speed > 0);
    }

    // Segment complete
    if (t >= 1) {
        s.ptIndex++;
        refreshStopMarkers(busId);

        var stopPos = s.stopIndices.indexOf(s.ptIndex);
        if (stopPos !== -1 && stopPos < s.stops.length - 1) {
            // Arrived at intermediate stop
            s.atStop = true;
            s.speed  = 0;
            // Bounce: add class directly, remove after animation
            var bEl = s.marker.getElement();
            if (bEl) { var bw = bEl.querySelector('.tbw'); if (bw) { bw.classList.add('bounce'); setTimeout(function(){if(bw)bw.classList.remove('bounce');},450); } }
            _updateMarkerDOM(s.marker, s.smoothHeading, false);
            setTimeout(function() {
                if (TRK.state[busId]) _updateMarkerDOM(TRK.state[busId].marker, TRK.state[busId].smoothHeading, false);
            }, 500);
            if (TRK.selectedBusId === busId) updateDetailPanel(busId);
            updateBusListItem(busId);
            s.stopTimer = setTimeout(function() {
                if (!TRK.state[busId]) return;
                TRK.state[busId].atStop = false;
                _nextSegment(busId);
            }, 3000);
        } else {
            _nextSegment(busId);
        }
    }
}

// ── Visibility helpers ────────────────────────────────────────────
function focusBus(busId) {
    Object.keys(TRK.state).forEach(function(id) {
        var s    = TRK.state[id];
        var mine = String(id) === String(busId);

        if (mine) {
            // Ensure selected bus layers are on map and fully visible
            if (!TRK.map.hasLayer(s.marker))                             s.marker.addTo(TRK.map);
            if (s.polylineGlow) {
                if (!TRK.map.hasLayer(s.polylineGlow)) s.polylineGlow.addTo(TRK.map);
                s.polylineGlow.setStyle({ opacity: 0.12 });
            }
            if (s.travelledLine) {
                if (!TRK.map.hasLayer(s.travelledLine)) s.travelledLine.addTo(TRK.map);
                s.travelledLine.setStyle({ opacity: 0.65 });
            }
            if (s.polyline) {
                if (!TRK.map.hasLayer(s.polyline)) s.polyline.addTo(TRK.map);
                s.polyline.setStyle({ opacity: 0.95 });
            }
            s.stopMarkers.forEach(function(m) { if (m && !TRK.map.hasLayer(m)) m.addTo(TRK.map); });
            // Restore full opacity on selected marker
            var el = s.marker.getElement();
            if (el) { el.style.transition = 'opacity 0.3s ease'; el.style.opacity = '1'; }
        } else {
            // Fade out other markers, then remove from map
            var el = s.marker.getElement();
            if (el) {
                el.style.transition = 'opacity 0.25s ease';
                el.style.opacity    = '0';
            }
            // Fade polylines via opacity option
            if (s.polylineGlow)  s.polylineGlow.setStyle({ opacity: 0 });
            if (s.polyline)      s.polyline.setStyle({ opacity: 0 });
            if (s.travelledLine) s.travelledLine.setStyle({ opacity: 0 });

            // Remove from map after fade completes
            setTimeout(function() {
                if (TRK.selectedBusId !== null && String(id) !== String(TRK.selectedBusId)) {
                    if (TRK.map.hasLayer(s.marker))                              TRK.map.removeLayer(s.marker);
                    if (s.polylineGlow  && TRK.map.hasLayer(s.polylineGlow))    TRK.map.removeLayer(s.polylineGlow);
                    if (s.polyline      && TRK.map.hasLayer(s.polyline))        TRK.map.removeLayer(s.polyline);
                    if (s.travelledLine && TRK.map.hasLayer(s.travelledLine))   TRK.map.removeLayer(s.travelledLine);
                    s.stopMarkers.forEach(function(m) { if (m && TRK.map.hasLayer(m)) TRK.map.removeLayer(m); });
                }
            }, 280);
        }
    });
}

function showAllBuses() {
    Object.values(TRK.state).forEach(function(s) {
        if (!s.ready) return;
        // Marker
        if (!TRK.map.hasLayer(s.marker)) s.marker.addTo(TRK.map);
        var el = s.marker.getElement();
        if (el) { el.style.transition = 'opacity 0.35s ease'; el.style.opacity = '1'; }
        // Polylines
        if (s.polylineGlow && s.pathPts.length) {
            s.polylineGlow.setStyle({ opacity: 0.12 });
            if (!TRK.map.hasLayer(s.polylineGlow)) s.polylineGlow.addTo(TRK.map);
        }
        if (s.polyline && s.pathPts.length) {
            s.polyline.setStyle({ opacity: 0.95 });
            if (!TRK.map.hasLayer(s.polyline)) s.polyline.addTo(TRK.map);
        }
        if (s.travelledLine) {
            s.travelledLine.setStyle({ opacity: 0.65 });
            if (!TRK.map.hasLayer(s.travelledLine)) s.travelledLine.addTo(TRK.map);
        }
        // Stop markers
        s.stopMarkers.forEach(function(m) { if (m && !TRK.map.hasLayer(m)) m.addTo(TRK.map); });
        if (s.highlightLine) { TRK.map.removeLayer(s.highlightLine); s.highlightLine = null; }
    });
}
