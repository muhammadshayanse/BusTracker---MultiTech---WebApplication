// assets/js/gps.js
// Polls api/get_bus_location.php every 2 seconds for every known bus.
// Also polls api/get_active_buses.php every 10 seconds to auto-discover
// new buses that come online after the page loaded.
// When driver is sharing live GPS (is_online=1, updated within 60s),
// real position overrides simulation entirely.

'use strict';

var SERVICE_OPEN = (typeof window !== 'undefined' && typeof window.SERVICE_OPEN !== 'undefined') ? window.SERVICE_OPEN : true;
var SERVICE_MESSAGE = (typeof window !== 'undefined' && typeof window.SERVICE_MESSAGE !== 'undefined') ? window.SERVICE_MESSAGE : 'Real-time updates every 2 seconds';
var _gpsInterval      = null;
var _busDiscoveryInt  = null;
var _serviceStateTimer = null;

function _getKarachiTimeParts() {
    var now = new Date();
    var parts = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Karachi',
        year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
    }).formatToParts(now);
    var map = {};
    parts.forEach(function(part) {
        if (part.type !== 'literal') map[part.type] = part.value;
    });
    return map;
}

function _isKarachiServiceOpen() {
    var parts = _getKarachiTimeParts();
    var hours = parseInt(parts.hour || '0', 10);
    return hours >= 7 && hours < 22;
}

function initTrackingServiceState() {
    _setTrackingServiceState(SERVICE_OPEN, SERVICE_MESSAGE);
    _scheduleServiceStateCheck();
}

function _serviceClosedMessage() {
    return 'Bus service is currently closed. Operating hours are 7:00 AM to 10:00 PM (Pakistan Time).';
}

function _buildKarachiDate(year, month, day, hour, minute, second) {
    var hh = String(hour).padStart(2, '0');
    var mm = String(minute).padStart(2, '0');
    var ss = String(second).padStart(2, '0');
    return new Date(year + '-' + month + '-' + day + 'T' + hh + ':' + mm + ':' + ss + '+05:00');
}

function _nextServiceBoundaryDelay() {
    var parts = _getKarachiTimeParts();
    var hours   = parseInt(parts.hour   || '0', 10);
    var minutes = parseInt(parts.minute || '0', 10);
    var seconds = parseInt(parts.second || '0', 10);
    var year  = parts.year;
    var month = parts.month;
    var day   = parts.day;

    var nextBoundary;
    if (hours < 7) {
        nextBoundary = _buildKarachiDate(year, month, day, 7, 0, 0);
    } else if (hours >= 22) {
        var tomorrow = new Date(_buildKarachiDate(year, month, day, 7, 0, 0).getTime() + 86400000);
        nextBoundary = new Date(tomorrow.getUTCFullYear() + '-' + String(tomorrow.getUTCMonth() + 1).padStart(2, '0') + '-' + String(tomorrow.getUTCDate()).padStart(2, '0') + 'T07:00:00+05:00');
    } else {
        nextBoundary = _buildKarachiDate(year, month, day, 22, 0, 0);
    }

    var delay = nextBoundary.getTime() - new Date().getTime();
    return Math.max(delay, 1000);
}

function _updateServiceHeader() {
    var sub = document.querySelector('.trk-sub');
    if (sub) {
        sub.textContent = SERVICE_OPEN ? 'Real-time updates every 2 seconds' : SERVICE_MESSAGE;
    }
    var liveLabel = document.querySelector('.trk-live-label');
    if (liveLabel) {
        liveLabel.textContent = SERVICE_OPEN ? 'LIVE' : 'OFFLINE';
    }
    var liveDot = document.querySelector('.trk-live-dot');
    if (liveDot) {
        liveDot.style.background = SERVICE_OPEN ? '#16a34a' : '#F59E0B';
    }
}

function _setTrackingServiceState(open) {
    SERVICE_OPEN = open;
    SERVICE_MESSAGE = SERVICE_OPEN ? 'Real-time updates every 2 seconds' : _serviceClosedMessage();
    if (typeof TRK !== 'undefined') {
        TRK.serviceOpen = SERVICE_OPEN;
    }
    _updateServiceHeader();
    if (SERVICE_OPEN) {
        startGPSPolling();
    } else {
        stopGPSPolling();
        Object.keys(TRK.state || {}).forEach(function(busId) {
            _freezeBusAtLastKnown(busId);
        });
    }
}

function _scheduleServiceStateCheck() {
    clearTimeout(_serviceStateTimer);
    _serviceStateTimer = setTimeout(function() {
        _setTrackingServiceState(_isKarachiServiceOpen());
        _scheduleServiceStateCheck();
    }, _nextServiceBoundaryDelay() + 50);
}

function startGPSPolling() {
    if (!SERVICE_OPEN) return;
    if (_gpsInterval) return;
    _pollAllBuses();
    _discoverNewBuses();
    _gpsInterval     = setInterval(_pollAllBuses, 2000);
    _busDiscoveryInt = setInterval(_discoverNewBuses, 10000);
}

