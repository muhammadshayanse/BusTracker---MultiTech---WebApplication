// assets/js/stops.js  — Premium Foodpanda/Uber-style bus stop markers
'use strict';

// ── Inject CSS (once) ─────────────────────────────────────────────
(function() {
    if (document.getElementById('trk-stop-css')) return;
    var el = document.createElement('style');
    el.id  = 'trk-stop-css';
    el.textContent =

        /* ── Wrapper ── */
        '.tsp{' +
            'position:relative;display:flex;align-items:center;justify-content:center;' +
            'cursor:pointer;' +
            'transition:transform .22s cubic-bezier(.34,1.56,.64,1);' +
        '}' +
        '.tsp:hover{transform:scale(1.3) !important}' +

        /* ── White circle ── */
        '.tsc{' +
            'border-radius:50%;background:#fff;' +
            'display:flex;align-items:center;justify-content:center;' +
            'position:relative;z-index:2;' +
            'transition:box-shadow .22s, background .22s, border-color .22s;' +
        '}' +

        /* upcoming */
        '.tsp.upcoming .tsc{' +
            'width:22px;height:22px;' +
            'border:2px solid #D32F2F;' +
            'box-shadow:0 2px 8px rgba(211,47,47,.32),0 1px 3px rgba(0,0,0,.1);' +
        '}' +

        /* destination */
        '.tsp.destination .tsc{' +
            'width:26px;height:26px;' +
            'border:2px solid #D32F2F;' +
            'box-shadow:0 3px 12px rgba(211,47,47,.42),0 1px 4px rgba(0,0,0,.12);' +
        '}' +

        /* completed */
        '.tsp.completed .tsc{' +
            'width:18px;height:18px;' +
            'border:2px solid #BDBDBD;' +
            'background:#F5F5F5;' +
            'box-shadow:0 1px 4px rgba(0,0,0,.1);' +
        '}' +

        /* current — pulsing */
        '.tsp.current .tsc{' +
            'width:26px;height:26px;' +
            'border:2px solid #D32F2F;' +
            'box-shadow:0 3px 14px rgba(211,47,47,.5),0 0 0 4px rgba(211,47,47,.14);' +
            'animation:tspGlow 1.9s ease-in-out infinite;' +
        '}' +

        /* Outer pulse ring */
        '.tsp.current::before{' +
            'content:"";position:absolute;' +
            'width:26px;height:26px;border-radius:50%;' +
            'border:2.5px solid rgba(211,47,47,.65);' +
            'animation:tspRing 1.9s ease-out infinite;z-index:1;' +
        '}' +

        /* Second ring (offset) */
        '.tsp.current::after{' +
            'content:"";position:absolute;' +
            'width:26px;height:26px;border-radius:50%;' +
            'border:2px solid rgba(211,47,47,.3);' +
            'animation:tspRing 1.9s ease-out .6s infinite;z-index:1;' +
        '}' +

        '@keyframes tspGlow{' +
            '0%,100%{box-shadow:0 3px 14px rgba(211,47,47,.5),0 0 0 4px rgba(211,47,47,.14)}' +
            '50%{box-shadow:0 3px 18px rgba(211,47,47,.75),0 0 0 8px rgba(211,47,47,.07)}' +
        '}' +

        '@keyframes tspRing{' +
            '0%{transform:scale(1);opacity:.75}' +
            '100%{transform:scale(2.6);opacity:0}' +
        '}';

    document.head.appendChild(el);
}());

// ── State helpers ─────────────────────────────────────────────────
function currentStopIdx(s) {
    var idx = 0;
    for (var i = s.stopIndices.length - 1; i >= 0; i--) {
        if (s.ptIndex >= s.stopIndices[i]) { idx = i; break; }
    }
    return idx;
}

function stopStateAt(busId, stopIdx) {
    var s   = TRK.state[busId];
    var cur = currentStopIdx(s);
    if (stopIdx < cur)                  return 'completed';
    if (stopIdx === cur)                return 'current';
    if (stopIdx === s.stops.length - 1) return 'destination';
    return 'upcoming';
}

