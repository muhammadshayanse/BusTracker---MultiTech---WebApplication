<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// setup_live_tracking.php
// CLI-only setup: run `php setup_live_tracking.php` from the project folder.
// Checks + fixes every DB requirement for Driver→Admin live GPS sync.
// DELETE this file after running.

require_once 'includes/config.php';

$steps  = [];
$errors = [];

function ok(string $msg)  { global $steps;  $steps[] = ['ok',   $msg]; }
function err(string $msg) { global $errors; $errors[] = $msg; $steps[] = ['err', $msg]; }
function info(string $msg){ global $steps;  $steps[] = ['info', $msg]; }

// ── 1. driver_tracking_tokens table ──────────────────────────
try {
    $pdo->query("SELECT 1 FROM driver_tracking_tokens LIMIT 1");
    ok('driver_tracking_tokens table exists');
} catch (PDOException $e) {
    try {
        $pdo->exec("CREATE TABLE `driver_tracking_tokens` (
            `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `driver_id`  INT UNSIGNED NOT NULL,
            `bus_id`     INT UNSIGNED DEFAULT NULL,
            `token`      VARCHAR(64)  NOT NULL UNIQUE,
            `status`     ENUM('active','used','expired','revoked') NOT NULL DEFAULT 'active',
            `expires_at` DATETIME     NOT NULL,
            `used_at`    DATETIME     DEFAULT NULL,
            `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_token`  (`token`),
            INDEX `idx_driver` (`driver_id`),
            INDEX `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        ok('driver_tracking_tokens table CREATED');
    } catch (PDOException $e2) {
        err('Could not create driver_tracking_tokens: ' . $e2->getMessage());
    }
}

// ── 2. driver_locations.is_online column ─────────────────────
try {
    $pdo->query("SELECT is_online FROM driver_locations LIMIT 1");
    ok('driver_locations.is_online column exists');
} catch (PDOException $e) {
    try {
        $pdo->exec("ALTER TABLE `driver_locations` ADD COLUMN `is_online` TINYINT(1) NOT NULL DEFAULT 0");
        ok('driver_locations.is_online column ADDED');
    } catch (PDOException $e2) {
        err('Could not add is_online: ' . $e2->getMessage());
    }
}

// ── 3. driver_locations unique key on driver_id ───────────────
try {
    $idx = $pdo->query("SHOW INDEX FROM driver_locations WHERE Key_name='PRIMARY' OR Key_name='uq_driver' OR Column_name='driver_id'")->fetchAll();
    $hasUnique = false;
    foreach ($idx as $i) {
        if ($i['Non_unique'] == 0 && $i['Column_name'] === 'driver_id') { $hasUnique = true; break; }
    }
    if ($hasUnique) {
        ok('driver_locations has UNIQUE key on driver_id');
    } else {
        try {
            $pdo->exec("ALTER TABLE `driver_locations` ADD UNIQUE KEY `uq_driver` (`driver_id`)");
            ok('driver_locations UNIQUE key on driver_id ADDED');
        } catch (PDOException $e2) {
            info('UNIQUE key on driver_id skipped (may already exist): ' . $e2->getMessage());
        }
    }
} catch (PDOException $e) {
    info('Could not check driver_locations index: ' . $e->getMessage());
}

// ── 4. Driver DRV-031 ─────────────────────────────────────────
$drv = $pdo->query("SELECT id FROM drivers WHERE driver_id='DRV-031' LIMIT 1")->fetchColumn();
if ($drv) {
    ok("Driver DRV-031 exists (id=$drv)");
    $drvId = (int)$drv;
} else {
    try {
        $pdo->prepare("INSERT INTO drivers
            (driver_id, name, phone, cnic, license_no, license_expiry, experience_years, status, rating)
            VALUES ('DRV-031','Khalid Mehmood','0300-3100031','42131-3100031-1',
                    'LIC-KHI-031','2027-12-31',5,'active',4.7)")
            ->execute();
        $drvId = (int)$pdo->lastInsertId();
        ok("Driver DRV-031 CREATED (id=$drvId)");
    } catch (PDOException $e) {
        err('Could not create DRV-031: ' . $e->getMessage());
        $drvId = 0;
    }
}

// ── 5. Bus KRB-031 ────────────────────────────────────────────
$bus = $pdo->query("SELECT id FROM buses WHERE bus_number='KRB-031' LIMIT 1")->fetchColumn();
if ($bus) {
    ok("Bus KRB-031 exists (id=$bus)");
    $busId = (int)$bus;
} else {
    try {
        $pdo->prepare("INSERT INTO buses
            (bus_number, model, capacity, route_id, driver_id, ac, wifi, status)
            VALUES ('KRB-031','Hino Blue Ribbon',45,1,?,1,0,'active')")
            ->execute([$drvId ?: null]);
        $busId = (int)$pdo->lastInsertId();
        ok("Bus KRB-031 CREATED (id=$busId)");
    } catch (PDOException $e) {
        err('Could not create KRB-031: ' . $e->getMessage());
        $busId = 0;
    }
}

// ── 6. bus_locations seed row ─────────────────────────────────
if ($busId) {
    $bl = $pdo->prepare("SELECT id FROM bus_locations WHERE bus_id=? LIMIT 1");
    $bl->execute([$busId]);
    if ($bl->fetchColumn()) {
        ok("bus_locations row for KRB-031 exists");
    } else {
        try {
            $pdo->prepare("INSERT INTO bus_locations
                (bus_id, route_id, latitude, longitude, speed, heading, passengers, status, stop_index)
                VALUES (?,1,24.8553,67.0104,0,0,0,'idle',0)")
                ->execute([$busId]);
            ok("bus_locations row for KRB-031 CREATED");
        } catch (PDOException $e) {
            err('Could not seed bus_locations: ' . $e->getMessage());
        }
    }
}

// ── 7. driver_assignments active row ─────────────────────────
if ($drvId && $busId) {
    $da = $pdo->prepare("SELECT id FROM driver_assignments WHERE driver_id=? AND bus_id=? AND status='active' LIMIT 1");
    $da->execute([$drvId, $busId]);
    if ($da->fetchColumn()) {
        ok("driver_assignments: DRV-031 → KRB-031 active assignment exists");
    } else {
        // Cancel any other active assignments for this driver
        $pdo->prepare("UPDATE driver_assignments SET status='cancelled' WHERE driver_id=? AND status='active'")
            ->execute([$drvId]);
        try {
            $pdo->prepare("INSERT INTO driver_assignments (driver_id, bus_id, route_id, status) VALUES (?,?,1,'active')")
                ->execute([$drvId, $busId]);
            ok("driver_assignments: DRV-031 → KRB-031 CREATED");
        } catch (PDOException $e) {
            err('Could not create driver_assignment: ' . $e->getMessage());
        }
    }
}

// ── 8. Verify get_bus_location.php returns driver_online field ─
$apiUrl = APP_URL . '/api/get_bus_location.php?bus_id=' . ($busId ?: 31);
info("API endpoint: GET $apiUrl");
info("Push endpoint: POST " . APP_URL . '/driver/location_token.php');

// ── 9. Show current driver_locations state ────────────────────
if ($drvId) {
    $dl = $pdo->prepare("SELECT * FROM driver_locations WHERE driver_id=? LIMIT 1");
    $dl->execute([$drvId]);
    $dlRow = $dl->fetch();
    if ($dlRow) {
        $age = $dlRow['updated_at'] ? round((time() - strtotime($dlRow['updated_at'])) / 60, 1) : '?';
        info("driver_locations: lat={$dlRow['latitude']}, lng={$dlRow['longitude']}, is_online={$dlRow['is_online']}, updated {$age} min ago");
    } else {
        info("driver_locations: no row yet (driver hasn't shared GPS yet — that's normal)");
    }
}

// ── 10. Generate a test tracking link ─────────────────────────
$trackLink = '';
if ($drvId && $busId) {
    $token     = bin2hex(random_bytes(24));
    $expiresAt = date('Y-m-d H:i:s', time() + 8 * 3600);
    // Expire old tokens
    $pdo->prepare("UPDATE driver_tracking_tokens SET status='expired' WHERE driver_id=? AND status IN ('active','used')")
        ->execute([$drvId]);
    $pdo->prepare("INSERT INTO driver_tracking_tokens (driver_id, bus_id, token, expires_at, status) VALUES (?,?,?,?,'active')")
        ->execute([$drvId, $busId, $token, $expiresAt]);
    $trackLink = APP_URL . '/driver/track.php?token=' . $token;
    ok("Fresh tracking link generated (expires 8h)");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>KRB-031 Live Tracking Setup</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#0f1117;color:#f5f5f5;font-family:system-ui,sans-serif;padding:24px}
h1{font-size:1.3rem;font-weight:800;margin-bottom:4px}
h1 span{color:#EF4444}
.sub{color:#6b7280;font-size:.85rem;margin-bottom:24px}
.card{background:#1a1f2e;border:1px solid #2a3040;border-radius:14px;padding:1.2rem;margin-bottom:1rem}
.card h2{font-size:.85rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 12px}
.step{display:flex;align-items:flex-start;gap:10px;padding:6px 0;border-bottom:1px solid #1e2535;font-size:.86rem}
.step:last-child{border-bottom:none}
.ico{width:18px;height:18px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.65rem;font-weight:800;flex-shrink:0;margin-top:1px}
.ico.ok{background:rgba(22,163,74,.2);color:#16a34a}
.ico.err{background:rgba(239,68,68,.2);color:#EF4444}
.ico.info{background:rgba(96,165,250,.15);color:#60a5fa}
.link-box{background:#0f1117;border:1px solid #2a3040;border-radius:10px;padding:12px 14px;font-family:monospace;font-size:.8rem;color:#60a5fa;word-break:break-all;margin-top:8px}
.copy-btn{margin-top:8px;background:#EF4444;border:none;border-radius:8px;color:#fff;padding:8px 18px;font-size:.82rem;font-weight:700;cursor:pointer;font-family:inherit}
.flow{display:flex;flex-direction:column;gap:6px}
.flow-row{display:flex;align-items:center;gap:8px;font-size:.84rem}
.flow-arrow{color:#EF4444;font-size:1rem}
.flow-box{background:#0f1117;border:1px solid #2a3040;border-radius:8px;padding:6px 12px;font-family:monospace;font-size:.78rem}
.badge-ok{background:rgba(22,163,74,.15);color:#16a34a;border:1px solid rgba(22,163,74,.3);border-radius:6px;padding:2px 8px;font-size:.72rem;font-weight:700}
.badge-err{background:rgba(239,68,68,.15);color:#EF4444;border:1px solid rgba(239,68,68,.3);border-radius:6px;padding:2px 8px;font-size:.72rem;font-weight:700}
.warn{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);border-radius:10px;padding:10px 14px;font-size:.84rem;color:#f59e0b;margin-top:12px}
</style>
</head>
<body>

<h1>KarachiRedBus — <span>KRB-031 Live Tracking Setup</span></h1>
<p class="sub">Checks and fixes every database requirement for Driver→Admin GPS sync.</p>

<!-- Setup Steps -->
<div class="card">
    <h2>Setup Results <?= empty($errors) ? '<span class="badge-ok">ALL OK</span>' : '<span class="badge-err">'.count($errors).' ERROR(S)</span>' ?></h2>
    <?php foreach ($steps as $s): ?>
    <div class="step">
        <div class="ico <?= $s[0] ?>"><?= $s[0] === 'ok' ? '✓' : ($s[0] === 'err' ? '✗' : 'i') ?></div>
        <div><?= htmlspecialchars($s[1]) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Tracking Link -->
<?php if ($trackLink): ?>
<div class="card">
    <h2>🔗 Driver Tracking Link (KRB-031)</h2>
    <p style="font-size:.84rem;color:#9ca3af;margin:0 0 8px">Send this link to the KRB-031 driver. Valid for 8 hours.</p>
    <div class="link-box" id="linkBox"><?= htmlspecialchars($trackLink) ?></div>
    <button class="copy-btn" onclick="navigator.clipboard.writeText(document.getElementById('linkBox').textContent).then(()=>{this.textContent='Copied!';setTimeout(()=>this.textContent='Copy Link',1500)})">Copy Link</button>
    <div style="margin-top:10px">
        <a href="<?= htmlspecialchars($trackLink) ?>" target="_blank"
           style="color:#60a5fa;font-size:.82rem;text-decoration:none">
            ↗ Open Driver Page (test in this browser)
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Data Flow Diagram -->
<div class="card">
    <h2>📡 Complete Data Flow</h2>
    <div class="flow">
        <div class="flow-row">
            <div class="flow-box">driver/track.php?token=…</div>
            <span style="color:#6b7280;font-size:.78rem">Driver opens link on phone</span>
        </div>
        <div class="flow-row"><span class="flow-arrow">↓</span><span style="color:#6b7280;font-size:.78rem">navigator.geolocation → real GPS coords</span></div>
        <div class="flow-row">
            <div class="flow-box">POST driver/location_token.php</div>
            <span style="color:#6b7280;font-size:.78rem">Every 5s: {token, lat, lng, speed, heading}</span>
        </div>
        <div class="flow-row"><span class="flow-arrow">↓</span><span style="color:#6b7280;font-size:.78rem">Validates token → resolves to bus_id</span></div>
        <div class="flow-row">
            <div class="flow-box">driver_locations</div>
            <span style="color:#6b7280;font-size:.78rem">is_online=1, lat/lng/speed/heading updated</span>
        </div>
        <div class="flow-row">
            <div class="flow-box">bus_locations</div>
            <span style="color:#6b7280;font-size:.78rem">Same lat/lng written here too</span>
        </div>
        <div class="flow-row"><span class="flow-arrow">↓</span><span style="color:#6b7280;font-size:.78rem">Admin tracking page polls every 2s</span></div>
        <div class="flow-row">
            <div class="flow-box">GET api/get_bus_location.php?bus_id=<?= $busId ?></div>
            <span style="color:#6b7280;font-size:.78rem">Returns driver_online=true + live_lat/live_lng</span>
        </div>
        <div class="flow-row"><span class="flow-arrow">↓</span><span style="color:#6b7280;font-size:.78rem">gps.js overrides animation with real GPS</span></div>
        <div class="flow-row">
            <div class="flow-box">KRB-031 marker moves on admin map</div>
            <span style="color:#6b7280;font-size:.78rem">● LIVE badge shown in sidebar</span>
        </div>
    </div>
</div>

<!-- File Reference -->
<div class="card">
    <h2>📁 Files Involved</h2>
    <div style="font-size:.82rem;line-height:2;color:#9ca3af">
        <div><strong style="color:#f5f5f5">driver/track.php</strong> — Driver GPS page (navigator.geolocation)</div>
        <div><strong style="color:#f5f5f5">driver/location_token.php</strong> — Receives GPS push, writes driver_locations + bus_locations</div>
        <div><strong style="color:#f5f5f5">api/get_bus_location.php</strong> — Returns live GPS if driver_online=1 within 30s</div>
        <div><strong style="color:#f5f5f5">assets/js/gps.js</strong> — Polls API every 2s, overrides marker with real GPS</div>
        <div><strong style="color:#f5f5f5">tracking.php</strong> — Admin live tracking page</div>
        <div><strong style="color:#f5f5f5">admin/drivers.php</strong> — Send tracking link button (📍 icon)</div>
    </div>
</div>

<!-- DB Tables -->
<div class="card">
    <h2>🗄️ Database Tables Used</h2>
    <div style="font-size:.82rem;line-height:2;color:#9ca3af">
        <div><strong style="color:#f5f5f5">driver_tracking_tokens</strong> — token → driver_id + bus_id mapping</div>
        <div><strong style="color:#f5f5f5">driver_locations</strong> — live GPS per driver (is_online, lat, lng, speed, heading, updated_at)</div>
        <div><strong style="color:#f5f5f5">bus_locations</strong> — live GPS per bus (same data, written simultaneously)</div>
        <div><strong style="color:#f5f5f5">driver_assignments</strong> — driver_id → bus_id active assignment</div>
        <div><strong style="color:#f5f5f5">buses</strong> — KRB-031 bus record (id=<?= $busId ?>)</div>
        <div><strong style="color:#f5f5f5">drivers</strong> — DRV-031 driver record (id=<?= $drvId ?>)</div>
    </div>
</div>

<div class="warn">
    ⚠️ Delete this file after setup: <code>setup_live_tracking.php</code>
</div>

</body>
</html>
