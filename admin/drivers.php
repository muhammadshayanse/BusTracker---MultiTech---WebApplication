<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $data = [
            sanitize($_POST['name']),
            sanitize($_POST['phone']),
            sanitize($_POST['cnic']),
            sanitize($_POST['license_no']),
            sanitize($_POST['license_expiry']),
            (int)$_POST['experience_years'],
            sanitize($_POST['address'] ?? ''),
            sanitize($_POST['status']),
        ];

        // Handle photo upload
        $avatar = $_POST['existing_avatar'] ?? null;
        if (!empty($_FILES['avatar']['name'])) {
            $ext  = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) && $_FILES['avatar']['size'] < 2097152) {
                $filename = 'drv_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['avatar']['tmp_name'], UPLOAD_PATH . 'drivers/' . $filename);
                $avatar = $filename;
            }
        }

        if ($action === 'add') {
            // Generate unique driver ID safely
            $driverId = 'DRV-' . str_pad(
                $pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM drivers")->fetchColumn(),
                3, '0', STR_PAD_LEFT
            );
            // Columns: driver_id, name, phone, cnic, license_no, license_expiry, experience_years, address, avatar, status
            $pdo->prepare("INSERT INTO drivers (driver_id,name,phone,cnic,license_no,license_expiry,experience_years,address,avatar,status) VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute([$driverId, $data[0], $data[1], $data[2], $data[3], $data[4], $data[5], $data[6], $avatar, $data[7]]);
            flashMessage('success', 'Driver added successfully.');
        } else {
            $id = (int)$_POST['id'];
            // SET: name, phone, cnic, license_no, license_expiry, experience_years, address, avatar, status
            $pdo->prepare("UPDATE drivers SET name=?,phone=?,cnic=?,license_no=?,license_expiry=?,experience_years=?,address=?,avatar=?,status=? WHERE id=?")
                ->execute([$data[0], $data[1], $data[2], $data[3], $data[4], $data[5], $data[6], $avatar, $data[7], $id]);
            flashMessage('success', 'Driver updated successfully.');
        }
        redirect(APP_URL . '/admin/drivers.php');
    }
}

if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM drivers WHERE id=?")->execute([(int)$_GET['delete']]);
    flashMessage('success', 'Driver deleted.');
    redirect(APP_URL . '/admin/drivers.php');
}

