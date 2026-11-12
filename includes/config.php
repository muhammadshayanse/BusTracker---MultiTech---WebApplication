<?php
// Output buffering prevents "headers already sent" errors
ob_start();

// Keep all booking validation in Pakistan time
date_default_timezone_set('Asia/Karachi');

// ── Load .env if present ──────────────────────────────────────────
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v);
        if (!isset($_ENV[$k]) && !getenv($k)) { putenv("$k=$v"); $_ENV[$k] = $v; }
    }
}

function _env(string $key, string $default = ''): string {
    return $_ENV[$key] ?? getenv($key) ?: $default;
}

// Database Configuration — override via .env for production
define('DB_HOST',    _env('DB_HOST',    'localhost'));
define('DB_USER',    _env('DB_USER',    'root'));
define('DB_PASS',    _env('DB_PASS',    ''));
define('DB_NAME',    _env('DB_NAME',    'bus_tracker'));
define('DB_CHARSET', 'utf8mb4');

// App Configuration — set APP_URL in .env for production
define('APP_NAME', 'Karachi RedBus');

$requestScheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || (($_SERVER['SERVER_PORT'] ?? 80) == 443)) {
    $requestScheme = 'https';
}

$defaultAppUrl = _env('APP_URL', 'http://localhost/BusTracker---MultiTech---WebApplication');
if (!empty($_SERVER['HTTP_HOST'])) {
    $requestHost   = $_SERVER['HTTP_HOST'];
    $configuredHost = parse_url($defaultAppUrl, PHP_URL_HOST);

    if (in_array($configuredHost, ['localhost', '127.0.0.1'], true)) {
        $configuredPath = parse_url($defaultAppUrl, PHP_URL_PATH) ?: '';
        $defaultAppUrl = $requestScheme . '://' . $requestHost . rtrim($configuredPath, '/');
    }
}
define('APP_URL', rtrim($defaultAppUrl, '/'));
define('APP_VERSION', '1.0.0');

// Upload Paths
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('UPLOAD_URL',  APP_URL . '/uploads/');

function ensureUploadDirectory(string $subdir): string {
    $dir = UPLOAD_PATH . ltrim($subdir, '/');
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Unable to create upload directory: ' . $dir);
    }
    return $dir;
}

function getUserAvatarUrl($avatarValue): ?string {
    $avatar = trim((string)($avatarValue ?? ''));
    if ($avatar === '') return null;

    if (preg_match('#^https?://#i', $avatar)) return $avatar;

    $avatar = str_replace('\\', '/', $avatar);
    $avatar = ltrim($avatar, '/');

    if (str_starts_with($avatar, 'uploads/')) {
        $avatar = substr($avatar, 8);
    }

    if (!str_starts_with($avatar, 'profiles/')) {
        $avatar = 'profiles/' . basename($avatar);
    }

    $fullPath = UPLOAD_PATH . $avatar;
    if (!file_exists($fullPath)) {
        return null;
    }

    return UPLOAD_URL . $avatar;
}

// Session Config
define('SESSION_LIFETIME', 3600);

// Detect HTTPS for secure cookies
define('IS_HTTPS', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                || (($_SERVER['SERVER_PORT'] ?? 80) == 443));

// Create PDO Connection
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    die('<h2 style="font-family:sans-serif;color:red;padding:20px">Database Error: ' . $e->getMessage() . '<br><br>Make sure:<br>1. XAMPP MySQL is running<br>2. Database "bus_tracker" exists<br>3. Import database/database.sql in phpMyAdmin</h2>');
}

