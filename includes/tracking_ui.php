<?php
// includes/tracking_ui.php
// Three-column tracking layout: bus list | map | detail panel
?>
<div class="trk-header">
    <div class="container py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h4 class="trk-title mb-0">Live <span style="color:#EF4444">Bus Tracking</span></h4>
            <p class="trk-sub mb-0">
                <span class="trk-sub-pulse"></span>
                Real-time updates every 2 seconds
            </p>
        </div>
        <div class="trk-live-badge">
            <span class="trk-live-dot"></span>
            <span class="trk-live-label">LIVE</span>
            <span class="trk-buses-count"><?= count($busesWithGPS) ?> Buses Live</span>
        </div>
    </div>
</div>

<div class="trk-wrap" id="trkWrap">

    <!-- ── Bus List Panel ── -->
    <div class="trk-bus-panel" id="busPanelEl">
        <div class="trk-bus-panel-header">
            <div class="trk-side-search-wrap">
                <input type="text" id="busSideSearch" class="trk-side-search"
                       placeholder="Search bus or route…"
                       autocomplete="off">
                <i class="fas fa-search trk-side-search-icon"></i>
            </div>
        </div>
        <div class="trk-panel-label">Active Buses</div>
        <div class="trk-bus-list" id="busList">
            <?php
            $statusLabels = ['moving' => 'On Time', 'stopped' => 'Delayed', 'idle' => 'Loading'];
            $statusBadges = ['moving' => 'badge-ontime', 'stopped' => 'badge-delayed', 'idle' => 'badge-loading'];
            $busSeq = 0;
            foreach ($busesWithGPS as $bus):
                $busSeq++;
                $dot = 'dot-idle';
                if ($bus['gps_status'] === 'moving')  $dot = 'dot-moving';
                if ($bus['gps_status'] === 'stopped') $dot = 'dot-stopped';
                $gpsStatus   = $bus['gps_status'] ?? 'idle';
                $statusLabel = $statusLabels[$gpsStatus]  ?? 'Loading';
                $statusBadge = $statusBadges[$gpsStatus]  ?? 'badge-loading';
                $occ         = round(($bus['passengers'] / max(1, $bus['capacity'])) * 100);
                $occClass    = $occ < 50 ? '' : ($occ < 80 ? 'mid' : 'high');
                $occBadgeCls = $occ < 50 ? 'low' : ($occ < 80 ? 'mid' : '');
            ?>
            <div class="trk-bus-item"
                 data-bus-id="<?= (int)$bus['id'] ?>"
                 data-bus-num="<?= htmlspecialchars($bus['bus_number']) ?>"
                 onclick="TRK.selectBus(<?= (int)$bus['id'] ?>)">
                <span class="trk-seq-num"><?= $busSeq ?></span>
                <div class="trk-bus-info">
                    <div class="trk-bus-num">
                        <?= htmlspecialchars($bus['bus_number']) ?>
                        <span class="trk-status-badge <?= $statusBadge ?>" id="status-<?= (int)$bus['id'] ?>"><?= $statusLabel ?></span>
                        <?php if (!empty($bus['driver_online'])): ?>
                        <span class="drv-live-badge" style="font-size:.58rem;font-weight:800;color:#16a34a;background:rgba(22,163,74,.1);border:1px solid rgba(22,163,74,.25);border-radius:8px;padding:1px 6px;margin-left:4px;letter-spacing:.3px">&#9679; LIVE</span>
                        <?php endif; ?>
                    </div>
                    <div class="trk-bus-route"><?= htmlspecialchars($bus['route_name'] ?? 'No Route') ?></div>
                    <div class="trk-bus-speed" id="speed-<?= (int)$bus['id'] ?>">— km/h &middot; ETA — min</div>
                    <div class="trk-occ-bar-wrap">
                        <div class="trk-occ-bar <?= $occClass ?>" id="occbar-<?= (int)$bus['id'] ?>" style="width:<?= $occ ?>%"></div>
                    </div>
                </div>
                <div class="trk-bus-occ <?= $occBadgeCls ?>" id="occ-<?= (int)$bus['id'] ?>"><?= $occ ?>%</div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── Map column ── -->
    <div class="trk-map-wrap" id="mapWrap" style="position:relative">

        <!-- Floating search bar -->
        <div class="trk-map-search" id="mapSearchBar">
            <i class="fas fa-search trk-search-icon"></i>
            <input type="text" id="busSearchMap"
                   placeholder="Enter Bus Number (e.g. KRB-001)"
                   autocomplete="off">
            <button onclick="TRK.searchBus()" class="trk-search-btn">Track</button>
        </div>

        <!-- Follow Bus button: visible when bus selected, toggles follow mode -->
        <button id="followBusBtn" class="trk-follow-btn" style="display:none"
                onclick="TRK.enableFollow()">
            <i class="fas fa-crosshairs"></i> Follow Bus
        </button>

        <!-- Map container — sized by CSS (position:absolute, fills parent) -->
        <div id="map"></div>

        <!-- CSS-fixed center marker: always at exact 50%/50% of map container.
             transform offsets = iconAnchor [22,22] so circle center lands at 50%/50% -->
        <div id="trkCenterMarker" style="
            display:none;
            position:absolute;
            top:50%; left:50%;
            transform:translate(-27px,-14px);
            z-index:1000;
            pointer-events:none;
        "></div>

    </div>

    <!-- ── Detail Panel ── -->
    <div class="trk-detail-panel" id="detailPanel">
        <div class="trk-empty-state">
            <div class="trk-empty-bus">&#128652;</div>
            <div class="trk-empty-title">Select a Bus</div>
            <div class="trk-empty-sub">Click any bus on the map<br>or list to see live details</div>
        </div>
    </div>

</div>
