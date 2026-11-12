// assets/js/tracking.js
// Map init, follow mode, boot sequence. Generic — works for every bus/route.
'use strict';

window.TRK = {
    map:           null,
    state:         {},
    selectedBusId: null,
    followMode:    false,
    _booted:       false,

    selectBus:    function(id) { selectBus(id); },
    searchBus:    function()   { searchBus(); },
    enableFollow: function()   { _setFollow(true); },
    clearFocus:   function()   { _clearFocus(); },
};

// ── Map init ──────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
    if (TRK._booted) return;
    TRK._booted = true;

    var mapEl = document.getElementById('map');
    if (!mapEl) return;

    TRK.map = L.map('map', {
        center:      [24.8607, 67.0011],
        zoom:        12,
        zoomControl: true,
    });

    L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://carto.com/">CARTO</a>',
        subdomains:  'abcd',
        maxZoom:     19,
    }).addTo(TRK.map);

    // User drag → pause follow, show "Follow Bus" button
    TRK.map.on('dragstart', function() {
        if (!TRK.followMode || !TRK.selectedBusId) return;
        _setFollow(false);
        // Button already shown by _setFollow(false), keep it visible for re-enable
    });

    _boot();
});

// ── Boot ──────────────────────────────────────────────────────────
function _boot() {
    ALL_BUSES.forEach(function(bus) { initBus(bus); });

    var mapInput = document.getElementById('busSearchMap');
    if (mapInput) {
        mapInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') TRK.searchBus();
        });
    }

    var sideInput = document.getElementById('busSideSearch');
    if (sideInput) {
        sideInput.addEventListener('input', function() {
            var q = this.value.toLowerCase();
            document.querySelectorAll('.trk-bus-item').forEach(function(el) {
                var num   = (el.dataset.busNum || '').toLowerCase();
                var route = (el.querySelector('.trk-bus-route') || {}).textContent || '';
                el.style.display = (num.includes(q) || route.toLowerCase().includes(q)) ? '' : 'none';
            });
        });
    }

    // Periodic UI refresh (detail panel + sidebar items)
    setInterval(function() {
        if (TRK.selectedBusId !== null) updateDetailPanel(TRK.selectedBusId);
        ALL_BUSES.forEach(function(b) { updateBusListItem(b.id); });
    }, 3000);

    if (typeof initTrackingServiceState === 'function') {
        initTrackingServiceState();
    }

    startGPSPolling();

    // Start the single master animation loop for all buses
    _startMasterLoop();
}

// ── Follow mode ───────────────────────────────────────────────────
// _setFollow(true)  → enable: hide real marker, show overlay, pan to bus
// _setFollow(false) → disable: hide overlay, restore real marker

function _setFollow(on) {
    TRK.followMode = on;
    _lastPanLat = null;
    _lastPanLng = null;

    var btn = document.getElementById('followBusBtn');

    if (!on) {
        if (btn) {
            btn.style.display = 'flex';
            btn.innerHTML = '<i class="fas fa-crosshairs"></i> Follow Bus';
        }
        return;
    }

    // Enable follow — real marker stays visible, Leaflet handles zoom correctly
    var s = TRK.state[TRK.selectedBusId];
    if (!s || !s.marker) return;

    if (btn) {
        btn.style.display = 'flex';
        btn.innerHTML = '<i class="fas fa-location-arrow"></i> Following...';
    }

    // Pan to bus immediately
    var pos = s.marker.getLatLng();
    if (TRK.map.getZoom() < 15) {
        TRK.map.setView(pos, 16, { animate: true });
    } else {
        TRK.map.panTo(pos, { animate: true, duration: 0.3, easeLinearity: 1 });
    }
}

// ── Clear focus ───────────────────────────────────────────────────
function _clearFocus() {
    Object.keys(TRK.state).forEach(function(id) {
        var s = TRK.state[id];
        // Keep highlightLine visible until user explicitly clears
        if (s.stopMarkers) {
            s.stopMarkers.forEach(function(m) {
                if (!m) return;
                m.setStyle && m.setStyle({ color: '#9CA3AF', fillColor: '#9CA3AF', radius: 6 });
            });
        }
    });

    if (TRK._popup) { TRK._popup.remove(); TRK._popup = null; }

    _setFollow(false);
    TRK.selectedBusId = null;

    // Ensure all markers visible
    Object.values(TRK.state).forEach(function(s) {
        if (s.marker) {
            var el = s.marker.getElement();
            if (el) el.style.visibility = '';
        }
    });

    var btn = document.getElementById('followBusBtn');
    if (btn) btn.style.display = 'none';

    // Restore search bar
    var bar = document.getElementById('mapSearchBar');
    if (bar) { bar.style.display = ''; var inp = document.getElementById('busSearchMap'); if (inp) { inp.value = ''; inp.style.borderColor = ''; } }

    showAllBuses();

    document.querySelectorAll('.trk-bus-item').forEach(function(el) {
        el.classList.remove('active');
        el.style.opacity  = '1';
        el.style.transform = '';
    });

    var panel = document.getElementById('detailPanel');
    if (panel) {
        panel.innerHTML =
            '<div class="trk-empty-state">' +
            '<div class="trk-empty-bus">&#128652;</div>' +
            '<div class="trk-empty-title">Select a Bus</div>' +
            '<div class="trk-empty-sub">Click any bus on the map<br>or list to see live details</div>' +
            '</div>';
    }

    TRK.map.setView([24.8607, 67.0011], 12, { animate: true });
}
