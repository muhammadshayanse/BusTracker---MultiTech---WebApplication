<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

$success = '';
$error   = '';

// ── Change Password ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $currentPw = $_POST['current_password'] ?? '';
    $newPw     = $_POST['new_password']     ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';

    if (empty($currentPw) || empty($newPw) || empty($confirmPw)) {
        $error = 'All password fields are required.';
    } elseif ($newPw !== $confirmPw) {
        $error = 'New passwords do not match.';
    } elseif (strlen($newPw) < 6) {
        $error = 'New password must be at least 6 characters.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
            $stmt->execute([$_SESSION['admin_id']]);
            $row = $stmt->fetch();

            if (!$row || !password_verify($currentPw, $row['password'])) {
                $error = 'Current password is incorrect.';
            } else {
                $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?")
                    ->execute([password_hash($newPw, PASSWORD_BCRYPT), $_SESSION['admin_id']]);
                $success = 'Password changed successfully.';
            }
        } catch (PDOException $e) {
            error_log('Settings password change error: ' . $e->getMessage());
            $error = 'A database error occurred. Please try again.';
        }
    }
}

// ── Fetch admin profile ──────────────────────────────────────────────────────
$adminInfo = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['admin_id'] ?? 0]);
    $result = $stmt->fetch();
    if (is_array($result) && !empty($result)) {
        $adminInfo = $result;
    }
} catch (PDOException $e) {
    error_log('Settings fetch admin error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">Settings</h5>
        </div>
    </div>
    <div class="admin-page-content">
        <div class="row g-4">

            <!-- Admin Profile Info -->
            <div class="col-lg-5">
                <div class="glass-card">
                    <h6 style="font-weight:700;margin-bottom:1.5rem">
                        <i class="fas fa-user-shield me-2" style="color:var(--primary)"></i>Admin Profile
                    </h6>

                    <?php if (!$adminInfo): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>Admin profile not found.
                        </div>
                    <?php else: ?>
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <div style="width:60px;height:60px;border-radius:50%;background:linear-gradient(135deg,var(--primary),var(--primary-dark));
                                        display:flex;align-items:center;justify-content:center;font-size:1.5rem;font-weight:700;color:#fff">
                                <?= strtoupper(mb_substr($adminInfo['name'], 0, 1)) ?>
                            </div>
                            <div>
                                <div style="font-weight:700;font-size:1.1rem"><?= htmlspecialchars($adminInfo['name']) ?></div>
                                <div style="color:var(--text-muted);font-size:.85rem"><?= htmlspecialchars($adminInfo['email']) ?></div>
                                <span class="badge-active" style="font-size:.75rem"><?= ucfirst(htmlspecialchars($adminInfo['role'] ?? 'admin')) ?></span>
                            </div>
                        </div>
                        <div style="color:var(--text-muted);font-size:.85rem">
                            <p><i class="fas fa-clock me-2" style="color:var(--primary)"></i>
                                Last login: <?= !empty($adminInfo['last_login']) ? date('d M Y, H:i', strtotime($adminInfo['last_login'])) : 'N/A' ?>
                            </p>
                            <p><i class="fas fa-calendar me-2" style="color:var(--primary)"></i>
                                Account created: <?= !empty($adminInfo['created_at']) ? date('d M Y', strtotime($adminInfo['created_at'])) : 'N/A' ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Change Password -->
            <div class="col-lg-7">
                <div class="glass-card">
                    <h6 style="font-weight:700;margin-bottom:1.5rem">
                        <i class="fas fa-lock me-2" style="color:var(--primary)"></i>Change Password
                    </h6>

                    <?php if ($success): ?>
                        <div class="alert-custom alert-success mb-3"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
                    <?php endif; ?>
                    <?php if ($error): ?>
                        <div class="alert-custom alert-danger mb-3"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control-dark form-control"
                                   placeholder="Enter current password" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control-dark form-control"
                                   placeholder="Minimum 6 characters" required minlength="6">
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control-dark form-control"
                                   placeholder="Repeat new password" required>
                        </div>
                        <button type="submit" class="btn-primary-red">
                            <i class="fas fa-save"></i> Update Password
                        </button>
                    </form>
                </div>
            </div>

            <!-- System Info -->
            <div class="col-12">
                <div class="glass-card">
                    <h6 style="font-weight:700;margin-bottom:1.5rem">
                        <i class="fas fa-info-circle me-2" style="color:var(--primary)"></i>System Information
                    </h6>
                    <div class="row g-3">
                        <?php
                        $info = [
                            ['App Name',    APP_NAME],
                            ['App Version', APP_VERSION],
                            ['PHP Version', phpversion()],
                            ['Database',    DB_NAME],
                            ['Server',      $_SERVER['SERVER_SOFTWARE'] ?? 'N/A'],
                            ['Environment', 'Development (XAMPP)'],
                        ];
                        foreach ($info as [$label, $val]):
                        ?>
                        <div class="col-md-4">
                            <div style="background:var(--dark-3);border-radius:8px;padding:12px 16px">
                                <div style="color:var(--text-muted);font-size:.75rem;text-transform:uppercase;letter-spacing:.5px"><?= htmlspecialchars($label) ?></div>
                                <div style="font-weight:600;margin-top:3px"><?= htmlspecialchars((string)$val) ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
