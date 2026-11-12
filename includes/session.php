<?php
if (session_status() === PHP_SESSION_NONE) {
    // Ensure config is loaded so IS_HTTPS is available
    if (!defined('IS_HTTPS')) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                || (($_SERVER['SERVER_PORT'] ?? 80) == 443);
    } else {
        $isHttps = IS_HTTPS;
    }
    session_set_cookie_params([
        'lifetime' => 3600,
        'path'     => '/',
        'secure'   => $isHttps,   // true on HTTPS, false on localhost
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    session_start();
    // Regenerate session ID on first start to prevent fixation
    if (empty($_SESSION['_initiated'])) {
        session_regenerate_id(true);
        $_SESSION['_initiated'] = true;
    }
}

// CSRF Token
function generateCSRF() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRF($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . generateCSRF() . '">';
}
