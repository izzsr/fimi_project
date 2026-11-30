<?php

/**
 * FiMi (FitMind) - Secure Session Destruction (FR-03)
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    session_start();
}

// Clear all session variables
$_SESSION = [];

// Expire session cookie in browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy server-side session
session_destroy();

header('Location: login.php?logged_out=1');
exit;
