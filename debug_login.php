<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once 'includes/config.php';

// Show all admins
$stmt = $pdo->query("SELECT id, name, email, username, password, role, status FROM admins");
$admins = $stmt->fetchAll();

echo "<h2>Admins Table</h2><pre>";
foreach ($admins as $a) {
    echo "ID:       " . $a['id'] . "\n";
    echo "Name:     " . $a['name'] . "\n";
    echo "Email:    " . $a['email'] . "\n";
    echo "Username: " . ($a['username'] ?? 'N/A') . "\n";
    echo "Password: " . $a['password'] . "\n";
    echo "Role:     " . $a['role'] . "\n";
    echo "Status:   " . $a['status'] . "\n";
    echo "Is bcrypt hash: " . (str_starts_with($a['password'], '$2') ? 'YES' : 'NO (plain text)') . "\n";
    echo "password_verify('admin123',  hash): " . (password_verify('admin123',  $a['password']) ? 'MATCH' : 'NO') . "\n";
    echo "password_verify('admin12345',hash): " . (password_verify('admin12345', $a['password']) ? 'MATCH' : 'NO') . "\n";
    echo "plain match 'admin123':  " . ($a['password'] === 'admin123'  ? 'MATCH' : 'NO') . "\n";
    echo "plain match 'admin12345': " . ($a['password'] === 'admin12345' ? 'MATCH' : 'NO') . "\n";
    echo "---\n";
}
echo "</pre>";

// Test full adminLogin flow
require_once 'includes/session.php';
require_once 'includes/auth.php';
$auth = new Auth($pdo);

echo "<h2>adminLogin() Test</h2><pre>";
$r1 = $auth->adminLogin('admin@karachiredbus.com', 'admin123');
echo "admin123  result: " . json_encode($r1) . "\n";

$r2 = $auth->adminLogin('admin@karachiredbus.com', 'admin12345');
echo "admin12345 result: " . json_encode($r2) . "\n";
echo "</pre>";

echo "<p style='color:red'><b>DELETE this file after use!</b></p>";
