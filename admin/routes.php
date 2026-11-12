<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
require_once '../includes/schedule.php';
requireAdmin();

if (!function_exists('parseDepartureTimeInput')) {
    function parseDepartureTimeInput($input): array {
        if (is_array($input)) {
            $values = $input;
        } else {
            $values = preg_split('/[\r\n,]+/', trim((string)$input)) ?: [];
        }

        $result = [];
        foreach ($values as $value) {
            $normalized = normalizeDepartureTime($value);
            if ($normalized) {
                $result[] = $normalized;
            }
        }

        return array_values(array_unique($result));
    }
}

ensureRouteDepartureTable($pdo);

// Handle POST (add / edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $departureInput = trim($_POST['departure_times'] ?? '');
    $departureTimes = parseDepartureTimeInput($departureInput);
    $data = [
        sanitize($_POST['route_number']),
        sanitize($_POST['name']),
        (int)$_POST['from_station_id'],
        (int)$_POST['to_station_id'],
        (float)$_POST['distance_km'],
        (int)$_POST['duration_minutes'],
        (float)$_POST['base_fare'],
        sanitize($_POST['status']),
    ];

    if ($action === 'add') {
        $stmt = $pdo->prepare("INSERT INTO routes (route_number,name,from_station_id,to_station_id,distance_km,duration_minutes,base_fare,status) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute($data);
        $routeId = (int)$pdo->lastInsertId();
        setRouteDepartureTimes($pdo, $routeId, $departureTimes);
        flashMessage('success', 'Route added successfully.');
    } elseif ($action === 'edit') {
        $id = (int)$_POST['id'];
        $pdo->prepare("UPDATE routes SET route_number=?,name=?,from_station_id=?,to_station_id=?,distance_km=?,duration_minutes=?,base_fare=?,status=? WHERE id=?")
            ->execute(array_merge($data, [$id]));
        setRouteDepartureTimes($pdo, $id, $departureTimes);
        flashMessage('success', 'Route updated successfully.');
    }
    redirect(APP_URL . '/admin/routes.php');
}

// Handle delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    // Prevent delete if buses are assigned
    $busCount = $pdo->prepare("SELECT COUNT(*) FROM buses WHERE route_id = ?");
    $busCount->execute([$id]);
    if ($busCount->fetchColumn() > 0) {
        flashMessage('danger', 'Cannot delete: buses are assigned to this route.');
    } else {
        $pdo->prepare("DELETE FROM routes WHERE id=?")->execute([$id]);
        flashMessage('success', 'Route deleted.');
    }
    redirect(APP_URL . '/admin/routes.php');
}

$search  = sanitize($_GET['search'] ?? '');
$where   = $search ? "WHERE r.name LIKE ? OR r.route_number LIKE ?" : "";
$params  = $search ? ["%$search%", "%$search%"] : [];