// ── Bus stop SVG (front-view mini bus) ────────────────────────────
function _stopSVG(state) {
    var isGray = (state === 'completed');
    var fill   = isGray ? '#9E9E9E' : '#D32F2F';
    var win    = isGray ? 'rgba(0,0,0,.25)' : 'rgba(0,0,0,.42)';
    var hi     = isGray ? 'rgba(255,255,255,.1)' : 'rgba(255,255,255,.22)';
    // sizes: completed=10, current/destination=14, upcoming=12
    var w = (state === 'completed') ? 10 : (state === 'current' || state === 'destination') ? 14 : 12;
    var h = Math.round(w * 0.78);

    return (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 16" width="' + w + '" height="' + h + '">' +

        /* Body */
        '<rect x=".5" y="1" width="19" height="11" rx="2.5" fill="' + fill + '"/>' +

        /* Roof shine */
        '<rect x=".5" y="1" width="19" height="3" rx="2.5" fill="rgba(255,255,255,.16)"/>' +

        /* Windshields */
        '<rect x="1.5" y="2.5" width="6.5" height="4" rx="1" fill="' + win + '"/>' +
        '<rect x="12"  y="2.5" width="6.5" height="4" rx="1" fill="' + win + '"/>' +
        '<rect x="2"   y="3"   width="2.5" height="1.2" rx=".5" fill="' + hi + '"/>' +
        '<rect x="12.5" y="3"  width="2.5" height="1.2" rx=".5" fill="' + hi + '"/>' +

        /* Centre pillar */
        '<rect x="9" y="2.5" width="2" height="4" rx=".5" fill="' + fill + '"/>' +

        /* Side windows */
        '<rect x="1.5" y="7.5" width="3.5" height="2.5" rx=".8" fill="' + win + '"/>' +
        '<rect x="6.5" y="7.5" width="3.5" height="2.5" rx=".8" fill="' + win + '"/>' +
        '<rect x="11"  y="7.5" width="3.5" height="2.5" rx=".8" fill="' + win + '"/>' +
        '<rect x="15.5" y="7.5" width="3" height="2.5" rx=".8" fill="' + win + '"/>' +

        /* Bumper */
        '<rect x=".5" y="11.5" width="19" height="1.5" rx="1" fill="rgba(0,0,0,.18)"/>' +

        /* Wheels */
        '<circle cx="4.5"  cy="14.5" r="2" fill="#1C1C1C"/>' +
        '<circle cx="15.5" cy="14.5" r="2" fill="#1C1C1C"/>' +
        '<circle cx="4.5"  cy="14.5" r=".9" fill="#555"/>' +
        '<circle cx="15.5" cy="14.5" r=".9" fill="#555"/>' +

        '</svg>'
    );
}

// ── Build DivIcon ─────────────────────────────────────────────────
function _stopIcon(state) {
    // iconSize matches the .tsc size per state
    var sz = state === 'completed' ? 18 : (state === 'current' || state === 'destination') ? 26 : 22;
    // extra space for pulse rings on current
    var wrap = state === 'current' ? 44 : sz + 4;
    return L.divIcon({
        className: '',
        html: '<div class="tsp ' + state + '" style="width:' + wrap + 'px;height:' + wrap + 'px">' +
              '<div class="tsc">' + _stopSVG(state) + '</div>' +
              '</div>',
        iconSize:    [wrap, wrap],
        iconAnchor:  [wrap / 2, wrap / 2],
        popupAnchor: [0, -(wrap / 2 + 4)],
    });
}

// ── Build one stop marker ─────────────────────────────────────────
function buildStopMarker(busId, idx) {
    var s  = TRK.state[busId];
    var pt = s.pathPts[s.stopIndices[idx]];
    if (!pt) return null;

    var state  = stopStateAt(busId, idx);
    var marker = L.marker([pt[0], pt[1]], {
        icon:         _stopIcon(state),
        title:        s.stops[idx],
        zIndexOffset: 500,
        pane:         'markerPane',
    });

    marker.bindTooltip('<b>' + s.stops[idx] + '</b>', {
        permanent: false, direction: 'top',
        offset: [0, -14], className: 'trk-stop-tip',
    });

    marker.on('click', (function(bid, i) {
        return function(e) { L.DomEvent.stopPropagation(e); openStopPopup(bid, i); };
    }(busId, idx)));

    return marker;
}

// ── Refresh icons as bus advances ─────────────────────────────────
function refreshStopMarkers(busId) {
    var s = TRK.state[busId];
    if (!s || !s.stopMarkers || !s.stopMarkers.length) return;
    s.stopMarkers.forEach(function(m, i) {
        if (!m) return;
        m.setIcon(_stopIcon(stopStateAt(busId, i)));
    });
}

