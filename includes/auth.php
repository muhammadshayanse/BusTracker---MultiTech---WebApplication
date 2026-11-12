<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/session.php';

if (!function_exists('getUserAvatarUrl')) {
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

        if (!defined('UPLOAD_PATH') || !defined('UPLOAD_URL')) {
            return null;
        }

        $fullPath = UPLOAD_PATH . $avatar;
        if (!file_exists($fullPath)) {
            return null;
        }

        return UPLOAD_URL . $avatar;
    }
}

class Auth {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    // User Registration
    public function register($name, $email, $phone, $password) {
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) return ['success' => false, 'message' => 'Email already registered.'];

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (name, email, phone, password) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$name, $email, $phone, $hash]);
        return ['success' => true, 'message' => 'Registration successful!'];
    }

    // User Login
    public function login($email, $password, $remember = false) {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Invalid email or password.'];
        }

        $_SESSION['user_id']   = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email']= $user['email'];
        $_SESSION['user_avatar']= $user['avatar'];
        $_SESSION['user_avatar_url'] = getUserAvatarUrl($user['avatar'] ?? null);

        if ($remember) {
            $token = bin2hex(random_bytes(32));
            setcookie('remember_token', $token, time() + 2592000, '/', '', false, true);
            $this->pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?")
                      ->execute([$token, $user['id']]);
        }
        return ['success' => true, 'message' => 'Login successful!', 'avatar_url' => getUserAvatarUrl($user['avatar'] ?? null)];
    }

    // Admin Login
    public function adminLogin($email, $password) {
        $stmt = $this->pdo->prepare("SELECT * FROM admins WHERE email = ? AND status = 'active'");
        $stmt->execute([trim($email)]);
        $admin = $stmt->fetch();

        if (!$admin) {
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        $storedPassword = $admin['password'];

        // Auto-detect: plain text vs bcrypt hash
        $isHashed = (strlen($storedPassword) === 60 && str_starts_with($storedPassword, '$2'));

        if ($isHashed) {
            // Proper bcrypt verification
            $valid = password_verify($password, $storedPassword);
        } else {
            // Plain text fallback — auto-upgrade to bcrypt on success
            $valid = ($password === $storedPassword);
            if ($valid) {
                $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $this->pdo->prepare("UPDATE admins SET password = ? WHERE id = ?")
                          ->execute([$newHash, $admin['id']]);
            }
        }

        if (!$valid) {
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        // Regenerate session ID to prevent session fixation
        session_regenerate_id(true);

        $_SESSION['admin_id']        = (int)$admin['id'];
        $_SESSION['admin_name']      = $admin['name'];
        $_SESSION['admin_role']      = $admin['role'];
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_ip']        = $_SERVER['REMOTE_ADDR'] ?? '';

        $this->pdo->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?")
                  ->execute([$admin['id']]);

        return ['success' => true];
    }

    // Logout
    public function logout($type = 'user') {
        if ($type === 'admin') {
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role'],
                  $_SESSION['admin_logged_in'], $_SESSION['admin_ip']);
        } else {
            unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['user_avatar'], $_SESSION['user_avatar_url']);
            if (isset($_COOKIE['remember_token'])) {
                setcookie('remember_token', '', time() - 3600, '/');
            }
        }
    }

    // Get current user
    public function getUser($id) {
        $stmt = $this->pdo->prepare("SELECT id, name, email, phone, avatar, address, cnic FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
}
