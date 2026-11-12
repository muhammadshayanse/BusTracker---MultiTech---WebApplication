<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Toggle user status
if (isset($_GET['toggle'], $_GET['id'])) {
    $id     = (int)$_GET['id'];
    $status = sanitize($_GET['toggle']);
    if (in_array($status, ['active', 'inactive', 'banned'])) {
        $pdo->prepare("UPDATE users SET status=? WHERE id=?")->execute([$status, $id]);
        flashMessage('success', 'User status updated.');
    }
    redirect(APP_URL . '/admin/users.php');
}

// Delete user
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
    flashMessage('success', 'User deleted.');
    redirect(APP_URL . '/admin/users.php');
}

$search = sanitize($_GET['search'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

$where  = [];
$params = [];
if ($search) { $where[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ?)"; $params = array_merge($params, ["%$search%", "%$search%", "%$search%"]); }
if ($status) { $where[] = "status = ?"; $params[] = $status; }
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = $pdo->prepare("SELECT COUNT(*) FROM users $whereSQL");
$total->execute($params);
$total = $total->fetchColumn();
$pages = ceil($total / $limit);

$users = $pdo->prepare("SELECT * FROM users $whereSQL ORDER BY id DESC LIMIT $limit OFFSET $offset");
$users->execute($params);
$users = $users->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">User Management</h5>
        </div>
        <span style="color:var(--text-muted);font-size:.9rem"><?= $total ?> total users</span>
    </div>
    <div class="admin-page-content">
        <?php if ($flash): ?>
            <div class="alert-custom alert-<?= $flash['type'] ?> mb-3">
                <i class="fas fa-info-circle"></i> <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <!-- Filters -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 flex-wrap">
                <input type="text" name="search" class="form-control-dark form-control" style="max-width:260px"
                       placeholder="Search name, email, phone..." value="<?= htmlspecialchars($search) ?>">
                <select name="status" class="form-control-dark form-select" style="max-width:160px">
                    <option value="">All Status</option>
                    <?php foreach (['active','inactive','banned'] as $s): ?>
                        <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-primary-red"><i class="fas fa-filter"></i> Filter</button>
                <a href="users.php" class="btn-outline-red">Reset</a>
            </form>
        </div>

        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>User</th><th>Phone</th><th>Bookings</th><th>Joined</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <?php
                            // Count bookings per user
                            $bCount = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id=?");
                            $bCount->execute([$u['id']]);
                            $bookingCount = $bCount->fetchColumn();
                        ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div style="width:36px;height:36px;border-radius:50%;background:var(--primary);
                                                display:flex;align-items:center;justify-content:center;font-weight:700;color:#fff;flex-shrink:0">
                                        <?= strtoupper($u['name'][0]) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight:600"><?= htmlspecialchars($u['name']) ?></div>
                                        <div style="color:var(--text-muted);font-size:.8rem"><?= htmlspecialchars($u['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($u['phone']) ?></td>
                            <td><span class="route-badge"><?= $bookingCount ?></span></td>
                            <td style="font-size:.85rem;color:var(--text-muted)"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                            <td>
                                <?php
                                $cls = match($u['status']) {
                                    'active'   => 'badge-active',
                                    'banned'   => 'badge-danger',
                                    default    => 'badge-inactive'
                                };
                                ?>
                                <span class="<?= $cls ?>"><?= ucfirst($u['status']) ?></span>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <?php if ($u['status'] !== 'active'): ?>
                                    <a href="?toggle=active&id=<?= $u['id'] ?>" class="btn-primary-red" style="padding:4px 8px;font-size:.75rem" title="Activate">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($u['status'] !== 'banned'): ?>
                                    <a href="?toggle=banned&id=<?= $u['id'] ?>" class="btn-outline-red" style="padding:4px 8px;font-size:.75rem" title="Ban"
                                       onclick="return confirm('Ban this user?')">
                                        <i class="fas fa-ban"></i>
                                    </a>
                                    <?php endif; ?>
                                    <a href="?delete=<?= $u['id'] ?>" class="btn-outline-red" style="padding:4px 8px;font-size:.75rem" title="Delete"
                                       onclick="return confirm('Permanently delete this user?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($users)): ?>
                        <tr><td colspan="6" class="text-center" style="color:var(--text-muted);padding:2rem">No users found.</td></tr>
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
