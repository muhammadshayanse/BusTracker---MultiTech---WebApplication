<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Admin Password Fix Script (CLI only)
 * Run from the project folder with: php fix_admin.php
 */
require_once 'includes/config.php';
require_once 'includes/session.php';

// Generate correct bcrypt hash for 'admin123'
$correctHash = password_hash('admin123', PASSWORD_BCRYPT);

// Check if admin exists
$stmt = $pdo->prepare("SELECT id, email, password FROM admins WHERE email = ?");
$stmt->execute(['admin@karachiredbus.com']);
$admin = $stmt->fetch();

if (!$admin) {
    // Insert fresh admin record
    $pdo->prepare("INSERT INTO admins (name, email, password, role, status) VALUES (?, ?, ?, 'superadmin', 'active')")
        ->execute(['Super Admin', 'admin@karachiredbus.com', $correctHash]);
    $msg = "Admin account CREATED with email: admin@karachiredbus.com / password: admin123";
} else {
    // Update existing admin password
    $pdo->prepare("UPDATE admins SET password = ?, status = 'active' WHERE email = ?")
        ->execute([$correctHash, 'admin@karachiredbus.com']);
    $msg = "Admin password UPDATED. Login: admin@karachiredbus.com / admin123";
}

// Verify it works
$stmt = $pdo->prepare("SELECT * FROM admins WHERE email = ?");
$stmt->execute(['admin@karachiredbus.com']);
$admin = $stmt->fetch();
$verified = password_verify('admin123', $admin['password']) ? '✅ Password verified OK' : '❌ Verification FAILED';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Fix</title>
    <style>
        body { font-family: sans-serif; max-width: 600px; margin: 60px auto; padding: 20px; }
        .ok  { background: #d4edda; border: 1px solid #c3e6cb; padding: 16px; border-radius: 8px; color: #155724; }
        .err { background: #f8d7da; border: 1px solid #f5c6cb; padding: 16px; border-radius: 8px; color: #721c24; }
        a    { display: inline-block; margin-top: 16px; padding: 10px 20px; background: #e53935; color: #fff;
               text-decoration: none; border-radius: 6px; }
    </style>
</head>
<body>
    <h2>KarachiRedBus — Admin Fix</h2>
    <div class="ok">
        <p><strong><?= htmlspecialchars($msg) ?></strong></p>
        <p><?= $verified ?></p>
        <p>Admin status: <strong><?= htmlspecialchars($admin['status']) ?></strong></p>
    </div>
    <p style="color:#c00;margin-top:16px"><strong>⚠️ Delete this file (fix_admin.php) immediately after use!</strong></p>
    <a href="admin/login.php">Go to Admin Login →</a>
</body>
</html>
