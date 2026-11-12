// assets/js/route.js
// Fetches route definition from api/get_route.php,
// requests the driving route from Google DirectionsService,
// decodes the full road polyline, and draws it on the map.
//
// Exposes: loadRoute(busId, routeId, onReady)

'use strict';

const _dirSvc = new google.maps.DirectionsService();

// Polylines drawn on map for the active route
let _polyCompleted = null;   // green — already driven
let _polyRemaining = null;   // blue  — ahead

function loadRoute(busId, routeId, onReady) {
    fetch(`${window.TRK.apiBase}/get_route.php?route_id=${routeId}`)
        .then(r => r.json())
        .then(data => {
            if (data.error) { console.error('Route API:', data.error); return; }
            _requestDirections(busId, data, onReady);
        })
        .catch(e => console.error('loadRoute fetch:', e));
}

function _requestDirections(busId, routeData, onReady) {
    const req = {
        origin:            routeData.origin,
        destination:       routeData.destination,
        waypoints:         routeData.waypoints,
        travelMode:        google.maps.TravelMode.DRIVING,
        optimizeWaypoints: false,
        provideRouteAlternatives: false,
    };

    _dirSvc.route(req, (result, status) => {
        if (status !== google.maps.DirectionsStatus.OK) {
            console.error('DirectionsService:', status);
            // Fallback: straight segments between stop coords
            const fallback = routeData.stops.map(s => new google.maps.LatLng(s.lat, s.lng));
            _buildRouteState(busId, routeData, fallback, onReady);
            return;
        }

        // Decode every step's polyline into one flat path array
        const path = [];
        result.routes[0].legs.forEach(leg =>
            leg.steps.forEach(step =>
                google.maps.geometry.encoding
                    .decodePath(step.polyline.points)
                    .forEach(pt => path.push(pt))
            )
        );

        _buildRouteState(busId, routeData, path, onReady);
    });
}

function _buildRouteState(busId, routeData, path, onReady) {
    // Map each stop to the nearest index in the decoded path
    const stopIndices = routeData.stops.map((stop, si) => {
        if (si === 0) return 0;
        if (si === routeData.stops.length - 1) return path.length - 1;
        let best = 0, bestDist = Infinity;
        path.forEach((pt, pi) => {
            const d = _haversine(pt.lat(), pt.lng(), stop.lat, stop.lng);
            if (d < bestDist) { bestDist = d; best = pi; }
        });
        return best;
    });

    // Draw initial remaining route (full path, blue)
    _clearRouteLines();
    _polyRemaining = new google.maps.Polyline({
        path,
        strokeColor:   '#2563EB',
        strokeOpacity: 0.85,
        strokeWeight:  6,
        zIndex:        2,
        map:           window.gmap,
    });
    _polyCompleted = new google.maps.Polyline({
        path:          [],
        strokeColor:   '#16a34a',
        strokeOpacity: 0.85,
        strokeWeight:  6,
        zIndex:        3,
        map:           window.gmap,
    });

    onReady({
        routeData,
        path,
        stopIndices,
    });
}

// Called from animation.js every frame to split completed/remaining
function updateRouteLines(ptIndex, path) {
    if (!_polyCompleted || !_polyRemaining) return;
    _polyCompleted.setPath(path.slice(0, ptIndex + 1));
    _polyRemaining.setPath(path.slice(ptIndex));
}

function _clearRouteLines() {
    if (_polyCompleted) { _polyCompleted.setMap(null); _polyCompleted = null; }
    if (_polyRemaining) { _polyRemaining.setMap(null); _polyRemaining = null; }
}

function clearRoute() {
    _clearRouteLines();
}

function _haversine(lat1, lng1, lat2, lng2) {
    const R = 6371, d2r = Math.PI / 180;
    const dLat = (lat2 - lat1) * d2r, dLng = (lng2 - lng1) * d2r;
    const a = Math.sin(dLat/2)**2 + Math.cos(lat1*d2r)*Math.cos(lat2*d2r)*Math.sin(dLng/2)**2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
}
