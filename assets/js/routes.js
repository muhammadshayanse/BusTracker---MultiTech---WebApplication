// assets/js/routes.js
// Dynamic route loader — fetches stops from api/get_route_stops.php for any route_id.
// ROUTE_CACHE[routeId] = { stops:[], origin:{lat,lng}, destination:{lat,lng}, waypoints:[] }
// No hardcoded coordinates. Works for every route in the database.

'use strict';

var ROUTE_CACHE = {};       // routeId → route def (populated on demand)
var _routeFetching = {};    // routeId → true (prevent duplicate fetches)

// Karachi city centre fallback (used only if route has no stops at all)
var _FALLBACK_ORIGIN = { lat: 24.8607, lng: 67.0011 };

/**
 * Load route stops for a routeId, then call callback(routeDef).
 * Uses cache to avoid duplicate API calls.
 */
function loadRouteDef(routeId, callback) {
    if (!routeId) {
        callback(_makeFallbackDef());
        return;
    }

    if (ROUTE_CACHE[routeId]) {
        callback(ROUTE_CACHE[routeId]);
        return;
    }

    if (_routeFetching[routeId]) {
        // Poll until the fetch completes
        var poll = setInterval(function() {
            if (ROUTE_CACHE[routeId]) {
                clearInterval(poll);
                callback(ROUTE_CACHE[routeId]);
            }
        }, 80);
        return;
    }

    _routeFetching[routeId] = true;

    fetch(window.APP_URL + '/api/get_route_stops.php?route_id=' + routeId)
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(data) {
            if (!data || data.error || !data.stops || data.stops.length < 2) {
                ROUTE_CACHE[routeId] = _makeFallbackDef();
            } else {
                ROUTE_CACHE[routeId] = _buildDef(data.stops);
            }
            delete _routeFetching[routeId];
            callback(ROUTE_CACHE[routeId]);
        })
        .catch(function() {
            ROUTE_CACHE[routeId] = _makeFallbackDef();
            delete _routeFetching[routeId];
            callback(ROUTE_CACHE[routeId]);
        });
}

function _buildDef(stops) {
    var first = stops[0];
    var last  = stops[stops.length - 1];

    var waypoints = [];
    for (var i = 1; i < stops.length - 1; i++) {
        waypoints.push({ location: { lat: stops[i].lat, lng: stops[i].lng } });
    }

    return {
        stops:       stops.map(function(s) { return s.name; }),
        origin:      { lat: first.lat, lng: first.lng },
        destination: { lat: last.lat,  lng: last.lng  },
        waypoints:   waypoints,
    };
}

function _makeFallbackDef() {
    return {
        stops:       ['Start', 'End'],
        origin:      _FALLBACK_ORIGIN,
        destination: { lat: _FALLBACK_ORIGIN.lat + 0.05, lng: _FALLBACK_ORIGIN.lng + 0.05 },
        waypoints:   [],
    };
}