// ── Stop popup ────────────────────────────────────────────────────
function openStopPopup(busId, idx) {
    var s      = TRK.state[busId];
    var marker = s.stopMarkers[idx];
    if (!marker) return;

    var info   = getStopInfo(s);
    var detail = info.stopDetails[idx];
    var bus    = s.data;

    // Highlight clicked stop
    s.stopMarkers.forEach(function(mk, i) {
        if (!mk) return;
        mk.setIcon(_stopIcon(i === idx ? 'current' : stopStateAt(busId, i)));
    });

    // Dashed highlight line to this stop
    if (s.highlightLine) { TRK.map.removeLayer(s.highlightLine); s.highlightLine = null; }
    var toPtIdx = s.stopIndices[idx];
    if (toPtIdx > s.ptIndex) {
        s.highlightLine = L.polyline(s.pathPts.slice(s.ptIndex, toPtIdx + 1), {
            color: '#16a34a', weight: 5, opacity: 0.85, dashArray: '10 6',
        }).addTo(TRK.map);
    }

    var badges = {
        completed:   '<span style="background:#f0fdf4;color:#16a34a;padding:2px 9px;border-radius:10px;font-weight:700;font-size:.75rem">Completed</span>',
        current:     '<span style="background:#fff5f5;color:#D32F2F;padding:2px 9px;border-radius:10px;font-weight:700;font-size:.75rem">Current Stop</span>',
        upcoming:    '<span style="background:#F9FAFB;color:#9CA3AF;padding:2px 9px;border-radius:10px;font-weight:700;font-size:.75rem">Upcoming</span>',
        destination: '<span style="background:#fff5f5;color:#D32F2F;padding:2px 9px;border-radius:10px;font-weight:700;font-size:.75rem">Destination</span>',
    };

    var arrivalCell = detail.arrivalTime
        ? '<b style="color:#D32F2F">' + detail.arrivalTime + '</b>'
        : '<b style="color:#16a34a">Departed</b>';

    var html =
        '<div style="min-width:230px;font-family:system-ui,sans-serif">' +

        '<div style="display:flex;align-items:center;gap:9px;margin-bottom:10px">' +
        '<div style="width:36px;height:36px;border-radius:50%;background:#fff5f5;' +
        'border:2px solid rgba(211,47,47,.2);display:flex;align-items:center;justify-content:center;flex-shrink:0">' +
        _stopSVG('upcoming') + '</div>' +
        '<div><div style="font-weight:800;font-size:.95rem;color:#111827">Stop ' + detail.number + ': ' + detail.name + '</div>' +
        '<div style="font-size:.72rem;color:#9CA3AF">' + (bus.route_name || '') + '</div></div></div>' +

        '<div style="margin-bottom:10px">' + (badges[detail.state] || '') + '</div>' +

        '<table style="width:100%;font-size:.8rem;border-collapse:collapse">' +
        '<tr style="border-bottom:1px solid #F5F5F5"><td style="color:#9CA3AF;padding:5px 0">ETA</td>' +
        '<td style="text-align:right;padding:5px 0">' + arrivalCell + '</td></tr>' +
        '<tr style="border-bottom:1px solid #F5F5F5"><td style="color:#9CA3AF;padding:5px 0">Distance</td>' +
        '<td style="text-align:right;padding:5px 0"><b>' + detail.distKm + ' km</b></td></tr>' +
        '<tr style="border-bottom:1px solid #F5F5F5"><td style="color:#9CA3AF;padding:5px 0">Bus</td>' +
        '<td style="text-align:right;padding:5px 0"><b>' + bus.bus_number + '</b></td></tr>' +
        '<tr style="border-bottom:1px solid #F5F5F5"><td style="color:#9CA3AF;padding:5px 0">Speed</td>' +
        '<td style="text-align:right;padding:5px 0"><b style="color:#D32F2F">' + s.speed + ' km/h</b></td></tr>' +
        '<tr style="border-bottom:1px solid #F5F5F5"><td style="color:#9CA3AF;padding:5px 0">Driver</td>' +
        '<td style="text-align:right;padding:5px 0"><b>' + (bus.driver_name || '—') + '</b></td></tr>' +
        '<tr style="border-bottom:1px solid #F5F5F5"><td style="color:#9CA3AF;padding:5px 0">Rating</td>' +
        '<td style="text-align:right;padding:5px 0"><b style="color:#F59E0B">' + parseFloat(bus.driver_rating || 5).toFixed(1) + '</b></td></tr>' +
        '<tr><td style="color:#9CA3AF;padding:5px 0">Destination</td>' +
        '<td style="text-align:right;padding:5px 0"><b style="color:#D32F2F">' + info.destStop + '</b></td></tr>' +
        '</table>' +

        '<div style="margin-top:12px">' +
        '<button onclick="TRK.selectBus(' + busId + ')" ' +
        'style="width:100%;background:linear-gradient(135deg,#D32F2F,#EF5350);color:#fff;border:none;' +
        'border-radius:10px;padding:8px;font-size:.8rem;font-weight:700;cursor:pointer;' +
        'box-shadow:0 2px 10px rgba(211,47,47,.3);font-family:inherit">Track This Bus</button>' +
        '</div></div>';

    marker.bindPopup(html, { maxWidth: 280, minWidth: 240 }).openPopup();
    TRK.map.panTo(marker.getLatLng());
}
