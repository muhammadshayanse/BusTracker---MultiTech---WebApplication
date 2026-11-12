<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$_GET['bus_id'] = '31';
// Bypass filter_input for CLI test
if (php_sapi_name() === 'cli') {
    $_SERVER['REQUEST_METHOD'] = 'GET';
}
ob_start();
require 'api/get_bus_location.php';
$out = ob_get_clean();
$d = json_decode($out, true);
if (!$d) { echo "PARSE ERROR: $out\n"; exit(1); }
echo "bus_number:    " . $d['bus_number'] . "\n";
echo "driver_online: " . ($d['driver_online'] ? 'TRUE ✓' : 'FALSE') . "\n";
echo "live_lat:      " . $d['live_lat'] . "\n";
echo "live_lng:      " . $d['live_lng'] . "\n";
echo "live_speed:    " . $d['live_speed'] . " km/h\n";
echo "lat (out):     " . $d['lat'] . "\n";
echo "lng (out):     " . $d['lng'] . "\n";
echo "updated_at:    " . $d['updated_at'] . "\n";
echo "status:        " . $d['status'] . "\n";
