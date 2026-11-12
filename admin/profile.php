<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$success = $error = '';

// ── Ensure username + phone columns exist (idempotent) ───────
try {
    $pdo->exec("ALTER TABLE `admins`
        ADD COLUMN IF NOT EXISTS `username` VARCHAR(60)  UNIQUE DEFAULT NULL AFTER `name`,
        ADD COLUMN IF NOT EXISTS `phone`    VARCHAR(20)  DEFAULT NULL        AFTER `email`");
} catch (Exception $e) { /* columns already exist */ }

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid CSRF token.';
    } elseif (isset($_POST['action'])) {

        // ── Update Profile ────────────────────────────────────
        if ($_POST['action'] === 'update_profile') {

            if ($adminId <= 0) {
                $error = 'Session error: admin_id is not set. Please log out and log in again.';
            } else {
                $name     = trim($_POST['name']     ?? '');
                $email    = trim($_POST['email']    ?? '');
                $username = trim($_POST['username'] ?? '');
                $phone    = trim($_POST['phone']    ?? '');

                if (!$name || !$email) {
                    $error = 'Name and email are required.';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = 'Invalid email address.';
                } else {
                    $dupEmail = false;
                    $dupUser  = false;
                    try {
                        $s = $pdo->prepare("SELECT id FROM admins WHERE email = ? AND id != ?");
                        $s->execute([$email, $adminId]);
                        $dupEmail = (bool)$s->fetch();

                        if ($username) {
                            $s = $pdo->prepare("SELECT id FROM admins WHERE username = ? AND id != ?");
                            $s->execute([$username, $adminId]);
                            $dupUser = (bool)$s->fetch();
                        }
                    } catch (Exception $e) { /* columns may not exist yet */ }

                    if ($dupEmail) {
                        $error = 'Email address is already in use.';
                    } elseif ($dupUser) {
                        $error = 'Username is already taken.';
                    } else {
                        // ── Avatar upload ─────────────────────
                        $admin      = getLoggedInAdmin($pdo);
                        $currentAvatar = is_string($admin['avatar'] ?? null) ? trim($admin['avatar']) : '';
                        $newAvatarName = null; // null = no new upload

                        if (!empty($_FILES['avatar']['tmp_name']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                            $file    = $_FILES['avatar'];
                            $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                            $allowed = ['jpg', 'jpeg', 'png', 'webp'];

                            if (!in_array($ext, $allowed)) {
                                $error = 'Only JPG, PNG, WEBP images are allowed.';
                            } elseif ($file['size'] > 2 * 1024 * 1024) {
                                $error = 'Image must be under 2 MB.';
                            } else {
                                $uploadDir = UPLOAD_PATH . 'admins/';
                                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                                $newName = 'admin_' . $adminId . '_' . uniqid() . '.' . $ext;
                                if (move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
                                    // Delete old file
                                    if ($currentAvatar) {
                                        foreach (['admins/', 'admin/'] as $d) {
                                            $old = UPLOAD_PATH . $d . $currentAvatar;
                                            if (file_exists($old)) { @unlink($old); break; }
                                        }
                                    }
                                    $newAvatarName = $newName;
                                } else {
                                    $error = 'Failed to save image. Check folder permissions.';
                                }
                            }
                        }

                        if (!$error) {
                            try {
                                if ($newAvatarName !== null) {
                                    // New image uploaded — update avatar too
                                    $stmt = $pdo->prepare(
                                        "UPDATE admins SET name=?, email=?, username=?, phone=?, avatar=? WHERE id=?"
                                    );
                                    $stmt->execute([$name, $email, $username ?: null, $phone ?: null, $newAvatarName, $adminId]);
                                    $_SESSION['admin_avatar'] = $newAvatarName;
                                } else {
                                    // No new image — never touch the avatar column
                                    $stmt = $pdo->prepare(
                                        "UPDATE admins SET name=?, email=?, username=?, phone=? WHERE id=?"
                                    );
                                    $stmt->execute([$name, $email, $username ?: null, $phone ?: null, $adminId]);
                                }

                                $_SESSION['admin_name'] = $name;

                                $_SESSION['profile_success'] = 'Profile updated successfully.';
                                header('Location: ' . APP_URL . '/admin/profile.php');
                                exit;
                            } catch (Exception $e) {
                                $error = 'Database error: ' . $e->getMessage();
                            }
                        }
                    }
                }
            }
        }

        // ── Change Password ───────────────────────────────────
        elseif ($_POST['action'] === 'change_password') {
            $admin   = getLoggedInAdmin($pdo);
            $current = $_POST['current_password'] ?? '';
            $new     = $_POST['new_password']     ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            if (!$current || !$new || !$confirm) {
                $error = 'All password fields are required.';
            } elseif (!$admin['password'] || !password_verify($current, $admin['password'])) {
                $error = 'Current password is incorrect.';
            } elseif (strlen($new) < 6) {
                $error = 'New password must be at least 6 characters.';
            } elseif ($new !== $confirm) {
                $error = 'New passwords do not match.';
            } else {
                try {
                    $pdo->prepare("UPDATE admins SET password=? WHERE id=?")
                        ->execute([password_hash($new, PASSWORD_DEFAULT), $adminId]);
                    $_SESSION['profile_success'] = 'Password changed successfully.';
                    header('Location: ' . APP_URL . '/admin/profile.php');
                    exit;
                } catch (Exception $e) {
                    $error = 'Database error: ' . $e->getMessage();
                }
            }
        }
    }
}

