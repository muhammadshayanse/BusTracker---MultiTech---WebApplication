<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// fix_krb031.php — Wire driver 31 (DRV-031 / Raja Wasiq) to bus 31 (KRB-031)
// CLI-only maintenance script; run with `php fix_krb031.php` when needed.
require_once 'includes/config.php';

$driverId = 31;
$busId    = 31;
$routeId  = 1; // Saddar → Gulshan (route_id=1)

$log = [];

// 1. Fix driver_assignments: point driver 31 → bus 31
$pdo->prepare("UPDATE driver_assignments SET bus_id=?, route_id=?, status='active' WHERE driver_id=?")
    ->execute([$busId, $routeId, $driverId]);
$log[] = ['ok', "driver_assignments: driver $driverId → bus $busId (route $routeId)"];

// 2. Fix driver_locations: update bus_id to 31 for driver 31
$existing = $pdo->prepare("SELECT id FROM driver_locations WHERE driver_id=?");
$existing->execute([$driverId]);
if ($existing->fetchColumn()) {
    $pdo->prepare("UPDATE driver_locations SET bus_id=? WHERE driver_id=?")
        ->execute([$busId, $driverId]);
    $log[] = ['ok', "driver_locations: bus_id updated to $busId for driver $driverId"];
} else {
    $log[] = ['info', "driver_locations: no row yet (driver hasn't shared GPS — normal)"];
}

// 3. Ensure bus_locations row exists for bus 31
$bl = $pdo->prepare("SELECT id FROM bus_locations WHERE bus_id=?");
$bl->execute([$busId]);
if (!$bl->fetchColumn()) {
    $pdo->prepare("INSERT INTO bus_locations (bus_id,route_id,latitude,longitude,speed,heading,passengers,status,stop_index) VALUES (?,?,24.8553,67.0104,0,0,0,'idle',0)")
        ->execute([$busId, $routeId]);
    $log[] = ['ok', "bus_locations: seed row created for bus $busId"];
} else {
    $log[] = ['ok', "bus_locations: row already exists for bus $busId"];
}

// 4. Expire old tokens for driver 31, generate fresh one
$pdo->prepare("UPDATE driver_tracking_tokens SET status='expired' WHERE driver_id=? AND status IN ('active','used')")
    ->execute([$driverId]);

$token     = bin2hex(random_bytes(24));
$expiresAt = date('Y-m-d H:i:s', time() + 8 * 3600);
$pdo->prepare("INSERT INTO driver_tracking_tokens (driver_id, bus_id, token, expires_at, status) VALUES (?,?,?,?,'active')")
    ->execute([$driverId, $busId, $token, $expiresAt]);
$trackUrl = APP_URL . '/driver/track.php?token=' . $token;
$log[] = ['ok', "Fresh token generated for driver $driverId → bus $busId (expires 8h)"];

