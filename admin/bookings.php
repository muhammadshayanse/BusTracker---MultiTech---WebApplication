<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Update booking status
if (isset($_GET['action'], $_GET['id'])) {
    $action = sanitize($_GET['action']);
    $id     = (int)$_GET['id'];
    $map    = ['confirm' => 'confirmed', 'cancel' => 'cancelled', 'complete' => 'completed'];
    if (isset($map[$action])) {
        $pdo->prepare("UPDATE bookings SET status=? WHERE id=?")->execute([$map[$action], $id]);
        flashMessage('success', 'Booking status updated.');
    }
    redirect(APP_URL . '/admin/bookings.php');
}

$search = sanitize($_GET['search'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

$where  = [];
$params = [];
if ($search) { $where[] = "(bk.booking_ref LIKE ? OR bk.passenger_name LIKE ?)"; $params = array_merge($params, ["%$search%", "%$search%"]); }
if ($status) { $where[] = "bk.status = ?"; $params[] = $status; }
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = $pdo->prepare("SELECT COUNT(*) FROM bookings bk $whereSQL");
$total->execute($params);
$total = $total->fetchColumn();
$pages = ceil($total / $limit);

$bookings = $pdo->prepare("
    SELECT bk.*, s1.name AS from_name, s2.name AS to_name, b.bus_number
    FROM bookings bk
    JOIN routes r ON bk.route_id = r.id
    JOIN stations s1 ON r.from_station_id = s1.id
    JOIN stations s2 ON r.to_station_id = s2.id
    LEFT JOIN buses b ON bk.bus_id = b.id
    $whereSQL ORDER BY bk.booked_at DESC LIMIT $limit OFFSET $offset
");
cleanupExpiredSeatLocks($pdo);

$bookings->execute($params);
$bookings = $bookings->fetchAll();

$seatLocks = $pdo->prepare(
    "SELECT sl.*, u.name AS user_name, b.bus_number, r.name AS route_name
     FROM seat_locks sl
     LEFT JOIN users u ON sl.user_id = u.id
     LEFT JOIN buses b ON sl.bus_id = b.id
     LEFT JOIN routes r ON sl.route_id = r.id
     WHERE sl.status IN ('reserved','booked')
     ORDER BY sl.status DESC, sl.expires_at ASC"
);
$seatLocks->execute();
$seatLocks = $seatLocks->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings - <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">Bookings Management</h5>
        </div>
        <span style="color:var(--text-muted);font-size:.9rem"><?= $total ?> total bookings</span>
    </div>
    <div class="admin-page-content">
        <?php if ($flash): ?>
            <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Filters -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 flex-wrap">
                <input type="text" name="search" class="form-control-dark form-control" style="max-width:250px"
                       placeholder="Search ref or passenger..." value="<?= htmlspecialchars($search) ?>">
                <select name="status" class="form-control-dark form-select" style="max-width:160px">
                    <option value="">All Status</option>
                    <?php foreach (['pending','confirmed','cancelled','completed'] as $s): ?>
                        <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-primary-red"><i class="fas fa-filter"></i> Filter</button>
                <a href="bookings.php" class="btn-outline-red">Reset</a>
            </form>
        </div>

        <div class="glass-card mb-4">
            <h6 style="font-weight:700;margin-bottom:1rem">Active Seat Locks</h6>
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>Seat</th><th>Route</th><th>Bus</th><th>Date</th><th>Status</th><th>Locked By</th><th>Expires In</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($seatLocks as $lock): ?>
                        <tr>
                            <td><code style="color:var(--primary)"><?= htmlspecialchars($lock['seat_number']) ?></code></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($lock['route_name'] ?: 'N/A') ?></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($lock['bus_number'] ?: 'N/A') ?></td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($lock['journey_date']) ?></td>
                            <td>
                                <?php if ($lock['status'] === 'reserved'): ?>
                                    <span class="badge-pending">Reserved</span>
                                <?php else: ?>
                                    <span class="badge-active">Booked</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($lock['user_name'] ?: 'User #' . $lock['user_id']) ?></td>
                            <td style="font-size:.85rem">
                                <?php
                                    if ($lock['status'] === 'reserved') {
                                        $expires = strtotime($lock['expires_at']);
                                        $remaining = max(0, $expires - time());
                                        echo $remaining > 0 ? gmdate('i\:s', $remaining) : 'Expired';
                                    } else {
                                        echo 'N/A';
                                    }
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($seatLocks)): ?>
                        <tr><td colspan="7" class="text-center" style="color:var(--text-muted);padding:2rem">No active locks found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>Ref</th><th>Passenger</th><th>Route</th><th>Date</th><th>Seat</th><th>Fare</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $b): ?>
                        <tr>
                            <td><code style="color:var(--primary)"><?= $b['booking_ref'] ?></code></td>
                            <td>
                                <div style="font-weight:600"><?= htmlspecialchars($b['passenger_name']) ?></div>
                                <div style="color:var(--text-muted);font-size:.8rem"><?= htmlspecialchars($b['passenger_phone']) ?></div>
                            </td>
                            <td style="font-size:.85rem"><?= htmlspecialchars($b['from_name']) ?> → <?= htmlspecialchars($b['to_name']) ?></td>
                            <td style="font-size:.85rem"><?= date('d M Y', strtotime($b['journey_date'])) ?></td>
                            <td><span class="route-badge"><?= $b['seat_number'] ?></span></td>
                            <td style="color:var(--primary);font-weight:600">₨<?= number_format($b['fare']) ?></td>
                            <td>
                                <?php
                                $cls = match($b['status']) {
                                    'confirmed' => 'badge-active',
                                    'pending'   => 'badge-pending',
                                    'cancelled' => 'badge-danger',
                                    'completed' => 'badge-inactive',
                                    default     => 'badge-inactive'
                                };
                                ?>
                                <span class="<?= $cls ?>"><?= ucfirst($b['status']) ?></span>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <?php if ($b['status'] === 'pending'): ?>
                                    <a href="?action=confirm&id=<?= $b['id'] ?>" class="btn-primary-red" style="padding:4px 8px;font-size:.75rem">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if (in_array($b['status'], ['pending','confirmed'])): ?>
                                    <a href="?action=cancel&id=<?= $b['id'] ?>" class="btn-outline-red" style="padding:4px 8px;font-size:.75rem;color:var(--primary)"
                                       onclick="return confirm('Cancel this booking?')">
                                        <i class="fas fa-times"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($bookings)): ?>
                        <tr><td colspan="8" class="text-center" style="color:var(--text-muted);padding:2rem">No bookings found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>"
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
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php require_once '../includes/theme_switcher.php'; ?>
</body>
</html>
