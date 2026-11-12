<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once 'includes/config.php';
$busId = 31;

echo "=== driver_locations ===\n";
$r = $pdo->query("SELECT driver_id, bus_id, is_online, latitude, longitude, speed, TIMESTAMPDIFF(SECOND,updated_at,NOW()) as age_sec FROM driver_locations WHERE driver_id=31")->fetch();
print_r($r);

echo "\n=== bus_locations ===\n";
$r2 = $pdo->query("SELECT bus_id, latitude, longitude, speed, status FROM bus_locations WHERE bus_id=31")->fetch();
print_r($r2);

echo "\n=== driver_assignments ===\n";
$r3 = $pdo->query("SELECT driver_id, bus_id, status FROM driver_assignments WHERE driver_id=31")->fetch();
print_r($r3);

echo "\n=== active token ===\n";
$r4 = $pdo->query("SELECT id, driver_id, bus_id, status FROM driver_tracking_tokens WHERE driver_id=31 AND status IN ('active','used') ORDER BY id DESC LIMIT 1")->fetch();
print_r($r4);

echo "\n=== live GPS query (60s window) ===\n";
$s = $pdo->prepare("
    SELECT dl.latitude, dl.longitude, dl.speed, dl.heading, dl.is_online, dl.updated_at,
           TIMESTAMPDIFF(SECOND, dl.updated_at, NOW()) as age_sec
    FROM driver_locations dl
    WHERE dl.is_online = 1
      AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
      AND (
          dl.bus_id = ?
          OR dl.driver_id IN (
              SELECT da.driver_id FROM driver_assignments da
              WHERE da.bus_id = ? AND da.status = 'active'
          )
      )
    ORDER BY dl.updated_at DESC LIMIT 1
");
$s->execute([$busId, $busId]);
$live = $s->fetch();
echo $live ? "FOUND: lat={$live['latitude']} lng={$live['longitude']} age={$live['age_sec']}s\n" : "NOT FOUND (data too old or driver offline)\n";
