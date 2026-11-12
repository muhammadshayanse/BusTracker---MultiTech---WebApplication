<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$diagnosticEnv = [];
$diagnosticEnvFile = __DIR__ . '/.env';
if (is_file($diagnosticEnvFile)) {
    foreach (file($diagnosticEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $diagnosticEnv[trim($key)] = trim($value);
    }
}
$dbHost = $diagnosticEnv['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
$dbUser = $diagnosticEnv['DB_USER'] ?? getenv('DB_USER') ?: 'root';
$dbPass = $diagnosticEnv['DB_PASS'] ?? getenv('DB_PASS') ?: '';
$dbName = $diagnosticEnv['DB_NAME'] ?? getenv('DB_NAME') ?: 'bus_tracker';
$configuredAppUrl = $diagnosticEnv['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost/BusTracker---MultiTech---WebApplication';
?>
<!DOCTYPE html>
<html>
<head>
    <title>KarachiRedBus - Diagnostic</title>
    <style>
        body { font-family: Arial, sans-serif; background: #111; color: #eee; padding: 30px; }
        .ok   { color: #2ecc71; font-weight: bold; }
        .fail { color: #e63946; font-weight: bold; }
        .box  { background: #1a1a1a; border: 1px solid #333; border-radius: 8px; padding: 20px; margin: 15px 0; }
        h2    { color: #e63946; }
        code  { background: #222; padding: 3px 8px; border-radius: 4px; color: #f39c12; }
    </style>
</head>
<body>
<h1>🔍 KarachiRedBus - System Check</h1>

<div class="box">
    <h2>1. PHP Version</h2>
    <?php
    $phpVersion = phpversion();
    echo "PHP Version: <strong>$phpVersion</strong> ";
    echo version_compare($phpVersion, '7.4', '>=')
        ? '<span class="ok">✅ OK</span>'
        : '<span class="fail">❌ Need PHP 7.4+</span>';
    ?>
</div>

<div class="box">
    <h2>2. Database Connection</h2>
    <?php
    $host = $dbHost;
    $user = $dbUser;
    $pass = $dbPass;
    $db   = $dbName;
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        echo '<span class="ok">✅ Database connected successfully!</span>';

        // Check tables
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo "<br><br>Tables found: <strong>" . count($tables) . "</strong><br>";
        if (count($tables) > 0) {
            echo '<span class="ok">✅ Tables exist: </span>' . implode(', ', $tables);
        } else {
            echo '<span class="fail">❌ No tables! Please import database/database.sql in phpMyAdmin</span>';
        }
    } catch (PDOException $e) {
        echo '<span class="fail">❌ Connection FAILED: ' . $e->getMessage() . '</span>';
        echo '<br><br><strong>Fix:</strong><br>';
        echo '1. Make sure XAMPP MySQL is running (green in XAMPP Control Panel)<br>';
        echo '2. Open phpMyAdmin: <a href="http://localhost/phpmyadmin" style="color:#e63946">http://localhost/phpmyadmin</a><br>';
        echo '3. Create database named: <code>bus_tracker</code><br>';
        echo '4. Import the <code>database/database.sql</code> file';
    }
    ?>
</div>

<div class="box">
    <h2>3. Session Test</h2>
    <?php
    session_start();
    $_SESSION['test'] = 'working';
    echo isset($_SESSION['test'])
        ? '<span class="ok">✅ Sessions working</span>'
        : '<span class="fail">❌ Sessions not working</span>';
    ?>
</div>

<div class="box">
    <h2>4. File Paths</h2>
    <?php
    $files = [
        'includes/config.php',
        'includes/session.php',
        'includes/auth.php',
        'includes/header.php',
        'includes/navbar.php',
        'includes/footer.php',
        'includes/sidebar.php',
        'assets/css/style.css',
        'assets/js/main.js',
        'database/database.sql',
    ];
    foreach ($files as $f) {
        $exists = file_exists(__DIR__ . '/' . $f);
        echo ($exists ? '<span class="ok">✅</span>' : '<span class="fail">❌</span>') . " $f<br>";
    }
    ?>
</div>

<div class="box">
    <h2>5. Upload Folders</h2>
    <?php
    $dirs = ['uploads/profiles', 'uploads/drivers'];
    foreach ($dirs as $d) {
        $path = __DIR__ . '/' . $d;
        if (!is_dir($path)) mkdir($path, 0755, true);
        echo is_dir($path)
            ? '<span class="ok">✅</span>'
            : '<span class="fail">❌</span>';
        echo " $d<br>";
    }
    ?>
</div>

<div class="box">
    <h2>6. APP_URL Check</h2>
    <?php
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host_name = $_SERVER['HTTP_HOST'];
    $script    = dirname($_SERVER['SCRIPT_NAME']);
    $detectedUrl = $protocol . '://' . $host_name . $script;
    echo "Detected URL: <code>$detectedUrl</code><br>";
    echo 'Configured APP_URL: <code>' . htmlspecialchars($configuredAppUrl, ENT_QUOTES, 'UTF-8') . '</code>';
    ?>
</div>

<div class="box" style="border-color:#2ecc71">
    <h2 style="color:#2ecc71">✅ If all checks pass, visit:</h2>
    <p>
        🏠 Home: <a href="index.php" style="color:#e63946">index.php</a><br>
        🔐 Admin: <a href="admin/login.php" style="color:#e63946">admin/login.php</a><br>
        👤 Login: <a href="login.php" style="color:#e63946">login.php</a>
    </p>
    <p style="color:#888;font-size:.9rem">
        Admin credentials: <code>admin@karachiredbus.com</code> / <code>admin123</code>
    </p>
</div>

</body>
</html>
