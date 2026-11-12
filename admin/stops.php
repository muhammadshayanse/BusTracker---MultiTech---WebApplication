<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// ── Handle POST (add / edit) ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $data = [
        sanitize($_POST['name']),
        strtoupper(sanitize($_POST['code'])),
        sanitize($_POST['city']),
        sanitize($_POST['address'] ?? ''),
        $_POST['latitude']  !== '' ? (float)$_POST['latitude']  : null,
        $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null,
        sanitize($_POST['status']),
    ];

    if ($action === 'add') {
        try {
            $pdo->prepare("INSERT INTO stations (name,code,city,address,latitude,longitude,status) VALUES (?,?,?,?,?,?,?)")
                ->execute($data);
            flashMessage('success', 'Stop added successfully.');
        } catch (PDOException $e) {
            flashMessage('danger', 'Error: ' . ($e->getCode() === '23000' ? 'Station code already exists.' : $e->getMessage()));
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['id'];
        try {
            $pdo->prepare("UPDATE stations SET name=?,code=?,city=?,address=?,latitude=?,longitude=?,status=? WHERE id=?")
                ->execute(array_merge($data, [$id]));
            flashMessage('success', 'Stop updated successfully.');
        } catch (PDOException $e) {
            flashMessage('danger', 'Error: ' . ($e->getCode() === '23000' ? 'Station code already exists.' : $e->getMessage()));
        }
    }
    redirect(APP_URL . '/admin/stops.php');
}

// ── Handle delete ─────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    // Check if used as from/to in routes
    $used = $pdo->prepare("SELECT COUNT(*) FROM routes WHERE from_station_id=? OR to_station_id=?");
    $used->execute([$id, $id]);
    if ($used->fetchColumn() > 0) {
        flashMessage('danger', 'Cannot delete: this stop is used in one or more routes.');
    } else {
        $pdo->prepare("DELETE FROM stations WHERE id=?")->execute([$id]);
        flashMessage('success', 'Stop deleted.');
    }
    redirect(APP_URL . '/admin/stops.php');
}

// ── Stats ─────────────────────────────────────────────────────
function dbQ($pdo, $sql) {
    try { return (int)$pdo->query($sql)->fetchColumn(); } catch(Exception $e) { return 0; }
}
$totalStops  = dbQ($pdo, "SELECT COUNT(*) FROM stations");
$activeStops = dbQ($pdo, "SELECT COUNT(*) FROM stations WHERE status='active'");
$inactiveStops = dbQ($pdo, "SELECT COUNT(*) FROM stations WHERE status='inactive'");
$stopsWithGPS  = dbQ($pdo, "SELECT COUNT(*) FROM stations WHERE latitude IS NOT NULL AND longitude IS NOT NULL");

