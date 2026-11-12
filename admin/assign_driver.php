<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../includes/mailer.php';
require_once '../config/maps.php';
requireAdmin();

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$success = $error = '';

// ── Ensure tables exist ───────────────────────────────────────
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS driver_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL UNIQUE,
        gmail VARCHAR(150) NOT NULL UNIQUE,
        otp_code VARCHAR(6) DEFAULT NULL,
        otp_expires DATETIME DEFAULT NULL,
        otp_verified TINYINT(1) DEFAULT 0,
        otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        session_token VARCHAR(64) DEFAULT NULL,
        is_online TINYINT(1) DEFAULT 0,
        last_seen DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS driver_locations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL UNIQUE,
        bus_id INT DEFAULT NULL,
        latitude DECIMAL(10,8) NOT NULL,
        longitude DECIMAL(11,8) NOT NULL,
        speed DECIMAL(5,2) DEFAULT 0.00,
        heading DECIMAL(5,2) DEFAULT 0.00,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
        FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE SET NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS driver_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL,
        bus_id INT NOT NULL,
        route_id INT DEFAULT NULL,
        assigned_by INT DEFAULT NULL,
        assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status ENUM('active','completed','cancelled') DEFAULT 'active',
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
        FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE CASCADE,
        FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
        FOREIGN KEY (assigned_by) REFERENCES admins(id) ON DELETE SET NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS driver_invitations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL,
        bus_id INT NOT NULL,
        route_id INT DEFAULT NULL,
        driver_email VARCHAR(150) NOT NULL,
        token VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        status ENUM('pending','accepted','expired') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
        FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE CASCADE,
        FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL
    )");
} catch (Exception $e) {}

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    // ── Send Invitation ───────────────────────────────────────
    if ($action === 'invite') {
        $driverId = (int)($_POST['driver_id'] ?? 0);
        $busId    = (int)($_POST['bus_id']    ?? 0);
        $routeId  = (int)($_POST['route_id']  ?? 0) ?: null;
        $gmail    = strtolower(trim($_POST['gmail'] ?? ''));

        if (!$driverId || !$busId || !$gmail) {
            $error = 'Driver, Bus and Gmail are required.';
        } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid Gmail address.';
        } else {
            // Expire any previous pending invitations for this driver
            $pdo->prepare("UPDATE driver_invitations SET status='expired'
                           WHERE driver_id=? AND status='pending'")
                ->execute([$driverId]);

            // Generate secure token
            $inviteToken = bin2hex(random_bytes(32));
            $expiresAt   = date('Y-m-d H:i:s', time() + 86400); // 24 hours

            $pdo->prepare("INSERT INTO driver_invitations
                               (driver_id, bus_id, route_id, driver_email, token, expires_at, status)
                           VALUES (?, ?, ?, ?, ?, ?, 'pending')")
                ->execute([$driverId, $busId, $routeId, $gmail, $inviteToken, $expiresAt]);

            // Cancel old active assignments + create new one
            $pdo->prepare("UPDATE driver_assignments SET status='cancelled'
                           WHERE driver_id=? AND status='active'")
                ->execute([$driverId]);
            $pdo->prepare("INSERT INTO driver_assignments (driver_id, bus_id, route_id, assigned_by)
                           VALUES (?, ?, ?, ?)")
                ->execute([$driverId, $busId, $routeId, $adminId]);
            $pdo->prepare("UPDATE buses SET driver_id=?, route_id=? WHERE id=?")
                ->execute([$driverId, $routeId, $busId]);

            // Upsert driver_accounts so the driver record exists
            $pdo->prepare("INSERT INTO driver_accounts (driver_id, gmail, otp_verified)
                           VALUES (?, ?, 0)
                           ON DUPLICATE KEY UPDATE gmail=VALUES(gmail)")
                ->execute([$driverId, $gmail]);

            // Fetch names for email
            $driverRow = $pdo->prepare("SELECT name FROM drivers WHERE id=?");
            $driverRow->execute([$driverId]);
            $driverName = $driverRow->fetchColumn() ?: 'Driver';

            $busRow = $pdo->prepare("SELECT bus_number FROM buses WHERE id=?");
            $busRow->execute([$busId]);
            $busNumber = $busRow->fetchColumn() ?: 'N/A';

            $routeName = 'Not assigned';
            if ($routeId) {
                $rRow = $pdo->prepare("SELECT name FROM routes WHERE id=?");
                $rRow->execute([$routeId]);
                $routeName = $rRow->fetchColumn() ?: 'Not assigned';
            }

            $inviteUrl  = APP_URL . '/driver/portal.php?token=' . $inviteToken;
            $assignedAt = date('d M Y, H:i');
            $mailResult = sendInvitationEmail($gmail, $driverName, $busNumber, $routeName, $inviteUrl, $assignedAt);

            $success = ($mailResult === true)
                ? "Invitation sent to <strong>$gmail</strong>. Driver can open the link to start tracking."
                : "Assignment saved. <span style='color:#d97706'>(Email failed: " . htmlspecialchars($mailResult) . ")</span> "
                  . "Share this link manually: <a href='$inviteUrl' target='_blank' style='color:var(--primary)'>Portal Link</a>";
        }
    }

    // ── Send OTP / Assign ─────────────────────────────────────
    if ($action === 'assign') {
        $driverId = (int)($_POST['driver_id'] ?? 0);
        $busId    = (int)($_POST['bus_id']    ?? 0);
        $routeId  = (int)($_POST['route_id']  ?? 0) ?: null;
        $gmail    = strtolower(trim($_POST['gmail'] ?? ''));

        if (!$driverId || !$busId || !$gmail) {
            $error = 'Driver, Bus and Gmail are required.';
        } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid Gmail address.';
        } else {
            // Generate 6-digit OTP and save with 5-minute expiry
            $otp = generateAndSaveOtp($pdo, $driverId, $gmail);

            // Cancel old active assignments for this driver
            $pdo->prepare("UPDATE driver_assignments SET status='cancelled'
                           WHERE driver_id=? AND status='active'")
                ->execute([$driverId]);

            // Create new assignment
            $pdo->prepare("INSERT INTO driver_assignments (driver_id, bus_id, route_id, assigned_by)
                           VALUES (?, ?, ?, ?)")
                ->execute([$driverId, $busId, $routeId, $adminId]);

            // Link bus to driver + route
            $pdo->prepare("UPDATE buses SET driver_id=?, route_id=? WHERE id=?")
                ->execute([$driverId, $routeId, $busId]);

            // Send OTP email via PHP mail()
            $driverRow = $pdo->prepare("SELECT name FROM drivers WHERE id=?");
            $driverRow->execute([$driverId]);
            $driverName = $driverRow->fetchColumn() ?: 'Driver';

            $mailResult = sendOtpEmail($gmail, $driverName, $otp);

            $success = ($mailResult === true)
                ? "OTP sent successfully. Driver <strong>$gmail</strong> can now log in to the portal."
                : "Assignment saved. OTP: <strong>$otp</strong> <span style='color:#d97706'>(Email failed: " . htmlspecialchars($mailResult) . " — share OTP manually)</span>";
        }
    }

    // ── Revoke assignment ─────────────────────────────────────
    if ($action === 'revoke') {
        $driverId = (int)($_POST['driver_id'] ?? 0);
        $pdo->prepare("UPDATE driver_assignments SET status='cancelled' WHERE driver_id=? AND status='active'")->execute([$driverId]);
        $pdo->prepare("UPDATE driver_accounts SET is_online=0, session_token=NULL WHERE driver_id=?")->execute([$driverId]);
        $pdo->prepare("UPDATE driver_invitations SET status='expired' WHERE driver_id=? AND status='pending'")->execute([$driverId]);
        $pdo->prepare("UPDATE buses SET driver_id=NULL WHERE driver_id=?")->execute([$driverId]);
        $success = 'Assignment revoked.';
    }
}

// ── Load data ─────────────────────────────────────────────────
$drivers = $pdo->query("SELECT id, driver_id, name, phone, status FROM drivers WHERE status != 'inactive' ORDER BY name")->fetchAll();
$buses   = $pdo->query("SELECT b.id, b.bus_number, b.model, r.name AS route_name
                         FROM buses b LEFT JOIN routes r ON b.route_id=r.id
                         WHERE b.status != 'maintenance' ORDER BY b.bus_number")->fetchAll();
$routes  = $pdo->query("SELECT id, route_number, name FROM routes WHERE status='active' ORDER BY route_number")->fetchAll();

// Live assignments with location
$assignments = $pdo->query("
    SELECT
        da.id, da.assigned_at, da.status AS assign_status,
        d.id AS driver_id, d.name AS driver_name, d.phone,
        b.bus_number, b.model,
        r.name AS route_name,
        acc.gmail, acc.is_online, acc.last_seen, acc.otp_verified,
        dl.latitude, dl.longitude, dl.speed, dl.updated_at AS loc_updated
    FROM driver_assignments da
    JOIN drivers d   ON da.driver_id = d.id
    JOIN buses b     ON da.bus_id    = b.id
    LEFT JOIN routes r ON da.route_id = r.id
    LEFT JOIN driver_accounts acc ON acc.driver_id = d.id
    LEFT JOIN driver_locations dl ON dl.driver_id  = d.id
    WHERE da.status = 'active'
    ORDER BY da.assigned_at DESC
")->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Driver — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
    .admin-page-content { padding: 18px 20px 24px; }
    .admin-topbar { flex-wrap: nowrap; gap: 8px; padding: 12px 18px; }
    .assign-card {
        background: var(--bg);
        border: 1px solid var(--glass-border);
        border-radius: 18px;
        padding: 1.5rem;
        position: relative; overflow: hidden;
    }
    .assign-card::before {
        content: '';
        position: absolute; top: 0; left: 0; right: 0; height: 3px;
        background: linear-gradient(90deg, #EF4444, #FF6B3D);
    }
    .fc { background: var(--bg-alt); border: 1.5px solid var(--glass-border); border-radius: 10px;
          padding: 10px 14px; font-size: .88rem; color: var(--text); width: 100%; outline: none;
          transition: border-color .2s; font-family: inherit; }
    .fc:focus { border-color: #EF4444; box-shadow: 0 0 0 3px rgba(239,68,68,.1); }
    .fl { font-size: .78rem; font-weight: 600; color: var(--text-muted);
          text-transform: uppercase; letter-spacing: .5px; margin-bottom: 5px; display: block; }
    .status-dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
    .online  { background: #16a34a; box-shadow: 0 0 0 3px rgba(22,163,74,.2); animation: pulse-g 1.5s infinite; }
    .offline { background: #6B7280; }
    @keyframes pulse-g { 0%,100%{box-shadow:0 0 0 3px rgba(22,163,74,.2)} 50%{box-shadow:0 0 0 6px rgba(22,163,74,.05)} }
    .map-mini { height: 320px; border-radius: 12px; border: 1px solid var(--glass-border); }
    </style>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>

<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()">
                <i class="fas fa-bars fa-lg"></i>
            </button>
            <div>
                <h5 style="margin:0;font-weight:700">Assign Driver</h5>
                <small style="color:var(--text-muted)">Link drivers to buses and send portal access</small>
            </div>
        </div>
        <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn-outline-red" style="padding:6px 14px;font-size:.85rem">
            <i class="fas fa-arrow-left"></i> Dashboard
        </a>
    </div>

    <div class="admin-page-content">

        <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show mb-3" style="border-radius:12px;font-size:.88rem">
            <i class="fas fa-check-circle me-2"></i><?= $success ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-3" style="border-radius:12px;font-size:.88rem">
            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="row g-4">

            <!-- ── Left: Assignment Form ── -->
            <div class="col-lg-5">
                <div class="assign-card">
                    <h6 style="font-weight:800;margin-bottom:1.2rem">
                        <i class="fas fa-user-check me-2" style="color:#EF4444"></i>New Assignment
                    </h6>
                    <form method="POST" id="assignForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" id="formAction" value="assign">

                        <div class="mb-3">
                            <label class="fl">Select Driver *</label>
                            <select name="driver_id" class="fc" required>
                                <option value="">— Choose Driver —</option>
                                <?php foreach ($drivers as $d): ?>
                                <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?> (<?= $d['driver_id'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="fl">Driver Gmail *</label>
                            <input type="email" name="gmail" class="fc" required placeholder="driver@gmail.com">
                            <small style="color:var(--text-muted);font-size:.75rem">OTP or invitation link will be sent here</small>
                        </div>

                        <div class="mb-3">
                            <label class="fl">Assign Bus *</label>
                            <select name="bus_id" class="fc" required>
                                <option value="">— Choose Bus —</option>
                                <?php foreach ($buses as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['bus_number']) ?> — <?= htmlspecialchars($b['model']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="fl">Assign Route</label>
                            <select name="route_id" class="fc">
                                <option value="">— No Route —</option>
                                <?php foreach ($routes as $r): ?>
                                <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['route_number']) ?> — <?= htmlspecialchars($r['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="display:flex;flex-direction:column;gap:8px">
                            <button type="button" onclick="submitAs('invite')" class="w-100" style="justify-content:center;padding:12px;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;border:none;border-radius:10px;font-weight:700;font-size:.88rem;cursor:pointer;display:flex;align-items:center;gap:8px">
                                <i class="fas fa-envelope-open-text"></i>Send Invitation Link
                            </button>
                            <button type="button" onclick="submitAs('assign')" class="btn-primary-red w-100" style="justify-content:center;padding:11px">
                                <i class="fas fa-paper-plane me-2"></i>Assign &amp; Send OTP
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Portal Link -->
                <div class="assign-card mt-3" style="padding:1rem 1.2rem">
                    <div style="font-size:.8rem;color:var(--text-muted);margin-bottom:6px;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Driver Portal URL</div>
                    <div style="display:flex;align-items:center;gap:8px">
                        <code style="flex:1;background:var(--bg-alt);padding:8px 12px;border-radius:8px;font-size:.82rem;word-break:break-all;color:var(--primary)">
                            <?= APP_URL ?>/driver/
                        </code>
                        <button onclick="navigator.clipboard.writeText('<?= APP_URL ?>/driver/')" class="btn-outline-red" style="padding:7px 12px;font-size:.8rem;white-space:nowrap">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ── Right: Live Assignments Table + Map ── -->
            <div class="col-lg-7">
                <div class="assign-card mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 style="font-weight:800;margin:0">
                            <i class="fas fa-satellite-dish me-2" style="color:#EF4444"></i>
                            Active Assignments
                            <span style="background:rgba(239,68,68,.1);color:#EF4444;font-size:.72rem;padding:2px 8px;border-radius:20px;margin-left:6px"><?= count($assignments) ?></span>
                        </h6>
                        <button onclick="location.reload()" class="btn-outline-red" style="padding:5px 10px;font-size:.8rem">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                    </div>

                    <?php if (empty($assignments)): ?>
                    <div style="text-align:center;padding:2rem;color:var(--text-muted)">
                        <i class="fas fa-user-slash" style="font-size:2rem;margin-bottom:.5rem;display:block;opacity:.3"></i>
                        No active assignments yet.
                    </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-dark-custom w-100" style="font-size:.83rem">
                            <thead>
                                <tr>
                                    <th>Driver</th>
                                    <th>Bus / Route</th>
                                    <th>Gmail</th>
                                    <th>Status</th>
                                    <th>Last Seen</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="assignTbody">
                            <?php foreach ($assignments as $a): ?>
                            <?php
                                $online   = (bool)$a['is_online'];
                                $verified = (bool)$a['otp_verified'];
                                $lastSeen = $a['last_seen'] ? date('d M, H:i', strtotime($a['last_seen'])) : 'Never';
                                $locTime  = $a['loc_updated'] ? date('H:i:s', strtotime($a['loc_updated'])) : '—';
                            ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700"><?= htmlspecialchars($a['driver_name']) ?></div>
                                    <div style="color:var(--text-muted);font-size:.75rem"><?= htmlspecialchars($a['phone']) ?></div>
                                </td>
                                <td>
                                    <div style="font-weight:600;color:var(--primary)"><?= htmlspecialchars($a['bus_number']) ?></div>
                                    <div style="color:var(--text-muted);font-size:.75rem"><?= htmlspecialchars($a['route_name'] ?? 'No route') ?></div>
                                </td>
                                <td style="font-size:.78rem;color:var(--text-muted)"><?= htmlspecialchars($a['gmail'] ?? '—') ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="status-dot <?= $online ? 'online' : 'offline' ?>"></span>
                                        <span style="font-weight:600;color:<?= $online ? '#16a34a' : '#6B7280' ?>">
                                            <?= $online ? 'Online' : 'Offline' ?>
                                        </span>
                                    </div>
                                    <?php if (!$verified): ?>
                                    <div style="font-size:.72rem;color:#d97706;margin-top:2px"><i class="fas fa-clock"></i> OTP Pending</div>
                                    <?php endif; ?>
                                    <?php if ($a['latitude']): ?>
                                    <div style="font-size:.72rem;color:var(--text-muted);margin-top:2px">
                                        <?= $a['speed'] ?> km/h · <?= $locTime ?>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <td style="color:var(--text-muted);font-size:.78rem"><?= $lastSeen ?></td>
                                <td>
                                    <form method="POST" style="display:inline" onsubmit="return confirm('Revoke this assignment?')">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="revoke">
                                        <input type="hidden" name="driver_id" value="<?= $a['driver_id'] ?>">
                                        <button type="submit" class="btn-outline-red" style="padding:4px 9px;font-size:.75rem;color:var(--primary)">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Mini live map -->
                <?php if (!empty($assignments)): ?>
                <div class="assign-card" style="padding:1rem">
                    <h6 style="font-weight:700;margin-bottom:.8rem;font-size:.88rem">
                        <i class="fas fa-map-marked-alt me-2" style="color:#EF4444"></i>Live Positions
                    </h6>
                    <div id="assignMap" class="map-mini"></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/theme_switcher.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function submitAs(action) {
    document.getElementById('formAction').value = action;
    document.getElementById('assignForm').submit();
}

// Auto-refresh assignments table every 10 seconds
const TRACKING_URL = <?= json_encode(APP_URL . '/admin/ajax/driver_tracking.php') ?>;
let assignMapObj = null;
let assignMarkers = {};

function refreshAssignments() {
    fetch(TRACKING_URL)
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            const tbody = document.getElementById('assignTbody');
            if (!tbody) return;
            tbody.innerHTML = data.drivers.map(d => {
                const online   = d.is_online;
                const dotCls   = online ? 'online' : 'offline';
                const dotColor = online ? '#16a34a' : '#6B7280';
                const lastSeen = d.last_seen || 'Never';
                const locLine  = (d.lat && d.updated_at)
                    ? `<div style="font-size:.72rem;color:var(--text-muted);margin-top:2px">${d.speed} km/h &middot; ${d.updated_at}</div>` : '';
                return `<tr>
                    <td><div style="font-weight:700">${d.driver_name}</div><div style="color:var(--text-muted);font-size:.75rem">${d.phone}</div></td>
                    <td><div style="font-weight:600;color:var(--primary)">${d.bus_number}</div><div style="color:var(--text-muted);font-size:.75rem">${d.route_name}</div></td>
                    <td style="font-size:.78rem;color:var(--text-muted)">${d.gmail}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="status-dot ${dotCls}"></span>
                            <span style="font-weight:600;color:${dotColor}">${online ? 'Online' : 'Offline'}</span>
                        </div>${locLine}
                    </td>
                    <td style="color:var(--text-muted);font-size:.78rem">${lastSeen}</td>
                    <td></td>
                </tr>`;
            }).join('');

            // Update map markers if map is ready
            if (assignMapObj) updateAssignMarkers(data.drivers);
        })
        .catch(() => {});
}

function updateAssignMarkers(drivers) {
    drivers.forEach(d => {
        if (!d.lat || !d.lng) return;
        const pos   = { lat: d.lat, lng: d.lng };
        const color = d.is_online ? '#16a34a' : '#6B7280';
        const svg   = `<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 40 40"><circle cx="20" cy="20" r="18" fill="${color}" stroke="white" stroke-width="2.5"/><text x="20" y="26" text-anchor="middle" fill="white" font-size="16">🚌</text></svg>`;
        const icon  = { url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg), scaledSize: new google.maps.Size(40,40), anchor: new google.maps.Point(20,20) };
        if (assignMarkers[d.driver_id]) {
            assignMarkers[d.driver_id].setPosition(pos);
            assignMarkers[d.driver_id].setIcon(icon);
        } else {
            assignMarkers[d.driver_id] = new google.maps.Marker({ position: pos, map: assignMapObj, title: d.bus_number, icon });
        }
    });
}

setInterval(refreshAssignments, 10000);
</script>

<?php if (!empty($assignments)): ?>
<script>
// Pass PHP assignment data to JS
const assignmentData = <?= json_encode(array_map(fn($a) => [
    'driver_name' => $a['driver_name'],
    'bus_number'  => $a['bus_number'],
    'route_name'  => $a['route_name'] ?? '',
    'gmail'       => $a['gmail'] ?? '',
    'is_online'   => (bool)$a['is_online'],
    'lat'         => $a['latitude']  ? (float)$a['latitude']  : null,
    'lng'         => $a['longitude'] ? (float)$a['longitude'] : null,
    'speed'       => (float)($a['speed'] ?? 0),
], $assignments)) ?>;

function initAssignMap() {
    assignMapObj = new google.maps.Map(document.getElementById('assignMap'), {
        center: { lat: 24.8607, lng: 67.0011 },
        zoom: 12,
        mapTypeControl: false,
        streetViewControl: false,
        styles: []
    });

    let hasLocation = false;
    const bounds = new google.maps.LatLngBounds();

    assignmentData.forEach(a => {
        if (!a.lat || !a.lng) return;
        hasLocation = true;
        const pos = { lat: a.lat, lng: a.lng };
        bounds.extend(pos);

        const color = a.is_online ? '#16a34a' : '#6B7280';
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 40 40">
            <circle cx="20" cy="20" r="18" fill="${color}" stroke="white" stroke-width="2.5"/>
            <text x="20" y="26" text-anchor="middle" fill="white" font-size="16">🚌</text>
        </svg>`;

        const marker = new google.maps.Marker({
            position: pos, map: assignMapObj,
            title: a.bus_number,
            icon: {
                url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg),
                scaledSize: new google.maps.Size(40, 40),
                anchor: new google.maps.Point(20, 20)
            }
        });

        const iw = new google.maps.InfoWindow({
            content: `<div style="font-family:sans-serif;min-width:150px;padding:4px">
                <b style="font-size:.95rem">${a.bus_number}</b>
                <div style="font-size:.78rem;color:#6B7280">${a.driver_name}</div>
                <div style="font-size:.78rem;color:#6B7280">${a.route_name}</div>
                <div style="font-size:.78rem;margin-top:4px">
                    <span style="color:${color};font-weight:700">${a.is_online ? '● Online' : '○ Offline'}</span>
                    ${a.speed ? ` · ${a.speed} km/h` : ''}
                </div>
            </div>`
        });
        marker.addListener('click', () => iw.open(assignMapObj, marker));
    });

    if (hasLocation) assignMapObj.fitBounds(bounds);
}
</script>
<?php if (defined('GOOGLE_MAPS_API_KEY') && GOOGLE_MAPS_API_KEY !== 'YOUR_GOOGLE_MAPS_API_KEY'): ?>
<script>
window.gm_authFailure = function() {
    const map = document.getElementById('assignMap');
    if (map) {
        map.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;background:var(--bg-alt);border-radius:12px;flex-direction:column;gap:8px"><i class="fas fa-exclamation-triangle" style="color:#d97706;font-size:1.5rem"></i><span style="font-size:.82rem;color:var(--text-muted);text-align:center;padding:0 12px">Maps auth failed. Check API key, billing, and Maps JavaScript API activation.</span></div>';
    }
    console.error('[GoogleMaps] gm_authFailure — possible causes: InvalidKeyMapError, BillingNotEnabledMapError, ApiNotActivatedMapError, RefererNotAllowedMapError. Check browser Network tab for the exact error from maps.googleapis.com.');
};
</script>
<script async defer
    src="https://maps.googleapis.com/maps/api/js?key=<?= htmlspecialchars(GOOGLE_MAPS_API_KEY) ?>&callback=initAssignMap">
</script>
<?php else: ?>
<script>
console.warn('[GoogleMaps] GOOGLE_MAPS_API_KEY is not set in config/maps.php. Map disabled.');
</script>
<?php endif; ?>
<?php endif; ?>
</body>
</html>