function stopGPSPolling() {
    if (_gpsInterval) {
        clearInterval(_gpsInterval);
        _gpsInterval = null;
    }
    if (_busDiscoveryInt) {
        clearInterval(_busDiscoveryInt);
        _busDiscoveryInt = null;
    }
}

function _freezeBusAtLastKnown(busId) {
    var s = TRK.state[busId];
    if (!s || !s.marker) return;
    _updateMarkerDOM(s.marker, s.smoothHeading || 0, false);
    var item = document.querySelector('[data-bus-id="' + busId + '"]');
    if (item) {
        var dot = item.querySelector('.trk-dot');
        if (dot) dot.className = 'trk-dot dot-idle';
        var status = document.getElementById('status-' + busId);
        if (status) {
            status.textContent = 'Offline';
            status.className = 'trk-status-badge badge-loading';
        }
    }
}

// ── Poll all currently known buses ──────────────────────────────────
function _pollAllBuses() {
    if (!SERVICE_OPEN) return;
    ALL_BUSES.forEach(function(bus) { _pollBus(bus.id); });
}

// ── Auto-discover buses that came online after page load ──────────
function _discoverNewBuses() {
    fetch(window.APP_URL + '/api/get_active_buses.php')
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(data) {
            if (!data) return;
            if (typeof data.service_open === 'boolean') {
                SERVICE_MESSAGE = data.service_message || SERVICE_MESSAGE;
                _setTrackingServiceState(data.service_open);
            }
            if (!data.buses) return;

            var knownIds = ALL_BUSES.map(function(b) { return b.id; });
            data.buses.forEach(function(bus) {
                if (knownIds.indexOf(bus.id) === -1) {
                    ALL_BUSES.push(bus);
                    _addBusToSidebar(bus);
                    initBus(bus); // bus.lat/lng from API seeds initial position
                } else {
                    // Keep metadata fresh for existing buses
                    var s = TRK.state[bus.id];
                    if (s) {
                        s.data.driver_online = bus.driver_online;
                        s.data.route_name    = bus.route_name;
                        s.data.driver_name   = bus.driver_name;
                    }
                }
            });
        })
        .catch(function() {});
}

// ── Poll one bus ──────────────────────────────────────────────────
function _pollBus(busId) {
    var url = window.APP_URL + '/api/get_bus_location.php?bus_id=' + busId;
    fetch(url)
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(data) {
            if (!data || data.error) return;
            var s = TRK.state[busId];
            if (!s) return;

            // ── Merge server metadata ──────────────────────────
            s.data.passengers    = data.passengers;
            s.data.driver_name   = data.driver_name;
            s.data.driver_phone  = data.driver_phone;
            s.data.driver_rating = data.driver_rating;
            s.data.route_name    = data.route_name;
            s.data.capacity      = data.capacity;
            s.data.driver_online = data.driver_online;

            // ── Live GPS from driver phone ─────────────────────
            if (data.driver_online && data.live_lat != null && data.live_lng != null) {
                var lat = parseFloat(data.live_lat);
                var lng = parseFloat(data.live_lng);
                var spd = parseFloat(data.live_speed  || 0);
                var hdg = (data.live_heading != null) ? parseFloat(data.live_heading) : (s.smoothHeading || 0);

                // Freeze simulation — real GPS owns the position
                s.curLat = s.fromLat = s.toLat = lat;
                s.curLng = s.fromLng = s.toLng = lng;
                s.speed  = Math.round(spd);
                s.atStop = false;
                s.heading = hdg; s.smoothHeading = hdg;

                // Update ptIndex to closest path point to real GPS
                // so next-stop, progress, ETA all reflect actual position
                if (s.pathPts && s.pathPts.length > 1) {
                    var bestIdx = s.ptIndex; // start from current to avoid jumping backward
                    var bestDist = Infinity;
                    // Search full path (not just forward) so page refresh doesn't get stuck
                    for (var pi = 0; pi < s.pathPts.length; pi++) {
                        var d = haversineKm(s.pathPts[pi], [lat, lng]);
                        if (d < bestDist) { bestDist = d; bestIdx = pi; }
                    }
                    s.ptIndex = bestIdx;
                }

                // Move marker to real GPS position
                if (s.marker) s.marker.setLatLng([lat, lng]);
                s.data.lat        = lat;
                s.data.lng        = lng;
                s.data.speed      = Math.round(spd);
                s.data.updated_at = data.updated_at || '';

                // Update marker rotation
                if (s.marker) _updateMarkerDOM(s.marker, hdg, spd > 0);

                // Ensure polylines are on the map BEFORE updating their paths.
                // Re-add if focusBus's setTimeout removed them, or if route just finished loading.
                if (String(TRK.selectedBusId) === String(busId)) {
                    var _sl = TRK.state[busId];
                    if (_sl) {
                        if (_sl.polylineGlow  && !TRK.map.hasLayer(_sl.polylineGlow))  _sl.polylineGlow.addTo(TRK.map);
                        if (_sl.travelledLine && !TRK.map.hasLayer(_sl.travelledLine)) _sl.travelledLine.addTo(TRK.map);
                        if (_sl.polyline      && !TRK.map.hasLayer(_sl.polyline))      _sl.polyline.addTo(TRK.map);
                    }
                }

                // Keep route polylines in sync with real GPS position.
                // _tickBus skips live buses so we must call this here.
                _updateRouteLines(busId);

                // Pan map if this bus is being followed
                if (TRK.followMode && String(TRK.selectedBusId) === String(busId)) {
                    TRK.map.panTo([lat, lng], { animate: true, duration: 0.2, noMoveStart: true });
                }

                // Refresh stop markers so current/completed/upcoming states update
                refreshStopMarkers(busId);

                _setLiveBadge(busId, true);

            } else {
                // Driver offline — simulation resumes, remove LIVE badge
                _setLiveBadge(busId, false);
                s.data.updated_at = data.updated_at || '';
                // Reset speed so detail panel shows Idle, not Moving
                s.speed  = 0;
                s.atStop = false;
                // Update sidebar dot to idle when driver is offline
                var item = document.querySelector('[data-bus-id="' + busId + '"]');
                if (item) {
                    var dot = item.querySelector('.trk-dot');
                    if (dot) dot.className = 'trk-dot dot-idle';
                }
            }

            if (TRK.selectedBusId === busId) updateDetailPanel(busId);
            updateBusListItem(busId);
        })
        .catch(function() {});
}