// ── Fetch with search ─────────────────────────────────────────
$search = sanitize($_GET['search'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

$where  = "WHERE 1=1";
$params = [];
if ($search) {
    $where  .= " AND (name LIKE ? OR code LIKE ? OR city LIKE ?)";
    $params  = array_merge($params, ["%$search%", "%$search%", "%$search%"]);
}
if ($status) {
    $where  .= " AND status=?";
    $params[] = $status;
}

$totalRows = $pdo->prepare("SELECT COUNT(*) FROM stations $where");
$totalRows->execute($params);
$totalRows = $totalRows->fetchColumn();
$pages = max(1, ceil($totalRows / $limit));

$stops = $pdo->prepare("SELECT * FROM stations $where ORDER BY name ASC LIMIT $limit OFFSET $offset");
$stops->execute($params);
$stops = $stops->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stops — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>

<div class="admin-content">

    <!-- Topbar -->
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()">
                <i class="fas fa-bars fa-lg"></i>
            </button>
            <div>
                <h5 style="margin:0;font-weight:700">Stop Management</h5>
                <small style="color:var(--text-muted)">Manage bus stations &amp; stops</small>
            </div>
        </div>
        <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#stopModal" onclick="resetForm()">
            <i class="fas fa-plus"></i> Add Stop
        </button>
    </div>

    <div class="admin-page-content">

        <?php if ($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3">
            <i class="fas fa-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= htmlspecialchars($flash['message']) ?>
        </div>
        <?php endif; ?>

        <!-- ── Stats Cards ── -->
        <div class="row g-3 mb-4">
            <?php
            $statCards = [
                ['Total Stops',    $totalStops,    'fa-map-marker-alt', 'rgba(239,68,68,.1)',   '#EF4444'],
                ['Active',         $activeStops,   'fa-check-circle',   'rgba(22,163,74,.1)',   '#16a34a'],
                ['Inactive',       $inactiveStops, 'fa-times-circle',   'rgba(107,114,128,.1)', '#6B7280'],
                ['GPS Enabled',    $stopsWithGPS,  'fa-satellite-dish', 'rgba(37,99,235,.1)',   '#2563eb'],
            ];
            foreach ($statCards as [$label, $val, $icon, $bg, $fg]):
            ?>
            <div class="col-6 col-md-3">
                <div class="glass-card d-flex align-items-center gap-3 p-3" style="cursor:default">
                    <div style="width:46px;height:46px;border-radius:11px;background:<?= $bg ?>;display:flex;align-items:center;justify-content:center;color:<?= $fg ?>;font-size:1.1rem;flex-shrink:0">
                        <i class="fas <?= $icon ?>"></i>
                    </div>
                    <div>
                        <div style="font-size:1.5rem;font-weight:900;color:var(--text);line-height:1"><?= number_format($val) ?></div>
                        <div style="font-size:.75rem;color:var(--text-muted);margin-top:2px"><?= $label ?></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── Filters ── -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
                <div style="flex:1;min-width:200px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">SEARCH</label>
                    <input type="text" name="search" class="form-control-dark form-control"
                           placeholder="Name, code, city..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div style="min-width:140px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">STATUS</label>
                    <select name="status" class="form-control-dark form-select">
                        <option value="">All Status</option>
                        <option value="active"   <?= $status === 'active'   ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <button type="submit" class="btn-primary-red"><i class="fas fa-search"></i> Search</button>
                <?php if ($search || $status): ?>
                <a href="stops.php" class="btn-outline-red">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- ── Table ── -->
        <div class="glass-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="font-size:.85rem;color:var(--text-muted)"><?= $totalRows ?> stops found</span>
                <span style="font-size:.8rem;color:var(--text-muted)">Page <?= $page ?> of <?= $pages ?></span>
            </div>

            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr>
                            <th>Stop Name</th>
                            <th>Code</th>
                            <th>City</th>
                            <th>Address</th>
                            <th>GPS</th>
                            <th>Routes</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stops as $s):
                            $routeCount = (int)$pdo->prepare("SELECT COUNT(*) FROM routes WHERE from_station_id=? OR to_station_id=?")->execute([$s['id'],$s['id']]) ? $pdo->prepare("SELECT COUNT(*) FROM routes WHERE from_station_id=? OR to_station_id=?")->execute([$s['id'],$s['id']]) : 0;
                            // Simpler route count
                            try {
                                $rc = $pdo->prepare("SELECT COUNT(*) FROM routes WHERE from_station_id=? OR to_station_id=?");
                                $rc->execute([$s['id'], $s['id']]);
                                $routeCount = (int)$rc->fetchColumn();
                            } catch(Exception $e) { $routeCount = 0; }
                            $hasGPS = $s['latitude'] && $s['longitude'];
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:600;color:var(--text)"><?= htmlspecialchars($s['name']) ?></div>
                            </td>
                            <td>
                                <span class="route-badge"><?= htmlspecialchars($s['code']) ?></span>
                            </td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($s['city']) ?></td>
                            <td style="font-size:.82rem;color:var(--text-muted);max-width:180px">
                                <?= htmlspecialchars($s['address'] ?: '—') ?>
                            </td>
                            <td>
                                <?php if ($hasGPS): ?>
                                <span style="color:#16a34a;font-size:.82rem;font-weight:600">
                                    <i class="fas fa-satellite-dish me-1"></i>
                                    <?= round($s['latitude'], 4) ?>, <?= round($s['longitude'], 4) ?>
                                </span>
                                <?php else: ?>
                                <span style="color:var(--text-muted);font-size:.8rem">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($routeCount > 0): ?>
                                <span class="badge-active"><?= $routeCount ?> route<?= $routeCount > 1 ? 's' : '' ?></span>
                                <?php else: ?>
                                <span style="color:var(--text-muted);font-size:.8rem">None</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="<?= $s['status'] === 'active' ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= ucfirst($s['status']) ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn-outline-red" style="padding:5px 10px;font-size:.8rem"
                                        onclick="editStop(<?= htmlspecialchars(json_encode($s)) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?delete=<?= $s['id'] ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>"
                                   class="btn-outline-red"
                                   style="padding:5px 10px;font-size:.8rem;margin-left:4px"
                                   onclick="return confirm('Delete stop \'<?= htmlspecialchars(addslashes($s['name'])) ?>\'?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <?php if (empty($stops)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center;padding:3rem;color:var(--text-muted)">
                                <i class="fas fa-map-marker-alt" style="font-size:2rem;opacity:.3;display:block;margin-bottom:.6rem"></i>
                                No stops found<?= $search ? ' for "'.htmlspecialchars($search).'"' : '' ?>.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($pages > 1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4 flex-wrap">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>"
                   style="width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;
                          background:<?= $i === $page ? 'var(--primary)' : 'var(--bg)' ?>;
                          color:<?= $i === $page ? '#fff' : 'var(--text-muted)' ?>;
                          border:1.5px solid <?= $i === $page ? 'var(--primary)' : 'var(--glass-border)' ?>;
                          text-decoration:none;font-size:.82rem;font-weight:600">
                    <?= $i ?>
                </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>

    </div><!-- /admin-page-content -->
</div><!-- /admin-content -->

<!-- ── Add / Edit Modal ── -->
<div class="modal fade modal-dark" id="stopModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="stopModalTitle">Add Stop</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="stopForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="stopAction" value="add">
                <input type="hidden" name="id"     id="stopId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Stop Name *</label>
                            <input type="text" name="name" id="sName" class="form-control-dark form-control"
                                   required placeholder="e.g. Saddar Bus Stop">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Code * <small style="color:var(--text-muted)">(unique, max 10)</small></label>
                            <input type="text" name="code" id="sCode" class="form-control-dark form-control"
                                   required maxlength="10" placeholder="e.g. SBS"
                                   style="text-transform:uppercase">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">City *</label>
                            <input type="text" name="city" id="sCity" class="form-control-dark form-control"
                                   required placeholder="e.g. Karachi">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" id="sStatus" class="form-control-dark form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" id="sAddress" class="form-control-dark form-control"
                                   placeholder="Full address">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Latitude <small style="color:var(--text-muted)">(GPS)</small></label>
                            <input type="number" name="latitude" id="sLat" class="form-control-dark form-control"
                                   step="0.000001" placeholder="e.g. 24.8607">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Longitude <small style="color:var(--text-muted)">(GPS)</small></label>
                            <input type="number" name="longitude" id="sLng" class="form-control-dark form-control"
                                   step="0.000001" placeholder="e.g. 67.0011">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-primary-red"><i class="fas fa-save"></i> Save Stop</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function resetForm() {
    document.getElementById('stopModalTitle').textContent = 'Add Stop';
    document.getElementById('stopAction').value = 'add';
    document.getElementById('stopForm').reset();
    document.getElementById('stopId').value = '';
}

function editStop(s) {
    document.getElementById('stopModalTitle').textContent = 'Edit Stop';
    document.getElementById('stopAction').value = 'edit';
    document.getElementById('stopId').value     = s.id;
    document.getElementById('sName').value      = s.name;
    document.getElementById('sCode').value      = s.code;
    document.getElementById('sCity').value      = s.city;
    document.getElementById('sAddress').value   = s.address || '';
    document.getElementById('sLat').value       = s.latitude  || '';
    document.getElementById('sLng').value       = s.longitude || '';
    document.getElementById('sStatus').value    = s.status;
    new bootstrap.Modal(document.getElementById('stopModal')).show();
}

// Auto-uppercase code field
document.getElementById('sCode').addEventListener('input', function() {
    this.value = this.value.toUpperCase();
});
</script>
</body>
</html>