function ensureContactMessagesTable(PDO $pdo): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            ticket_no VARCHAR(30) DEFAULT NULL,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            subject VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            reply TEXT DEFAULT NULL,
            status ENUM('unread','read','replied','closed') NOT NULL DEFAULT 'unread',
            priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
            assigned_to INT DEFAULT NULL,
            assigned_at TIMESTAMP NULL DEFAULT NULL,
            internal_notes TEXT DEFAULT NULL,
            last_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            replied_at TIMESTAMP NULL DEFAULT NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_contact_status_created (status, created_at),
            INDEX idx_contact_priority (priority),
            INDEX idx_contact_ticket_no (ticket_no),
            INDEX idx_contact_assigned (assigned_to),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (assigned_to) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $cols = $pdo->query("SHOW COLUMNS FROM contact_messages")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('ticket_no', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN ticket_no VARCHAR(30) DEFAULT NULL AFTER user_id");
        }
        if (!in_array('phone', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN phone VARCHAR(50) DEFAULT NULL AFTER email");
        }
        if (!in_array('reply', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN reply TEXT DEFAULT NULL AFTER message");
        }
        if (!in_array('status', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN status ENUM('unread','read','replied','closed') NOT NULL DEFAULT 'unread' AFTER reply");
        } else {
            $pdo->exec("ALTER TABLE contact_messages MODIFY COLUMN status ENUM('unread','read','replied','closed') NOT NULL DEFAULT 'unread'");
        }
        if (!in_array('priority', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium' AFTER status");
        }
        if (!in_array('assigned_to', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN assigned_to INT DEFAULT NULL AFTER priority");
        }
        if (!in_array('assigned_at', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN assigned_at TIMESTAMP NULL DEFAULT NULL AFTER assigned_to");
        }
        if (!in_array('internal_notes', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN internal_notes TEXT DEFAULT NULL AFTER assigned_at");
        }
        if (!in_array('last_updated_at', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN last_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER internal_notes");
        }
        if (!in_array('replied_at', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN replied_at TIMESTAMP NULL DEFAULT NULL AFTER created_at");
        }
        if (!in_array('deleted_at', $cols, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER replied_at");
        }
        $indexes = array_column($pdo->query("SHOW INDEX FROM contact_messages")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
        if (!in_array('idx_contact_ticket_no', $indexes, true)) {
            $pdo->exec("ALTER TABLE contact_messages ADD INDEX idx_contact_ticket_no (ticket_no)");
        }
    } catch (Throwable $e) {
        error_log('ensureContactMessagesTable warning: ' . $e->getMessage());
    }
}

function ensureDriverOtpAttemptsColumn(PDO $pdo): void {
    try {
        $column = $pdo->query("SHOW COLUMNS FROM driver_accounts LIKE 'otp_attempts'")->fetch(PDO::FETCH_ASSOC);
        if (!$column) {
            $pdo->exec('ALTER TABLE driver_accounts ADD COLUMN otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER otp_verified');
        }
    } catch (Throwable $e) {
        error_log('ensureDriverOtpAttemptsColumn warning: ' . $e->getMessage());
    }
}

function ensureSupportSchema(PDO $pdo): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS support_threads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(30) NOT NULL UNIQUE,
            user_id INT DEFAULT NULL,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
            priority ENUM('low','medium','high','urgent','critical') NOT NULL DEFAULT 'medium',
            assigned_to INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (assigned_to) REFERENCES admins(id) ON DELETE SET NULL,
            INDEX idx_support_threads_ticket (ticket_no),
            INDEX idx_support_threads_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS support_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(30) NOT NULL,
            reply_id INT DEFAULT NULL,
            sender_id INT DEFAULT NULL,
            receiver_id INT DEFAULT NULL,
            sender_type ENUM('user','admin','system') NOT NULL DEFAULT 'user',
            receiver_type ENUM('user','admin','system') NOT NULL DEFAULT 'admin',
            message TEXT NOT NULL,
            attachment VARCHAR(255) DEFAULT NULL,
            status ENUM('sent','delivered','seen','deleted') NOT NULL DEFAULT 'sent',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            read_at TIMESTAMP NULL DEFAULT NULL,
            edited_at TIMESTAMP NULL DEFAULT NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_support_messages_ticket (ticket_no, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS support_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            ticket_no VARCHAR(30) DEFAULT NULL,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'info',
            notif_type VARCHAR(50) DEFAULT 'announcement',
            status ENUM('unread','read','replied') NOT NULL DEFAULT 'unread',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            read_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_support_notifications_ticket (ticket_no, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS support_activity (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(30) NOT NULL,
            action VARCHAR(120) NOT NULL,
            details TEXT DEFAULT NULL,
            actor_type ENUM('admin','user','system') NOT NULL DEFAULT 'admin',
            actor_id INT DEFAULT NULL,
            actor_name VARCHAR(100) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_support_activity_ticket (ticket_no, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS support_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(30) NOT NULL,
            conversation_id INT DEFAULT NULL,
            uploaded_by ENUM('user','admin') NOT NULL DEFAULT 'user',
            uploaded_by_id INT DEFAULT NULL,
            original_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            file_size INT NOT NULL,
            visible_to_user TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_support_attach_ticket (ticket_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS support_status (
            code VARCHAR(50) PRIMARY KEY,
            label VARCHAR(100) NOT NULL,
            description VARCHAR(255) DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $cols = $pdo->query("SHOW COLUMNS FROM support_conversations")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sender_type', $cols, true)) {
            $pdo->exec("ALTER TABLE support_conversations ADD COLUMN sender_type ENUM('user','admin','system') NOT NULL DEFAULT 'user' AFTER ticket_no");
        }
    } catch (Throwable $e) {
        error_log('ensureSupportSchema warning: ' . $e->getMessage());
    }
}

function recordSupportActivity(PDO $pdo, string $ticketNo, string $action, ?string $details = null, string $actorType = 'admin', ?int $actorId = null, ?string $actorName = null): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO support_activity (ticket_no, action, details, actor_type, actor_id, actor_name, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$ticketNo, $action, $details, $actorType, $actorId, $actorName]);
    } catch (Throwable $e) {
        error_log('recordSupportActivity warning: ' . $e->getMessage());
    }
}

function saveSupportConversation(PDO $pdo, string $ticketNo, string $senderType, ?int $senderId, ?string $senderName, string $message, bool $visibleToUser = true): int {
    try {
        $stmt = $pdo->prepare("INSERT INTO support_conversations (ticket_no, sender_type, sender_id, sender_name, message, visible_to_user, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$ticketNo, $senderType, $senderId, $senderName, $message, $visibleToUser ? 1 : 0]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('saveSupportConversation warning: ' . $e->getMessage());
        return 0;
    }
}

function saveSupportAttachment(PDO $pdo, string $ticketNo, ?int $conversationId, string $uploadedBy, ?int $uploadedById, string $originalName, string $filePath, string $mimeType, int $fileSize, bool $visibleToUser = true): int {
    try {
        $stmt = $pdo->prepare("INSERT INTO support_attachments (ticket_no, conversation_id, uploaded_by, uploaded_by_id, original_name, file_path, mime_type, file_size, visible_to_user, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$ticketNo, $conversationId, $uploadedBy, $uploadedById, $originalName, $filePath, $mimeType, $fileSize, $visibleToUser ? 1 : 0]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('saveSupportAttachment warning: ' . $e->getMessage());
        return 0;
    }
}

function uploadSupportAttachment(PDO $pdo, array $file, string $ticketNo, string $uploadedBy, ?int $uploadedById, bool $visibleToUser = true): ?array {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    if ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) {
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
    $originalName = basename($file['name']);
    $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalName);
    $safeName = substr($safeName, 0, 150);

    $directory = ensureUploadDirectory('support/' . $ticketNo);
    $storedName = time() . '_' . bin2hex(random_bytes(6)) . '_' . $safeName;
    $targetPath = $directory . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        error_log('uploadSupportAttachment warning: failed to move uploaded file for ticket ' . $ticketNo);
        return null;
    }

    $relativePath = 'support/' . $ticketNo . '/' . $storedName;
    $attachmentId = saveSupportAttachment($pdo, $ticketNo, null, $uploadedBy, $uploadedById, $originalName, $relativePath, $mimeType, (int)$file['size'], $visibleToUser);
    if ($attachmentId === 0) {
        return null;
    }

    return [
        'id' => $attachmentId,
        'ticket_no' => $ticketNo,
        'original_name' => $originalName,
        'file_path' => $relativePath,
        'mime_type' => $mimeType,
        'file_size' => (int)$file['size'],
    ];
}

function getSupportThread(PDO $pdo, string $ticketNo, bool $forUser = true): array {
    $sql = "SELECT * FROM support_conversations WHERE ticket_no = ?";
    if ($forUser) {
        $sql .= " AND visible_to_user >= 1";
    }
    $sql .= " ORDER BY created_at ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ticketNo]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getSupportAttachments(PDO $pdo, string $ticketNo, bool $forUser = true): array {
    $stmt = $pdo->prepare("SELECT * FROM support_attachments WHERE ticket_no = ? AND visible_to_user >= ? ORDER BY created_at ASC");
    $stmt->execute([$ticketNo, $forUser ? 1 : 0]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getSupportActivity(PDO $pdo, string $ticketNo): array {
    $stmt = $pdo->prepare("SELECT * FROM support_activity WHERE ticket_no = ? ORDER BY created_at ASC");
    $stmt->execute([$ticketNo]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function ensureNotificationColumns(PDO $pdo): void {
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sender_id', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN sender_id INT DEFAULT NULL AFTER user_id");
        }
        if (!in_array('admin_id', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN admin_id INT DEFAULT NULL AFTER sender_id");
        }
        if (!in_array('recipient_type', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN recipient_type VARCHAR(50) DEFAULT 'user' AFTER admin_id");
        }
        if (!in_array('sender_type', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN sender_type VARCHAR(50) DEFAULT NULL AFTER recipient_type");
        }
        if (!in_array('ticket_no', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN ticket_no VARCHAR(50) DEFAULT NULL AFTER sender_type");
        }
        if (!in_array('link', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN link VARCHAR(255) DEFAULT NULL AFTER message");
        }
        if (!in_array('reply', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN reply TEXT DEFAULT NULL AFTER message");
        }
        if (!in_array('status', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN status ENUM('unread','read','replied') NOT NULL DEFAULT 'unread' AFTER link");
        }
        if (!in_array('read_at', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN read_at TIMESTAMP NULL DEFAULT NULL AFTER created_at");
        }
        if (!in_array('replied_at', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN replied_at TIMESTAMP NULL DEFAULT NULL AFTER read_at");
        }
        if (in_array('notif_type', $cols, true)) {
            $pdo->exec("ALTER TABLE notifications MODIFY COLUMN notif_type ENUM('booking_confirmed','booking_cancelled','bus_delayed','bus_arriving','bus_arrived','route_updated','announcement','admin_reply','contact_message','payment_success','payment_failed','payment_alert') DEFAULT 'announcement'");
        }
    } catch (Throwable $e) {
        error_log('ensureNotificationColumns warning: ' . $e->getMessage());
    }
}

function createNotification(PDO $pdo, ?int $userId, string $title, string $message, string $type = 'info', string $notifType = 'announcement', string $channel = 'web', ?string $senderType = null, ?int $senderId = null, ?string $link = null, ?string $ticketNo = null): int {
    try {
        $normalizedUserId = $userId !== null ? (int)$userId : null;
        $normalizedSenderId = $senderId !== null ? (int)$senderId : null;
        $normalizedAdminId = ($senderType === 'admin' && $senderId !== null) ? $senderId : null;
        if ($normalizedUserId !== null) {
            $normalizedRecipientType = 'user';
        } elseif (in_array($senderType, ['admin', 'user'], true)) {
            $normalizedRecipientType = 'admin';
        } else {
            $normalizedRecipientType = 'all';
        }
        $normalizedLink = $link ?? '';
        $normalizedTicketNo = $ticketNo ?? '';

        $existing = $pdo->prepare("SELECT id FROM notifications WHERE ((user_id IS NULL AND ? IS NULL) OR user_id = ?) AND sender_id = ? AND recipient_type = ? AND title = ? AND message = ? AND type = ? AND notif_type = ? AND COALESCE(link, '') = ? AND COALESCE(ticket_no,'') = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE) ORDER BY id DESC LIMIT 1");
        $existing->execute([$normalizedUserId, $normalizedUserId, $normalizedSenderId, $normalizedRecipientType, $title, $message, $type, $notifType, $normalizedLink, $normalizedTicketNo]);
        if ((int)$existing->fetchColumn() > 0) {
            return 0;
        }

        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, sender_id, admin_id, recipient_type, sender_type, ticket_no, title, message, type, notif_type, channel, status, is_read, created_at, sent_at, link) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unread', 0, NOW(), NOW(), ?)");
        $stmt->execute([$normalizedUserId, $normalizedSenderId, $normalizedAdminId, $normalizedRecipientType, $senderType, $normalizedTicketNo, $title, $message, $type, $notifType, $channel, $normalizedLink]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('createNotification warning: ' . $e->getMessage());
        return 0;
    }
}

function ensureBookingSchema(PDO $pdo): void {
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM bookings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('arrival_time', $cols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN arrival_time TIME DEFAULT NULL AFTER departure_time");
        }
        if (!in_array('booking_time', $cols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN booking_time DATETIME DEFAULT NULL AFTER booked_at");
        }
        if (!in_array('timezone_name', $cols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN timezone_name VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi' AFTER booking_time");
        }
    } catch (Throwable $e) {
        error_log('ensureBookingSchema warning: ' . $e->getMessage());
    }
}

function ensureSeatLockSchema(PDO $pdo): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS seat_locks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bus_id INT NOT NULL,
            route_id INT NOT NULL,
            seat_number VARCHAR(20) NOT NULL,
            journey_date DATE NOT NULL,
            departure_time TIME NOT NULL,
            user_id INT NOT NULL,
            lock_time DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'reserved',
            booking_ref VARCHAR(50) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_seat_lock_lookup (bus_id, journey_date, seat_number, status),
            KEY idx_seat_lock_user (user_id, status),
            KEY idx_seat_lock_expiry (expires_at, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $existingIndexes = array_column($pdo->query("SHOW INDEX FROM seat_locks")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
        if (!in_array('idx_seat_lock_route_date_dep', $existingIndexes, true)) {
            $pdo->exec("ALTER TABLE seat_locks ADD INDEX idx_seat_lock_route_date_dep (route_id, journey_date, departure_time, status)");
        }
        if (!in_array('idx_seat_lock_seat_date_dep', $existingIndexes, true)) {
            $pdo->exec("ALTER TABLE seat_locks ADD INDEX idx_seat_lock_seat_date_dep (seat_number, journey_date, departure_time, status)");
        }
    } catch (Throwable $e) {
        error_log('ensureSeatLockSchema warning: ' . $e->getMessage());
    }
}

function cleanupExpiredSeatLocks(PDO $pdo, ?int $routeId = null, ?string $journeyDate = null, ?string $departureTime = null): int {
    try {
        if ($routeId !== null && $journeyDate !== null && $departureTime !== null) {
            $stmt = $pdo->prepare("DELETE FROM seat_locks WHERE status = 'reserved' AND expires_at < NOW() AND route_id = ? AND journey_date = ? AND departure_time = ?");
            $stmt->execute([$routeId, $journeyDate, $departureTime]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM seat_locks WHERE status = 'reserved' AND expires_at < NOW()");
            $stmt->execute();
        }
        return $stmt->rowCount();
    } catch (Throwable $e) {
        error_log('cleanupExpiredSeatLocks warning: ' . $e->getMessage());
        return 0;
    }
}

function createSeatLock(PDO $pdo, int $busId, int $routeId, string $seatNumber, string $journeyDate, string $departureTime, int $userId, bool $onlyIfExisting = false): ?array {
    cleanupExpiredSeatLocks($pdo, $routeId, $journeyDate, $departureTime);
    $lockTime = date('Y-m-d H:i:s');
    $expiresAt = date('Y-m-d H:i:s', strtotime($lockTime . ' +5 minutes'));

    $existing = $pdo->prepare("SELECT id, user_id, lock_time, expires_at FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND seat_number = ? AND status = 'reserved' AND expires_at > NOW() LIMIT 1");
    $existing->execute([$busId, $journeyDate, $departureTime, $seatNumber]);
    $existingLock = $existing->fetch(PDO::FETCH_ASSOC);
    if ($existingLock) {
        if ((int)$existingLock['user_id'] === $userId) {
            return [
                'id' => (int)$existingLock['id'],
                'lock_time' => $existingLock['lock_time'],
                'expires_at' => $existingLock['expires_at'],
            ];
        }
        return null;
    }

    if ($onlyIfExisting) {
        return null;
    }

    $stmt = $pdo->prepare("INSERT INTO seat_locks (bus_id, route_id, seat_number, journey_date, departure_time, user_id, lock_time, expires_at, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'reserved')");
    $stmt->execute([$busId, $routeId, $seatNumber, $journeyDate, $departureTime, $userId, $lockTime, $expiresAt]);
    return [
        'id' => (int)$pdo->lastInsertId(),
        'lock_time' => $lockTime,
        'expires_at' => $expiresAt,
    ];
}

function releaseSeatLock(PDO $pdo, int $busId, string $seatNumber, string $journeyDate, int $userId = 0, ?string $departureTime = null): void {
    cleanupExpiredSeatLocks($pdo, null, null, $departureTime);
    if ($userId > 0) {
        if ($departureTime !== null && $departureTime !== '') {
            $stmt = $pdo->prepare("DELETE FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND seat_number = ? AND user_id = ? AND status = 'reserved'");
            $stmt->execute([$busId, $journeyDate, $departureTime, $seatNumber, $userId]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND seat_number = ? AND user_id = ? AND status = 'reserved'");
            $stmt->execute([$busId, $journeyDate, $seatNumber, $userId]);
        }
    } else {
        if ($departureTime !== null && $departureTime !== '') {
            $stmt = $pdo->prepare("DELETE FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND seat_number = ? AND status = 'reserved'");
            $stmt->execute([$busId, $journeyDate, $departureTime, $seatNumber]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND seat_number = ? AND status = 'reserved'");
            $stmt->execute([$busId, $journeyDate, $seatNumber]);
        }
    }
}

function markSeatLockBooked(PDO $pdo, int $busId, string $seatNumber, string $journeyDate, string $bookingRef, ?string $departureTime = null): void {
    cleanupExpiredSeatLocks($pdo, null, null, $departureTime);
    if ($departureTime !== null && $departureTime !== '') {
        $pdo->prepare("UPDATE seat_locks SET status = 'booked', booking_ref = ? WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND seat_number = ? AND status = 'reserved'")
            ->execute([$bookingRef, $busId, $journeyDate, $departureTime, $seatNumber]);
    } else {
        $pdo->prepare("UPDATE seat_locks SET status = 'booked', booking_ref = ? WHERE bus_id = ? AND journey_date = ? AND seat_number = ? AND status = 'reserved'")
            ->execute([$bookingRef, $busId, $journeyDate, $seatNumber]);
    }
}

function getSeatLocks(PDO $pdo, int $busId, string $journeyDate, ?string $departureTime = null): array {
    cleanupExpiredSeatLocks($pdo, null, null, $departureTime);
    if ($departureTime !== null && $departureTime !== '') {
        $stmt = $pdo->prepare("SELECT seat_number, user_id, status, expires_at FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND status IN ('reserved','booked') ORDER BY seat_number");
        $stmt->execute([$busId, $journeyDate, $departureTime]);
    } else {
        $stmt = $pdo->prepare("SELECT seat_number, user_id, status, expires_at FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND status IN ('reserved','booked') ORDER BY seat_number");
        $stmt->execute([$busId, $journeyDate]);
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

ensureContactMessagesTable($pdo);
ensureDriverOtpAttemptsColumn($pdo);
ensureSupportSchema($pdo);
ensureNotificationColumns($pdo);
ensureBookingSchema($pdo);
ensureSeatLockSchema($pdo);
cleanupExpiredSeatLocks($pdo);

// Helper Functions
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function generateRef($prefix = 'REF') {
    return $prefix . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function formatDate($date, $format = 'd M Y') {
    return date($format, strtotime($date));
}

function formatCurrency($amount) {
    return 'PKR ' . number_format($amount, 2);
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdminLoggedIn() {
    return isset($_SESSION['admin_id'], $_SESSION['admin_logged_in'])
           && $_SESSION['admin_logged_in'] === true;
}

function requireLogin() {
    if (!isLoggedIn()) {
        redirect(APP_URL . '/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    }
}

function requireAdmin() {
    if (!isAdminLoggedIn()) {
        session_unset();
        redirect(APP_URL . '/login.php');
    }
}

function flashMessage($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Fetch the logged-in admin record from DB.
 * Always returns a safe array — never false/null.
 */
function getLoggedInAdmin($pdo) {
    $id = $_SESSION['admin_id'] ?? 0;
    if ($id) {
        try {
            $s = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
            $s->execute([$id]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (is_array($row) && !empty($row)) {
                return $row;
            }
        } catch (Exception $e) {
            error_log('getLoggedInAdmin error: ' . $e->getMessage());
        }
    }
    // Safe fallback — no warnings, no crashes
    return [
        'id'         => $id,
        'name'       => $_SESSION['admin_name'] ?? 'Admin',
        'email'      => '',
        'username'   => '',
        'phone'      => '',
        'role'       => $_SESSION['admin_role'] ?? 'admin',
        'status'     => 'active',
        'avatar'     => '',
        'created_at' => null,
        'last_login' => null,
        'password'   => '',
    ];
}

/**
 * Build the public URL for an admin avatar.
 * Returns null if no avatar is set or file doesn't exist.
 */
function getAdminAvatarUrl($admin) {
    $file = is_string($admin['avatar'] ?? null) ? trim($admin['avatar']) : '';
    if (!$file) return null;
    // Strip any leading path prefix so we always work with just the filename
    $file = basename($file);
    foreach (['admins/', 'admin/'] as $dir) {
        $path = UPLOAD_PATH . $dir . $file;
        if (file_exists($path)) {
            return UPLOAD_URL . $dir . $file . '?v=' . filemtime($path);
        }
    }
    return null;
}
