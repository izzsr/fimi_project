<?php

/**
 * FiMi (FitMind) - Secure Session Destruction & Audit Logging (FR-03)
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

// Prevent cached authenticated views after logout
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Record LOGOUT event in audit_log before clearing session
if (!empty($_SESSION['user_id'])) {
    $uid        = (int) $_SESSION['user_id'];
    $ip_address = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    $db_config  = __DIR__ . '/config/database.php';

    if (file_exists($db_config)) {
        require_once $db_config;
        $db_handle = $pdo ?? ($conn ?? null);

        try {
            $action = 'LOGOUT';
            $target = 'user:' . $uid;

            if ($db_handle instanceof PDO) {
                $stmt = $db_handle->prepare(
                    'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                     VALUES (:uid, :action, :target, :ip)'
                );
                $stmt->execute([
                    ':uid'    => $uid,
                    ':action' => $action,
                    ':target' => $target,
                    ':ip'     => $ip_address,
                ]);
            } elseif ($db_handle instanceof mysqli) {
                $stmt = $db_handle->prepare(
                    'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->bind_param('isss', $uid, $action, $target, $ip_address);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
            // Ensure logout still succeeds even if audit_log fails
        }
    }
}

// Unset all session values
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