$routes = $pdo->prepare("
    SELECT r.*, s1.name AS from_name, s2.name AS to_name,
           GROUP_CONCAT(rd.departure_time ORDER BY rd.departure_time SEPARATOR ', ') AS departure_times
    FROM routes r
    JOIN stations s1 ON r.from_station_id = s1.id
    JOIN stations s2 ON r.to_station_id   = s2.id
    LEFT JOIN route_departures rd ON rd.route_id = r.id AND rd.is_active = 1
    $where
    GROUP BY r.id
    ORDER BY r.id DESC
");
$routes->execute($params);
$routes = $routes->fetchAll();

$stations = $pdo->query("SELECT id, name FROM stations WHERE status='active' ORDER BY name")->fetchAll();
$flash    = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Routes - <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button id="sidebarToggle" class="btn p-0 d-lg-none" style="color:var(--text)"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Route Management</h5>
        </div>
        <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#routeModal">
            <i class="fas fa-plus"></i> Add Route
        </button>
    </div>
    <div class="admin-page-content">
        <?php if ($flash): ?>
            <div class="alert-custom alert-<?= $flash['type'] ?> mb-3">
                <i class="fas fa-info-circle"></i> <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2">
                <input type="text" name="search" class="form-control-dark form-control"
                       placeholder="Search route name or number..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-primary-red"><i class="fas fa-search"></i> Search</button>
                <?php if ($search): ?><a href="routes.php" class="btn-outline-red">Clear</a><?php endif; ?>
            </form>
        </div>

        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>No.</th><th>Name</th><th>From</th><th>To</th><th>Distance</th><th>Duration</th><th>Fare</th><th>Departures</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($routes as $r): ?>
                        <tr>
                            <td><span class="route-badge"><?= htmlspecialchars($r['route_number']) ?></span></td>
                            <td style="font-weight:600"><?= htmlspecialchars($r['name']) ?></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($r['from_name']) ?></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($r['to_name']) ?></td>
                            <td><?= $r['distance_km'] ?> km</td>
                            <td><?= $r['duration_minutes'] ?> min</td>
                            <td style="color:var(--primary);font-weight:600">₨<?= number_format($r['base_fare']) ?></td>
                            <td style="font-size:.8rem;color:var(--text-muted)"> <?= htmlspecialchars($r['departure_times'] ?: '07:00, 08:00, 09:00, 10:00, 11:00, 12:00, 13:00, 14:00, 15:00, 16:00, 17:00, 18:00, 19:00, 20:00, 21:00, 22:00') ?> </td>
                            <td>
                                <span class="<?= $r['status'] === 'active' ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= ucfirst($r['status']) ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn-outline-red" style="padding:5px 10px;font-size:.8rem"
                                        onclick="editRoute(<?= htmlspecialchars(json_encode($r)) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?delete=<?= $r['id'] ?>" class="btn-outline-red"
                                   style="padding:5px 10px;font-size:.8rem;margin-left:4px"
                                   onclick="return confirm('Delete this route?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($routes)): ?>
                        <tr><td colspan="10" class="text-center" style="color:var(--text-muted);padding:2rem">No routes found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade modal-dark" id="routeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="routeModalTitle">Add Route</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="routeAction" value="add">
                <input type="hidden" name="id"     id="routeId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Route Number *</label>
                            <input type="text" name="route_number" id="rNumber" class="form-control-dark form-control" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Route Name *</label>
                            <input type="text" name="name" id="rName" class="form-control-dark form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">From Station *</label>
                            <select name="from_station_id" id="rFrom" class="form-control-dark form-select" required>
                                <option value="">— Select Station —</option>
                                <?php foreach ($stations as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">To Station *</label>
                            <select name="to_station_id" id="rTo" class="form-control-dark form-select" required>
                                <option value="">— Select Station —</option>
                                <?php foreach ($stations as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Distance (km) *</label>
                            <input type="number" name="distance_km" id="rDist" class="form-control-dark form-control" step="0.1" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Duration (minutes) *</label>
                            <input type="number" name="duration_minutes" id="rDur" class="form-control-dark form-control" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Base Fare (PKR) *</label>
                            <input type="number" name="base_fare" id="rFare" class="form-control-dark form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select name="status" id="rStatus" class="form-control-dark form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Departure Times</label>
                            <textarea name="departure_times" id="rSchedule" class="form-control-dark form-control" rows="3"
                                      placeholder="07:00, 08:00, 09:00, 10:00, 11:00, 12:00, 13:00, 14:00, 15:00, 16:00, 17:00, 18:00, 19:00, 20:00, 21:00, 22:00"></textarea>
                            <small style="color:var(--text-muted)">Use comma or newline separated times like 07:00, 08:00, 09:00.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-primary-red"><i class="fas fa-save"></i> Save Route</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php require_once '../includes/theme_switcher.php'; ?>
<script>
function editRoute(r) {
    document.getElementById('routeModalTitle').textContent = 'Edit Route';
    document.getElementById('routeAction').value  = 'edit';
    document.getElementById('routeId').value      = r.id;
    document.getElementById('rNumber').value      = r.route_number;
    document.getElementById('rName').value        = r.name;
    document.getElementById('rFrom').value        = r.from_station_id;
    document.getElementById('rTo').value          = r.to_station_id;
    document.getElementById('rDist').value        = r.distance_km;
    document.getElementById('rDur').value         = r.duration_minutes;
    document.getElementById('rFare').value        = r.base_fare;
    document.getElementById('rStatus').value      = r.status;
    document.getElementById('rSchedule').value    = r.departure_times || '07:00:00, 08:00:00, 09:00:00, 10:00:00, 11:00:00, 12:00:00, 13:00:00, 14:00:00, 15:00:00, 16:00:00, 17:00:00, 18:00:00, 19:00:00, 20:00:00, 21:00:00, 22:00:00';
    new bootstrap.Modal(document.getElementById('routeModal')).show();
}
</script>
</body>
</html>
