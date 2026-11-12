<?php
// Buffer must start before ANY output — prevents "headers already sent"
ob_start();

$pageTitle = 'Login';
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/auth.php';

// Already logged in — redirect immediately
if (isAdminLoggedIn()) {
    ob_end_clean();
    redirect(APP_URL . '/admin/dashboard.php');
}
if (isLoggedIn()) {
    ob_end_clean();
    redirect(APP_URL . '/index.php');
}

$auth  = new Auth($pdo);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';

    } else {
        // Use trim() only — do NOT sanitize() email (htmlspecialchars corrupts valid emails)
        $email    = trim($_POST['email']    ?? '');
        $password = trim($_POST['password'] ?? '');

        if (!$email || !$password) {
            $error = 'Please fill in all fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email address.';
        } else {
            // Try admin login first, then regular user login
            $result = $auth->adminLogin($email, $password);
            if ($result['success']) {
                ob_end_clean();
                redirect(APP_URL . '/admin/dashboard.php');
            }

            $result = $auth->login($email, $password, isset($_POST['remember']));
            if ($result['success']) {
                ob_end_clean();
                redirect(APP_URL . '/index.php');
            }

            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div id="particles-bg"></div>

<div class="min-vh-100 d-flex align-items-center justify-content-center py-5" style="position:relative;z-index:1">
    <div style="width:100%;max-width:420px;padding:0 15px">
        <div class="text-center mb-4">
            <a href="<?= APP_URL ?>" style="text-decoration:none">
                <div style="font-size:2rem;font-weight:800;color:var(--primary)">
                    <i class="fas fa-bus me-2"></i>KarachiRedBus
                </div>
            </a>
            <p style="color:var(--text-muted);margin-top:.5rem">Welcome back! Sign in to continue.</p>
        </div>

        <div class="booking-card">
            <h4 style="font-weight:700;margin-bottom:1.5rem">Sign In</h4>

            <?php if ($error): ?>
                <div class="alert-custom alert-danger mb-3">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <?= csrfField() ?>
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:var(--dark-3);border:1px solid var(--glass-border);border-right:none;color:var(--text-muted)">
                            <i class="fas fa-envelope"></i>
                        </span>
                        <input type="email" name="email" class="form-control-dark form-control"
                               style="border-left:none!important"
                               placeholder="your@email.com"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:var(--dark-3);border:1px solid var(--glass-border);border-right:none;color:var(--text-muted)">
                            <i class="fas fa-lock"></i>
                        </span>
                        <input type="password" name="password" id="passwordInput" class="form-control-dark form-control"
                               style="border-left:none!important;border-right:none!important"
                               placeholder="Enter password" required>
                        <span class="input-group-text" style="background:var(--dark-3);border:1px solid var(--glass-border);border-left:none;color:var(--text-muted);cursor:pointer"
                              onclick="togglePassword()">
                            <i class="fas fa-eye" id="eyeIcon"></i>
                        </span>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;color:var(--text-muted);font-size:.9rem">
                        <input type="checkbox" name="remember" style="accent-color:var(--primary)">
                        Remember me
                    </label>
                    <a href="forgot-password.php" style="color:var(--primary);font-size:.9rem;text-decoration:none">Forgot password?</a>
                </div>
                <button type="submit" class="btn-primary-red w-100" style="justify-content:center;padding:13px">
                    <i class="fas fa-sign-in-alt"></i> Sign In
                </button>
            </form>

            <div class="text-center mt-4" style="color:var(--text-muted);font-size:.9rem">
                Don't have an account?
                <a href="register.php" style="color:var(--primary);text-decoration:none;font-weight:600"> Register</a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function togglePassword() {
    const input = document.getElementById('passwordInput');
    const icon  = document.getElementById('eyeIcon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye';
    }
}
</script>
</body>
</html>