// ── Dynamically add a new bus card to the sidebar ─────────────────
function _addBusToSidebar(bus) {
    var list = document.getElementById('busList');
    if (!list) return;

    var occ = Math.round(((bus.passengers || 0) / Math.max(1, bus.capacity || 40)) * 100);
    var seqNum = ALL_BUSES.length; // this bus was just pushed, so length = its 1-based index

    var div = document.createElement('div');
    div.className        = 'trk-bus-item';
    div.dataset.busId    = bus.id;
    div.dataset.busNum   = bus.bus_number;
    div.setAttribute('onclick', 'TRK.selectBus(' + bus.id + ')');
    div.innerHTML =
        '<span class="trk-seq-num">' + seqNum + '</span>' +
        '<div class="trk-bus-info">' +
          '<div class="trk-bus-num">' + _esc(bus.bus_number) +
            '<span class="trk-status-badge badge-loading" id="status-' + bus.id + '">Loading</span>' +
            (bus.driver_online ? '<span class="drv-live-badge" style="font-size:.58rem;font-weight:800;color:#16a34a;background:rgba(22,163,74,.1);border:1px solid rgba(22,163,74,.25);border-radius:8px;padding:1px 6px;margin-left:4px">&#9679; LIVE</span>' : '') +
          '</div>' +
          '<div class="trk-bus-route">' + _esc(bus.route_name || 'No Route') + '</div>' +
          '<div class="trk-bus-speed" id="speed-' + bus.id + '">— km/h &middot; ETA — min</div>' +
          '<div class="trk-occ-bar-wrap"><div class="trk-occ-bar" id="occbar-' + bus.id + '" style="width:' + occ + '%"></div></div>' +
        '</div>' +
        '<div class="trk-bus-occ" id="occ-' + bus.id + '">' + occ + '%</div>';

    list.appendChild(div);

    // Update header count
    var countEl = document.querySelector('.trk-buses-count');
    if (countEl) countEl.textContent = ALL_BUSES.length + ' Buses Live';
}

function _esc(str) {
    return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

// ── LIVE badge helper ──────────────────────────────────────────────
function _setLiveBadge(busId, online) {
    var item = document.querySelector('[data-bus-id="' + busId + '"]');
    if (!item) return;

    var numEl = item.querySelector('.trk-bus-num');
    if (!numEl) return;

    var existing = numEl.querySelector('.drv-live-badge');

    if (online) {
        if (!existing) {
            var badge = document.createElement('span');
            badge.className   = 'drv-live-badge';
            badge.textContent = '● LIVE';
            badge.style.cssText =
                'font-size:.58rem;font-weight:800;color:#16a34a;' +
                'background:rgba(22,163,74,.1);border:1px solid rgba(22,163,74,.25);' +
                'border-radius:8px;padding:1px 6px;margin-left:4px;' +
                'animation:livePulse 1.8s ease-in-out infinite;letter-spacing:.3px';
            numEl.appendChild(badge);
        }
        var dot = item.querySelector('.trk-dot');
        if (dot) dot.className = 'trk-dot dot-moving';
    } else {
        if (existing) existing.remove();
    }
}

// Inject keyframe for LIVE badge pulse (once)
(function() {
    if (document.getElementById('drv-live-kf')) return;
    var s = document.createElement('style');
    s.id = 'drv-live-kf';
    s.textContent =
        '@keyframes livePulse{' +
        '0%,100%{opacity:1}' +
        '50%{opacity:.45}' +
        '}';
    document.head.appendChild(s);
}());
