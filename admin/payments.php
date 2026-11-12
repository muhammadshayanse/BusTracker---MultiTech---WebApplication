<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

$search = sanitize($_GET['search'] ?? '');
$method = sanitize($_GET['method'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

$where  = [];
$params = [];
if ($search) { $where[] = "(p.payment_ref LIKE ? OR u.name LIKE ?)"; $params = array_merge($params, ["%$search%", "%$search%"]); }
if ($method) { $where[] = "p.method = ?"; $params[] = $method; }
if ($status) { $where[] = "p.status = ?"; $params[] = $status; }
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = $pdo->prepare("SELECT COUNT(*) FROM payments p JOIN users u ON p.user_id = u.id $whereSQL");
$total->execute($params);
$total = $total->fetchColumn();
$pages = ceil($total / $limit);

$payments = $pdo->prepare("
    SELECT p.*, u.name AS user_name, b.booking_ref
    FROM payments p
    JOIN users u ON p.user_id = u.id
    JOIN bookings b ON p.booking_id = b.id
    $whereSQL ORDER BY p.paid_at DESC LIMIT $limit OFFSET $offset
");
$payments->execute($params);
$payments = $payments->fetchAll();

// Summary totals
$totalRevenue = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed'")->fetchColumn();
$todayRevenue = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed' AND DATE(paid_at)=CURDATE()")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments - <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">Payment Records</h5>
        </div>
    </div>
    <div class="admin-page-content">

        <!-- Summary Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="dash-stat">
                    <div class="dash-stat-icon green"><i class="fas fa-money-bill-wave"></i></div>
                    <div>
                        <div class="dash-stat-value">₨<?= number_format($totalRevenue) ?></div>
                        <div class="dash-stat-label">Total Revenue (All Time)</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="dash-stat">
                    <div class="dash-stat-icon red"><i class="fas fa-calendar-day"></i></div>
                    <div>
                        <div class="dash-stat-value">₨<?= number_format($todayRevenue) ?></div>
                        <div class="dash-stat-label">Today's Revenue</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 flex-wrap">
                <input type="text" name="search" class="form-control-dark form-control" style="max-width:220px"
                       placeholder="Search ref or user..." value="<?= htmlspecialchars($search) ?>">
                <select name="method" class="form-control-dark form-select" style="max-width:150px">
                    <option value="">All Methods</option>
                    <?php foreach (['cash','card','jazzcash','easypaisa'] as $m): ?>
                        <option value="<?= $m ?>" <?= $method === $m ? 'selected' : '' ?>><?= ucfirst($m) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="form-control-dark form-select" style="max-width:150px">
                    <option value="">All Status</option>
                    <?php foreach (['pending','completed','failed','refunded'] as $s): ?>
                        <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-primary-red"><i class="fas fa-filter"></i> Filter</button>
                <a href="payments.php" class="btn-outline-red">Reset</a>
            </form>
        </div>

        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>Ref</th><th>User</th><th>Booking</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><code style="color:var(--primary)"><?= htmlspecialchars($p['payment_ref']) ?></code></td>
                            <td><?= htmlspecialchars($p['user_name']) ?></td>
                            <td><code style="font-size:.8rem"><?= htmlspecialchars($p['booking_ref']) ?></code></td>
                            <td style="color:var(--success);font-weight:600">₨<?= number_format($p['amount']) ?></td>
                            <td><span class="route-badge"><?= ucfirst($p['method']) ?></span></td>
                            <td>
                                <?php
                                $cls = match($p['status']) {
                                    'completed' => 'badge-active',
                                    'pending'   => 'badge-pending',
                                    'failed'    => 'badge-danger',
                                    'refunded'  => 'badge-inactive',
                                    default     => 'badge-inactive'
                                };
                                ?>
                                <span class="<?= $cls ?>"><?= ucfirst($p['status']) ?></span>
                            </td>
                            <td style="font-size:.85rem;color:var(--text-muted)"><?= date('d M Y, H:i', strtotime($p['paid_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($payments)): ?>
                        <tr><td colspan="7" class="text-center" style="color:var(--text-muted);padding:2rem">No payment records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&method=<?= urlencode($method) ?>&status=<?= urlencode($status) ?>"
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