// ── Pick up PRG flash ─────────────────────────────────────────
if (isset($_SESSION['profile_success'])) {
    $success = $_SESSION['profile_success'];
    unset($_SESSION['profile_success']);
}

// ── Load admin (always fresh on GET) ─────────────────────────
$admin = getLoggedInAdmin($pdo);

$avatarUrl = getAdminAvatarUrl($admin);
$initial   = strtoupper(substr($admin['name'] ?: 'A', 0, 1)) ?: 'A';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
    .admin-page-content { padding: 18px 20px 24px; }
    .admin-topbar { flex-wrap: nowrap; gap: 8px; padding: 12px 18px; }
    .admin-topbar > div:last-child { flex-shrink: 0; flex-wrap: nowrap; gap: 8px !important; }

    .profile-avatar-wrap { position: relative; display: inline-block; }
    .profile-avatar {
        width: 96px; height: 96px; border-radius: 50%;
        object-fit: cover;
        border: 3px solid rgba(239,68,68,.4);
        box-shadow: 0 4px 20px rgba(239,68,68,.2);
    }
    .profile-avatar-placeholder {
        width: 96px; height: 96px; border-radius: 50%;
        background: linear-gradient(135deg,#EF4444,#FF6B3D);
        display: flex; align-items: center; justify-content: center;
        font-size: 2.2rem; font-weight: 800; color: #fff;
        border: 3px solid rgba(239,68,68,.4);
        box-shadow: 0 4px 20px rgba(239,68,68,.2);
    }
    .avatar-edit-btn {
        position: absolute; bottom: 2px; right: 2px;
        width: 28px; height: 28px; border-radius: 50%;
        background: #EF4444; color: #fff; border: 2px solid var(--bg);
        display: flex; align-items: center; justify-content: center;
        font-size: .7rem; cursor: pointer; transition: all .2s;
    }
    .avatar-edit-btn:hover { background: #dc2626; transform: scale(1.1); }
    .profile-stat {
        text-align: center; padding: 12px 16px;
        background: var(--bg-alt);
        border: 1px solid var(--glass-border);
        border-radius: 12px;
    }
    .profile-stat-val { font-size: 1.3rem; font-weight: 800; color: var(--primary); }
    .profile-stat-label { font-size: .72rem; color: var(--text-muted); margin-top: 2px; }
    .form-control-custom {
        background: var(--bg-alt);
        border: 1.5px solid var(--glass-border);
        border-radius: 10px;
        padding: 10px 14px;
        font-size: .88rem;
        color: var(--text);
        width: 100%;
        outline: none;
        transition: border-color .2s;
        font-family: inherit;
    }
    .form-control-custom:focus { border-color: #EF4444; box-shadow: 0 0 0 3px rgba(239,68,68,.1); }
    .form-control-custom::placeholder { color: var(--text-muted); }
    .form-label-custom {
        font-size: .78rem; font-weight: 600;
        color: var(--text-muted); text-transform: uppercase;
        letter-spacing: .5px; margin-bottom: 5px; display: block;
    }
    .tab-btn {
        background: none; border: none;
        padding: 10px 20px; font-size: .88rem; font-weight: 600;
        color: var(--text-muted); cursor: pointer;
        border-bottom: 2px solid transparent;
        transition: all .2s;
    }
    .tab-btn.active { color: #EF4444; border-bottom-color: #EF4444; }
    .tab-btn:hover:not(.active) { color: var(--text); }
    .tab-pane { display: none; }
    .tab-pane.active { display: block; }
    .pw-toggle { position: relative; }
    .pw-toggle .form-control-custom { padding-right: 40px; }
    .pw-eye {
        position: absolute; right: 12px; top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted); cursor: pointer; font-size: .85rem;
    }
    .pw-eye:hover { color: #EF4444; }
    </style>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>

<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text);flex-shrink:0" onclick="toggleSidebar()">
                <i class="fas fa-bars fa-lg"></i>
            </button>
            <div>
                <h5 style="margin:0;font-weight:700">Admin Profile</h5>
                <small style="color:var(--text-muted)">Manage your account</small>
            </div>
        </div>
        <div class="d-flex align-items-center" style="gap:8px;flex-shrink:0">
            <span style="color:var(--text-muted);font-size:.85rem;white-space:nowrap">
                <i class="fas fa-user-shield me-1" style="color:var(--primary)"></i>
                <a href="<?= APP_URL ?>/admin/profile.php" style="color:inherit;text-decoration:none;font-weight:600">
                    <?= htmlspecialchars($admin['name'] ?? 'Admin') ?>
                </a>
            </span>
            <a href="<?= APP_URL ?>/admin/logout.php" class="btn-outline-red" style="padding:5px 12px;font-size:.82rem;white-space:nowrap">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <div class="admin-page-content">

        <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show mb-3" role="alert" style="border-radius:12px;font-size:.88rem">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert" style="border-radius:12px;font-size:.88rem">
            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="row g-4">

            <!-- ── Left: Profile Card ── -->
            <div class="col-lg-4">
                <div class="glass-card text-center">
                    <div class="profile-avatar-wrap mb-3" style="display:inline-block">
                        <?php if ($avatarUrl): ?>
                            <img src="<?= htmlspecialchars($avatarUrl) ?>" class="profile-avatar" id="avatarPreview" alt="Avatar">
                        <?php else: ?>
                            <div class="profile-avatar-placeholder" id="avatarPlaceholder"><?= $initial ?></div>
                        <?php endif; ?>
                        <label class="avatar-edit-btn" for="avatarInput" title="Change photo">
                            <i class="fas fa-camera"></i>
                        </label>
                    </div>

                    <h5 style="font-weight:800;margin-bottom:2px"><?= htmlspecialchars($admin['name'] ?? '') ?></h5>
                    <div style="font-size:.82rem;color:var(--text-muted);margin-bottom:4px">
                        <?= htmlspecialchars($admin['email'] ?? '') ?>
                    </div>
                    <span class="badge-active" style="font-size:.72rem">
                        <?= ucfirst(htmlspecialchars($admin['role'] ?? 'admin')) ?>
                    </span>

                    <!-- Stats -->
                    <div class="row g-2 mt-3">
                        <div class="col-6">
                            <div class="profile-stat">
                                <div class="profile-stat-val">
                                    <?php
                                    try { echo number_format((int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn()); }
                                    catch(Exception $e) { echo '—'; }
                                    ?>
                                </div>
                                <div class="profile-stat-label">Total Bookings</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="profile-stat">
                                <div class="profile-stat-val">
                                    <?php
                                    try { echo number_format((int)$pdo->query("SELECT COUNT(*) FROM buses")->fetchColumn()); }
                                    catch(Exception $e) { echo '—'; }
                                    ?>
                                </div>
                                <div class="profile-stat-label">Total Buses</div>
                            </div>
                        </div>
                    </div>

                    <!-- Meta info -->
                    <div class="mt-3" style="text-align:left">
                        <?php if (!empty($admin['phone'])): ?>
                        <div class="d-flex align-items-center gap-2 mb-2" style="font-size:.83rem;color:var(--text-muted)">
                            <i class="fas fa-phone" style="color:#EF4444;width:14px"></i>
                            <?= htmlspecialchars($admin['phone']) ?>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($admin['username'])): ?>
                        <div class="d-flex align-items-center gap-2 mb-2" style="font-size:.83rem;color:var(--text-muted)">
                            <i class="fas fa-at" style="color:#EF4444;width:14px"></i>
                            <?= htmlspecialchars($admin['username']) ?>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex align-items-center gap-2 mb-2" style="font-size:.83rem;color:var(--text-muted)">
                            <i class="fas fa-calendar" style="color:#EF4444;width:14px"></i>
                            Joined <?= !empty($admin['created_at']) ? date('d M Y', strtotime($admin['created_at'])) : 'N/A' ?>
                        </div>
                        <?php if (!empty($admin['last_login'])): ?>
                        <div class="d-flex align-items-center gap-2" style="font-size:.83rem;color:var(--text-muted)">
                            <i class="fas fa-clock" style="color:#EF4444;width:14px"></i>
                            Last login <?= date('d M Y, H:i', strtotime($admin['last_login'])) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ── Right: Edit Forms ── -->
            <div class="col-lg-8">
                <div class="glass-card">
                    <div style="border-bottom:1px solid var(--glass-border);margin-bottom:1.4rem;display:flex;gap:4px">
                        <button class="tab-btn active" onclick="switchTab('edit', this)">
                            <i class="fas fa-user-edit me-1"></i> Edit Profile
                        </button>
                        <button class="tab-btn" onclick="switchTab('password', this)">
                            <i class="fas fa-lock me-1"></i> Change Password
                        </button>
                    </div>

                    <!-- ── Tab: Edit Profile ── -->
                    <div class="tab-pane active" id="tab-edit">
                        <form method="POST" enctype="multipart/form-data">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="update_profile">
                            <input type="file" id="avatarInput" name="avatar" accept="image/jpeg,image/png,image/webp"
                                   style="display:none" onchange="previewAvatar(this)">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label-custom">Full Name *</label>
                                    <input type="text" name="name" class="form-control-custom"
                                           value="<?= htmlspecialchars($admin['name'] ?? '') ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">Email Address *</label>
                                    <input type="email" name="email" class="form-control-custom"
                                           value="<?= htmlspecialchars($admin['email'] ?? '') ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">Username</label>
                                    <input type="text" name="username" class="form-control-custom"
                                           value="<?= htmlspecialchars($admin['username'] ?? '') ?>"
                                           placeholder="e.g. admin_ali">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">Phone Number</label>
                                    <input type="text" name="phone" class="form-control-custom"
                                           value="<?= htmlspecialchars($admin['phone'] ?? '') ?>"
                                           placeholder="e.g. 0300-1234567">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">Role</label>
                                    <input type="text" class="form-control-custom"
                                           value="<?= ucfirst(htmlspecialchars($admin['role'] ?? 'admin')) ?>" disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">Status</label>
                                    <input type="text" class="form-control-custom"
                                           value="<?= ucfirst(htmlspecialchars($admin['status'] ?? 'active')) ?>" disabled>
                                </div>
                            </div>

                            <div class="mt-4">
                                <button type="submit" class="btn-primary-red" style="padding:10px 28px">
                                    <i class="fas fa-save me-1"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- ── Tab: Change Password ── -->
                    <div class="tab-pane" id="tab-password">
                        <form method="POST">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="change_password">

                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label-custom">Current Password *</label>
                                    <div class="pw-toggle">
                                        <input type="password" name="current_password" id="pw0"
                                               class="form-control-custom" required placeholder="Enter current password">
                                        <span class="pw-eye" onclick="togglePw('pw0',this)"><i class="fas fa-eye"></i></span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">New Password *</label>
                                    <div class="pw-toggle">
                                        <input type="password" name="new_password" id="pw1"
                                               class="form-control-custom" required placeholder="Min 6 characters">
                                        <span class="pw-eye" onclick="togglePw('pw1',this)"><i class="fas fa-eye"></i></span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label-custom">Confirm New Password *</label>
                                    <div class="pw-toggle">
                                        <input type="password" name="confirm_password" id="pw2"
                                               class="form-control-custom" required placeholder="Repeat new password">
                                        <span class="pw-eye" onclick="togglePw('pw2',this)"><i class="fas fa-eye"></i></span>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3" id="pwStrengthWrap" style="display:none">
                                <div style="font-size:.75rem;color:var(--text-muted);margin-bottom:4px">
                                    Password Strength: <span id="pwStrengthLabel" style="font-weight:700"></span>
                                </div>
                                <div style="height:4px;background:var(--glass-border);border-radius:4px;overflow:hidden">
                                    <div id="pwStrengthBar" style="height:100%;width:0;border-radius:4px;transition:all .3s"></div>
                                </div>
                            </div>

                            <div class="mt-4">
                                <button type="submit" class="btn-primary-red" style="padding:10px 28px">
                                    <i class="fas fa-key me-1"></i> Change Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/theme_switcher.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function switchTab(name, btn) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('tab-' + name).classList.add('active');
    btn.classList.add('active');
}

function togglePw(id, el) {
    const inp = document.getElementById(id);
    const isText = inp.type === 'text';
    inp.type = isText ? 'password' : 'text';
    el.innerHTML = isText ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
}

function previewAvatar(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        const prev = document.getElementById('avatarPreview');
        const ph   = document.getElementById('avatarPlaceholder');
        if (prev) {
            prev.src = e.target.result;
        } else if (ph) {
            const img = document.createElement('img');
            img.src = e.target.result;
            img.className = 'profile-avatar';
            img.id = 'avatarPreview';
            ph.replaceWith(img);
        }
    };
    reader.readAsDataURL(input.files[0]);
}

document.getElementById('pw1').addEventListener('input', function() {
    const val  = this.value;
    const wrap = document.getElementById('pwStrengthWrap');
    const bar  = document.getElementById('pwStrengthBar');
    const lbl  = document.getElementById('pwStrengthLabel');
    if (!val) { wrap.style.display = 'none'; return; }
    wrap.style.display = 'block';
    let score = 0;
    if (val.length >= 6)           score++;
    if (val.length >= 10)          score++;
    if (/[A-Z]/.test(val))         score++;
    if (/[0-9]/.test(val))         score++;
    if (/[^A-Za-z0-9]/.test(val))  score++;
    const levels = [
        { w:'20%', c:'#EF4444', t:'Weak' },
        { w:'40%', c:'#f97316', t:'Fair' },
        { w:'60%', c:'#eab308', t:'Good' },
        { w:'80%', c:'#22c55e', t:'Strong' },
        { w:'100%',c:'#16a34a', t:'Very Strong' },
    ];
    const lvl = levels[Math.min(score - 1, 4)] || levels[0];
    bar.style.width = lvl.w;
    bar.style.background = lvl.c;
    lbl.textContent = lvl.t;
    lbl.style.color = lvl.c;
});
</script>
</body>
</html>
