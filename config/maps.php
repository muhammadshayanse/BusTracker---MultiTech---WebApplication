<?php
// ============================================================
// config/maps.php — Google Maps API Key
// ============================================================
// STEP 1: Go to https://console.cloud.google.com/
// STEP 2: Enable these four APIs on your project:
//           Maps JavaScript API
//           Directions API
//           Geocoding API
//           Places API
// STEP 3: Credentials → Create API Key
// STEP 4: Restrict the key to HTTP referrers:
//           http://localhost/*
//           http://127.0.0.1/*
// STEP 5: Set GOOGLE_MAPS_API_KEY in the project .env file.
// ============================================================

define('GOOGLE_MAPS_API_KEY', _env('GOOGLE_MAPS_API_KEY'));
