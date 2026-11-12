<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

$flash = null;

// ── AJAX: toggle status ──────────────────────────────────────
if (isset($_GET['toggle']) && isset($_GET['status'])) {
    $id     = (int)$_GET['toggle'];
    $status = $_GET['status'] === 'active' ? 'active' : 'inactive';
    $pdo->prepare("UPDATE buses SET status=? WHERE id=?")->execute([$status, $id]);
    flashMessage('success', 'Bus status updated.');
    redirect(APP_URL . '/admin/buses.php');
}

// ── DELETE ───────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    // Remove dependent rows first
    $pdo->prepare("DELETE FROM bus_locations WHERE bus_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM driver_tracking_tokens WHERE bus_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM buses WHERE id=?")->execute([$id]);
    flashMessage('success', 'Bus deleted successfully.');
    redirect(APP_URL . '/admin/buses.php');
}

// ── ADD / EDIT ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action    = $_POST['action'] ?? '';
    $busNumber = sanitize($_POST['bus_number']);
    $busName   = sanitize($_POST['bus_name']);
    $busType   = in_array($_POST['bus_type'], ['AC','Non-AC']) ? $_POST['bus_type'] : 'Non-AC';
    $model     = sanitize($_POST['model']);
    $capacity  = (int)$_POST['capacity'];
    $routeId   = !empty($_POST['route_id'])  ? (int)$_POST['route_id']  : null;
    $driverId  = !empty($_POST['driver_id']) ? (int)$_POST['driver_id'] : null;
    $status    = in_array($_POST['status'], ['active','inactive','on_route','maintenance']) ? $_POST['status'] : 'active';
    $lastMaint = $_POST['last_maintenance'] ?: null;
    $nextMaint = $_POST['next_maintenance'] ?: null;

    if ($action === 'add') {
        // Duplicate bus number check
        $dup = $pdo->prepare("SELECT id FROM buses WHERE bus_number=?");
        $dup->execute([$busNumber]);
        if ($dup->fetch()) {
            flashMessage('danger', "Bus number '{$busNumber}' already exists.");
            redirect(APP_URL . '/admin/buses.php');
        }
        $pdo->prepare("INSERT INTO buses (bus_number,bus_name,bus_type,model,capacity,route_id,driver_id,status,last_maintenance,next_maintenance)
                       VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute([$busNumber,$busName,$busType,$model,$capacity,$routeId,$driverId,$status,$lastMaint,$nextMaint]);
        $busId = (int)$pdo->lastInsertId();

        if ($driverId && $busId) _ensureTrackingToken($pdo, $driverId, $busId);
        if ($busId) {
            $pdo->prepare("INSERT IGNORE INTO bus_locations (bus_id,route_id,latitude,longitude,speed,heading,status)
                           VALUES (?,?,24.8607,67.0011,0,0,'idle')")
                ->execute([$busId, $routeId]);
        }
        flashMessage('success', 'Bus added successfully.');
    } else {
        $id = (int)$_POST['id'];
        // Duplicate bus number check (exclude self)
        $dup = $pdo->prepare("SELECT id FROM buses WHERE bus_number=? AND id!=?");
        $dup->execute([$busNumber, $id]);
        if ($dup->fetch()) {
            flashMessage('danger', "Bus number '{$busNumber}' already exists.");
            redirect(APP_URL . '/admin/buses.php');
        }
        $pdo->prepare("UPDATE buses SET bus_number=?,bus_name=?,bus_type=?,model=?,capacity=?,route_id=?,driver_id=?,status=?,last_maintenance=?,next_maintenance=? WHERE id=?")
            ->execute([$busNumber,$busName,$busType,$model,$capacity,$routeId,$driverId,$status,$lastMaint,$nextMaint,$id]);

        if ($driverId) _ensureTrackingToken($pdo, $driverId, $id);
        $pdo->prepare("UPDATE bus_locations SET route_id=? WHERE bus_id=?")->execute([$routeId, $id]);
        flashMessage('success', 'Bus updated successfully.');
    }
    redirect(APP_URL . '/admin/buses.php');
}

function _ensureTrackingToken(PDO $pdo, int $driverId, int $busId): void {
    $chk = $pdo->prepare("SELECT id FROM driver_tracking_tokens WHERE driver_id=? AND bus_id=? AND status IN ('active','used') AND expires_at>NOW() LIMIT 1");
    $chk->execute([$driverId, $busId]);
    if ($chk->fetch()) return;
    $pdo->prepare("INSERT INTO driver_tracking_tokens (driver_id,bus_id,token,status,expires_at) VALUES (?,?,?,'active',DATE_ADD(NOW(),INTERVAL 30 DAY))")
        ->execute([$driverId, $busId, bin2hex(random_bytes(32))]);
}

// ── Generate tracking token ──────────────────────────────────
if (isset($_GET['gen_token'])) {
    $busId    = (int)$_GET['gen_token'];
    $driverId = (int)($_GET['driver_id'] ?? 0);
    if ($busId && $driverId) {
        _ensureTrackingToken($pdo, $driverId, $busId);
        flashMessage('success', 'Tracking link generated.');
    }
    redirect(APP_URL . '/admin/buses.php');
}

// ── Fetch data ───────────────────────────────────────────────
$search = sanitize($_GET['search'] ?? '');
$where  = $search ? "WHERE b.bus_number LIKE ? OR b.bus_name LIKE ? OR b.model LIKE ?" : "";
$params = $search ? ["%$search%", "%$search%", "%$search%"] : [];

$stmt = $pdo->prepare("
    SELECT b.*, r.name AS route_name, d.name AS driver_name, d.phone AS driver_contact,
           t.token AS tracking_token
    FROM buses b
    LEFT JOIN routes  r ON b.route_id  = r.id
    LEFT JOIN drivers d ON b.driver_id = d.id
    LEFT JOIN driver_tracking_tokens t ON (
        t.driver_id=b.driver_id AND t.bus_id=b.id
        AND t.status IN ('active','used') AND t.expires_at>NOW()
    )
    $where ORDER BY b.id DESC
");
$stmt->execute($params);
$buses = $stmt->fetchAll();

// Stats
$totalBuses    = (int)$pdo->query("SELECT COUNT(*) FROM buses")->fetchColumn();
$activeBuses   = (int)$pdo->query("SELECT COUNT(*) FROM buses WHERE status IN ('active','on_route')")->fetchColumn();
$inactiveBuses = (int)$pdo->query("SELECT COUNT(*) FROM buses WHERE status='inactive'")->fetchColumn();
$maintBuses    = (int)$pdo->query("SELECT COUNT(*) FROM buses WHERE status='maintenance'")->fetchColumn();

$routes  = $pdo->query("SELECT id,name FROM routes WHERE status='active' ORDER BY name")->fetchAll();
$drivers = $pdo->query("SELECT id,name,phone FROM drivers WHERE status IN ('active','off_duty','on_duty') ORDER BY name")->fetchAll();
$flash   = getFlash();
$trackBase = rtrim(APP_URL,'/') . '/driver/track.php?token=';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Bus Management — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
    .stat-card{background:var(--bg);border:1px solid var(--glass-border);border-radius:14px;padding:1rem 1.2rem;display:flex;align-items:center;gap:.8rem;position:relative;overflow:hidden}
    .stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px}
    .stat-card.blue::before{background:linear-gradient(90deg,#2563eb,#60a5fa)}
    .stat-card.green::before{background:linear-gradient(90deg,#16a34a,#22c55e)}
    .stat-card.red::before{background:linear-gradient(90deg,#EF4444,#FF6B3D)}
    .stat-card.yellow::before{background:linear-gradient(90deg,#d97706,#fbbf24)}
    .stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0}
    .stat-icon.blue{background:rgba(37,99,235,.1);color:#2563eb}
    .stat-icon.green{background:rgba(22,163,74,.1);color:#16a34a}
    .stat-icon.red{background:rgba(239,68,68,.1);color:#EF4444}
    .stat-icon.yellow{background:rgba(217,119,6,.1);color:#d97706}
    .stat-val{font-size:1.5rem;font-weight:900;line-height:1;color:var(--text)}
    .stat-lbl{font-size:.75rem;color:var(--text-muted);margin-top:2px}
    .type-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:20px;font-size:.72rem;font-weight:700}
    .type-ac{background:rgba(37,99,235,.1);color:#2563eb;border:1px solid rgba(37,99,235,.2)}
    .type-nonac{background:rgba(107,114,128,.1);color:#6B7280;border:1px solid rgba(107,114,128,.2)}
    </style>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button id="sidebarToggle" class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Bus Management</h5>
        </div>
        <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#busModal" onclick="resetModal()">
            <i class="fas fa-plus"></i> Add Bus
        </button>
    </div>

    <div class="admin-page-content">
        <?php if ($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3">
            <i class="fas fa-<?= $flash['type']==='success'?'check-circle':'exclamation-circle' ?>"></i>
            <?= htmlspecialchars($flash['message']) ?>
        </div>
        <?php endif; ?>

        <!-- Stats Row -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="stat-card blue">
                    <div class="stat-icon blue"><i class="fas fa-bus"></i></div>
                    <div><div class="stat-val"><?= $totalBuses ?></div><div class="stat-lbl">Total Buses</div></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card green">
                    <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                    <div><div class="stat-val"><?= $activeBuses ?></div><div class="stat-lbl">Active / On Route</div></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card red">
                    <div class="stat-icon red"><i class="fas fa-ban"></i></div>
                    <div><div class="stat-val"><?= $inactiveBuses ?></div><div class="stat-lbl">Inactive</div></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card yellow">
                    <div class="stat-icon yellow"><i class="fas fa-tools"></i></div>
                    <div><div class="stat-val"><?= $maintBuses ?></div><div class="stat-lbl">Maintenance</div></div>
                </div>
            </div>
        </div>

        <!-- Search + Table -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 mb-0">
                <input type="text" name="search" class="form-control-dark form-control"
                       placeholder="Search bus number, name or model..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-primary-red"><i class="fas fa-search"></i> Search</button>
                <?php if ($search): ?><a href="buses.php" class="btn-outline-red">Clear</a><?php endif; ?>
            </form>
        </div>

        <div class="glass-card">
            <div class="table-responsive">
                <table id="busTable" class="table-dark-custom w-100">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Bus No.</th>
                            <th>Bus Name</th>
                            <th>Type</th>
                            <th>Model / Seats</th>
                            <th>Route</th>
                            <th>Driver</th>
                            <th>Contact</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($buses as $i => $b): ?>
                        <tr>
                            <td style="color:var(--text-muted);font-size:.8rem"><?= $i+1 ?></td>
                            <td><strong style="color:var(--primary)"><?= htmlspecialchars($b['bus_number']) ?></strong></td>
                            <td style="font-weight:600"><?= htmlspecialchars($b['bus_name'] ?? '—') ?></td>
                            <td>
                                <?php $isAC = ($b['bus_type'] ?? 'Non-AC') === 'AC'; ?>
                                <span class="type-badge <?= $isAC ? 'type-ac' : 'type-nonac' ?>">
                                    <?php if ($isAC): ?><i class="fas fa-snowflake"></i><?php endif; ?>
                                    <?= htmlspecialchars($b['bus_type'] ?? 'Non-AC') ?>
                                </span>
                            </td>
                            <td style="font-size:.85rem">
                                <?= htmlspecialchars($b['model']) ?><br>
                                <span style="color:var(--text-muted);font-size:.75rem"><?= $b['capacity'] ?> seats</span>
                            </td>
                            <td style="font-size:.82rem"><?= htmlspecialchars($b['route_name'] ?? '—') ?></td>
                            <td style="font-size:.82rem"><?= htmlspecialchars($b['driver_name'] ?? '—') ?></td>
                            <td style="font-size:.8rem;color:var(--text-muted)"><?= htmlspecialchars($b['driver_contact'] ?? '—') ?></td>
                            <td>
                                <?php
                                $sc = match($b['status']) {
                                    'active'      => 'badge-active',
                                    'on_route'    => 'badge-active',
                                    'maintenance' => 'badge-danger',
                                    default       => 'badge-inactive'
                                };
                                ?>
                                <span class="<?= $sc ?>"><?= ucfirst(str_replace('_',' ',$b['status'])) ?></span>
                            </td>
                            <td>
                                <div class="d-flex gap-1 flex-wrap">
                                    <!-- Edit -->
                                    <button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem"
                                            onclick='editBus(<?= htmlspecialchars(json_encode($b)) ?>)'
                                            title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <!-- Activate / Deactivate -->
                                    <?php if (in_array($b['status'],['inactive','maintenance'])): ?>
                                    <a href="?toggle=<?= $b['id'] ?>&status=active"
                                       class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;color:#16a34a"
                                       title="Activate" onclick="return confirm('Activate this bus?')">
                                        <i class="fas fa-play-circle"></i>
                                    </a>
                                    <?php else: ?>
                                    <a href="?toggle=<?= $b['id'] ?>&status=inactive"
                                       class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;color:#d97706"
                                       title="Deactivate" onclick="return confirm('Deactivate this bus?')">
                                        <i class="fas fa-pause-circle"></i>
                                    </a>
                                    <?php endif; ?>
                                    <!-- Delete -->
                                    <a href="?delete=<?= $b['id'] ?>"
                                       class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;color:var(--primary)"
                                       title="Delete" onclick="return confirm('Delete bus <?= htmlspecialchars($b['bus_number']) ?>? This cannot be undone.')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <!-- Tracking link -->
                                    <?php if (!empty($b['tracking_token'])): ?>
                                    <button onclick="copyLink('<?= $trackBase . urlencode($b['tracking_token']) ?>')"
                                            class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" title="Copy driver tracking link">
                                        <i class="fas fa-link"></i>
                                    </button>
                                    <?php elseif (!empty($b['driver_id'])): ?>
                                    <a href="?gen_token=<?= $b['id'] ?>&driver_id=<?= $b['driver_id'] ?>"
                                       class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" title="Generate tracking link">
                                        <i class="fas fa-key"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($buses)): ?>
                        <tr><td colspan="10" class="text-center" style="color:var(--text-muted);padding:2rem">No buses found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ── Add / Edit Modal ──────────────────────────────────────── -->
<div class="modal fade modal-dark" id="busModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="busModalTitle">Add Bus</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="busAction" value="add">
                <input type="hidden" name="id"     id="busId">
                <div class="modal-body">
                    <div class="row g-3">
                        <!-- Row 1 -->
                        <div class="col-md-4">
                            <label class="form-label">Bus Number <span style="color:var(--primary)">*</span></label>
                            <input type="text" name="bus_number" id="bNumber" class="form-control-dark form-control"
                                   placeholder="e.g. KRB-032" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bus Name <span style="color:var(--primary)">*</span></label>
                            <input type="text" name="bus_name" id="bName" class="form-control-dark form-control"
                                   placeholder="e.g. Karachi Express" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bus Type <span style="color:var(--primary)">*</span></label>
                            <select name="bus_type" id="bType" class="form-control-dark form-select" required>
                                <option value="AC">AC (Air Conditioned)</option>
                                <option value="Non-AC">Non-AC</option>
                            </select>
                        </div>
                        <!-- Row 2 -->
                        <div class="col-md-5">
                            <label class="form-label">Model <span style="color:var(--primary)">*</span></label>
                            <input type="text" name="model" id="bModel" class="form-control-dark form-control"
                                   placeholder="e.g. Hino Blue Ribbon" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Total Seats <span style="color:var(--primary)">*</span></label>
                            <input type="number" name="capacity" id="bCapacity" class="form-control-dark form-control"
                                   min="10" max="100" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Operating Status</label>
                            <select name="status" id="bStatus" class="form-control-dark form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="on_route">On Route</option>
                                <option value="maintenance">Maintenance</option>
                            </select>
                        </div>
                        <!-- Row 3 -->
                        <div class="col-md-6">
                            <label class="form-label">Assign Route</label>
                            <select name="route_id" id="bRoute" class="form-control-dark form-select">
                                <option value="">— None —</option>
                                <?php foreach ($routes as $r): ?>
                                <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Assign Driver</label>
                            <select name="driver_id" id="bDriver" class="form-control-dark form-select"
                                    onchange="fillDriverContact(this)">
                                <option value="">— None —</option>
                                <?php foreach ($drivers as $d): ?>
                                <option value="<?= $d['id'] ?>" data-phone="<?= htmlspecialchars($d['phone']) ?>">
                                    <?= htmlspecialchars($d['name']) ?> — <?= htmlspecialchars($d['phone']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <!-- Row 4 -->
                        <div class="col-md-6">
                            <label class="form-label">Last Maintenance</label>
                            <input type="date" name="last_maintenance" id="bLastMaint" class="form-control-dark form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Next Maintenance</label>
                            <input type="date" name="next_maintenance" id="bNextMaint" class="form-control-dark form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-primary-red"><i class="fas fa-save"></i> Save Bus</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php require_once '../includes/theme_switcher.php'; ?>
<script>
$(function(){
    $('#busTable').DataTable({
        pageLength: 25,
        order: [[0,'asc']],
        columnDefs: [{ orderable: false, targets: [9] }],
        language: { search: 'Filter:', lengthMenu: 'Show _MENU_ buses' }
    });
});

function resetModal() {
    document.getElementById('busModalTitle').textContent = 'Add Bus';
    document.getElementById('busAction').value = 'add';
    document.getElementById('busId').value     = '';
    document.getElementById('bNumber').value   = '';
    document.getElementById('bName').value     = '';
    document.getElementById('bType').value     = 'AC';
    document.getElementById('bModel').value    = '';
    document.getElementById('bCapacity').value = '';
    document.getElementById('bRoute').value    = '';
    document.getElementById('bDriver').value   = '';
    document.getElementById('bStatus').value   = 'active';
    document.getElementById('bLastMaint').value = '';
    document.getElementById('bNextMaint').value = '';
}

function editBus(b) {
    document.getElementById('busModalTitle').textContent = 'Edit Bus';
    document.getElementById('busAction').value   = 'edit';
    document.getElementById('busId').value       = b.id;
    document.getElementById('bNumber').value     = b.bus_number;
    document.getElementById('bName').value       = b.bus_name   || '';
    document.getElementById('bType').value       = b.bus_type   || 'Non-AC';
    document.getElementById('bModel').value      = b.model;
    document.getElementById('bCapacity').value   = b.capacity;
    document.getElementById('bRoute').value      = b.route_id   || '';
    document.getElementById('bDriver').value     = b.driver_id  || '';
    document.getElementById('bStatus').value     = b.status;
    document.getElementById('bLastMaint').value  = b.last_maintenance || '';
    document.getElementById('bNextMaint').value  = b.next_maintenance || '';
    new bootstrap.Modal(document.getElementById('busModal')).show();
}

function fillDriverContact(sel) {
    // Driver contact is shown in the dropdown option text — no extra field needed
}

function copyLink(url) {
    navigator.clipboard.writeText(url)
        .then(() => alert('Tracking link copied to clipboard!'))
        .catch(() => prompt('Copy this link:', url));
}
</script>
</body>
</html>
