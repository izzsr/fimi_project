<?php

/**
 * FiMi (FitMind) - Session, CSRF, Audit & RBAC Security Gate (BR-02, NFR-01)
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

if (!defined('FIMI_SESSION_TIMEOUT')) {
    define('FIMI_SESSION_TIMEOUT', 1800); // 30 minutes idle timeout
}

/**
 * Resolve relative path back to root from /student, /teacher, or /status.
 */
function fimi_base_path(): string
{
    $current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    return in_array($current_dir, ['student', 'teacher', 'status'], true) ? '../' : './';
}

/**
 * Check if a user session is currently authenticated and within idle timeout.
 */
function fimi_is_logged_in(): bool
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        return false;
    }

    if (!empty($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > FIMI_SESSION_TIMEOUT) {
        return false;
    }

    return true;
}

/**
 * Return the authenticated user's numeric ID, or 0 if guest.
 */
function fimi_current_user_id(): int
{
    return !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
}

/**
 * Return the current authenticated user's role ('Student' | 'Teacher' | '').
 */
function fimi_current_role(): string
{
    return $_SESSION['role'] ?? '';
}

/**
 * Generate or return the active session CSRF token.
 */
function fimi_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify a submitted CSRF token safely in constant time.
 */
function fimi_verify_csrf(?string $submitted_token): bool
{
    if ($submitted_token === null || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted_token);
}

/**
 * Format numeric primary keys into SDD display codes (e.g. ST0000001, TC0000001, AT0000001).
 */
function fimi_format_code(string $prefix, int $id): string
{
    return $prefix . str_pad((string) $id, 7, '0', STR_PAD_LEFT);
}

/**
 * Clear session state & cookie completely (used on timeout or deactivated account).
 */
function fimi_clear_session(): void
{
    $_SESSION = [];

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

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Record a security/operational event into audit_log (SDD Table 3.2.7).
 */
function fimi_audit_log($db_handle, ?int $user_id, string $action_type, ?string $target_entity = null): void
{
    if (!$db_handle) {
        $db_handle = $GLOBALS['pdo'] ?? ($GLOBALS['conn'] ?? null);
    }
    if (!$db_handle) {
        return;
    }

    $ip_address = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    $action     = substr($action_type, 0, 60);
    $target     = $target_entity !== null ? substr($target_entity, 0, 50) : null;

    try {
        if ($db_handle instanceof PDO) {
            $stmt = $db_handle->prepare(
                'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                 VALUES (:uid, :action, :target, :ip)'
            );
            $stmt->execute([
                ':uid'    => $user_id,
                ':action' => $action,
                ':target' => $target,
                ':ip'     => $ip_address,
            ]);
        } elseif ($db_handle instanceof mysqli) {
            $stmt = $db_handle->prepare(
                'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->bind_param('isss', $user_id, $action, $target, $ip_address);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log('[FiMi Audit Log Error] ' . $e->getMessage());
    }
}

/**
 * Enforce authentication, idle timeout, active account check, and RBAC role (BR-02).
 */
function fimi_require_auth(string $required_role = ''): void
{
    $base = fimi_base_path();

    // Prevent browser caching of authenticated pages
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: ' . $base . 'login.php?error=auth_required');
        exit;
    }

    // Check idle session expiration
    if (!empty($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > FIMI_SESSION_TIMEOUT) {
        fimi_clear_session();
        header('Location: ' . $base . 'login.php?error=session_expired');
        exit;
    }

    $uid = (int) $_SESSION['user_id'];
    $db_handle = $GLOBALS['pdo'] ?? ($GLOBALS['conn'] ?? null);

    // If DB handle is loaded on page, verify account is still active and sync role
    if ($db_handle instanceof PDO) {
        try {
            $stmt = $db_handle->prepare('SELECT role, full_name, is_active FROM user WHERE user_id = :uid LIMIT 1');
            $stmt->execute([':uid' => $uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || (int) $row['is_active'] !== 1) {
                fimi_audit_log($db_handle, $uid, 'SESSION_REVOKED', 'user:' . $uid);
                fimi_clear_session();
                header('Location: ' . $base . 'login.php?error=auth_required');
                exit;
            }

            $_SESSION['role']      = $row['role'];
            $_SESSION['full_name'] = $row['full_name'];
        } catch (Throwable $e) {
            error_log('[FiMi Auth Check Error] ' . $e->getMessage());
        }
    }

    // Enforce RBAC role boundary (BR-02)
    if ($required_role !== '' && fimi_current_role() !== $required_role) {
        $script_name = basename($_SERVER['SCRIPT_NAME'] ?? 'unknown');
        fimi_audit_log($db_handle, $uid, 'RBAC_DENIED', substr('page:' . $script_name, 0, 50));
        header('Location: ' . $base . 'login.php?error=unauthorized');
        exit;
    }

    $_SESSION['last_activity'] = time();
}
