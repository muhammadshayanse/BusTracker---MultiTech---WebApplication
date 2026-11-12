<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once 'includes/config.php';
require_once 'includes/session.php';

$sqls = [
    "CREATE TABLE IF NOT EXISTS driver_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL UNIQUE,
        gmail VARCHAR(150) NOT NULL UNIQUE,
        otp_code VARCHAR(6) DEFAULT NULL,
        otp_expires DATETIME DEFAULT NULL,
        otp_verified TINYINT(1) DEFAULT 0,
        otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        session_token VARCHAR(64) DEFAULT NULL,
        is_online TINYINT(1) DEFAULT 0,
        last_seen DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
    )",
    "CREATE TABLE IF NOT EXISTS driver_locations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL UNIQUE,
        bus_id INT DEFAULT NULL,
        latitude DECIMAL(10,8) NOT NULL,
        longitude DECIMAL(11,8) NOT NULL,
        speed DECIMAL(5,2) DEFAULT 0.00,
        heading DECIMAL(5,2) DEFAULT 0.00,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
        FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE SET NULL
    )",
    "CREATE TABLE IF NOT EXISTS driver_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        driver_id INT NOT NULL,
        bus_id INT NOT NULL,
        route_id INT DEFAULT NULL,
        assigned_by INT DEFAULT NULL,
        assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status ENUM('active','completed','cancelled') DEFAULT 'active',
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
        FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE CASCADE,
        FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
        FOREIGN KEY (assigned_by) REFERENCES admins(id) ON DELETE SET NULL
    )"
];

foreach ($sqls as $sql) {
    try {
        $pdo->exec($sql);
        echo "OK: " . substr(trim($sql), 0, 50) . "\n";
    } catch (Exception $e) {
        echo "ERR: " . $e->getMessage() . "\n";
    }
}

foreach (['driver_accounts','driver_locations','driver_assignments'] as $t) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?');
    $stmt->execute([DB_NAME, $t]);
    $n = $stmt->fetchColumn();
    echo $t . ': ' . ($n ? 'EXISTS' : 'MISSING') . "\n";
}
echo "Done.\n";
