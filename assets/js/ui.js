// assets/js/ui.js
// Detail panel, bus list, search. selectBus auto-enables follow for every bus.
'use strict';

function selectBus(busId) {
    // 1. Tear down previous follow state cleanly
    TRK.followMode    = false;
    TRK.selectedBusId = busId;
    _lastPanLat = null;
    _lastPanLng = null;

    // 2. Hide overlay, restore all real markers
    _hideOverlayMarker();
    Object.values(TRK.state).forEach(function(s) {
        if (s.marker) {
            var el = s.marker.getElement();
            if (el) el.style.visibility = '';
        }
    });

    // 3. Sidebar highlight — smooth active transition
    document.querySelectorAll('.trk-bus-item').forEach(function(el) {
        el.classList.remove('active');
        el.style.opacity = '0.45';
        el.style.transform = 'translateX(0)';
    });
    var li = document.querySelector('[data-bus-id="' + busId + '"]');
    if (li) {
        li.classList.add('active');
        li.style.opacity = '1';
        li.style.transform = 'translateX(3px)';
        li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    // 4. Show only this bus's layers (with fade)
    focusBus(busId);

    var s = TRK.state[busId];
    if (!s) return;

    refreshStopMarkers(busId);
    updateDetailPanel(busId);

    // 5. Zoom to selected bus, then enable follow
    if (s.marker) {
        var pos = s.marker.getLatLng();
        TRK.map.setView(pos, 15, { animate: true, duration: 0.6 });
    }
    _setFollow(true);
}

// ── Detail panel ──────────────────────────────────────────────────
function updateDetailPanel(busId) {
    var s = TRK.state[busId];
    if (!s) return;

    var bus    = s.data;
    var info   = getStopInfo(s);
    var occ    = Math.round((bus.passengers / Math.max(1, bus.capacity)) * 100);
    var status = s.atStop ? 'stopped' : s.speed > 0 ? 'moving' : 'idle';

    var dark = document.body.classList.contains('dark-theme');
    var statusMap = {
        moving:  { color: '#16a34a', label: 'Moving',  bg: dark ? 'rgba(74,222,128,.08)'  : '#f0fdf4',  bc: dark ? 'rgba(74,222,128,.2)'  : '#16a34a40' },
        stopped: { color: '#F59E0B', label: 'At Stop', bg: dark ? 'rgba(245,158,11,.08)' : '#fffbeb',  bc: dark ? 'rgba(245,158,11,.2)' : '#F59E0B40' },
        idle:    { color: '#9CA3AF', label: 'Idle',    bg: dark ? 'rgba(156,163,175,.08)': '#F9FAFB',  bc: dark ? 'rgba(156,163,175,.15)': '#9CA3AF40' },
    };
    var sc = statusMap[status];

    var pos = s.marker ? s.marker.getLatLng() : null;
    var lat = pos ? pos.lat.toFixed(6) : '—';
    var lng = pos ? pos.lng.toFixed(6) : '—';
    var isLive   = !!s.data.driver_online;
    var updatedAt = s.data.updated_at || '';

    // Timeline
    var timelineHTML = '';
    var tlBadges = dark ? {
        completed:   { dot: '#4ADE80', line: '#4ADE80', nc: 'done',
                       badge: '<span class="tl-badge" style="background:rgba(74,222,128,.12);color:#4ADE80">Done</span>' },
        current:     { dot: '#60A5FA', line: '#2B313A', nc: 'current',
                       badge: '<span class="tl-badge" style="background:rgba(96,165,250,.12);color:#60A5FA">&#9679; Now</span>' },
        destination: { dot: '#FF4D4F', line: '#2B313A', nc: 'dest',
                       badge: '<span class="tl-badge" style="background:rgba(255,77,79,.12);color:#FF6B6B">Dest</span>' },
        remaining:   { dot: '#2B313A', line: '#2B313A', nc: '', badge: '' },
    } : {
        completed:   { dot: '#16a34a', line: '#16a34a', nc: 'done',
                       badge: '<span class="tl-badge" style="background:#dcfce7;color:#16a34a">Done</span>' },
        current:     { dot: '#2563eb', line: '#E5E7EB', nc: 'current',
                       badge: '<span class="tl-badge" style="background:#dbeafe;color:#2563eb">&#9679; Now</span>' },
        destination: { dot: '#EF4444', line: '#E5E7EB', nc: 'dest',
                       badge: '<span class="tl-badge" style="background:#fee2e2;color:#EF4444">Dest</span>' },
        remaining:   { dot: '#E5E7EB', line: '#E5E7EB', nc: '', badge: '' },
    };
    info.stopDetails.forEach(function(stop, i) {
        var isLast = (i === info.stopDetails.length - 1);
        var cfgMap = tlBadges;
        var cfg = cfgMap[stop.state] || cfgMap.remaining;
        var etaLine = stop.arrivalTime
            ? '<div class="tl-eta">' + stop.distKm + ' km &middot; ' + stop.arrivalTime + '</div>'
            : '<div class="tl-eta" style="color:#16a34a">Departed</div>';
        var lineEl = isLast ? '' : '<div class="tl-line" style="background:' + cfg.line + '"></div>';

        timelineHTML +=
            '<div class="tl-row">' +
            '<div class="tl-spine">' +
            '<div class="tl-dot" style="background:' + cfg.dot + ';border-color:' + cfg.dot + '"></div>' +
            lineEl + '</div>' +
            '<div class="tl-body' + (isLast ? ' last' : '') + '">' +
            '<div style="display:flex;align-items:center;flex-wrap:wrap">' +
            '<span class="tl-name ' + cfg.nc + '">' + stop.number + '. ' + stop.name + '</span>' +
            cfg.badge + '</div>' + etaLine + '</div></div>';
    });

    // Driver card
    var driverHTML = '';
    if (bus.driver_name) {
        var occColor = occ > 80 ? '#FF4D4F' : occ > 50 ? '#F59E0B' : '#16a34a';
        driverHTML =
            '<div class="dcard" style="margin-bottom:9px">' +
            '<div style="display:flex;align-items:center;gap:10px">' +
            '<div style="width:38px;height:38px;border-radius:50%;' +
            'background:linear-gradient(135deg,#FF4D4F,#FF6B57);' +
            'display:flex;align-items:center;justify-content:center;' +
            'font-weight:700;color:#fff;font-size:.9rem;flex-shrink:0">' +
            bus.driver_name.charAt(0) + '</div>' +
            '<div style="flex:1;min-width:0">' +
            '<div style="font-weight:700;font-size:.88rem;color:' + textPrimary + '">' + bus.driver_name + '</div>' +
            '<div style="color:' + textMuted + ';font-size:.75rem">' + (bus.driver_phone || '') + '</div>' +
            '<div style="color:#F59E0B;font-size:.75rem">&#9733; ' + parseFloat(bus.driver_rating || 5).toFixed(1) + '</div>' +
            '</div>' +
            '<div style="text-align:right;flex-shrink:0">' +
            '<div class="dcard-label">Occupancy</div>' +
            '<div style="font-size:.88rem;font-weight:700;color:' + occColor + '">' + occ + '%</div>' +
            '<div style="font-size:.7rem;color:' + textFaint + '">' + bus.passengers + '/' + bus.capacity + '</div>' +
            '</div></div></div>';
    }

    var dividerColor = dark ? '#2B313A' : '#E5E7EB';
    var cardBg       = dark ? '#1E242D' : '#FAFAFA';
    var cardBorder   = dark ? '#2B313A' : '#F0F0F0';
    var textPrimary  = dark ? '#F5F5F5' : '#111827';
    var textMuted    = dark ? '#9CA3AF' : '#6B7280';
    var textFaint    = dark ? '#4B5563' : '#C0C0C0';
    var btnBg        = dark ? '#1E242D' : '#FAFAFA';
    var btnBorder    = dark ? '#2B313A' : '#F0F0F0';
    var btnColor     = dark ? '#9CA3AF' : '#9CA3AF';
    var sectionLabel = dark ? '#4B5563' : '#6B7280';

    var html =
        '<div>' +
        '<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;' +
        'padding-bottom:14px;border-bottom:1px solid ' + dividerColor + '">' +
        '<div style="width:44px;height:44px;border-radius:12px;background:rgba(239,68,68,.1);' +
        'display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0">&#128652;</div>' +
        '<div style="flex:1;min-width:0">' +
        '<div style="font-weight:800;font-size:1.05rem;color:' + textPrimary + '">' + bus.bus_number + '</div>' +
        '<div style="font-size:.75rem;color:' + textMuted + ';white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' +
        (bus.route_name || '') + '</div></div>' +
        '<div style="display:flex;align-items:center;gap:5px;background:' + sc.bg + ';' +
        'border:1px solid ' + (sc.bc || sc.color + '40') + ';border-radius:20px;padding:3px 10px;flex-shrink:0">' +
        '<div style="width:7px;height:7px;border-radius:50%;background:' + sc.color + '"></div>' +
        '<span style="font-size:.72rem;font-weight:700;color:' + sc.color + '">' + sc.label + '</span>' +
        '</div></div>' +
        '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:7px;margin-bottom:9px">' +
        '<div class="dcard" style="text-align:center;padding:8px 4px"><div class="dcard-label">Speed</div>' +
        '<div class="dcard-val" style="color:#FF4D4F">' + s.speed + '</div><div class="dcard-unit">km/h</div></div>' +
        '<div class="dcard" style="text-align:center;padding:8px 4px"><div class="dcard-label">ETA</div>' +
        '<div class="dcard-val">' + info.etaMin + '</div><div class="dcard-unit">min</div></div>' +
        '<div class="dcard" style="text-align:center;padding:8px 4px"><div class="dcard-label">Dist</div>' +
        '<div class="dcard-val">' + info.distKm + '</div><div class="dcard-unit">km</div></div></div>' +
        '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:7px;margin-bottom:9px">' +
        '<div class="dcard" style="text-align:center;padding:8px 4px"><div class="dcard-label">Total</div>' +
        '<div class="dcard-val">' + info.totalStops + '</div><div class="dcard-unit">stops</div></div>' +
        '<div class="dcard" style="text-align:center;padding:8px 4px"><div class="dcard-label">Done</div>' +
        '<div class="dcard-val" style="color:#16a34a">' + info.completedStops + '</div><div class="dcard-unit">stops</div></div>' +
        '<div class="dcard" style="text-align:center;padding:8px 4px"><div class="dcard-label">Left</div>' +
        '<div class="dcard-val" style="color:#d97706">' + info.remainingStops + '</div><div class="dcard-unit">stops</div></div></div>' +
        '<div class="dcard" style="margin-bottom:9px">' +
        '<div style="display:flex;justify-content:space-between;align-items:center">' +
        '<div><div class="dcard-label">Arrival at Destination</div>' +
        '<div style="font-size:1.2rem;font-weight:800;color:' + textPrimary + ';margin-top:2px">' + info.arrivalTime + '</div></div>' +
        '<div style="text-align:right"><div class="dcard-label">Destination</div>' +
        '<div style="font-size:.82rem;font-weight:700;color:#FF4D4F;margin-top:2px">&#128205; ' + info.destStop + '</div></div>' +
        '</div></div>' +
        '<div class="dcard" style="margin-bottom:9px">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">' +
        '<div class="dcard-label">Live GPS</div>' +
        (isLive
            ? '<span style="font-size:.6rem;font-weight:800;color:#16a34a;background:rgba(22,163,74,.1);border:1px solid rgba(22,163,74,.25);border-radius:8px;padding:1px 7px">&#9679; DRIVER LIVE</span>'
            : '<span style="font-size:.6rem;color:#9CA3AF">Simulated</span>') +
        '</div>' +
        '<div style="font-size:.82rem;font-weight:700;font-family:monospace;color:' + textPrimary + ';margin-bottom:4px">' + lat + ', ' + lng + '</div>' +
        '<div style="display:flex;justify-content:space-between;align-items:center">' +
        '<div style="font-size:.7rem;color:' + textMuted + '">Heading: ' + Math.round(s.smoothHeading || s.heading) + '&deg;</div>' +
        '<div style="font-size:.7rem;color:' + textMuted + '">' + (updatedAt ? 'Updated: ' + updatedAt : '') + '</div>' +
        '</div></div>' +
        driverHTML +
        '<div style="margin-bottom:6px">' +
        '<div style="font-size:.7rem;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:' + sectionLabel + ';margin-bottom:10px">Route Timeline</div>' +
        '<div class="tl-wrap">' + timelineHTML + '</div></div>' +
        '<button onclick="TRK.clearFocus()" ' +
        'style="width:100%;margin-top:10px;background:' + btnBg + ';border:1.5px solid ' + btnBorder + ';' +
        'border-radius:10px;padding:9px;font-size:.8rem;color:' + btnColor + ';cursor:pointer;font-weight:600;' +
        'transition:background .15s,border-color .15s;font-family:inherit">' +
        '&#8592; Show All Buses</button></div>';

    var panel = document.getElementById('detailPanel');
    if (panel) panel.innerHTML = html;
}

// ── Bus list item ─────────────────────────────────────────────────
function updateBusListItem(busId) {
    var s = TRK.state[busId];
    if (!s) return;
    var info = getStopInfo(s);

    var spEl = document.getElementById('speed-' + busId);
    if (spEl) {
        if (s.speed > 0) {
            spEl.innerHTML = '<span style="color:#D32F2F">' + s.speed + ' km/h</span> &middot; ETA ' + info.etaMin + ' min';
        } else if (s.atStop) {
            spEl.innerHTML = '<span style="color:#F59E0B">At Stop</span> &middot; ETA ' + info.etaMin + ' min';
        } else {
            spEl.innerHTML = '<span style="color:#C0C0C0">Loading...</span>';
        }
    }

    var ocEl = document.getElementById('occ-' + busId);
    if (ocEl) {
        var occ = Math.round((s.data.passengers / Math.max(1, s.data.capacity)) * 100);
        ocEl.textContent = occ + '%';
        ocEl.className = 'trk-bus-occ' + (occ < 50 ? ' low' : occ < 80 ? ' mid' : '');
    }

    var item = document.querySelector('[data-bus-id="' + busId + '"]');
    if (item) {
        var dot = item.querySelector('.trk-dot');
        if (dot) dot.className = 'trk-dot ' + (s.atStop ? 'dot-stopped' : s.speed > 0 ? 'dot-moving' : 'dot-idle');
    }
}

// ── Search ────────────────────────────────────────────────────────
function searchBus() {
    var inp = document.getElementById('busSearchMap');
    if (!inp) return;
    var q = inp.value.trim().toUpperCase();
    if (!q) return;

    var bus = null;
    for (var i = 0; i < ALL_BUSES.length; i++) {
        if (ALL_BUSES[i].bus_number.toUpperCase().indexOf(q) !== -1) { bus = ALL_BUSES[i]; break; }
    }

    if (bus) {
        inp.style.borderColor = '#16a34a';
        TRK.selectBus(bus.id);
        // Hide search bar after successful track
        var bar = document.getElementById('mapSearchBar');
        if (bar) bar.style.display = 'none';
    } else {
        inp.style.borderColor = '#EF4444';
        var panel = document.getElementById('detailPanel');
        if (panel) {
            panel.innerHTML =
                '<div class="trk-empty-state">' +
                '<i class="fas fa-search trk-empty-icon"></i>' +
                '<div class="trk-empty-title" style="color:#EF4444">No Bus Found</div>' +
                '<div class="trk-empty-sub">Bus &quot;' + q + '&quot; is not active right now.</div>' +
                '</div>';
        }
    }
}
