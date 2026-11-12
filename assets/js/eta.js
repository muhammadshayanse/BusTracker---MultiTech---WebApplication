// assets/js/eta.js
// ETA and stop-info calculations based on road path progress.

'use strict';

function ptLat(p) {
    if (Array.isArray(p))            return p[0];
    if (typeof p.lat === 'function') return p.lat();
    return p.lat;
}
function ptLng(p) {
    if (Array.isArray(p))            return p[1];
    if (typeof p.lng === 'function') return p.lng();
    return p.lng;
}

function haversineKm(a, b) {
    var R    = 6371;
    var lat1 = ptLat(a) * Math.PI / 180;
    var lat2 = ptLat(b) * Math.PI / 180;
    var dLat = (ptLat(b) - ptLat(a)) * Math.PI / 180;
    var dLng = (ptLng(b) - ptLng(a)) * Math.PI / 180;
    var s    = Math.pow(Math.sin(dLat / 2), 2) +
               Math.cos(lat1) * Math.cos(lat2) * Math.pow(Math.sin(dLng / 2), 2);
    return R * 2 * Math.atan2(Math.sqrt(s), Math.sqrt(1 - s));
}

function calcBearing(from, to) {
    var dLng = (ptLng(to) - ptLng(from)) * Math.PI / 180;
    var lat1 = ptLat(from) * Math.PI / 180;
    var lat2 = ptLat(to)   * Math.PI / 180;
    var y    = Math.sin(dLng) * Math.cos(lat2);
    var x    = Math.cos(lat1) * Math.sin(lat2) - Math.sin(lat1) * Math.cos(lat2) * Math.cos(dLng);
    return ((Math.atan2(y, x) * 180 / Math.PI) + 360) % 360;
}

function fmtTime(minutesFromNow) {
    var d = new Date(Date.now() + minutesFromNow * 60000);
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

// Returns full stop info object used by the detail panel and timeline.
function getStopInfo(state) {
    var stops       = state.stops;
    var stopIndices = state.stopIndices;
    var ptIndex     = state.ptIndex;
    var pathPts     = state.pathPts;
    var speed       = state.speed;

    if (!pathPts || pathPts.length < 2) {
        return _emptyStopInfo(stops);
    }

    // Current stop = last stop whose path index we have passed
    var curStopIdx = 0;
    for (var i = stopIndices.length - 1; i >= 0; i--) {
        if (ptIndex >= stopIndices[i]) { curStopIdx = i; break; }
    }

    // Remaining road distance to destination
    var distKm = 0;
    for (var j = ptIndex; j < pathPts.length - 1; j++) {
        distKm += haversineKm(pathPts[j], pathPts[j + 1]);
    }

    var avgSpeed    = speed > 2 ? speed : 24;
    var etaMin      = Math.round((distKm / avgSpeed) * 60);
    var arrivalTime = fmtTime(etaMin);

    var stopDetails = stops.map(function(name, si) {
        var ptIdx = (stopIndices[si] !== undefined) ? stopIndices[si] : 0;
        var d = 0;
        if (ptIdx > ptIndex) {
            for (var k = ptIndex; k < ptIdx && k < pathPts.length - 1; k++) {
                d += haversineKm(pathPts[k], pathPts[k + 1]);
            }
        }
        var minsToStop = d > 0 ? Math.round((d / avgSpeed) * 60) : 0;
        var st = ptIdx < ptIndex       ? 'completed'
               : si === curStopIdx     ? 'current'
               : si === stops.length-1 ? 'destination'
               : 'remaining';
        return {
            name:        name,
            number:      si + 1,
            distKm:      d.toFixed(1),
            arrivalTime: ptIdx <= ptIndex ? null : fmtTime(minsToStop),
            state:       st,
        };
    });

    return {
        pickupStop:     stops[0],
        currentStop:    stops[curStopIdx],
        nextStop:       stops[curStopIdx + 1] || '—',
        destStop:       stops[stops.length - 1],
        totalStops:     stops.length,
        completedStops: curStopIdx,
        remainingStops: stops.length - curStopIdx - 1,
        distKm:         distKm.toFixed(1),
        etaMin:         etaMin,
        arrivalTime:    arrivalTime,
        stopDetails:    stopDetails,
    };
}

function _emptyStopInfo(stops) {
    return {
        pickupStop:     stops[0],
        currentStop:    stops[0],
        nextStop:       stops[1] || '—',
        destStop:       stops[stops.length - 1],
        totalStops:     stops.length,
        completedStops: 0,
        remainingStops: stops.length - 1,
        distKm:         '0.0',
        etaMin:         0,
        arrivalTime:    fmtTime(0),
        stopDetails: stops.map(function(name, i) {
            return {
                name:        name,
                number:      i + 1,
                distKm:      '0.0',
                arrivalTime: null,
                state:       i === 0 ? 'current' : i === stops.length - 1 ? 'destination' : 'remaining',
            };
        }),
    };
}