// 5. Verify
$check = $pdo->prepare("
    SELECT b.bus_number, d.name AS driver_name, da.status AS assign_status,
           dl.is_online, dl.latitude, dl.longitude, dl.updated_at
    FROM buses b
    LEFT JOIN drivers d ON d.id = b.driver_id
    LEFT JOIN driver_assignments da ON da.bus_id = b.id AND da.status='active'
    LEFT JOIN driver_locations dl ON dl.bus_id = b.id
    WHERE b.id = ?
");
$check->execute([$busId]);
$row = $check->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>KRB-031 Fix</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#0f1117;color:#f5f5f5;font-family:system-ui,sans-serif;padding:24px;max-width:700px}
h1{font-size:1.2rem;font-weight:800;margin-bottom:4px}
h1 span{color:#EF4444}
.sub{color:#6b7280;font-size:.84rem;margin-bottom:20px}
.card{background:#1a1f2e;border:1px solid #2a3040;border-radius:14px;padding:1.1rem;margin-bottom:1rem}
.card h2{font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 10px}
.step{display:flex;align-items:flex-start;gap:10px;padding:5px 0;border-bottom:1px solid #1e2535;font-size:.85rem}
.step:last-child{border-bottom:none}
.ico{width:18px;height:18px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.65rem;font-weight:800;flex-shrink:0;margin-top:1px}
.ico.ok{background:rgba(22,163,74,.2);color:#16a34a}
.ico.info{background:rgba(96,165,250,.15);color:#60a5fa}
.link-box{background:#0f1117;border:1px solid #2a3040;border-radius:10px;padding:12px 14px;font-family:monospace;font-size:.78rem;color:#60a5fa;word-break:break-all;margin-top:8px}
.copy-btn{margin-top:8px;background:#EF4444;border:none;border-radius:8px;color:#fff;padding:8px 18px;font-size:.82rem;font-weight:700;cursor:pointer;font-family:inherit}
.flow{font-size:.82rem;line-height:2;color:#9ca3af}
.flow strong{color:#f5f5f5}
.warn{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);border-radius:10px;padding:10px 14px;font-size:.84rem;color:#f59e0b;margin-top:12px}
table{width:100%;border-collapse:collapse;font-size:.82rem}
td{padding:5px 8px;border-bottom:1px solid #1e2535;color:#9ca3af}
td:first-child{color:#f5f5f5;font-weight:600;width:40%}
</style>
</head>
<body>
<h1>KarachiRedBus — <span>KRB-031 Fix</span></h1>
<p class="sub">Wires driver DRV-031 (Raja Wasiq) to bus KRB-031 for live GPS tracking.</p>

<div class="card">
    <h2>Fix Steps</h2>
    <?php foreach ($log as $l): ?>
    <div class="step">
        <div class="ico <?= $l[0] ?>"><?= $l[0] === 'ok' ? '✓' : 'i' ?></div>
        <div><?= htmlspecialchars($l[1]) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <h2>Current State — KRB-031</h2>
    <table>
        <tr><td>Bus</td><td><?= htmlspecialchars($row['bus_number'] ?? '—') ?></td></tr>
        <tr><td>Driver</td><td><?= htmlspecialchars($row['driver_name'] ?? '—') ?></td></tr>
        <tr><td>Assignment</td><td><?= htmlspecialchars($row['assign_status'] ?? 'none') ?></td></tr>
        <tr><td>GPS Online</td><td><?= $row['is_online'] ? '<span style="color:#16a34a">YES</span>' : '<span style="color:#6b7280">No (not sharing yet)</span>' ?></td></tr>
        <tr><td>Last GPS</td><td><?= $row['latitude'] ? $row['latitude'].', '.$row['longitude'] : '—' ?></td></tr>
        <tr><td>Updated</td><td><?= $row['updated_at'] ?? '—' ?></td></tr>
    </table>
</div>

<div class="card">
    <h2>🔗 Driver Tracking Link (KRB-031)</h2>
    <p style="font-size:.84rem;color:#9ca3af;margin:0 0 6px">Send to Raja Wasiq. Valid 8 hours.</p>
    <div class="link-box" id="lnk"><?= htmlspecialchars($trackUrl) ?></div>
    <button class="copy-btn" onclick="navigator.clipboard.writeText(document.getElementById('lnk').textContent).then(()=>{this.textContent='Copied!';setTimeout(()=>this.textContent='Copy Link',1500)})">Copy Link</button>
    <div style="margin-top:10px">
        <a href="<?= htmlspecialchars($trackUrl) ?>" target="_blank" style="color:#60a5fa;font-size:.82rem;text-decoration:none">↗ Open Driver Page (test in this browser)</a>
    </div>
</div>

<div class="card">
    <h2>📡 Data Flow</h2>
    <div class="flow">
        <div><strong>driver/track.php?token=…</strong> → Driver opens on phone, clicks "Start Sharing"</div>
        <div><strong>navigator.geolocation</strong> → real GPS every 5s → POST driver/location_token.php</div>
        <div><strong>driver_locations</strong> → is_online=1, bus_id=31, lat/lng/speed updated</div>
        <div><strong>bus_locations</strong> → same lat/lng written simultaneously</div>
        <div><strong>api/get_bus_location.php?bus_id=31</strong> → returns driver_online=true + live_lat/lng</div>
        <div><strong>gps.js</strong> → polls every 2s → moves KRB-031 marker to real GPS position</div>
        <div><strong>tracking.php sidebar</strong> → shows ● LIVE badge on KRB-031 card</div>
    </div>
</div>

<div class="warn">⚠️ Delete this file after use: <code>fix_krb031.php</code></div>
</body>
</html>
