<?php
$pageTitle = 'Register';
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/auth.php';

if (isLoggedIn()) redirect(APP_URL . '/profile.php');

$auth = new Auth($pdo);
$error = $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $name     = sanitize($_POST['name'] ?? '');
        $email    = sanitize($_POST['email'] ?? '');
        $phone    = sanitize($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        if (!$name || !$email || !$phone || !$password) {
            $error = 'All fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email address.';
        } elseif (!preg_match('/^03[0-9]{9}$/', $phone)) {
            $error = 'Invalid phone number. Format: 03XXXXXXXXX';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $result = $auth->register($name, $email, $phone, $password);
            if ($result['success']) {
                $success = 'Account created! <a href="login.php" style="color:var(--primary)">Login now</a>';
            } else {
                $error = $result['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div id="particles-bg"></div>

<div class="min-vh-100 d-flex align-items-center justify-content-center py-5" style="position:relative;z-index:1">
    <div style="width:100%;max-width:460px;padding:0 15px">
        <div class="text-center mb-4">
            <a href="<?= APP_URL ?>" style="text-decoration:none">
                <div style="font-size:2rem;font-weight:800;color:var(--primary)">
                    <i class="fas fa-bus me-2"></i>KarachiRedBus
                </div>
            </a>
            <p style="color:var(--text-muted);margin-top:.5rem">Create your account to start booking.</p>
        </div>

        <div class="booking-card">
            <h4 style="font-weight:700;margin-bottom:1.5rem">Create Account</h4>

            <?php if ($error): ?>
                <div class="alert-custom alert-danger mb-3"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert-custom alert-success mb-3"><i class="fas fa-check-circle"></i> <?= $success ?></div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <?= csrfField() ?>
                <div class="mb-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="name" class="form-control-dark form-control"
                           placeholder="Muhammad Ali" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control-dark form-control"
                           placeholder="your@email.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="phone" class="form-control-dark form-control"
                           placeholder="03001234567" maxlength="11"
                           value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control-dark form-control"
                           placeholder="Min. 8 characters" required>
                    <div id="strengthBar" style="height:3px;border-radius:2px;margin-top:6px;background:var(--dark-4);transition:.3s"></div>
                </div>
                <div class="mb-4">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" name="confirm_password" class="form-control-dark form-control"
                           placeholder="Repeat password" required>
                </div>
                <button type="submit" class="btn-primary-red w-100" style="justify-content:center;padding:13px">
                    <i class="fas fa-user-plus"></i> Create Account
                </button>
            </form>

            <div class="text-center mt-4" style="color:var(--text-muted);font-size:.9rem">
                Already have an account?
                <a href="login.php" style="color:var(--primary);text-decoration:none;font-weight:600"> Sign In</a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
// Password strength indicator
document.querySelector('[name="password"]').addEventListener('input', function () {
    const bar = document.getElementById('strengthBar');
    const v = this.value;
    let strength = 0;
    if (v.length >= 8) strength++;
    if (/[A-Z]/.test(v)) strength++;
    if (/[0-9]/.test(v)) strength++;
    if (/[^A-Za-z0-9]/.test(v)) strength++;
    const colors = ['', '#e63946', '#f39c12', '#3498db', '#2ecc71'];
    const widths = ['0%', '25%', '50%', '75%', '100%'];
    bar.style.width  = widths[strength];
    bar.style.background = colors[strength];
});
</script>
</body>
</html>