// Pagination & Search
$search = sanitize($_GET['search'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 10;
$offset = ($page - 1) * $limit;

$where = $search ? "WHERE name LIKE ? OR phone LIKE ? OR cnic LIKE ? OR driver_id LIKE ?" : "";
$params = $search ? ["%$search%", "%$search%", "%$search%", "%$search%"] : [];

$total   = $pdo->prepare("SELECT COUNT(*) FROM drivers $where");
$total->execute($params);
$total   = $total->fetchColumn();
$pages   = ceil($total / $limit);

$drivers = $pdo->prepare("SELECT * FROM drivers $where ORDER BY id DESC LIMIT $limit OFFSET $offset");
$drivers->execute($params);
$drivers = $drivers->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Drivers - <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">Driver Management</h5>
        </div>
        <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#driverModal">
            <i class="fas fa-plus"></i> Add Driver
        </button>
    </div>
    <div class="admin-page-content">
        <?php if ($flash): ?>
            <div class="alert-custom alert-<?= $flash['type'] ?> mb-3">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <!-- Search -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2">
                <input type="text" name="search" class="form-control-dark form-control"
                       placeholder="Search by name, phone, CNIC..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-primary-red" style="white-space:nowrap">
                    <i class="fas fa-search"></i> Search
                </button>
                <?php if ($search): ?>
                    <a href="drivers.php" class="btn-outline-red" style="white-space:nowrap">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Table -->
        <div class="glass-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="color:var(--text-muted);font-size:.9rem"><?= $total ?> drivers found</span>
            </div>
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr>
                            <th>Driver</th><th>Phone</th><th>CNIC</th>
                            <th>License</th><th>Expiry</th><th>Exp.</th>
                            <th>Status</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($drivers as $d): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($d['avatar']): ?>
                                        <img src="<?= UPLOAD_URL ?>drivers/<?= $d['avatar'] ?>"
                                             style="width:36px;height:36px;border-radius:50%;object-fit:cover">
                                    <?php else: ?>
                                        <div style="width:36px;height:36px;border-radius:50%;background:var(--primary);
                                                    display:flex;align-items:center;justify-content:center;font-weight:700">
                                            <?= strtoupper($d['name'][0]) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div>
                                        <div style="font-weight:600"><?= htmlspecialchars($d['name']) ?></div>
                                        <div style="color:var(--text-muted);font-size:.8rem"><?= $d['driver_id'] ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($d['phone']) ?></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($d['cnic']) ?></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($d['license_no']) ?></td>
                            <td style="font-size:.85rem;color:<?= strtotime($d['license_expiry']) < time() ? 'var(--primary)' : 'var(--text-muted)' ?>">
                                <?= date('d M Y', strtotime($d['license_expiry'])) ?>
                            </td>
                            <td><?= $d['experience_years'] ?> yrs</td>
                            <td>
                                <?php
                                $cls = match($d['status']) {
                                    'active'   => 'badge-active',
                                    'on_duty'  => 'badge-pending',
                                    default    => 'badge-inactive'
                                };
                                ?>
                                <span class="<?= $cls ?>"><?= ucfirst(str_replace('_',' ',$d['status'])) ?></span>
                            </td>
                            <td>
                                <button class="btn-outline-red" style="padding:5px 10px;font-size:.8rem"
                                        onclick="editDriver(<?= htmlspecialchars(json_encode($d)) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn-outline-red" style="padding:5px 10px;font-size:.8rem;margin-left:4px;color:#16a34a;border-color:#16a34a"
                                        onclick="sendTrackingLink(<?= $d['id'] ?>, '<?= htmlspecialchars($d['name']) ?>')"
                                        title="Send Live Tracking Link">
                                    <i class="fas fa-location-arrow"></i>
                                </button>
                                <a href="?delete=<?= $d['id'] ?>" class="btn-outline-red"
                                   style="padding:5px 10px;font-size:.8rem;margin-left:4px;color:var(--primary)"
                                   onclick="return confirm('Delete this driver?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($drivers)): ?>
                        <tr><td colspan="8" class="text-center" style="color:var(--text-muted);padding:2rem">No drivers found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($pages > 1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>"
                       style="width:36px;height:36px;border-radius:8px;display:flex;align-items:center;justify-content:center;
                              background:<?= $i === $page ? 'var(--primary)' : 'var(--dark-3)' ?>;
                              color:var(--text);text-decoration:none;font-size:.85rem">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade modal-dark" id="driverModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add Driver</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="driverId">
                <input type="hidden" name="existing_avatar" id="existingAvatar">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" name="name" id="dName" class="form-control-dark form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone *</label>
                            <input type="text" name="phone" id="dPhone" class="form-control-dark form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">CNIC *</label>
                            <input type="text" name="cnic" id="dCnic" class="form-control-dark form-control" placeholder="XXXXX-XXXXXXX-X" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">License No *</label>
                            <input type="text" name="license_no" id="dLicense" class="form-control-dark form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">License Expiry *</label>
                            <input type="date" name="license_expiry" id="dExpiry" class="form-control-dark form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Experience (Years)</label>
                            <input type="number" name="experience_years" id="dExp" class="form-control-dark form-control" min="0" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" id="dStatus" class="form-control-dark form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="on_duty">On Duty</option>
                                <option value="off_duty">Off Duty</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Photo</label>
                            <input type="file" name="avatar" class="form-control-dark form-control" accept="image/*">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" id="dAddress" class="form-control-dark form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-primary-red"><i class="fas fa-save"></i> Save Driver</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Tracking Link Modal -->
<div class="modal fade modal-dark" id="trackingLinkModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-location-arrow me-2" style="color:#16a34a"></i>
                    Send Live Tracking Link
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="tlDriverId">
                <p style="color:var(--text-muted);font-size:.88rem;margin-bottom:1rem">
                    Generate a secure tracking link for <strong id="tlDriverName" style="color:var(--text)"></strong>.
                    The driver opens this link on their phone and shares GPS location.
                </p>
                <div class="mb-3">
                    <label class="form-label" style="font-size:.82rem">Link Expiry</label>
                    <select id="tlHours" class="form-control-dark form-select">
                        <option value="4">4 hours</option>
                        <option value="8" selected>8 hours</option>
                        <option value="12">12 hours</option>
                        <option value="24">24 hours</option>
                    </select>
                </div>
                <button id="tlGenBtn" class="btn-primary-red w-100" style="justify-content:center;padding:11px" onclick="generateTrackingLink()">
                    <i class="fas fa-link me-1"></i>Generate Link
                </button>

                <div id="tlError" style="display:none;margin-top:.8rem"
                     class="alert alert-danger" style="border-radius:10px;font-size:.84rem"></div>

                <!-- Result -->
                <div id="tlResult" style="display:none;margin-top:1rem">
                    <div style="font-size:.75rem;color:var(--text-muted);margin-bottom:.4rem" id="tlBusInfo"></div>
                    <div style="display:flex;gap:6px;margin-bottom:.5rem">
                        <input type="text" id="tlUrl" class="form-control-dark form-control"
                               style="font-size:.78rem;font-family:monospace" readonly>
                        <button id="tlCopyBtn" class="btn-outline-red" style="padding:6px 12px;flex-shrink:0"
                                onclick="copyTrackUrl()" title="Copy link">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                    <div style="font-size:.75rem;color:var(--text-muted);margin-bottom:.8rem" id="tlExpiry"></div>
                    <a id="tlWaBtn" href="#" target="_blank" rel="noopener"
                       class="btn-primary-red w-100" style="justify-content:center;padding:11px;text-decoration:none;display:flex;align-items:center;gap:8px;background:linear-gradient(135deg,#25D366,#128C7E)">
                        <i class="fab fa-whatsapp" style="font-size:1.1rem"></i> Open WhatsApp &amp; Send
                    </a>
                    <div style="font-size:.72rem;color:var(--text-muted);margin-top:.5rem;text-align:center">
                        Opens WhatsApp with pre-filled message. Driver just hits Send.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php require_once '../includes/theme_switcher.php'; ?>
<script>
function editDriver(d) {
    document.getElementById('modalTitle').textContent = 'Edit Driver';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('driverId').value   = d.id;
    document.getElementById('dName').value      = d.name;
    document.getElementById('dPhone').value     = d.phone;
    document.getElementById('dCnic').value      = d.cnic;
    document.getElementById('dLicense').value   = d.license_no;
    document.getElementById('dExpiry').value    = d.license_expiry;
    document.getElementById('dExp').value       = d.experience_years;
    document.getElementById('dAddress').value   = d.address || '';
    document.getElementById('dStatus').value    = d.status;
    document.getElementById('existingAvatar').value = d.avatar || '';
    new bootstrap.Modal(document.getElementById('driverModal')).show();
}

function sendTrackingLink(driverId, driverName) {
    document.getElementById('tlDriverId').value = driverId;
    document.getElementById('tlDriverName').textContent = driverName;
    document.getElementById('tlResult').style.display = 'none';
    document.getElementById('tlError').style.display  = 'none';
    new bootstrap.Modal(document.getElementById('trackingLinkModal')).show();
}

function generateTrackingLink() {
    const driverId = document.getElementById('tlDriverId').value;
    const hours    = document.getElementById('tlHours').value;
    const btn      = document.getElementById('tlGenBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Generating...';

    fetch('<?= APP_URL ?>/admin/ajax/send_tracking_link.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `driver_id=${driverId}&hours=${hours}`,
    })
    .then(r => r.json())
    .then(d => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-link me-1"></i>Generate Link';
        if (!d.success) {
            document.getElementById('tlError').style.display = 'block';
            document.getElementById('tlError').textContent = d.error || 'Failed.';
            return;
        }
        document.getElementById('tlResult').style.display = 'block';
        document.getElementById('tlUrl').value = d.track_url;
        document.getElementById('tlExpiry').textContent = 'Expires: ' + d.expires_at;
        document.getElementById('tlWaBtn').href = d.wa_url;
        document.getElementById('tlBusInfo').textContent = 'Bus: ' + d.bus + ' · Phone: ' + d.phone;
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-link me-1"></i>Generate Link';
        document.getElementById('tlError').style.display = 'block';
        document.getElementById('tlError').textContent = 'Network error. Try again.';
    });
}

function copyTrackUrl() {
    const inp = document.getElementById('tlUrl');
    inp.select(); inp.setSelectionRange(0, 9999);
    navigator.clipboard.writeText(inp.value).catch(() => document.execCommand('copy'));
    const btn = document.getElementById('tlCopyBtn');
    btn.innerHTML = '<i class="fas fa-check"></i>';
    setTimeout(() => { btn.innerHTML = '<i class="fas fa-copy"></i>'; }, 1500);
}
</script>
</body>
</html>
